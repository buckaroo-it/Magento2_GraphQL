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

namespace Buckaroo\Magento2Graphql\Model\Error;

use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

/**
 * Why the Buckaroo payment request or the iDIN check of this GraphQL request failed, for the placeOrder
 * error code
 *
 * Magento's placeOrder resolver turns every exception into a general error code. The plugins on the
 * Buckaroo gateway and on the iDIN check record here what happened, so the placeOrder plugin can return a
 * specific code.
 */
class GatewayOutcome implements ResetAfterRequestInterface
{
    /**
     * @var string|null
     */
    private ?string $errorCode = null;

    /**
     * Record the failure; the first one recorded in a request wins
     *
     * @param string $errorCode One of the ErrorCode constants
     * @return void
     */
    public function recordFailure(string $errorCode): void
    {
        $this->errorCode = $this->errorCode ?? $errorCode;
    }

    /**
     * The recorded error code, if the payment request failed
     *
     * @return string|null
     */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * Forget the outcome, for the next placeOrder or request
     *
     * @return void
     */
    public function _resetState(): void
    {
        $this->errorCode = null;
    }
}
