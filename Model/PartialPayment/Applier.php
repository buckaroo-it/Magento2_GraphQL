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
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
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
     * @param ApplyService $applyService
     * @param PartialPaymentMethods $partialPaymentMethods
     * @param Log $logger
     */
    public function __construct(
        ApplyService $applyService,
        PartialPaymentMethods $partialPaymentMethods,
        Log $logger
    ) {
        $this->applyService = $applyService;
        $this->partialPaymentMethods = $partialPaymentMethods;
        $this->logger = $logger;
    }

    /**
     * Apply the instrument and return the BuckarooProcessGiftcardTransactionOutput data
     *
     * @param Quote $quote
     * @param InstrumentInterface $instrument
     * @return array
     * @throws GraphQlInputException
     */
    public function apply(Quote $quote, InstrumentInterface $instrument): array
    {
        try {
            $result = $this->applyService->apply($quote, $instrument);
        } catch (PartialPaymentRejectedException|PartialPaymentUnavailableException $e) {
            // Both carry a message that is safe to show the shopper
            throw new GraphQlInputException(__($e->getMessage()), $e);
        } catch (\Throwable $th) {
            $this->logger->addError(__METHOD__ . '|' . $instrument->getServiceCode() . '|' . $th->getMessage());
            throw new GraphQlInputException(__('The payment could not be processed. Please try again.'));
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
}
