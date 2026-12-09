<?php

declare(strict_types=1);

namespace Leat\LoyaltyFrontend\ViewModel;

use Leat\Loyalty\Model\Config;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Hands the store-scoped referral popup settings to the init template, so the JS can decide
 * what to do before it requests any popup HTML.
 */
class ReferralPopup implements ArgumentInterface
{
    /**
     * @param Config $config
     */
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Settings for the leatReferralPopup JS component.
     *
     * @return array
     */
    public function getJsConfig(): array
    {
        return [
            'resumeShown' => $this->config->isReferralPopupResumeShown(),
            'alreadyUsedMessage' => $this->config->isReferralPopupAlreadyUsedEnabled()
                ? $this->config->getReferralPopupAlreadyUsedMessage()
                : ''
        ];
    }
}
