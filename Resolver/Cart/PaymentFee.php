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

namespace Buckaroo\Magento2Graphql\Resolver\Cart;

use Buckaroo\Magento2Graphql\Model\PaymentFee as PaymentFeeFormatter;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Quote\Model\Quote;

/**
 * CartPrices.buckaroo_fee: the payment fee of the selected Buckaroo method
 *
 * Core's CartPrices resolver collects the totals first; the plugin's fee collectors leave the result on
 * the address that carries the totals, so the fee always matches the grand total next to it.
 */
class PaymentFee implements ResolverInterface
{
    /**
     * @var PaymentFeeFormatter
     */
    private PaymentFeeFormatter $paymentFee;

    /**
     * @param PaymentFeeFormatter $paymentFee
     */
    public function __construct(PaymentFeeFormatter $paymentFee)
    {
        $this->paymentFee = $paymentFee;
    }

    /**
     * @inheritdoc
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $quote = $value['model'] ?? null;
        if (!$quote instanceof Quote) {
            return null;
        }

        $address = $quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress();

        return $this->paymentFee->format(
            $address->getData('buckaroo_fee'),
            $address->getData('buckaroo_fee_tax_amount'),
            $address->getData('buckaroo_fee_incl_tax'),
            (string)$quote->getQuoteCurrencyCode(),
            $quote->getStoreId()
        );
    }
}
