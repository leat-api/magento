<?php

declare(strict_types=1);

namespace Leat\LoyaltyAsync\Model\ResourceModel;

use Leat\Loyalty\Helper\GiftcardHelper;
use Magento\Framework\DataObject;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\Model\ResourceModel\Db\Context;

/**
 * The `giftcard_exported_to_leat` flag on sales_order_item is the guard against creating a giftcard twice. Both the
 * order export and the giftcard cron may want the same item; this lets them claim it under a row lock.
 *
 * The flag and the transaction UUID list are written column by column, never by saving the whole item: the order
 * export and the queue often run in one process, where OrderItemRepository caches order items, and saving a cached
 * stale copy wrote an older flag or UUID list back over the newer one.
 */
class GiftcardOrderItem extends AbstractDb
{
    /**
     * The UUID list is JSON in one column; GiftcardHelper owns that format.
     *
     * @param Context $context
     * @param GiftcardHelper $giftcardHelper Reads and writes the JSON UUID list
     * @param string|null $connectionName
     */
    public function __construct(
        Context $context,
        private readonly GiftcardHelper $giftcardHelper,
        ?string $connectionName = null
    ) {
        parent::__construct($context, $connectionName);
    }

    /**
     * Binds the resource model to sales_order_item.
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init('sales_order_item', 'item_id');
    }

    /**
     * The item loaded by a cron can be stale: another cron may have created its giftcards and committed since.
     * Re-reads the flag with a row lock, so a second cron waits for the first one's commit and then sees the item
     * as exported. Only works inside a DB transaction; the lock is held until commit or rollback.
     *
     * @param int[] $itemIds
     * @return int[] the ids of the items that are still not exported, now locked
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function lockUnexportedItemIds(array $itemIds): array
    {
        if (empty($itemIds)) {
            return [];
        }

        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['item_id'])
            ->where('item_id IN (?)', $itemIds)
            ->where('giftcard_exported_to_leat = ?', 0)
            ->forUpdate(true);

        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * Flags items so neither cron creates their giftcards again, without saving (possibly stale) item models.
     *
     * @param int[] $itemIds
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function markExported(array $itemIds): void
    {
        if (empty($itemIds)) {
            return;
        }

        $this->getConnection()->update(
            $this->getMainTable(),
            ['giftcard_exported_to_leat' => 1, 'giftcard_exported_to_leat_at' => gmdate('Y-m-d H:i:s')],
            ['item_id IN (?)' => $itemIds]
        );
    }

    /**
     * The order export links every giftcard transaction on its own line, so the item and its configurable parent
     * keep the list of transaction UUIDs. Appends one under a row lock, so two transactions of the same item in
     * different processes cannot overwrite each other's UUID.
     *
     * @param int $itemId Giftcard item (simple/virtual child)
     * @param string $transactionUuid
     * @return void
     * @throws \Throwable
     */
    public function addTransactionUuid(int $itemId, string $transactionUuid): void
    {
        $connection = $this->getConnection();
        $field = GiftcardHelper::GIFTCARD_TRANSACTION_UUIDS_FIELD;
        $connection->beginTransaction();
        try {
            $parentId = (int) $connection->fetchOne(
                $connection->select()->from($this->getMainTable(), ['parent_item_id'])->where('item_id = ?', $itemId)
            );
            $rows = $connection->fetchPairs(
                $connection->select()
                    ->from($this->getMainTable(), ['item_id', $field])
                    ->where('item_id IN (?)', array_filter([$itemId, $parentId]))
                    ->forUpdate(true)
            );
            foreach ($rows as $id => $value) {
                $row = new DataObject([$field => $value]);
                $this->giftcardHelper->addGiftcardTransactionUuid($row, $transactionUuid);
                $connection->update($this->getMainTable(), [$field => $row->getData($field)], ['item_id = ?' => $id]);
            }
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * CreateAndProcess links the transactions created earlier in its job; a cached order item may not have them
     * yet, so it reads them from the table.
     *
     * @param int $itemId
     * @return string[]
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function getTransactionUuids(int $itemId): array
    {
        $connection = $this->getConnection();
        $field = GiftcardHelper::GIFTCARD_TRANSACTION_UUIDS_FIELD;
        $value = $connection->fetchOne(
            $connection->select()->from($this->getMainTable(), [$field])->where('item_id = ?', $itemId)
        );

        return $this->giftcardHelper->getGiftcardTransactionUuids(new DataObject([$field => $value ?: null]));
    }
}
