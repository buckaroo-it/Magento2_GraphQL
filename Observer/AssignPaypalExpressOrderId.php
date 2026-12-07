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

namespace Buckaroo\Magento2Graphql\Observer;

use Buckaroo\Magento2Graphql\Model\AdditionalDataProvider;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Payment\Model\InfoInterface;
use Magento\Quote\Api\Data\PaymentInterface;

/**
 * Store the PayPal order id of a PayPal Express payment sent with setPaymentMethodOnCart
 *
 * The plugin's data observer does not copy this field; its own PayPal Express endpoint sets it
 * directly. Without the field, PayPal is a normal redirect payment, so an id left from an earlier
 * attempt is removed.
 */
class AssignPaypalExpressOrderId implements ObserverInterface
{
    public const FIELD = 'express_order_id';

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer)
    {
        $data = $observer->getEvent()->getData('data');
        $payment = $observer->getEvent()->getData('payment_model');
        if (!$data instanceof DataObject || !$payment instanceof InfoInterface) {
            return;
        }

        $additionalData = $data->getData(PaymentInterface::KEY_ADDITIONAL_DATA);
        if (!is_array($additionalData)) {
            return;
        }

        $orderId = $additionalData[self::FIELD] ?? null;
        if (is_string($orderId) && trim($orderId) !== '') {
            $payment->setAdditionalInformation(self::FIELD, trim($orderId));
            return;
        }

        // Only a new payment selection through GraphQL clears it, not the re-import while placing the order
        if (($additionalData[AdditionalDataProvider::PAYMENT_FROM] ?? null) !== null) {
            $payment->unsAdditionalInformation(self::FIELD);
        }
    }
}
