<?php
/**
 * NOTICE OF LICENSE
 *
 * This source file is subject to the MIT License
 * It is available through the world-wide-web at this URL:
 * https://tldrlegal.com/license/mit-license
 * If you are unable to obtain it through the world-wide-web, please send an email
 * to support@buckaroo.nl so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade this module to newer
 * versions in the future. If you wish to customize this module for your
 * needs please contact support@buckaroo.nl for more information.
 *
 * @copyright Copyright (c) Buckaroo B.V.
 * @license   https://tldrlegal.com/license/mit-license
 */
declare(strict_types=1);

namespace Buckaroo\Magento2Graphql\Model;

use Buckaroo\Magento2\Model\ConfigProvider\Account;

/**
 * The BuckarooPaymentFee output for a cart or an order
 */
class PaymentFee
{
    /** The plugin's fee total collectors skip fees below one cent */
    private const MINIMUM = 0.01;

    /**
     * @var Account
     */
    private Account $accountConfig;

    /**
     * @param Account $accountConfig
     */
    public function __construct(Account $accountConfig)
    {
        $this->accountConfig = $accountConfig;
    }

    /**
     * Format the fee amounts, or null when there is no fee
     *
     * The configured fee includes tax; the plugin stores the amount without tax and the tax separately.
     * When the incl. tax amount was not stored (no fee tax class), it is the sum of the two.
     *
     * @param mixed $amountExclTax
     * @param mixed $taxAmount
     * @param mixed $amountInclTax
     * @param string $currency
     * @param mixed $store
     * @return array|null
     */
    public function format($amountExclTax, $taxAmount, $amountInclTax, string $currency, $store): ?array
    {
        $amountExclTax = (float)$amountExclTax;
        if ($amountExclTax < self::MINIMUM) {
            return null;
        }

        $taxAmount = (float)$taxAmount;
        $amountInclTax = (float)$amountInclTax ?: $amountExclTax + $taxAmount;

        return [
            'label' => (string)($this->accountConfig->getPaymentFeeLabel($store) ?: __('Payment Fee')),
            'amount_excluding_tax' => ['value' => round($amountExclTax, 2), 'currency' => $currency],
            'tax_amount' => ['value' => round($taxAmount, 2), 'currency' => $currency],
            'amount_including_tax' => ['value' => round($amountInclTax, 2), 'currency' => $currency],
        ];
    }
}
