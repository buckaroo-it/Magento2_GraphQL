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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model\PartialPayment;

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Model\GroupTransaction;
use Buckaroo\Magento2\Model\PartialPayment\ApplyResult;
use Buckaroo\Magento2\Model\PartialPayment\ApplyService;
use Buckaroo\Magento2\Model\PartialPayment\Instrument\InstrumentInterface;
use Buckaroo\Magento2\Model\PartialPayment\PartialPaymentMethods;
use Buckaroo\Magento2\Model\PartialPayment\PartialPaymentRejectedException;
use Buckaroo\Magento2\Model\PartialPayment\PartialPaymentUnavailableException;
use Buckaroo\Exceptions\AuthenticationException;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\Error\InputException;
use Buckaroo\Magento2Graphql\Model\PartialPayment\Applier;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ApplierTest extends TestCase
{
    public function testReturnsTheResultOfTheSharedServiceWithALabelledTransaction(): void
    {
        $transaction = $this->createPartialMock(GroupTransaction::class, []);
        $transaction->setData('servicecode', 'buckaroovoucher');
        $result = $this->createMock(ApplyResult::class);
        $result->method('getRemainderAmount')->willReturn(30.05);
        $result->method('getAlreadyPaid')->willReturn(10.0);
        $result->method('getTransaction')->willReturn($transaction);
        $quote = $this->createMock(Quote::class);

        $data = $this->applier(fn() => $result)->apply($quote, $this->createMock(InstrumentInterface::class));

        $this->assertSame(30.05, $data['remainder_amount']);
        $this->assertSame(10.0, $data['already_paid']);
        $this->assertSame($transaction, $data['transaction']['model']);
        $this->assertSame('Voucher', $transaction->getData('label'));
        $this->assertSame($quote, $data['quote']);
    }

    public function testPassesOnTheShopperMessageOfARejection(): void
    {
        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage('Too many attempts. Please try again later.');

        $this->applier(function () {
            throw new PartialPaymentRejectedException(__('Too many attempts. Please try again later.'));
        })->apply($this->createMock(Quote::class), $this->createMock(InstrumentInterface::class));
    }

    public function testPassesOnTheGenericMessageWhenTheServiceIsUnavailable(): void
    {
        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage('The payment service could not be reached.');

        $this->applier(function () {
            throw new PartialPaymentUnavailableException(__('The payment service could not be reached.'));
        })->apply($this->createMock(Quote::class), $this->createMock(InstrumentInterface::class));
    }

    public function testHidesUnexpectedErrors(): void
    {
        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage('The payment could not be processed. Please try again.');

        $this->applier(function () {
            throw new \RuntimeException('SQLSTATE[...] internal detail');
        })->apply($this->createMock(Quote::class), $this->createMock(InstrumentInterface::class));
    }

    /**
     * @dataProvider rejectionCodes
     */
    #[DataProvider('rejectionCodes')]
    public function testGivesEachRefusalItsCode(\Throwable $refusal, string $code): void
    {
        try {
            $this->applier(function () use ($refusal) {
                throw $refusal;
            })->apply($this->createMock(Quote::class), $this->createMock(InstrumentInterface::class));
            $this->fail('No error');
        } catch (InputException $e) {
            $this->assertSame($code, $e->getErrorCode());
            $this->assertSame($code, $e->getExtensions()['code']);
        }
    }

    public static function rejectionCodes(): array
    {
        return [
            'declined' => [self::rejected('No voucher found for given voucher code.'), ErrorCode::PAYMENT_REJECTED],
            'too many attempts' => [
                self::rejected('Too many attempts. Please try again later.'),
                ErrorCode::PAYMENT_REJECTED,
            ],
            'method off' => [self::rejected('This payment method is not available.'), ErrorCode::METHOD_UNAVAILABLE],
            'cart inactive' => [self::rejected("The cart isn't active."), ErrorCode::VALIDATION],
            'unreachable' => [
                new PartialPaymentUnavailableException(__('The payment service could not be reached.')),
                ErrorCode::UNKNOWN,
            ],
            'unexpected' => [new \RuntimeException('internal'), ErrorCode::UNKNOWN],
            'credentials refused' => [
                new PartialPaymentUnavailableException(
                    __('The payment service could not be reached. Please try again in a moment.'),
                    new \RuntimeException('wrapped', 0, new AuthenticationException('401'))
                ),
                ErrorCode::CONFIGURATION,
            ],
            'credentials refused, not wrapped' => [new AuthenticationException('401'), ErrorCode::CONFIGURATION],
        ];
    }

    private static function rejected(string $message): PartialPaymentRejectedException
    {
        return new PartialPaymentRejectedException(__($message));
    }

    private function applier(callable $outcome): Applier
    {
        $service = $this->createMock(ApplyService::class);
        $service->method('apply')->willReturnCallback($outcome);
        $methods = $this->createMock(PartialPaymentMethods::class);
        $methods->method('getLabel')->willReturnMap([['buckaroovoucher', 'Voucher']]);

        return new Applier(
            $service,
            $methods,
            $this->createMock(Log::class),
            new ErrorMapper($this->createMock(Log::class))
        );
    }
}
