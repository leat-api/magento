<?php

declare(strict_types=1);

namespace Leat\LoyaltyAsync\Model\Queue\Type\Contact\Order;

use Leat\AsyncQueue\Model\Connector\ConnectorPool;
use Leat\AsyncQueue\Service\JobDigest;
use Leat\Loyalty\Model\Config;
use Leat\Loyalty\Model\ResourceModel\Loyalty\ContactResource;
use Leat\LoyaltyAsync\Model\Connector\AsyncConnector;
use Leat\LoyaltyAsync\Model\Queue\Type\LeatGenericType;
use Leat\LoyaltyAsync\Model\ResourceModel\GiftcardOrderItem;
use Leat\LoyaltyAsync\Model\ResourceModel\OrderExportSuffix;
use Magento\Store\Model\StoreManagerInterface;
use Piggy\Api\Exceptions\PiggyRequestException;

/**
 * Sends an order to Leat (Order API). In a giftcard order it is the last request of the job, after the giftcard
 * requests, and links the giftcard transactions they created to the order lines.
 */
class CreateAndProcess extends LeatGenericType
{
    protected const string TYPE_CODE = 'create_and_process';
    public const string DATA_ORDER_KEY = 'order';

    /**
     * Key on a line item of the stored order: {order_item_id, index}. The line is the index-th giftcard of the
     * order item, whose transaction UUID did not exist when the job was built. Replaced by `result` on sending.
     */
    public const string LINE_GIFTCARD_LINK_KEY = '_giftcard_transaction';

    /**
     * Request key, next to DATA_ORDER_KEY, empty by default. When Leat rejects the order because one of its
     * identifiers already exists, an admin fills it in (e.g. `ADMIN`) on the request payload and resets the
     * attempts; it is appended to every identifier of the order (see addExportSuffix()).
     */
    public const string DATA_ADMIN_EXPORT_SUFFIX_KEY = 'admin_export_suffix';

    /**
     * Identifiers under these keys point at records Leat already has (the product's SKU, the SHIPPING/TAX charge
     * definition), not at the order's own records, so they never get the suffix.
     */
    private const array SUFFIX_SKIP_KEYS = ['product', 'charge_definition'];

    /**
     * The giftcard transaction UUIDs are read straight from the table when the order is sent.
     *
     * @param GiftcardOrderItem $giftcardOrderItemResource Reads the transaction UUIDs of an order item
     * @param OrderExportSuffix $orderExportSuffix Keeps the suffix the order was sent with, for returns
     * @param Config $config
     * @param ContactResource $contactResource
     * @param ConnectorPool $connectorPool
     * @param StoreManagerInterface $storeManager
     * @param AsyncConnector $connector
     * @param array $data
     */
    public function __construct(
        protected GiftcardOrderItem $giftcardOrderItemResource,
        protected OrderExportSuffix $orderExportSuffix,
        Config $config,
        ContactResource $contactResource,
        ConnectorPool $connectorPool,
        StoreManagerInterface $storeManager,
        AsyncConnector $connector,
        array $data = [],
    ) {
        parent::__construct($config, $contactResource, $connectorPool, $storeManager, $connector, $data);
    }

    /**
     * Sends the order to Leat.
     *
     * A 4xx (except 408 and 429) means the payload itself is invalid, so retrying cannot fix it. The request is put straight on
     * "needs admin intervention" (retries exhausted) instead of being retried as if it were a network error, and
     * the field level `errors` from Leat go in the fail reason. The job stays open, so it stays visible in the
     * "Needs attention" grid; it does not hold back the customer's later jobs (see RejectedOrderExemption).
     *
     * @return mixed
     * @throws \RuntimeException
     * @throws \Throwable
     */
    protected function execute(): mixed
    {
        try {
            $suffix = self::normalizeExportSuffix((string) $this->getData(self::DATA_ADMIN_EXPORT_SUFFIX_KEY));
            $order = $this->linkGiftcardTransactions($this->getData(self::DATA_ORDER_KEY));
            $result = $this->getClient()->orders->createAndProcess($this->addExportSuffix($order, $suffix));
            if ($suffix !== '') {
                $this->orderExportSuffix->saveSuffix((int) $this->getStoreId(), (string) $order['reference'], $suffix);
            }

            return $result;
        } catch (PiggyRequestException $e) {
            $status = $e->getStatusCode();
            // 408 and 429 are temporary, so they stay normal retries.
            if ($status < 400 || $status >= 500 || in_array($status, [408, 429], true)) {
                throw $e;
            }

            $errors = [];
            foreach ($e->getErrorBag()?->all() ?? [] as $error) {
                $errors[$error->getKey()] = $error->getErrors();
            }

            $message = sprintf(
                'Leat rejected order (HTTP %d): %s | errors: %s',
                $status,
                $e->getMessage(),
                json_encode($errors)
            );
            $this->getLogger()->log($message);
            $this->getRequest()->setAttempt(JobDigest::MAX_ATTEMPTS);
            throw new \RuntimeException($message, 0, $e);
        }
    }

    /**
     * The giftcards of the order are created by the earlier requests of this job, so their transaction UUIDs are
     * only known now. Replaces every LINE_GIFTCARD_LINK_KEY with the `result` of that transaction, read from the
     * table, not from a possibly cached order item (GiftcardTransaction adds them in request order). A giftcard
     * without a transaction (e.g. "not upgradeable") leaves a line without `result`; that is logged. The UUIDs
     * shift up past a missing one, so the unlinked line is the last, not the one of that giftcard.
     *
     * @param array<string, mixed> $order Stored order payload
     * @return array<string, mixed> Payload to send
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    protected function linkGiftcardTransactions(array $order): array
    {
        foreach ($order['line_items'] ?? [] as $lineIndex => $line) {
            $link = $line[self::LINE_GIFTCARD_LINK_KEY] ?? null;
            if ($link === null) {
                continue;
            }
            unset($order['line_items'][$lineIndex][self::LINE_GIFTCARD_LINK_KEY]);

            $uuids = $this->giftcardOrderItemResource->getTransactionUuids((int) $link['order_item_id']);
            $uuid = $uuids[$link['index']] ?? null;
            if ($uuid === null) {
                $this->getLogger()->log(sprintf(
                    'Order %s line %s: order item %d has %d giftcard transaction(s), none left for this line;'
                    . ' sent without link',
                    $order['reference'] ?? '',
                    $line['external_identifier'] ?? $lineIndex,
                    $link['order_item_id'],
                    count($uuids)
                ));
                continue;
            }

            // Leat reads the giftcard transaction from `result`; `offer` is ignored on line items.
            $order['line_items'][$lineIndex]['result'] = ['type' => 'GIFTCARD_TRANSACTION', 'uuid' => $uuid];
        }

        return $order;
    }

    /**
     * `ADMIN` and `_ADMIN` must give the same identifiers, so the suffix always starts with exactly one underscore.
     * Shared with ReturnApiBuilder, which has to find the order by the same identifiers.
     *
     * @param string|null $suffix Raw suffix, as typed by the admin or stored on the order
     * @return string `_ADMIN`, or an empty string when there is no suffix
     */
    public static function normalizeExportSuffix(?string $suffix): string
    {
        $suffix = trim(ltrim(trim((string) $suffix), '_'));

        return $suffix === '' ? '' : '_' . $suffix;
    }

    /**
     * Appends the suffix to every identifier of the order's own records (order, lines, sub lines, discounts,
     * charges) and to the references between them, so Leat sees a new order that is still consistent.
     *
     * @param array<string, mixed> $data Order payload, or a part of it
     * @param string $suffix Normalized suffix
     * @return array<string, mixed>
     */
    protected function addExportSuffix(array $data, string $suffix): array
    {
        if ($suffix === '') {
            return $data;
        }

        foreach ($data as $key => $value) {
            if ($key === 'external_identifier' && is_string($value)) {
                $data[$key] = $value . $suffix;
            } elseif (is_array($value) && !in_array($key, self::SUFFIX_SKIP_KEYS, true)) {
                $data[$key] = $this->addExportSuffix($value, $suffix);
            }
        }

        return $data;
    }
}
