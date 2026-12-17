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

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Model\Adapter\BuckarooAdapter as SdkAdapter;
use Buckaroo\Magento2\Model\Validator\TransactionMode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\Order;

/**
 * Asks Buckaroo whether the payment of an order is still unpaid
 */
class UnpaidPaymentCheck
{
    /**
     * Status used for a payment that was never sent to Buckaroo
     */
    public const NOT_SENT = 0;

    /**
     * Statuses of a payment that is final and was not paid: failed, validation failure, technical failure,
     * rejected, cancelled by the shopper or by the merchant. It can no longer be paid.
     */
    private const FINAL_UNPAID_STATUSES = [490, 491, 492, 690, 890, 891];

    /**
     * Statuses of a payment that waits for the shopper: pending input (790), pending processing (791),
     * which a redirect payment reports while the shopper is at the bank or has left it, and awaiting
     * consumer (792). It can still be paid.
     */
    private const OPEN_STATUSES = [790, 791, 792];

    /**
     * @var SdkAdapter
     */
    private SdkAdapter $adapter;

    /**
     * @var TransactionMode
     */
    private TransactionMode $transactionMode;

    /**
     * @var ErrorMapper
     */
    private ErrorMapper $errorMapper;

    /**
     * @var Log
     */
    private Log $logger;

    /**
     * @var KlarnaReservation
     */
    private KlarnaReservation $klarnaReservation;

    /**
     * @param SdkAdapter $adapter
     * @param TransactionMode $transactionMode
     * @param ErrorMapper $errorMapper
     * @param Log $logger
     * @param KlarnaReservation $klarnaReservation
     */
    public function __construct(
        SdkAdapter $adapter,
        TransactionMode $transactionMode,
        ErrorMapper $errorMapper,
        Log $logger,
        KlarnaReservation $klarnaReservation
    ) {
        $this->adapter = $adapter;
        $this->transactionMode = $transactionMode;
        $this->errorMapper = $errorMapper;
        $this->logger = $logger;
        $this->klarnaReservation = $klarnaReservation;
    }

    /**
     * The status of the order's payment when Buckaroo reports it as unpaid
     *
     * Null when it is paid, waits for the merchant or has another status.
     *
     * @param Order $order
     * @return int|null a Buckaroo status code, or NOT_SENT
     * @throws LocalizedException BUCKAROO_UNKNOWN when the status cannot be read, so the front end can retry
     * @throws LocalizedException BUCKAROO_CONFIGURATION when Buckaroo refuses the store's credentials
     */
    public function getUnpaidStatus(Order $order): ?int
    {
        $payment = $order->getPayment();
        if (!$payment instanceof Order\Payment) {
            return null;
        }

        $transactionKey = (string)($payment->getAdditionalInformation('buckaroo_original_transaction_key')
            ?: $payment->getLastTransId());
        if ($transactionKey === '') {
            // Nothing was sent to Buckaroo, so nothing can have been paid there
            return self::NOT_SENT;
        }
        if ($this->klarnaReservation->isReservation($order)) {
            // Buckaroo has no status call for a Klarna reservation, and an open order may be one Klarna
            // already accepted whose push has not arrived; only a cancelled reservation counts as unpaid
            $statusCode = $this->klarnaReservation->getStatusCode($order);
            return in_array($statusCode, self::FINAL_UNPAID_STATUSES, true) ? $statusCode : null;
        }

        try {
            $status = $this->adapter->getTransactionStatus(
                str_replace('buckaroo_magento2_', '', (string)$payment->getMethod()),
                (int)$order->getStoreId(),
                $transactionKey,
                $this->transactionMode->wasTest($payment)
            );
        } catch (\Throwable $th) {
            if ($this->errorMapper->isConfigurationError($th)) {
                throw $this->errorMapper->configurationError($th);
            }
            $this->logger->addError(sprintf(
                '%s|order %s|status unknown: %s',
                __METHOD__,
                $order->getIncrementId(),
                $th->getMessage()
            ));
            throw $this->errorMapper->create(
                ErrorCode::UNKNOWN,
                __('The payment status could not be checked at Buckaroo. Try again.'),
                $th
            );
        }

        return $this->unpaid((int)$status->getStatusCode());
    }

    /**
     * The status code when it means unpaid, else null
     *
     * @param int $statusCode
     * @return int|null
     */
    private function unpaid(int $statusCode): ?int
    {
        return in_array($statusCode, self::FINAL_UNPAID_STATUSES, true)
            || in_array($statusCode, self::OPEN_STATUSES, true)
            ? $statusCode
            : null;
    }

    /**
     * Whether an unpaid status is final, so the payment can no longer be completed
     *
     * @param int $statusCode a status returned by getUnpaidStatus()
     * @return bool
     */
    public function isFinal(int $statusCode): bool
    {
        return $statusCode === self::NOT_SENT || in_array($statusCode, self::FINAL_UNPAID_STATUSES, true);
    }
}
