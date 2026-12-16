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

use Buckaroo\Magento2Graphql\Model\AbandonedPaymentCart;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\PaymentTokenOrder;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\GraphQl\Model\Query\ContextInterface;

/**
 * buckarooRestoreCart: the cart back for a shopper who left the Buckaroo payment page without paying
 */
class RestoreCart implements ResolverInterface
{
    /**
     * @var PaymentTokenOrder
     */
    private PaymentTokenOrder $paymentTokenOrder;

    /**
     * @var AbandonedPaymentCart
     */
    private AbandonedPaymentCart $abandonedPaymentCart;

    /**
     * @var ErrorMapper
     */
    private ErrorMapper $errorMapper;

    /**
     * @param PaymentTokenOrder $paymentTokenOrder
     * @param AbandonedPaymentCart $abandonedPaymentCart
     * @param ErrorMapper $errorMapper
     */
    public function __construct(
        PaymentTokenOrder $paymentTokenOrder,
        AbandonedPaymentCart $abandonedPaymentCart,
        ErrorMapper $errorMapper
    ) {
        $this->paymentTokenOrder = $paymentTokenOrder;
        $this->abandonedPaymentCart = $abandonedPaymentCart;
        $this->errorMapper = $errorMapper;
    }

    /**
     * @inheritdoc
     */
    public function resolve(
        Field $field,
        $context,
        ResolveInfo $info,
        ?array $value = null,
        ?array $args = null
    ) {
        try {
            $order = $this->paymentTokenOrder->get(
                $args['input']['payment_token'] ?? null,
                $context instanceof ContextInterface ? (int)$context->getUserId() : 0
            );

            return ['cart_id' => $this->abandonedPaymentCart->restore($order)];
        } catch (\Throwable $th) {
            throw $this->errorMapper->fromThrowable($th, __METHOD__);
        }
    }
}
