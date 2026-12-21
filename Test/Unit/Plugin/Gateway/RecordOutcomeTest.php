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

namespace Buckaroo\Magento2Graphql\Test\Unit\Plugin\Gateway;

use Buckaroo\Magento2\Gateway\Command\GatewayCommand;
use Buckaroo\Magento2\Gateway\Validator\ResponseCodeSDKValidator;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\GatewayOutcome;
use Buckaroo\Magento2Graphql\Plugin\Gateway\RecordFailure;
use Buckaroo\Magento2Graphql\Plugin\Gateway\RecordRejection;
use Magento\Payment\Gateway\Command\CommandException;
use Magento\Payment\Gateway\Validator\ResultInterface;
use PHPUnit\Framework\TestCase;

class RecordOutcomeTest extends TestCase
{
    public function testARefusedResponseIsARejection(): void
    {
        $outcome = new GatewayOutcome();
        $result = $this->createMock(ResultInterface::class);
        $result->method('isValid')->willReturn(false);

        $returned = (new RecordRejection($outcome))
            ->afterValidate($this->createMock(ResponseCodeSDKValidator::class), $result);

        $this->assertSame($result, $returned);
        $this->assertSame(ErrorCode::PAYMENT_REJECTED, $outcome->getErrorCode());
    }

    public function testAnAcceptedResponseRecordsNothing(): void
    {
        $outcome = new GatewayOutcome();
        $result = $this->createMock(ResultInterface::class);
        $result->method('isValid')->willReturn(true);

        (new RecordRejection($outcome))->afterValidate($this->createMock(ResponseCodeSDKValidator::class), $result);

        $this->assertNull($outcome->getErrorCode());
    }

    public function testAFailedCommandIsRecordedAndThrownOn(): void
    {
        $outcome = new GatewayOutcome();
        $error = new CommandException(__('Payment processing failed'));

        try {
            (new RecordFailure($outcome))->aroundExecute(
                $this->createMock(GatewayCommand::class),
                function () use ($error) {
                    throw $error;
                },
                []
            );
            $this->fail('No error');
        } catch (CommandException $e) {
            $this->assertSame($error, $e);
        }
        $this->assertSame(ErrorCode::UNKNOWN, $outcome->getErrorCode());
    }

    public function testARejectionStaysARejectionWhenTheCommandThrowsAfterwards(): void
    {
        $outcome = new GatewayOutcome();
        $outcome->recordFailure(ErrorCode::PAYMENT_REJECTED);

        try {
            (new RecordFailure($outcome))->aroundExecute(
                $this->createMock(GatewayCommand::class),
                function () {
                    throw new CommandException(__('Transaction has been declined.'));
                },
                []
            );
        } catch (CommandException $e) {
            $this->assertSame(ErrorCode::PAYMENT_REJECTED, $outcome->getErrorCode());
        }

        $outcome->_resetState();
        $this->assertNull($outcome->getErrorCode());
    }
}
