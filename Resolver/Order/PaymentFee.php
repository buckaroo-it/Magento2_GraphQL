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

namespace Buckaroo\Magento2Graphql\Resolver\Order;

use Buckaroo\Magento2Graphql\Model\PaymentFee as PaymentFeeFormatter;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;

/**
 * OrderTotal.buckaroo_fee: the payment fee stored on the order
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
        $order = $value['model'] ?? null;
        if (!$order instanceof OrderInterface || !$order instanceof Order) {
            return null;
        }

        return $this->paymentFee->format(
            $order->getData('buckaroo_fee'),
            $order->getData('buckaroo_fee_tax_amount'),
            $order->getData('buckaroo_fee_incl_tax'),
            (string)$order->getOrderCurrencyCode(),
            $order->getStoreId()
        );
    }
}
