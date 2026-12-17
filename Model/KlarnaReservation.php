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

use Buckaroo\Magento2\Model\Transaction\Status\Response;
use Magento\Sales\Model\Order;

/**
 * Payment status of a Klarna order, read from the order itself
 *
 * Klarna and Klarna KP start with a Reserve, which is a Buckaroo DataRequest. Buckaroo's transaction
 * status call does not know its key, and there is no status call for a DataRequest: the outcome only
 * arrives by push. The push sets the order processing when the reservation is accepted and cancels
 * it when it is refused or cancelled, so the order state is the status.
 */
class KlarnaReservation
{
    private const METHODS = ['buckaroo_magento2_klarna', 'buckaroo_magento2_klarnakp'];

    private const STATUS_ACCEPTED = Response::STATUSCODE_SUCCESS;
    private const STATUS_REFUSED = Response::STATUSCODE_FAILED;
    private const STATUS_OPEN = Response::STATUSCODE_PENDING_PROCESSING;

    /**
     * Whether the order was paid with a method that starts with a Klarna reservation
     *
     * @param Order $order
     * @return bool
     */
    public function isReservation(Order $order): bool
    {
        $payment = $order->getPayment();

        return $payment !== null && in_array((string)$payment->getMethod(), self::METHODS, true);
    }

    /**
     * The Buckaroo status code that matches the order state the push left
     *
     * 190 once the reservation is accepted (also when the merchant then puts the order on hold), 490
     * when the order is cancelled, else 791: the shopper is still at Klarna, or Buckaroo has not sent
     * the push yet.
     *
     * @param Order $order
     * @return int
     */
    public function getStatusCode(Order $order): int
    {
        switch ($order->getState()) {
            case Order::STATE_PROCESSING:
            case Order::STATE_COMPLETE:
            case Order::STATE_CLOSED:
            case Order::STATE_HOLDED:
                return self::STATUS_ACCEPTED;
            case Order::STATE_CANCELED:
                return self::STATUS_REFUSED;
            default:
                return self::STATUS_OPEN;
        }
    }
}
