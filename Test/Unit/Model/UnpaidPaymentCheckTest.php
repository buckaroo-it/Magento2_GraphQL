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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model;

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Model\Adapter\BuckarooAdapter as SdkAdapter;
use Buckaroo\Magento2\Model\Validator\TransactionMode;
use Buckaroo\Magento2Graphql\Model\Error\BuckarooErrorInterface;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\KlarnaReservation;
use Buckaroo\Magento2Graphql\Model\UnpaidPaymentCheck;
use Buckaroo\Transaction\Response\TransactionResponse;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class UnpaidPaymentCheckTest extends TestCase
{
    /**
     * @dataProvider statusProvider
     */
    #[DataProvider('statusProvider')]
    public function testOnlyAnUnpaidStatusCounts(int $statusCode, ?int $unpaid): void
    {
        $adapter = $this->createMock(SdkAdapter::class);
        $adapter->expects($this->once())->method('getTransactionStatus')
            ->with('ideal', 3, 'KEY1', true)
            ->willReturn(new TransactionResponse(null, ['Status' => ['Code' => ['Code' => $statusCode]]]));

        $this->assertSame($unpaid, $this->check($adapter)->getUnpaidStatus($this->order('KEY1')));
    }

    public static function statusProvider(): array
    {
        return [
            'waiting for the shopper' => [790, 790],
            'redirect pending at the bank' => [791, 791],
            'awaiting consumer' => [792, 792],
            'cancelled by the shopper' => [890, 890],
            'failed' => [490, 490],
            'paid' => [190, null],
            'on hold' => [793, null],
            'pending approval' => [794, null],
            'unknown code' => [999, null],
        ];
    }

    public function testAStatusWithoutCodeDoesNotCount(): void
    {
        $adapter = $this->createMock(SdkAdapter::class);
        $adapter->method('getTransactionStatus')->willReturn(new TransactionResponse(null, []));

        $this->assertNull($this->check($adapter)->getUnpaidStatus($this->order('KEY1')));
    }

    public function testAStatusThatCannotBeReadAsksForARetry(): void
    {
        $adapter = $this->createMock(SdkAdapter::class);
        $adapter->method('getTransactionStatus')->willThrowException(new \RuntimeException('timeout'));

        try {
            $this->check($adapter)->getUnpaidStatus($this->order('KEY1'));
            $this->fail('A status that could not be read was not reported');
        } catch (BuckarooErrorInterface $e) {
            $this->assertSame(ErrorCode::UNKNOWN, $e->getErrorCode());
        }
    }

    public function testRefusedCredentialsAreAConfigurationError(): void
    {
        $adapter = $this->createMock(SdkAdapter::class);
        $adapter->method('getTransactionStatus')->willThrowException(new \RuntimeException(
            'status',
            0,
            new \Buckaroo\Exceptions\AuthenticationException('Invalid credentials')
        ));

        try {
            $this->check($adapter)->getUnpaidStatus($this->order('KEY1'));
            $this->fail('The configuration error was swallowed');
        } catch (BuckarooErrorInterface $e) {
            $this->assertSame(ErrorCode::CONFIGURATION, $e->getErrorCode());
        }
    }

    public function testOnlyAFailedOrCancelledPaymentIsFinal(): void
    {
        $check = $this->check($this->createMock(SdkAdapter::class));

        $this->assertTrue($check->isFinal(890));
        $this->assertTrue($check->isFinal(490));
        $this->assertTrue($check->isFinal(UnpaidPaymentCheck::NOT_SENT));
        $this->assertFalse($check->isFinal(790));
        $this->assertFalse($check->isFinal(791));
        $this->assertFalse($check->isFinal(792));
    }

    public function testAnOrderNeverSentToBuckarooIsUnpaid(): void
    {
        $adapter = $this->createMock(SdkAdapter::class);
        $adapter->expects($this->never())->method('getTransactionStatus');

        $this->assertSame(UnpaidPaymentCheck::NOT_SENT, $this->check($adapter)->getUnpaidStatus($this->order('')));
    }

    private function check(SdkAdapter $adapter): UnpaidPaymentCheck
    {
        $mode = $this->createMock(TransactionMode::class);
        $mode->method('wasTest')->willReturn(true);

        return new UnpaidPaymentCheck(
            $adapter,
            $mode,
            new ErrorMapper($this->createMock(Log::class)),
            $this->createMock(Log::class),
            new KlarnaReservation()
        );
    }

    /**
     * @dataProvider klarnaStateProvider
     */
    #[DataProvider('klarnaStateProvider')]
    public function testAKlarnaReservationFollowsTheOrderStateWithoutAskingBuckaroo(string $state, ?int $expected): void
    {
        $adapter = $this->createMock(SdkAdapter::class);
        $adapter->expects($this->never())->method('getTransactionStatus');

        $order = $this->order('DATAREQUEST1', 'buckaroo_magento2_klarnakp', $state);

        $this->assertSame($expected, $this->check($adapter)->getUnpaidStatus($order));
    }

    /**
     * @return array<string, array{string, int|null}>
     */
    public static function klarnaStateProvider(): array
    {
        return [
            'open: maybe accepted, push not arrived' => [Order::STATE_NEW, null],
            'reservation accepted' => [Order::STATE_PROCESSING, null],
            'reservation refused' => [Order::STATE_CANCELED, 490],
            'accepted, then put on hold' => [Order::STATE_HOLDED, null],
        ];
    }

    private function order(
        string $transactionKey,
        string $method = 'buckaroo_magento2_ideal',
        string $state = Order::STATE_NEW
    ): Order
    {
        $payment = $this->createMock(Payment::class);
        $payment->method('getMethod')->willReturn($method);
        $payment->method('getAdditionalInformation')->with('buckaroo_original_transaction_key')
            ->willReturn($transactionKey);
        $payment->method('getLastTransId')->willReturn('');

        $order = $this->createMock(Order::class);
        $order->method('getPayment')->willReturn($payment);
        $order->method('getStoreId')->willReturn(3);
        $order->method('getIncrementId')->willReturn('300000900');
        $order->method('getState')->willReturn($state);

        return $order;
    }
}
