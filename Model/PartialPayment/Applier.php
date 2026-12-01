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

namespace Buckaroo\Magento2Graphql\Model\PartialPayment;

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Model\PartialPayment\ApplyService;
use Buckaroo\Magento2\Model\PartialPayment\Instrument\InstrumentInterface;
use Buckaroo\Magento2\Model\PartialPayment\PartialPaymentMethods;
use Buckaroo\Magento2\Model\PartialPayment\PartialPaymentRejectedException;
use Buckaroo\Magento2\Model\PartialPayment\PartialPaymentUnavailableException;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\Error\InputException;
use Magento\Quote\Model\Quote;

/**
 * Applies a giftcard or voucher to a cart through the plugin's shared partial-payment service.
 *
 * ApplyService is the same entry point the plugin's Luma checkout, REST API and Hyvä Checkout use:
 * it checks that the cart can be paid this way (active cart with items, method available for the
 * cart, currency), enforces the failed-attempt limit and the iDIN age check, sends the request and
 * records the group transaction.
 */
class Applier
{
    /** Messages of Model/PartialPayment/ApplyService refusals that are not about the instrument */
    private const METHOD_NOT_AVAILABLE = 'This payment method is not available.';
    private const CART_NOT_ACTIVE = "The cart isn't active.";

    /**
     * @var ApplyService
     */
    private ApplyService $applyService;

    /**
     * @var PartialPaymentMethods
     */
    private PartialPaymentMethods $partialPaymentMethods;

    /**
     * @var Log
     */
    private Log $logger;

    /**
     * @var ErrorMapper
     */
    private ErrorMapper $errorMapper;

    /**
     * @param ApplyService $applyService
     * @param PartialPaymentMethods $partialPaymentMethods
     * @param Log $logger
     * @param ErrorMapper $errorMapper
     */
    public function __construct(
        ApplyService $applyService,
        PartialPaymentMethods $partialPaymentMethods,
        Log $logger,
        ErrorMapper $errorMapper
    ) {
        $this->applyService = $applyService;
        $this->partialPaymentMethods = $partialPaymentMethods;
        $this->logger = $logger;
        $this->errorMapper = $errorMapper;
    }

    /**
     * Apply the instrument and return the BuckarooProcessGiftcardTransactionOutput data
     *
     * @param Quote $quote
     * @param InstrumentInterface $instrument
     * @return array
     * @throws InputException
     */
    public function apply(Quote $quote, InstrumentInterface $instrument): array
    {
        try {
            $result = $this->applyService->apply($quote, $instrument);
        } catch (PartialPaymentRejectedException $e) {
            // Both carry a message that is safe to show the shopper
            throw new InputException(__($e->getMessage()), $this->getRejectionCode($e), $e);
        } catch (PartialPaymentUnavailableException $e) {
            // Buckaroo could not be reached, refused the shop's credentials or gave no usable answer
            if ($this->errorMapper->isConfigurationError($e)) {
                throw $this->errorMapper->configurationError($e);
            }
            throw new InputException(__($e->getMessage()), ErrorCode::UNKNOWN, $e);
        } catch (\Throwable $th) {
            $this->logger->addError(__METHOD__ . '|' . $instrument->getServiceCode() . '|' . $th->getMessage());
            if ($this->errorMapper->isConfigurationError($th)) {
                throw $this->errorMapper->configurationError($th);
            }
            throw new InputException(
                __('The payment could not be processed. Please try again.'),
                ErrorCode::UNKNOWN,
                $th instanceof \Exception ? $th : null
            );
        }

        $transaction = $result->getTransaction();
        if ($transaction->getData('label') === null) {
            $transaction->setData(
                'label',
                $this->partialPaymentMethods->getLabel((string)$transaction->getData('servicecode'))
            );
        }

        return [
            'remainder_amount' => $result->getRemainderAmount(),
            'already_paid' => $result->getAlreadyPaid(),
            'transaction' => ['model' => $transaction],
            'quote' => $quote,
        ];
    }

    /**
     * The error code for a refusal: the plugin also refuses for an inactive cart or an unavailable method
     *
     * @param PartialPaymentRejectedException $exception
     * @return string
     */
    private function getRejectionCode(PartialPaymentRejectedException $exception): string
    {
        switch ($exception->getRawMessage()) {
            case self::METHOD_NOT_AVAILABLE:
                return ErrorCode::METHOD_UNAVAILABLE;
            case self::CART_NOT_ACTIVE:
                return ErrorCode::VALIDATION;
            default:
                return ErrorCode::PAYMENT_REJECTED;
        }
    }
}
