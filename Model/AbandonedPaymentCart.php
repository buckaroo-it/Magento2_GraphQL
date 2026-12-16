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

use Buckaroo\Magento2\Helper\PaymentGroupTransaction;
use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Model\ConfigProvider\Account;
use Buckaroo\Magento2\Model\Giftcard\Remove as GiftcardRemove;
use Buckaroo\Magento2\Model\Method\BuckarooAdapter;
use Buckaroo\Magento2\Service\Order\CancelGuard;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;

/**
 * Gives the cart back to a shopper who left the Buckaroo payment page without paying
 *
 * The headless counterpart of the plugin's RestoreQuote observer, which does this in the Luma checkout
 * when the shopper comes back with the browser back button. The same rules apply: only with "Keep cart
 * alive" enabled, only for a redirect payment whose order is still new, the giftcards and vouchers already
 * paid are given back, and the unpaid order is cancelled by the plugin when the next order is placed
 * from the cart, unless Buckaroo has paid it by then.
 *
 * Before anything changes, Buckaroo must report the payment as unpaid, and the order is read again under
 * the order lock the push uses, so a payment that arrives meanwhile keeps its order, cart and giftcards.
 * Giftcards and vouchers are only given back once the payment is final (failed, cancelled, expired):
 * while the shopper can still complete it at the bank, an order with partial payments keeps its cart.
 * A repeated call returns the same cart; giftcards already given back are not given back again.
 *
 * An order that is already cancelled (a failed or cancelled payment) gets its cart back as the status
 * mutation does, so a front end can call this whenever the shopper returns to the cart.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class AbandonedPaymentCart
{
    /**
     * Payment information the plugin reads to cancel the previous order when the next one is placed
     */
    private const CANCEL_PREVIOUS_ORDER_KEY = 'buckaroo_cancel_order_id';

    /**
     * @var CartRestorer
     */
    private CartRestorer $cartRestorer;

    /**
     * @var CartRepositoryInterface
     */
    private CartRepositoryInterface $cartRepository;

    /**
     * @var Account
     */
    private Account $accountConfig;

    /**
     * @var PaymentGroupTransaction
     */
    private PaymentGroupTransaction $groupTransaction;

    /**
     * @var GiftcardRemove
     */
    private GiftcardRemove $giftcardRemove;

    /**
     * @var UnpaidPaymentCheck
     */
    private UnpaidPaymentCheck $unpaidPaymentCheck;

    /**
     * @var CancelGuard
     */
    private CancelGuard $cancelGuard;

    /**
     * @var ErrorMapper
     */
    private ErrorMapper $errorMapper;

    /**
     * @var Log
     */
    private Log $logger;

    /**
     * @param CartRestorer $cartRestorer
     * @param CartRepositoryInterface $cartRepository
     * @param Account $accountConfig
     * @param PaymentGroupTransaction $groupTransaction
     * @param GiftcardRemove $giftcardRemove
     * @param UnpaidPaymentCheck $unpaidPaymentCheck
     * @param CancelGuard $cancelGuard
     * @param ErrorMapper $errorMapper
     * @param Log $logger
     */
    public function __construct(
        CartRestorer $cartRestorer,
        CartRepositoryInterface $cartRepository,
        Account $accountConfig,
        PaymentGroupTransaction $groupTransaction,
        GiftcardRemove $giftcardRemove,
        UnpaidPaymentCheck $unpaidPaymentCheck,
        CancelGuard $cancelGuard,
        ErrorMapper $errorMapper,
        Log $logger
    ) {
        $this->cartRestorer = $cartRestorer;
        $this->cartRepository = $cartRepository;
        $this->accountConfig = $accountConfig;
        $this->groupTransaction = $groupTransaction;
        $this->giftcardRemove = $giftcardRemove;
        $this->unpaidPaymentCheck = $unpaidPaymentCheck;
        $this->cancelGuard = $cancelGuard;
        $this->errorMapper = $errorMapper;
        $this->logger = $logger;
    }

    /**
     * Give the order's cart back and return its masked id
     *
     * @param Order $order
     * @return string
     * @throws LocalizedException BUCKAROO_CART_NOT_RESTORABLE when the order is paid, being paid, or keeps its cart
     */
    public function restore(Order $order): string
    {
        $status = null;
        if ($order->getState() !== Order::STATE_CANCELED) {
            $status = $this->isAbandonedPayment($order) ? $this->unpaidPaymentCheck->getUnpaidStatus($order) : null;
            if ($status === null) {
                return $this->notRestorable();
            }
        }

        $cartId = $this->cancelGuard->runLocked(
            (int)$order->getId(),
            'headless cart restore',
            function (Order $current) use ($status) {
                // Also an order cancelled by the push or the status mutation while this call waited for the lock
                if ($current->getState() === Order::STATE_CANCELED) {
                    return $this->restoreCancelled($current);
                }
                if ($status === null) {
                    return null;
                }

                return $this->restoreUnpaid($current, $this->unpaidPaymentCheck->isFinal($status));
            }
        );

        if ($cartId === false) {
            return $this->cartUnavailable();
        }

        return is_string($cartId) ? $cartId : $this->notRestorable();
    }

    /**
     * Give back the cart of the order read under the order lock, if it is still open and unpaid
     *
     * @param Order $order
     * @param bool $paymentIsFinal whether the payment can no longer be completed at the bank
     * @return string|false|null the masked cart id; false when the order is unpaid but its cart cannot be
     *                           reopened; null when the order is paid or being paid
     * @throws LocalizedException BUCKAROO_CART_NOT_RESTORABLE while partial payments wait for an open payment
     */
    private function restoreUnpaid(Order $order, bool $paymentIsFinal)
    {
        if ($order->getState() !== Order::STATE_NEW || $this->cancelGuard->getCancelBlocker($order) !== null) {
            return null;
        }

        $partialPayments = $this->groupTransaction->getGroupTransactionItems((string)$order->getIncrementId());
        if ($partialPayments !== [] && !$paymentIsFinal) {
            // Giving the giftcards back now would leave the order underpaid if the shopper still pays at the bank
            $this->notRestorable(__(
                'This order was partly paid with a giftcard or voucher, and its payment is still open at the bank.'
                . ' Try again once the payment has been cancelled or has expired.'
            ));
        }

        $cartId = $this->cartRestorer->restore($order);
        if ($cartId === null) {
            return false;
        }

        // Both steps repeat safely, so a retry finishes what a call that failed halfway left: a giftcard
        // given back is marked refunded and drops out of the paid transactions, and the link is written once
        $allGivenBack = $this->rollbackPartialPayments($order, $partialPayments);
        $this->linkToOrder($order);
        if (!$allGivenBack) {
            $this->askForRetry();
        }

        return $cartId;
    }

    /**
     * Reopen the cart of a cancelled order, giving back the giftcards a failed earlier call left
     *
     * They are given back only once the bank payment can no longer be completed, as for an open order.
     *
     * @param Order $order
     * @return string|false the masked cart id, or false when the cart cannot be reopened
     * @throws LocalizedException BUCKAROO_CART_NOT_RESTORABLE when a giftcard or voucher could not be given back
     */
    private function restoreCancelled(Order $order)
    {
        $cartId = $this->cartRestorer->restore($order);
        if ($cartId === null) {
            return false;
        }

        $partialPayments = $this->groupTransaction->getGroupTransactionItems((string)$order->getIncrementId());
        if ($partialPayments === []) {
            return $cartId;
        }

        $status = $this->unpaidPaymentCheck->getUnpaidStatus($order);
        if ($status !== null
            && $this->unpaidPaymentCheck->isFinal($status)
            && !$this->rollbackPartialPayments($order, $partialPayments)
        ) {
            $this->askForRetry();
        }

        return $cartId;
    }

    /**
     * Tell the front end the cart is open but a giftcard or voucher still waits to be given back
     *
     * @return void
     * @throws LocalizedException
     */
    private function askForRetry(): void
    {
        $this->notRestorable(__(
            'The cart is open again, but a giftcard or voucher of this order could not be given back yet.'
            . ' Try again.'
        ));
    }

    /**
     * The quote the order was placed from
     *
     * @param Order $order
     * @return Quote|null
     */
    private function getQuote(Order $order): ?Quote
    {
        try {
            $quote = $this->cartRepository->get((int)$order->getQuoteId());
        } catch (NoSuchEntityException $e) {
            return null;
        }

        return $quote instanceof Quote ? $quote : null;
    }

    /**
     * Whether the order waits for a redirect payment the shopper may have left, and the store keeps the cart
     *
     * @param Order $order
     * @return bool
     */
    private function isAbandonedPayment(Order $order): bool
    {
        $payment = $this->getPayment($order);
        if ($order->getState() !== Order::STATE_NEW
            || $payment === null
            || strpos((string)$payment->getMethod(), 'buckaroo_magento2_') !== 0
            || !$this->accountConfig->getCartKeepAlive($order->getStoreId())
        ) {
            return false;
        }

        try {
            $method = $payment->getMethodInstance();
        } catch (LocalizedException $e) {
            return false;
        }

        return $method instanceof BuckarooAdapter && $method->usesRedirect;
    }

    /**
     * Give back the giftcards and vouchers already paid for the order, as the Luma checkout does
     *
     * @param Order $order
     * @param array $transactions the order's paid group transactions
     * @return bool whether every giftcard and voucher was given back
     */
    private function rollbackPartialPayments(Order $order, array $transactions): bool
    {
        if ($transactions === []) {
            return true;
        }

        $payment = $this->getPayment($order);
        if ($payment === null) {
            return false;
        }

        $allGivenBack = true;

        $incrementId = (string)$order->getIncrementId();
        foreach ($transactions as $transaction) {
            try {
                $this->giftcardRemove->remove(
                    (string)$transaction->getTransactionId(),
                    $incrementId,
                    $payment
                );
            } catch (\Throwable $th) {
                $this->logger->addError(sprintf(
                    '%s|order %s|transaction %s not given back: %s',
                    __METHOD__,
                    $incrementId,
                    $transaction->getTransactionId(),
                    $th->getMessage()
                ));
                $allGivenBack = false;
            }
        }

        return $allGivenBack;
    }

    /**
     * Mark the cart so the plugin cancels the unpaid order once the next order is placed from it
     *
     * The payment attempt limit of the order carries over, so restoring the cart does not reset it.
     *
     * @param Order $order
     * @return void
     */
    private function linkToOrder(Order $order): void
    {
        // CartRestorer gives back the cart the order was placed from
        $quote = $this->getQuote($order);
        if ($quote === null) {
            return;
        }

        $orderPayment = $this->getPayment($order);
        $quotePayment = $quote->getPayment();
        if ((int)$quotePayment->getAdditionalInformation(self::CANCEL_PREVIOUS_ORDER_KEY) === (int)$order->getId()) {
            return;
        }
        $quotePayment->setAdditionalInformation(self::CANCEL_PREVIOUS_ORDER_KEY, (int)$order->getId());
        if ($orderPayment && $orderPayment->getAdditionalInformation(BuckarooAdapter::PAYMENT_ATTEMPTS_REACHED_MESSAGE)) {
            $quotePayment->setAdditionalInformation(
                'buckaroo_spam_limit_reached_' . $orderPayment->getMethod(),
                true
            );
        }
        $this->cartRepository->save($quote);
    }

    /**
     * The payment of the order
     *
     * @param Order $order
     * @return Payment|null
     */
    private function getPayment(Order $order): ?Payment
    {
        $payment = $order->getPayment();

        return $payment instanceof Payment ? $payment : null;
    }

    /**
     * The error for an order whose cart was placed again or gave way to another filled cart
     *
     * @return string never returns
     * @throws LocalizedException
     */
    private function cartUnavailable(): string
    {
        return $this->notRestorable(__('The cart of this order cannot be restored. Start a new cart.'));
    }

    /**
     * The error for an order whose cart cannot be given back
     *
     * @param Phrase|null $message
     * @return string never returns
     * @throws LocalizedException
     */
    private function notRestorable(?Phrase $message = null): string
    {
        throw $this->errorMapper->create(
            ErrorCode::CART_NOT_RESTORABLE,
            $message ?? __('The cart of this order cannot be restored. The payment may still be in progress.')
        );
    }
}
