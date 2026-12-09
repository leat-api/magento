<?php

declare(strict_types=1);

namespace Leat\Loyalty\Model;

use Leat\Loyalty\Model\EarnPoints\Repeat;
use Leat\LoyaltyAdminUI\Model\Config\Source\OrderExport;
use Magento\Framework\App\Config\ConfigResource\ConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    protected const string XML_PATH_PIGGY_IS_ENABLED = 'leat/general/is_enabled';
    protected const string XML_PATH_PIGGY_ORDER_EXPORT_ENABLED = 'leat/order/order_export_enabled';
    protected const string XML_PATH_PIGGY_LEGACY_ORDER_EXPORT_ENABLED = 'leat/order/legacy_order_export_enabled';
    protected const string XML_PATH_PIGGY_INCLUDE_TAX_AS_CHARGE = 'leat/order/include_tax_as_charge';
    protected const string XML_PATH_PIGGY_INCLUDE_SHIPPING_AS_CHARGE = 'leat/order/include_shipping_as_charge';
    protected const string XML_PATH_PIGGY_SHIPPING_TAX_SEPARATE = 'leat/order/shipping_tax_seperate';
    protected const string XML_PATH_PIGGY_PENDING_PAYMENT_EXPORT = 'leat/order/allow_pending';

    protected const string XML_PATH_NEWSLETTER_SUBSCRIPTION_TYPES = 'leat/newsletter/subscription_types';
    protected const string XML_PATH_PIGGY_CUSTOMER_GROUP_MAPPING = 'leat/general/customer_group_mapping';

    protected const string XML_PATH_PIGGY_PERSONAL_ACCESS_TOKEN = 'leat/connection/personal_access_token';
    protected const string XML_PATH_PIGGY_CLIENT_SHOP_UUID = 'leat/connection/shop_uuid';

    protected const string XML_PATH_PIGGY_QUEUE_ALERT_TO = 'leat/queue/alert_to';
    protected const string XML_PATH_PIGGY_CALLS_PER_SECOND = 'leat/queue/calls_per_second';
    protected const string XML_GENERAL_CONTACT_NAME = 'trans_email/ident_general/name';
    protected const string XML_GENERAL_CONTACT_EMAIL = 'trans_email/ident_general/email';

    protected const XML_PATH_PIGGY_CREDITS_LABEL = 'leat/credits/label';
    protected const XML_PATH_PIGGY_CREDITS_SHOW_CART = 'leat/credits/show_on_cart_page';
    protected const XML_PATH_REWARDS_AUTO_APPLY_ON_REDEEM = 'leat/rewards/auto_apply_on_redeem';
    protected const XML_PATH_PIGGY_CREDITS_SHOW_CHECKOUT_SUCCESS = 'leat/credits/show_on_checkout_success_page';
    protected const XML_RAF_ENABLE = 'leat/refer_a_friend/enabled';
    protected const XML_RAF_WIDGET_HEADING = 'leat/refer_a_friend/widget_heading';
    protected const XML_RAF_SECTION_TITLE = 'leat/refer_a_friend/section_title';
    protected const XML_RAF_SECTION_SUBTITLE = 'leat/refer_a_friend/section_subtitle';
    protected const XML_RAF_SHARE_MESSAGE = 'leat/refer_a_friend/share_message';
    protected const XML_RAF_EMAIL_SUBJECT = 'leat/refer_a_friend/email_subject';
    protected const XML_RAF_ENABLED_ICONS = 'leat/refer_a_friend/enabled_icons';

    // Activity Log Configuration Constants
    protected const XML_ACTIVITY_LOG_WIDGET_HEADING = 'leat/activity_log/widget_heading';

    // Your Coupons Configuration Constants
    protected const XML_YOUR_COUPONS_WIDGET_HEADING = 'leat/coupons/widget_heading';

    // Rewards Configuration Constants
    protected const XML_REWARDS_WIDGET_HEADING = 'leat/rewards/widget_heading';

    // Earn Points Configuration Constants
    protected const XML_EARN_POINTS_WIDGET_HEADING = 'leat/earn_points/widget_heading';
    protected const XML_EARN_POINTS_COMPLETED_LABEL = 'leat/earn_points/completed_label';
    protected const XML_EARN_POINTS_EARNINGS = 'leat/earn_points/earnings';

    // Referral Popup Configuration Constants
    protected const XML_RAF_POPUP_TITLE = 'leat/refer_a_friend/popup_title';
    protected const XML_RAF_POPUP_SUBTITLE = 'leat/refer_a_friend/popup_subtitle';
    protected const XML_RAF_POPUP_MESSAGE = 'leat/refer_a_friend/popup_message';
    protected const XML_RAF_POPUP_BUTTON_TEXT = 'leat/refer_a_friend/popup_button_text';
    protected const XML_RAF_POPUP_SUCCESS_MESSAGE = 'leat/refer_a_friend/popup_success_message';
    protected const XML_RAF_POPUP_DISCOUNT_AMOUNT = 'leat/refer_a_friend/popup_discount_amount';
    protected const XML_RAF_POPUP_RESUME_SHOWN = 'leat/refer_a_friend/popup_resume_shown';
    protected const XML_RAF_POPUP_ALREADY_USED_ENABLED = 'leat/refer_a_friend/popup_already_used_enabled';
    protected const XML_RAF_POPUP_ALREADY_USED_MESSAGE = 'leat/refer_a_friend/popup_already_used_message';

    // Prepaid Balance Configuration Constants
    protected const XML_PREPAID_BALANCE_ENABLED = 'leat/prepaid_balance/enabled';
    protected const XML_PREPAID_BALANCE_TITLE = 'leat/prepaid_balance/title';
    protected const XML_PREPAID_BALANCE_SUMMARY_TITLE = 'leat/prepaid_balance/summary_title';

    // Creditmemo Configuration Constants
    protected const XML_PATH_CREDITMEMO_ADJUSTMENT_POSITIVE_EXPORT = 'leat/creditmemo/adjustment_positive_export_enabled';

    // Giftcard Configuration Constants
    protected const XML_GIFTCARD_ENABLED = 'leat/giftcard/enabled';
    protected const XML_GIFTCARD_PROGRAM_UUID = 'leat/giftcard/program_uuid';
    protected const XML_GIFTCARD_BALANCE_CHECK = 'leat/giftcard/balance_check';
    protected const XML_GIFTCARD_MAX_BALANCE_CHECKS = 'leat/giftcard/max_balance_checks';

    protected const XML_GIFTCARD_POINTS_EXCLUSION = 'leat/giftcard/disable_giftcard_points_exclusion';

    // Giftcard Product Form Configuration Constants

    protected const XML_SHOW_SEND_AS_GIFT = 'leat/giftcard_form/show_form';
    protected const XML_SHOW_RECIPIENT_EMAIL = 'leat/giftcard_form/recipient_email';
    protected const XML_SHOW_RECIPIENT_FIRSTNAME = 'leat/giftcard_form/recipient_firstname';
    protected const XML_SHOW_RECIPIENT_LASTNAME = 'leat/giftcard_form/recipient_lastname';
    protected const XML_SHOW_SENDER_MESSAGE = 'leat/giftcard_form/sender_message';

    /**
     * @var array
     */
    private $valueConfig = [
        '' => ['is_required' => 0, 'is_visible' => 0],
        'opt' => ['is_required' => 0, 'is_visible' => 1],
        '1' => ['is_required' => 0, 'is_visible' => 1],
        'req' => ['is_required' => 1, 'is_visible' => 1],
    ];

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        protected ScopeConfigInterface $scopeConfig,
        protected ConfigInterface $configResource
    ) {
    }

    /**
     * @param int|null $storeId
     * @return bool
     */
    public function getIsEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PIGGY_IS_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get if orders should be exported to Leat.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function getIsOrderExportEnabled(?int $storeId = null): bool
    {
        $value = (int) $this->scopeConfig->getValue(
            self::XML_PATH_PIGGY_ORDER_EXPORT_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?? 0;

        return $value === OrderExport::ENABLED || $value === OrderExport::ENABLED_LEGACY;
    }

    /**
     * Get if orders should be exported to Leat by legacy transaction system instead of order export.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function getIsLegacyOrderExportEnabled(?int $storeId = null): bool
    {
        $value = (int) $this->scopeConfig->getValue(
            self::XML_PATH_PIGGY_ORDER_EXPORT_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?? 0;

        return $value === OrderExport::ENABLED_LEGACY;
    }

    /**
     * @param int|null $storeId
     * @return bool
     */
    public function getIncludeTaxAsCharge(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PIGGY_INCLUDE_TAX_AS_CHARGE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }


    public function getIncludeShippingAsCharge(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PIGGY_INCLUDE_SHIPPING_AS_CHARGE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getShippingTaxSeparate(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PIGGY_SHIPPING_TAX_SEPARATE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getAdjustmentPositiveExportEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_CREDITMEMO_ADJUSTMENT_POSITIVE_EXPORT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Allow these payment methods to export to Leat when status is 'pending'
     *
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     */
    public function getPendingPaymentOrderExport(int $storeId): array
    {
        $config = $this->scopeConfig->getValue(
            self::XML_PATH_PIGGY_PENDING_PAYMENT_EXPORT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        if ($config) {
            if (is_string($config)) {
                return array_unique(explode(',', $config));
            }
            return $config;
        }

        return [];
    }

    /**
     * Leat subscription type UUIDs the newsletter status applies to. Empty means all types.
     *
     * @param int|null $storeId
     * @return string[]
     */
    public function getNewsletterSubscriptionTypes(?int $storeId = null): array
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_NEWSLETTER_SUBSCRIPTION_TYPES,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return is_string($value) ? array_values(array_filter(explode(',', $value))) : [];
    }

    /**
     * Get a list of Customer Group IDs that are allowed to use Leat
     *
     * @param int|null $storeId
     * @return array<int>
     */
    public function getCustomerGroupMapping(?int $storeId = null): array
    {
        if (!$this->getIsEnabled()) {
            return [];
        }

        $config = $this->scopeConfig->getValue(
            self::XML_PATH_PIGGY_CUSTOMER_GROUP_MAPPING,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        if ($config) {
            if (is_string($config)) {
                $config = array_unique(explode(',', $config));
            } elseif (!is_array($config)) {
                return [];
            }

            return array_map('intval', $config);
        }

        return [];
    }

    /**
     * @param int|null $storeId
     * @return string|null
     */
    public function getPersonalAccessToken(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_PIGGY_PERSONAL_ACCESS_TOKEN,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param int|null $storeId
     * @return string|null
     */
    public function getShopUuid(?int $storeId = null, string $scopeType = ScopeInterface::SCOPE_STORE): ?string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_PIGGY_CLIENT_SHOP_UUID,
            $scopeType,
            $storeId
        );

        return $value !== null ? (string) $value : null;
    }

    /**
     * When Leat Connector causes an error, it will email these configured email addresses
     *
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     */
    public function getAlertTo(): array
    {
        $config = $this->scopeConfig->getValue(
            self::XML_PATH_PIGGY_QUEUE_ALERT_TO
        );

        if ($config) {
            if (is_string($config)) {
                return array_unique(explode(',', $config));
            }
            return $config;
        }

        return [];
    }

    /**
     * Get calls per second
     *
     * @return float
     */
    public function getCallsPerSecond(): float
    {
        return (float) $this->scopeConfig->getValue(
            self::XML_PATH_PIGGY_CALLS_PER_SECOND
        );
    }

    /**
     * Get general contact name
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getGeneralContactName(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_GENERAL_CONTACT_NAME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get general contact email address
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getGeneralContactEmailAddress(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_GENERAL_CONTACT_EMAIL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param mixed|null $storeId
     * @return string|null
     */
    public function getCreditName(mixed $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_PIGGY_CREDITS_LABEL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param mixed|null $storeId
     * @return bool
     */
    public function isShowOnCartPage(mixed $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PIGGY_CREDITS_SHOW_CART,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Apply a redeemed reward to the cart right away
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isAutoApplyOnRedeem(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_REWARDS_AUTO_APPLY_ON_REDEEM,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param mixed|null $storeId
     * @return bool
     */
    public function isShowOnCheckoutSuccessPage(mixed $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PIGGY_CREDITS_SHOW_CHECKOUT_SUCCESS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param int|null $storeId
     * @return bool
     */
    public function isReferAFriendEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_RAF_ENABLE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get Refer a Friend widget heading
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getReferAFriendWidgetHeading(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_RAF_WIDGET_HEADING,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get Refer a Friend section title
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getReferAFriendSectionTitle(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_RAF_SECTION_TITLE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get Refer a Friend section subtitle
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getReferAFriendSectionSubtitle(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_RAF_SECTION_SUBTITLE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get Refer a Friend share message
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getReferAFriendShareMessage(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_RAF_SHARE_MESSAGE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get Refer a Friend email subject
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getReferAFriendEmailSubject(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_RAF_EMAIL_SUBJECT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get Refer a Friend enabled icons
     *
     * @param int|null $storeId
     * @return array
     */
    public function getReferAFriendEnabledIcons(?int $storeId = null): array
    {
        $config = $this->scopeConfig->getValue(
            self::XML_RAF_ENABLED_ICONS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        if ($config) {
            if (is_string($config)) {
                return array_unique(explode(',', $config));
            }
            return (array)$config;
        }

        return ['copy', 'twitter', 'whatsapp', 'email', 'sms'];
    }

    /**
     * Get Referral Popup title
     *
     * @param int|null $storeId
     * @return string
     */
    public function getReferralPopupTitle(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_RAF_POPUP_TITLE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return (string) ($value ?: __('We have a discount for you'));
    }

    /**
     * Get Referral Popup subtitle
     *
     * @param int|null $storeId
     * @return string
     */
    public function getReferralPopupSubtitle(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_RAF_POPUP_SUBTITLE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return (string) ($value ?: __('Get %1 on your first purchase!', $this->getReferralPopupDiscountAmount($storeId)));
    }

    /**
     * Get Referral Popup message
     *
     * @param int|null $storeId
     * @return string
     */
    public function getReferralPopupMessage(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_RAF_POPUP_MESSAGE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return (string) ($value ?: __('Enter your email below and we will send you the discount code.'));
    }

    /**
     * Get Referral Popup button text
     *
     * @param int|null $storeId
     * @return string
     */
    public function getReferralPopupButtonText(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_RAF_POPUP_BUTTON_TEXT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return (string) ($value ?: __('Get discount'));
    }

    /**
     * Get Referral Popup success message
     *
     * @param int|null $storeId
     * @return string
     */
    public function getReferralPopupSuccessMessage(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_RAF_POPUP_SUCCESS_MESSAGE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return (string) ($value ?: __('Thank you! Your discount code will be sent to your email.'));
    }

    /**
     * Get Referral Popup discount amount
     *
     * @param int|null $storeId
     * @return string
     */
    public function getReferralPopupDiscountAmount(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_RAF_POPUP_DISCOUNT_AMOUNT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return (string) ($value ?: __('50% off'));
    }

    /**
     * Whether a popup left in state 'shown' is re-shown on later pages even when the URL
     * parameter is gone (e.g. after a language switch that drops the query string).
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isReferralPopupResumeShown(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_RAF_POPUP_RESUME_SHOWN,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Whether visitors who already accepted a referral get an "already accepted" notice on a repeat link.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isReferralPopupAlreadyUsedEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_RAF_POPUP_ALREADY_USED_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get the "already accepted" notice text
     *
     * @param int|null $storeId
     * @return string
     */
    public function getReferralPopupAlreadyUsedMessage(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_RAF_POPUP_ALREADY_USED_MESSAGE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return (string) ($value ?: __('You have already accepted this referral.'));
    }

    /**
     * Check if prepaid balance feature is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isPrepaidBalanceEnabled(?int $storeId = null): bool
    {
        return $this->getIsEnabled($storeId) && $this->scopeConfig->isSetFlag(
            self::XML_PREPAID_BALANCE_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get prepaid balance section title
     *
     * @param int|null $storeId
     * @return string
     */
    public function getPrepaidBalanceTitle(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PREPAID_BALANCE_TITLE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return (string) ($value ?: __('Use Your Prepaid Balance'));
    }

    /**
     * Get prepaid balance checkout summary title
     *
     * @param int|null $storeId
     * @return string
     */
    public function getPrepaidBalanceSummaryTitle(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PREPAID_BALANCE_SUMMARY_TITLE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return (string) ($value ?: __('Prepaid Balance'));
    }

    /**
     * Get Activity Log widget heading
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getActivityLogWidgetHeading(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_ACTIVITY_LOG_WIDGET_HEADING,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get Your Coupons widget heading
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getYourCouponsWidgetHeading(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_YOUR_COUPONS_WIDGET_HEADING,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get Rewards widget heading
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getRewardsWidgetHeading(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_REWARDS_WIDGET_HEADING,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param int|null $storeId
     * @return string
     */
    public function getEarnPointsWidgetHeading(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(
            self::XML_EARN_POINTS_WIDGET_HEADING,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param int|null $storeId
     * @return string
     */
    public function getEarnPointsCompletedLabel(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(
            self::XML_EARN_POINTS_COMPLETED_LABEL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Configured earnings, normalised. Rows without a title are skipped; invalid points become 0
     * and unknown repeat values become 'once'. The icon is returned as configured; the widget falls back to the
     * default icon for names it doesn't know.
     *
     * @param int|null $storeId
     * @return array[] list of [id (the key), icon, title, button_text, link, points, repeat]
     */
    public function getEarnPointsEarnings(?int $storeId = null): array
    {
        $rows = $this->scopeConfig->getValue(
            self::XML_EARN_POINTS_EARNINGS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        // ArraySerialized stores JSON; scope config hands it back as a string
        if (is_string($rows)) {
            $rows = json_decode($rows, true);
        }
        if (!is_array($rows)) {
            return [];
        }

        $earnings = [];
        foreach ($rows as $rowId => $row) {
            if (!is_array($row) || trim((string) ($row['title'] ?? '')) === '') {
                continue;
            }

            // The key is what a claim is locked on; rows saved before keys existed use their row id
            // Lowercased: the claim table's unique key is case-insensitive
            $id = strtolower(trim((string) ($row['key'] ?? '')) ?: (string) $rowId);
            if (isset($earnings[$id])) {
                continue;
            }

            $title = trim((string) $row['title']);

            $points = (string) ($row['points'] ?? '');
            $icon = (string) ($row['icon'] ?? '');
            $repeat = (string) ($row['repeat'] ?? '');
            $earnings[$id] = [
                'id' => $id,
                'icon' => $icon,
                'title' => $title,
                'button_text' => trim((string) ($row['button_text'] ?? '')),
                'link' => trim((string) ($row['link'] ?? '')),
                'points' => ctype_digit($points) ? (int) $points : 0,
                'repeat' => in_array($repeat, Repeat::all(), true) ? $repeat : Repeat::ONCE,
            ];
        }

        return array_values($earnings);
    }

    /**
     * @param string $id Earning key
     * @param int|null $storeId
     * @return array|null
     */
    public function getEarnPointsEarning(string $id, ?int $storeId = null): ?array
    {
        foreach ($this->getEarnPointsEarnings($storeId) as $earning) {
            if ($earning['id'] === $id) {
                return $earning;
            }
        }

        return null;
    }


    /**
     * @param int|null $storeId
     * @return bool
     */
    public function isGiftcardEnabled(?int $storeId = null): bool
    {
        return $this->getIsEnabled($storeId) && $this->scopeConfig->isSetFlag(
            self::XML_GIFTCARD_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * 0 = filter out gift cards from points calculation
     * 1 = include gift cards in points calculation
     *
     * Only used by the legacy per-item export (OrderBuilder). The Order API export (OrderApiBuilder) always sends
     * giftcards; excluding them from points is configured in Leat there.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function getGiftcardPointExclusionStatus(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_GIFTCARD_POINTS_EXCLUSION,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param int|null $storeId
     * @return string|null
     */
    public function getGiftcardProgramUUID(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_GIFTCARD_PROGRAM_UUID,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param int|null $storeId
     * @return bool
     */
    public function isGiftcardBalanceCheckEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_GIFTCARD_BALANCE_CHECK,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get maximum number of gift card balance checks allowed per session per day
     *
     * @param int|null $storeId
     * @return int
     */
    public function getMaxGiftcardBalanceChecks(?int $storeId = null): int
    {
        $value = $this->scopeConfig->getValue(
            self::XML_GIFTCARD_MAX_BALANCE_CHECKS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return (int)($value ?: 10); // Default to 10 if not configured
    }

    /**
     * @param int|null $storeId
     * @return bool
     */
    public function isShowSendAsGift(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_SHOW_SEND_AS_GIFT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param int|null $storeId
     * @return int[]
     */
    public function isShowRecipientEmail(?int $storeId = null): array
    {
        return $this->getValueConfig($this->scopeConfig->getValue(
            self::XML_SHOW_RECIPIENT_EMAIL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /**
     * @param int|null $storeId
     * @return int[]
     */
    public function isShowRecipientFirstname(?int $storeId = null): array
    {
        return $this->getValueConfig($this->scopeConfig->getValue(
            self::XML_SHOW_RECIPIENT_FIRSTNAME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /**
     * @param int|null $storeId
     * @return array[]
     */
    public function isShowRecipientLastname(?int $storeId = null): array
    {
        return $this->getValueConfig($this->scopeConfig->getValue(
            self::XML_SHOW_RECIPIENT_LASTNAME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /**
     * @param int|null $storeId
     * @return int[]
     */
    public function isShowSenderMessage(?int $storeId = null): array
    {
        return $this->getValueConfig($this->scopeConfig->getValue(
            self::XML_SHOW_SENDER_MESSAGE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /**
     * Get value config
     *
     * @param int|string|null $value
     * @return array = ['is_required' => 0, 'is_visible' => 0]
     */
    private function getValueConfig(int|string|null $value): array
    {
        $value = (string) $value;
        return $this->valueConfig[$value] ?? $this->valueConfig[''];
    }
}
