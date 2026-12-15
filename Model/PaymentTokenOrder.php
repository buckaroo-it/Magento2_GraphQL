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

use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;

/**
 * The order a payment token was issued for, if the caller may see it
 *
 * Customer orders also need the token of that customer. Not found and not allowed get the same
 * answer, so the response does not reveal whether an order exists.
 */
class PaymentTokenOrder
{
    /**
     * @var PaymentToken
     */
    private PaymentToken $paymentToken;

    /**
     * @var OrderRepositoryInterface
     */
    private OrderRepositoryInterface $orderRepository;

    /**
     * @var ErrorMapper
     */
    private ErrorMapper $errorMapper;

    /**
     * @param PaymentToken $paymentToken
     * @param OrderRepositoryInterface $orderRepository
     * @param ErrorMapper $errorMapper
     */
    public function __construct(
        PaymentToken $paymentToken,
        OrderRepositoryInterface $orderRepository,
        ErrorMapper $errorMapper
    ) {
        $this->paymentToken = $paymentToken;
        $this->orderRepository = $orderRepository;
        $this->errorMapper = $errorMapper;
    }

    /**
     * Get the order of the payment token for the caller
     *
     * @param mixed $paymentToken
     * @param int $userId The customer id of the caller, 0 for a guest
     * @return Order
     * @throws LocalizedException BUCKAROO_NOT_FOUND
     */
    public function get($paymentToken, int $userId): Order
    {
        $orderId = $this->paymentToken->getOrderId($paymentToken);
        $order = $orderId !== null ? $this->orderRepository->get($orderId) : null;

        $customerId = $order ? (int)$order->getCustomerId() : 0;
        if (!$order instanceof Order || ($customerId > 0 && $customerId !== $userId)) {
            throw $this->errorMapper->create(ErrorCode::NOT_FOUND, __('No order found for this payment token'));
        }

        return $order;
    }
}
