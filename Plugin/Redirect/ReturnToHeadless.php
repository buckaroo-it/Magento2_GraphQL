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

namespace Buckaroo\Magento2Graphql\Plugin\Redirect;

use Buckaroo\Magento2\Controller\Redirect\Process;
use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2Graphql\Model\PaymentToken;
use Buckaroo\Magento2Graphql\Model\ReturnUrl;
use Magento\Sales\Model\Order;

/**
 * After the plugin's return controller has checked the Buckaroo signature and processed the return,
 * send the shopper of a GraphQL order on to the headless front end with a plain GET.
 *
 * The controller only loads the order after the signature check, so a return that does not pass it
 * keeps the controller's own response.
 */
class ReturnToHeadless
{
    /**
     * @var ReturnUrl
     */
    private ReturnUrl $returnUrl;

    /**
     * @var PaymentToken
     */
    private PaymentToken $paymentToken;

    /**
     * @var Log
     */
    private Log $logger;

    /**
     * @param ReturnUrl $returnUrl
     * @param PaymentToken $paymentToken
     * @param Log $logger
     */
    public function __construct(ReturnUrl $returnUrl, PaymentToken $paymentToken, Log $logger)
    {
        $this->returnUrl = $returnUrl;
        $this->paymentToken = $paymentToken;
        $this->logger = $logger;
    }

    /**
     * Redirect to the headless return URL of the order, if it has one
     *
     * @param Process $subject
     * @param mixed $result
     * @return mixed
     */
    public function afterExecute(Process $subject, $result)
    {
        $order = $subject->getOrder();
        if (!$order instanceof Order || !$order->getId() || !$order->getPayment()) {
            return $result;
        }

        $template = (string)$order->getPayment()->getAdditionalInformation(ReturnUrl::PAYMENT_KEY);
        if ($template === '') {
            return $result;
        }

        try {
            $url = $this->returnUrl->render($template, $order, $this->paymentToken->issue((int)$order->getId()));
        } catch (\Throwable $th) {
            $this->logger->addError(__METHOD__ . '|order ' . $order->getIncrementId() . '|' . $th->getMessage());
            return $result;
        }

        return $subject->getResponse()->setRedirect($url);
    }
}
