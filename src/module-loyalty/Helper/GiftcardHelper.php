<?php
/**
 * GiftcardHelper
 *
 * Helper class that provides functionality for working with giftcard products.
 * This class handles identification of giftcard products and retrieval of giftcard-specific options.
 *
 * @copyright Copyright © 2025 Bold. All rights reserved.
 * @author    luuk@boldcommerce.nl
 */
declare(strict_types=1);

namespace Leat\Loyalty\Helper;

use Leat\Loyalty\Model\ResourceModel\Loyalty\GiftcardResource;
use Leat\Loyalty\Setup\Patch\Data\AddLeatGiftcardAttribute;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable as ConfigurableResource;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\DataObject;
use Magento\Framework\Escaper;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Model\Quote\Item\AbstractItem;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderItemInterface;
use Magento\Sales\Model\AbstractModel;
use Magento\Store\Model\StoreManagerInterface;

class GiftcardHelper
{
    /**
     * Defines the mapping between giftcard option keys and their display labels
     * These fields are stored in the buy request when a customer purchases a giftcard
     */
    protected const array GIFTCARD_BUYREQUEST_FIELDS = [
        GiftcardResource::BUYREQUEST_OPTION_IS_GIFT => 'Is Gift',
        GiftcardResource::BUYREQUEST_OPTION_RECIPIENT_EMAIL => 'Recipient Email',
        GiftcardResource::BUYREQUEST_OPTION_RECIPIENT_FIRSTNAME => 'Recipient Firstname',
        GiftcardResource::BUYREQUEST_OPTION_RECIPIENT_LASTNAME => 'Recipient Lastname',
        GiftcardResource::BUYREQUEST_OPTION_SENDER_MESSAGE => 'Sender Message'
    ];

    /**
     * Defines the mapping between giftcard option keys and their display labels
     * These fields are stored in the buy request when a customer purchases a giftcard
     */
    protected const array GIFTCARD_EMAIL_MERGE_TAG_FIELDS = [
        GiftcardResource::BUYREQUEST_OPTION_RECIPIENT_FIRSTNAME => 'custom.firstname',
        GiftcardResource::BUYREQUEST_OPTION_RECIPIENT_LASTNAME => 'custom.lastname',
        GiftcardResource::BUYREQUEST_OPTION_SENDER_MESSAGE => 'custom.message'
    ];

    /**
     * Defines the product types that are considered giftcards for export purposes
     * - simple products are managed manually by a Leat supplied app in combination with physical giftcard products
     */
    const array GIFTCARD_PRODUCT_TYPES_ORDER_EXPORT = ['simple', 'virtual'];

    /**
     * sales_order_item column with the JSON list of giftcard transaction UUIDs of the item
     */
    public const string GIFTCARD_TRANSACTION_UUIDS_FIELD = 'leat_giftcard_object_uuid';

    /**
     * Cache to store whether a product is a giftcard to avoid repeated lookups
     */
    protected array $isProductGiftcardCache = [];

    /**
     * Cache to store giftcard options for quote/order items to avoid repeated processing
     */
    protected array $giftcardOptionsCache = [];

    /**
     * Cache to store giftcard products for a specific store
     * @var array
     */
    protected array $giftcardProducts;

    /**
     * Constructor
     *
     * @param ProductRepositoryInterface $productRepository For loading product data
     * @param Escaper $escaper For escaping HTML output in option values
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param StoreManagerInterface $storeManager
     * @param GiftcardResource $giftcardResource
     * @param ConfigurableResource $configurableResource Finds the configurable parents of a simple giftcard
     */
    public function __construct(
        protected ProductRepositoryInterface $productRepository,
        protected Escaper $escaper,
        protected SearchCriteriaBuilder $searchCriteriaBuilder,
        protected StoreManagerInterface $storeManager,
        protected GiftcardResource $giftcardResource,
        protected ConfigurableResource $configurableResource,
    ) {
    }

    /**
     * The one definition of a Leat giftcard in the module, so the giftcard cron (which creates the giftcard), the
     * order export (which waits for it) and the storefront/admin always agree.
     *
     * A giftcard is a configurable with `is_leat_giftcard` set, or a simple/virtual child of one. This is what
     * GiftcardProductExport creates giftcards for; `giftcard_value` on its own does not make a product a giftcard,
     * because no giftcard would ever be created for it and the order export would wait for nothing.
     * Results are cached per product id. A product passed in is used as is, so callers that already hold it do not
     * load it again; only a configurable without the giftcard attribute loaded (e.g. a quote item product) is
     * loaded from the repository.
     *
     * @param ProductInterface|int|string $product The product, or the ID of the product to check
     * @return bool True if the product is a giftcard, false otherwise
     * @throws \Magento\Framework\Exception\NoSuchEntityException If the product cannot be found
     */
    public function productIsGiftcard(ProductInterface|int|string $product): bool
    {
        $productId = $product instanceof ProductInterface ? $product->getId() : $product;
        if (!isset($this->isProductGiftcardCache[$productId])) {
            if (!$product instanceof ProductInterface
                || ($product->getTypeId() === 'configurable'
                    && !$product->hasData(AddLeatGiftcardAttribute::GIFTCARD_ATTRIBUTE_CODE))
            ) {
                $product = $this->productRepository->getById($productId);
            }
            $isGiftcard = false;
            if ($product->getTypeId() === 'configurable') {
                $giftcardAttrValue = $product->getData(AddLeatGiftcardAttribute::GIFTCARD_ATTRIBUTE_CODE);
                $isGiftcard = $giftcardAttrValue && $giftcardAttrValue !== '0';
            } elseif (in_array($product->getTypeId(), self::GIFTCARD_PRODUCT_TYPES_ORDER_EXPORT, true)) {
                foreach ($this->configurableResource->getParentIdsByChild($product->getId()) as $parentId) {
                    if ($this->productIsGiftcard($parentId)) {
                        $isGiftcard = true;
                        break;
                    }
                }
            }
            $this->isProductGiftcardCache[$productId] = $isGiftcard;
        }

        return $this->isProductGiftcardCache[$productId];
    }

    /**
     * Check if a quote or order item is a giftcard
     *
     * Convenience method that passes the item's product to productIsGiftcard().
     *
     * @param AbstractItem|AbstractModel $item The quote or order item to check
     * @return bool True if the item is a giftcard, false otherwise
     * @throws \Magento\Framework\Exception\NoSuchEntityException If the product cannot be found
     */
    public function itemIsGiftcard(AbstractItem|AbstractModel $item): bool
    {
        $product = $item->getProduct();
        if ($product === null) {
            return false;
        }
        return $this->productIsGiftcard($product);
    }

    /**
     * Every unit of a giftcard order item gets its own giftcard and transaction in Leat, and the order export
     * links each one on its own line item, so the item keeps the list of transaction UUIDs.
     * A value saved before the list existed (one plain UUID) is read as a list of one.
     *
     * @param DataObject|OrderItemInterface $item Order item, or a DataObject holding the raw column
     * @return string[]
     */
    public function getGiftcardTransactionUuids(DataObject|OrderItemInterface $item): array
    {
        $value = (string) $item->getData(self::GIFTCARD_TRANSACTION_UUIDS_FIELD);
        if ($value === '') {
            return [];
        }

        $uuids = json_decode($value, true);
        return is_array($uuids) ? array_values($uuids) : [$value];
    }

    /**
     * Adds a transaction UUID to the item's list (once), without saving the item.
     *
     * @param DataObject|OrderItemInterface $item Order item, or a DataObject holding the raw column
     * @param string $transactionUuid
     * @return void
     */
    public function addGiftcardTransactionUuid(DataObject|OrderItemInterface $item, string $transactionUuid): void
    {
        $uuids = $this->getGiftcardTransactionUuids($item);
        if (!in_array($transactionUuid, $uuids, true)) {
            $uuids[] = $transactionUuid;
        }

        $item->setData(self::GIFTCARD_TRANSACTION_UUIDS_FIELD, json_encode($uuids));
    }

    /**
     * How many giftcards are created for an order item: the giftcard cron creates one per unit, and the order
     * export waits until it has a transaction UUID for each of them.
     *
     * @param OrderInterface $order
     * @param OrderItemInterface $orderItem
     * @return int
     */
    public function getGiftcardQty(OrderInterface $order, OrderItemInterface $orderItem): int
    {
        if ($order->canInvoice()) {
            return (int) ($orderItem->getQtyOrdered() - $orderItem->getQtyCanceled());
        }

        return (int) ($orderItem->getQtyInvoiced() - ($orderItem->getQtyCanceled() + $orderItem->getQtyRefunded()));
    }

    /**
     * Get formatted giftcard options for display
     *
     * Extracts giftcard-specific options from the item's buy request and formats them
     * for display in the frontend or admin area. Results are cached by item ID.
     *
     * @param AbstractItem|AbstractModel $item The quote or order item
     * @param array $options Existing options array to append to (useful for merging with standard product options)
     * @return array Array of formatted option data with 'label' and 'value' keys
     */
    public function getGiftcardOptions(AbstractItem|AbstractModel $item, $options = []): array
    {
        if (!isset($this->giftcardOptionsCache[$item->getId()])) {
            $buyRequest = $item->getBuyRequest();
            foreach (self::GIFTCARD_BUYREQUEST_FIELDS as $option => $optionLabel) {
                if ($optionValue = $buyRequest->getData($option)) {
                    // Convert boolean "on" value to localized Yes/No for display
                    if ($option === GiftcardResource::BUYREQUEST_OPTION_IS_GIFT) {
                        $optionValue = $optionValue === 'on' ? __('Yes') : __('No');
                    }
                    $itemData = [
                        'label' => __($optionLabel),
                        'value' => $this->escaper->escapeHtml($optionValue),
                    ];
                    $options[] = $itemData;
                }
            }

            // Remove any duplicate options that might have been added
            $this->giftcardOptionsCache[$item->getId()] = array_unique($options, SORT_REGULAR);
        }

        return $this->giftcardOptionsCache[$item->getId()];
    }

    /**
     * @param AbstractItem|AbstractModel $item
     * @param $options
     * @return array|mixed
     */
    public function getGiftcardOptionKeyValue(AbstractItem|AbstractModel $item, $options = []): array
    {
        $buyRequest = $item->getBuyRequest();
        foreach (self::GIFTCARD_BUYREQUEST_FIELDS as $option => $optionLabel) {
            if ($optionValue = $buyRequest->getData($option)) {
                if ($option === GiftcardResource::BUYREQUEST_OPTION_IS_GIFT) {
                    $optionValue = $optionValue === 'on';
                }

                $options[$option] = $optionValue;
            }
        }

        return $options;
    }

    /**
     * @param AbstractItem|AbstractModel $item
     * @return array
     */
    public function getGiftcardEmailMergeTags(AbstractItem|AbstractModel $item)
    {
        $keyValue = $this->getGiftcardOptionKeyValue($item);
        $mergeTags = [];
        foreach (self::GIFTCARD_EMAIL_MERGE_TAG_FIELDS as $option => $mergeTag) {
            if ($optionValue = ($keyValue[$option] ?? '')) {
                $mergeTags[$mergeTag] = $this->escaper->escapeHtml($optionValue);
            }
        }

        return $mergeTags;
    }

    /**
     * @param int|null $storeId
     * @param bool $idOnly
     * @param bool $flat
     * @param bool $orderExport
     * @return array
     * @throws NoSuchEntityException
     */
    public function getGiftcardProducts(
        int $storeId = 0,
        bool $idOnly = false,
        bool $flat = false,
        bool $orderExport = false
    ): array {
        $optionsKey = $storeId . $idOnly . $flat . $orderExport;
        if (empty($this->giftcardProducts[$optionsKey])) {
            $this->giftcardProducts[$optionsKey] = $this->getGiftcardProductsForStore($storeId, $idOnly, $orderExport);
        }

        if ($flat && isset($this->giftcardProducts[$optionsKey])) {
            return array_merge(...array_values($this->giftcardProducts[$optionsKey]));
        }

        return $this->giftcardProducts[$optionsKey];
    }

    /**
     * @param int|null $storeId
     * @param bool $idOnly
     * @param bool $orderExport
     * @return array
     * @throws NoSuchEntityException
     */
    public function getGiftcardProductsForStore(?int $storeId, bool $idOnly, bool $orderExport): array
    {
        $giftcardProducts = [];
        $searchCriteria = $this->getGiftcardProductSearchCriteria($storeId)->create();
        foreach ($this->productRepository->getList($searchCriteria)->getItems() as $product) {
            $simples = $product->getTypeInstance()->getUsedProducts($product);
            foreach ($simples as $simple) {
                if ($this->productIsGiftcard($product) &&
                    (!$orderExport || in_array($simple->getTypeId(), self::GIFTCARD_PRODUCT_TYPES_ORDER_EXPORT))
                ) {
                    $giftcardProducts[$product->getId()][] = !$idOnly ? $simple : $simple->getId();
                }
            }
        }

        return $giftcardProducts;
    }

    /**
     * @param int $storeId
     * @return SearchCriteriaBuilder
     */
    protected function getGiftcardProductSearchCriteria(int $storeId): SearchCriteriaBuilder
    {
        $searchCriteriaBuilder = $this->searchCriteriaBuilder
            ->addFilter(AddLeatGiftcardAttribute::GIFTCARD_ATTRIBUTE_CODE, true)
            ->addFilter('type_id', 'configurable');

        if ($storeId) {
            $searchCriteriaBuilder->addFilter('store_id', $storeId);
        }

        return $searchCriteriaBuilder;
    }

    /**
     * Get the UUID of a giftcard by its hash
     *
     * @param string $giftcardHash
     * @param int|null $storeId
     * @return string|null
     * @throws LocalizedException
     */
    public function getGiftcardUUIDByHash(string $giftcardHash, ?int $storeId = null): ?string
    {
        $giftcard = $this->giftcardResource->findGiftcardByHash($giftcardHash, $storeId);
        return $giftcard->getUuid() ?? null;
    }
}
