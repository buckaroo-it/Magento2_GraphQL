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

namespace Buckaroo\Magento2Graphql\Plugin\Idin;

use Buckaroo\Magento2\Model\Idin\VerificationGuard;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\GatewayOutcome;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\Data\CartInterface;

/**
 * Records that the plugin's iDIN check refused the order, for the placeOrder error code
 */
class RecordIdinRefusal
{
    /**
     * The message of the plugin's refusal; its other error says the check failed and to try again
     */
    private const REFUSAL = 'Please verify your age with iDIN before placing this order.';

    /**
     * @var GatewayOutcome
     */
    private GatewayOutcome $gatewayOutcome;

    /**
     * @param GatewayOutcome $gatewayOutcome
     */
    public function __construct(GatewayOutcome $gatewayOutcome)
    {
        $this->gatewayOutcome = $gatewayOutcome;
    }

    /**
     * Record the refusal and let it through unchanged
     *
     * @param VerificationGuard $subject
     * @param callable $proceed
     * @param CartInterface $quote
     * @return void
     * @throws LocalizedException
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundAssertVerified(VerificationGuard $subject, callable $proceed, CartInterface $quote): void
    {
        try {
            $proceed($quote);
        } catch (LocalizedException $exception) {
            $this->gatewayOutcome->recordFailure(
                $exception->getRawMessage() === self::REFUSAL ? ErrorCode::IDIN_REQUIRED : ErrorCode::UNKNOWN
            );
            throw $exception;
        }
    }
}
