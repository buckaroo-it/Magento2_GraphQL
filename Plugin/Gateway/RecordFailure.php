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

namespace Buckaroo\Magento2Graphql\Plugin\Gateway;

use Buckaroo\Magento2\Gateway\Command\GatewayCommand;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\GatewayOutcome;

/**
 * Records that a Buckaroo payment request failed for another reason than a refusal
 */
class RecordFailure
{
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
     * Record the failure and pass the exception on unchanged
     *
     * @param GatewayCommand $subject
     * @param callable $proceed
     * @param array $commandSubject
     * @return void
     * @throws \Throwable
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundExecute(GatewayCommand $subject, callable $proceed, array $commandSubject): void
    {
        try {
            $proceed($commandSubject);
        } catch (\Throwable $throwable) {
            // A refusal recorded by the response validator stays a refusal
            $this->gatewayOutcome->recordFailure(ErrorCode::UNKNOWN);
            throw $throwable;
        }
    }
}
