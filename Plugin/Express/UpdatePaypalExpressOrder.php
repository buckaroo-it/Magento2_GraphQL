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

namespace Buckaroo\Magento2Graphql\Plugin\Express;

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Model\ConfigProvider\Method\Paypal;
use Buckaroo\Magento2\Model\PaypalExpress\OrderUpdateFactory;
use Buckaroo\Magento2Graphql\Observer\AssignPaypalExpressOrderId;
use Magento\QuoteGraphQl\Model\Cart\PlaceOrder;
use Magento\Sales\Api\OrderRepositoryInterface;

/**
 * After a PayPal Express order is placed through GraphQL, replace the placeholder name, address
 * and e-mail with the ones PayPal returned, as the plugin's own PayPal Express endpoint does
 */
class UpdatePaypalExpressOrder
{
    /**
     * @var OrderRepositoryInterface
     */
    private OrderRepositoryInterface $orderRepository;

    /**
     * @var OrderUpdateFactory
     */
    private OrderUpdateFactory $orderUpdateFactory;

    /**
     * @var Log
     */
    private Log $logger;

    /**
     * @param OrderRepositoryInterface $orderRepository
     * @param OrderUpdateFactory $orderUpdateFactory
     * @param Log $logger
     */
    public function __construct(
        OrderRepositoryInterface $orderRepository,
        OrderUpdateFactory $orderUpdateFactory,
        Log $logger
    ) {
        $this->orderRepository = $orderRepository;
        $this->orderUpdateFactory = $orderUpdateFactory;
        $this->logger = $logger;
    }

    /**
     * Update the placed order; the order stays placed when the update fails
     *
     * @param PlaceOrder $subject
     * @param int $orderId
     *
     * @return int
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterExecute(PlaceOrder $subject, $orderId)
    {
        try {
            $order = $this->orderRepository->get((int)$orderId);
            $payment = $order->getPayment();
            if ($payment === null
                || $payment->getMethod() !== Paypal::CODE
                || empty($payment->getAdditionalInformation(AssignPaypalExpressOrderId::FIELD))
            ) {
                return $orderId;
            }

            // Created now: it reads the PayPal data from the payment response of this request
            $orderUpdate = $this->orderUpdateFactory->create();
            $isGuest = (bool)$order->getCustomerIsGuest();
            if ($order->getShippingAddress()) {
                $orderUpdate->updateAddress($order->getShippingAddress(), $isGuest);
            }
            $orderUpdate->updateAddress($order->getBillingAddress(), $isGuest);
            $orderUpdate->updateEmail($order);
            $orderUpdate->updateCustomerName($order);
            $this->orderRepository->save($order);
        } catch (\Throwable $th) {
            $this->logger->addError(__METHOD__ . '|' . $orderId . '|' . $th->getMessage());
        }

        return $orderId;
    }
}
