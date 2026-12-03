<?php

declare(strict_types=1);

namespace Leat\LoyaltyAsync\Model\Queue\Builder\Service;

use Leat\AsyncQueue\Api\Data\JobInterface;
use Leat\AsyncQueue\Model\Builder\JobBuilder;
use Leat\AsyncQueue\Model\Queue\Request\GenericType;
use Leat\AsyncQueue\Model\Queue\Request\RequestTypePool;
use Leat\Loyalty\Helper\GiftcardHelper;
use Leat\Loyalty\Model\Config;
use Leat\Loyalty\Model\CustomerContactLink;
use Leat\Loyalty\Model\ResourceModel\Loyalty\GiftcardResource;
use Leat\LoyaltyAsync\Model\Queue\Builder\LoyaltyJobBuilder;
use Leat\LoyaltyAsync\Model\ResourceModel\GiftcardOrderItem;
use Leat\LoyaltyAsync\Model\Queue\Type\Contact\ContactCreate;
use Leat\LoyaltyAsync\Model\Queue\Type\Giftcard\GiftcardCreate;
use Leat\LoyaltyAsync\Model\Queue\Type\Giftcard\GiftcardEmail;
use Leat\LoyaltyAsync\Model\Queue\Type\Giftcard\GiftcardTransaction;
use Magento\Catalog\Model\ResourceModel\Product;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderItemInterface;
use Magento\Sales\Api\OrderItemRepositoryInterface;
use Magento\Sales\Model\Order;

/**
 * Builds the requests that create, load and email a giftcard per giftcard unit bought. Used by the order export
 * (giftcards in the order's own job) and by the giftcard cron (one job per unit, for orders the export skips).
 */
class GiftcardPurchaseBuilder
{
    protected Order|OrderInterface $order;

    public function __construct(
        protected LoyaltyJobBuilder $jobBuilder,
        protected RequestTypePool $requestTypePool,
        protected Product $productResource,
        protected GiftcardHelper $giftcardHelper,
        protected CustomerContactLink $customerContactLink,
        protected Config $config,
        protected OrderItemRepositoryInterface $orderItemRepository,
        protected GiftcardOrderItem $giftcardOrderItemResource
    ) {
    }

    /**
     * Add a job for the giftcard orderitem.
     *
     * @param Order $order
     * @param OrderItemInterface $orderItem
     * @return JobInterface[]
     * @throws LocalizedException
     * @throws NoSuchEntityException
     */
    public function buildGiftcardPurchaseByOrderItem(OrderInterface $order, OrderItemInterface $orderItem): array
    {
        $jobs = [];
        $this->setOrder($order);

        // One giftcard per unit; the order export waits for the same number of transactions.
        $qty = $this->giftcardHelper->getGiftcardQty($order, $orderItem);

        for ($index = 0; $index < $qty; $index++) {
            $jobBuilder = $this->jobBuilder
                ->newJob($order->getCustomerId())
                ->setStoreId((int) $order->getStoreId());
            $jobs[] = $this->addGiftcardPurchaseToJob($jobBuilder, $orderItem)->create(false);
        }

        return $jobs;
    }

    /**
     * The order export puts the giftcards in the order's own job, so one giftcard order is one job: giftcards first
     * (each emailed right after it is loaded), then the order. Adds the four giftcard requests once per giftcard unit
     * of the item.
     *
     * @param JobBuilder $jobBuilder Builder of the job the requests are added to
     * @param OrderInterface $order
     * @param OrderItemInterface $orderItem Giftcard item (simple/virtual child)
     * @return JobBuilder
     * @throws LocalizedException
     * @throws NoSuchEntityException
     */
    public function addGiftcardPurchasesToJob(
        JobBuilder $jobBuilder,
        OrderInterface $order,
        OrderItemInterface $orderItem
    ): JobBuilder {
        $this->setOrder($order);
        $qty = $this->giftcardHelper->getGiftcardQty($order, $orderItem);
        for ($index = 0; $index < $qty; $index++) {
            $this->addGiftcardPurchaseToJob($jobBuilder, $orderItem);
        }

        return $jobBuilder;
    }

    /**
     * The order export and the giftcard cron must pick the same items as giftcards, or one of them creates
     * giftcards the other does not know about. Same selection as the giftcard cron: a simple/virtual giftcard child
     * whose giftcards were not created yet.
     *
     * @param OrderInterface $order
     * @return OrderItemInterface[]
     * @throws LocalizedException
     * @throws NoSuchEntityException
     */
    public function getUnexportedGiftcardItems(OrderInterface $order): array
    {
        $productIds = $this->giftcardHelper->getGiftcardProducts((int) $order->getStoreId(), true, true, true);
        $items = [];
        foreach ($order->getItems() as $orderItem) {
            if (!$orderItem->getGiftcardExportedToLeat() && in_array($orderItem->getProductId(), $productIds)) {
                $items[] = $orderItem;
            }
        }

        return $items;
    }

    /**
     * The loaded items can be stale when the other cron created their giftcards in the meantime; creating them
     * again costs real money. Keeps the items that are still not exported and locks them until the caller's DB
     * transaction ends, so call this inside that transaction, right before adding the requests.
     *
     * @param OrderItemInterface[] $orderItems
     * @return OrderItemInterface[]
     * @throws LocalizedException
     */
    public function lockUnexportedItems(array $orderItems): array
    {
        $ids = $this->giftcardOrderItemResource->lockUnexportedItemIds(
            array_map(fn(OrderItemInterface $item) => (int) $item->getItemId(), $orderItems)
        );

        return array_values(array_filter(
            $orderItems,
            fn(OrderItemInterface $item) => in_array((int) $item->getItemId(), $ids, true)
        ));
    }

    /**
     * Flags the item (and its configurable parent) so neither cron creates its giftcards again. Written straight
     * to the table (see GiftcardOrderItem); the loaded instances are updated too, so a later save of the order
     * keeps the flag.
     *
     * @param OrderItemInterface $orderItem
     * @return void
     * @throws LocalizedException
     */
    public function markOrderItem(OrderItemInterface $orderItem): void
    {
        $this->giftcardOrderItemResource->markExported(
            array_filter([(int) $orderItem->getItemId(), (int) $orderItem->getParentItemId()])
        );

        foreach (array_filter([$orderItem, $orderItem->getParentItem()]) as $item) {
            $item->setGiftcardExportedToLeat(true);
            $item->setGiftcardExportedToLeatAt(new \DateTime());
        }
    }

    /**
     * Add all order items as a transaction into Leat.
     * - All transactions do not contain any points as points are awarded
     *
     * @param JobBuilder $jobBuilder
     * @param array $orderItems
     * @param $storeId
     * @return JobBuilder
     * @throws NoSuchEntityException
     * @throws LocalizedException
     */
    protected function addGiftcardPurchaseToJob(JobBuilder $jobBuilder, OrderItemInterface $orderItem): JobBuilder
    {
        $buyRequestKeyValue = $this->giftcardHelper->getGiftcardOptionKeyValue($orderItem);
        $isGift = $buyRequestKeyValue[GiftcardResource::BUYREQUEST_OPTION_IS_GIFT] ?? false;
        $customerEmail = $isGift
            ? $buyRequestKeyValue[GiftcardResource::BUYREQUEST_OPTION_RECIPIENT_EMAIL]
            : $this->getOrder()->getCustomerEmail();

        $contactCreate = $this->getContactCreateRequest($customerEmail);
        $giftcardCreate = $this->getGiftcardCreateRequest();
        $transaction = $this->getGiftcardTransactionRequest($orderItem);
        $giftcardEmailRequest = $this->getGiftcardEmailRequest($orderItem, $customerEmail);
        return $jobBuilder
            ->addRequest(
                $contactCreate->getData(),
                ContactCreate::getTypeCode()
            )->addRequest(
                $giftcardCreate->getPayload(),
                GiftcardCreate::getTypeCode()
            )->addRequest(
                $transaction->getPayload(),
                GiftcardTransaction::getTypeCode()
            )->addRequest(
                $giftcardEmailRequest->getData(),
                GiftcardEmail::getTypeCode()
            );
    }

    /**
     * @param OrderItemInterface $orderItem
     * @return GenericType|null
     */
    public function getGiftcardTransactionRequest(OrderItemInterface $orderItem): ?GenericType
    {
        $transaction = $this->requestTypePool->getRequestType(GiftcardTransaction::getTypeCode());
        $transaction
            ->setData(GiftcardTransaction::DATA_ORDER_ITEM_ID_KEY, $orderItem->getItemId())
            ->setData(GiftcardTransaction::DATA_AMOUNT_KEY, $this->getGiftcardAmount($orderItem))
            ->setData(GiftcardTransaction::DATA_INCREMENT_ID_KEY, $this->getOrder()->getIncrementId());
        return $transaction;
    }

    /**
     * @param mixed $isGift
     * @param $buyRequestKeyValue
     * @return GenericType|null
     */
    public function getContactCreateRequest(string $customerEmail): ?GenericType
    {
        $customerCreate = $this->requestTypePool->getRequestType(ContactCreate::getTypeCode());
        return $customerCreate->setData('email', $customerEmail);
    }

    /**
     * @return GenericType|null
     */
    public function getGiftcardCreateRequest(): ?GenericType
    {
        $giftcardCreate = $this->requestTypePool->getRequestType(GiftcardCreate::getTypeCode());
        $giftcardCreate->setData(
            GiftcardCreate::DATA_GIFTCARD_PROGRAM_UUID,
            $this->config->getGiftcardProgramUUID((int) $this->getOrder()->getStoreId())
        )->setData(
            GiftcardCreate::DATA_GIFTCARD_TYPE,
            GiftcardCreate::GIFTCARD_TYPE_DIGITAL
        );
        return $giftcardCreate;
    }

    /**
     * @param OrderItemInterface $orderItem
     * @param mixed $customerEmail
     * @return GenericType|null
     */
    public function getGiftcardEmailRequest(OrderItemInterface $orderItem, mixed $customerEmail): ?GenericType
    {
        $giftcardEmailTags = $this->giftcardHelper->getGiftcardEmailMergeTags($orderItem);
        $sendGiftcardEmail = $this->requestTypePool->getRequestType(GiftcardEmail::getTypeCode());
        $sendGiftcardEmail->setData(
            GiftcardEmail::DATA_GIFTCARD_RECIPIENT_EMAIL,
            $customerEmail
        )->setData(
            GiftcardEmail::DATA_GIFTCARD_EMAIL_UUID,
            null
        )->setData(
            GiftcardEmail::DATA_GIFTCARD_MERGE_TAGS,
            $giftcardEmailTags
        );

        return $sendGiftcardEmail;
    }

    /**
     * @return OrderInterface|Order
     */
    public function getOrder(): OrderInterface|Order
    {
        return $this->order;
    }

    /**
     * Set order currently being processed
     *
     * @param OrderInterface|Order $order
     * @return void
     */
    protected function setOrder(OrderInterface|Order $order)
    {
        $this->order = $order;
    }

    /**
     * Process the order item and get the giftcard amount
     *
     * @param OrderItemInterface $orderItem
     * @return int
     */
    public function getGiftcardAmount(OrderItemInterface $orderItem)
    {
        if (!($productPrice = $orderItem->getPriceInclTax()) && $orderItem->getParentItemId()) {
            $parentItemId = $orderItem->getParentItemId();
            $parentItem = $this->orderItemRepository->get($parentItemId);
            $productPrice = $parentItem->getPriceInclTax();
        }

        // Multiply price by 100 to get cent value
        return (int) (((float) $productPrice) * 100);
    }
}
