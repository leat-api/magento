<?php

declare(strict_types=1);

namespace Leat\LoyaltyAsync\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * An admin can send an order to Leat with a suffix on its identifiers (see CreateAndProcess). Returns must refer to
 * the order and its lines with the same suffix, so the suffix that was sent is kept on the order.
 */
class OrderExportSuffix extends AbstractDb
{
    /**
     * Binds the resource model to sales_order.
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init('sales_order', 'entity_id');
    }

    /**
     * Stores the suffix the order was accepted with. The request only knows the order by store and increment id.
     *
     * @param int $storeId
     * @param string $incrementId
     * @param string $suffix Normalized suffix, e.g. `_ADMIN`
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function saveSuffix(int $storeId, string $incrementId, string $suffix): void
    {
        $this->getConnection()->update(
            $this->getMainTable(),
            ['leat_export_suffix' => $suffix],
            ['store_id = ?' => $storeId, 'increment_id = ?' => $incrementId]
        );
    }
}
