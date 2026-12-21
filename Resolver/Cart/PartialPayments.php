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

use Buckaroo\Magento2\Helper\PaymentGroupTransaction;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Quote\Model\Quote;

/**
 * CartPrices.buckaroo_already_paid and buckaroo_remaining_amount: giftcards and vouchers paid on the cart
 *
 * The grand total keeps the full amount; the remaining amount is what the shopper still pays with the
 * selected method, the same as the plugin's "remaining amount" total in the Luma checkout.
 */
class PartialPayments implements ResolverInterface
{
    public const FIELD_ALREADY_PAID = 'buckaroo_already_paid';
    public const FIELD_REMAINING = 'buckaroo_remaining_amount';

    /**
     * @var PaymentGroupTransaction
     */
    private PaymentGroupTransaction $groupTransaction;

    /**
     * @param PaymentGroupTransaction $groupTransaction
     */
    public function __construct(PaymentGroupTransaction $groupTransaction)
    {
        $this->groupTransaction = $groupTransaction;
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

        $currency = (string)$quote->getQuoteCurrencyCode();
        $reservedOrderId = $quote->getReservedOrderId();
        $alreadyPaid = $reservedOrderId ? (float)$this->groupTransaction->getAlreadyPaid($reservedOrderId) : 0.0;

        if ($field->getName() === self::FIELD_ALREADY_PAID) {
            return ['value' => round($alreadyPaid, 2), 'currency' => $currency];
        }

        $grandTotal = (float)($value['grand_total']['value'] ?? $quote->getGrandTotal());

        return ['value' => round(max(0.0, $grandTotal - $alreadyPaid), 2), 'currency' => $currency];
    }
}
