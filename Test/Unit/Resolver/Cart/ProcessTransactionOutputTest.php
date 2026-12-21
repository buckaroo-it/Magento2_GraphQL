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

namespace Buckaroo\Magento2Graphql\Test\Unit\Resolver\Cart;

use Buckaroo\Magento2\Api\Data\TransactionStatusResponseInterface;
use Buckaroo\Magento2\Api\Data\TransactionStatusResponseInterfaceFactory;
use Buckaroo\Magento2\Model\Service\Order as OrderService;
use Magento\Sales\Model\Order\Payment;
use Buckaroo\Magento2\Gateway\Http\Client\Json;
use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Model\ConfigProvider\Account;
use Buckaroo\Magento2\Model\Transaction\Status\ProcessResponse;
use Buckaroo\Magento2Graphql\Model\CartRestorer;
use Buckaroo\Magento2Graphql\Model\KlarnaReservation;
use Buckaroo\Magento2Graphql\Model\Error\BuckarooErrorInterface;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\PaymentToken;
use Buckaroo\Magento2Graphql\Model\PaymentTokenOrder;
use Buckaroo\Magento2Graphql\Resolver\Cart\ProcessTransactionOutput;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\GraphQl\Model\Query\ContextInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ProcessTransactionOutputTest extends TestCase
{
    /**
     * @var array[] The data each status response was created with
     */
    private array $responseData = [];

    public function testUnknownTokenGetsTheGenericError(): void
    {
        $this->expectRefused();
        $this->resolve(null, null, 0);
    }

    public function testCustomerOrderIsRefusedForAnotherCustomer(): void
    {
        $this->expectRefused();
        $this->resolve(10, $this->order(5), 6);
    }

    public function testCustomerOrderIsRefusedWithoutLogin(): void
    {
        $this->expectRefused();
        $this->resolve(10, $this->order(5), 0);
    }

    public function testAFailedStatusCancelsTheOrderThroughThePluginOrderService(): void
    {
        $order = $this->payableOrder();
        $orderService = $this->createMock(OrderService::class);
        $orderService->expects($this->once())->method('cancel')->with($order, 490)->willReturn(true);

        $result = $this->resolveStatus(
            $order,
            490,
            ['payment_status' => 'failed', 'status_code' => 490],
            $orderService
        );

        $this->assertSame('failed', $result['payment_status']);
    }

    public function testAFailedStatusGivesTheCartBack(): void
    {
        $order = $this->payableOrder();
        $orderService = $this->createMock(OrderService::class);
        $orderService->method('cancel')->willReturn(true);
        $cartRestorer = $this->createMock(CartRestorer::class);
        $cartRestorer->expects($this->once())->method('restore')->with($order)->willReturn('MASKED');

        $result = $this->resolveStatus(
            $order,
            890,
            ['payment_status' => 'failed', 'status_code' => 890],
            $orderService,
            $cartRestorer
        );

        $this->assertSame('MASKED', $result['cart_id']);
        $this->assertTrue($result['redirect_to_cart']);
        $this->assertFalse($result['redirect_to_success_page']);
        $this->assertFalse($result['awaiting_confirmation']);
        $this->assertNull($result['order_number']);
    }

    public function testTheCartStaysClosedWhenTheOrderIsNotCancelled(): void
    {
        $orderService = $this->createMock(OrderService::class);
        $orderService->method('cancel')->willReturn(false);
        $cartRestorer = $this->createMock(CartRestorer::class);
        $cartRestorer->expects($this->never())->method('restore');

        $result = $this->resolveStatus(
            $this->payableOrder(),
            490,
            ['payment_status' => 'failed', 'status_code' => 490],
            $orderService,
            $cartRestorer
        );

        $this->assertNull($result['cart_id']);
        $this->assertFalse($result['redirect_to_cart']);
        $this->assertTrue($result['awaiting_confirmation']);
    }

    public function testASuccessfulStatusReturnsTheOrderNumber(): void
    {
        $order = $this->payableOrder();
        $order->method('getIncrementId')->willReturn('300000789');
        $cartRestorer = $this->createMock(CartRestorer::class);
        $cartRestorer->expects($this->never())->method('restore');

        $result = $this->resolveStatus(
            $order,
            190,
            ['payment_status' => 'success', 'status_code' => 190],
            $this->createMock(OrderService::class),
            $cartRestorer
        );

        $this->assertSame('300000789', $result['order_number']);
        $this->assertTrue($result['redirect_to_success_page']);
        $this->assertNull($result['cart_id']);
    }

    public function testAPendingStatusAsksToWait(): void
    {
        $result = $this->resolveStatus(
            $this->payableOrder(),
            791,
            ['payment_status' => 'processing', 'status_code' => 791],
            $this->createMock(OrderService::class)
        );

        $this->assertTrue($result['awaiting_confirmation']);
        $this->assertFalse($result['redirect_to_cart']);
        $this->assertNull($result['order_number']);
    }

    public function testASuccessfulStatusDoesNotCancel(): void
    {
        $orderService = $this->createMock(OrderService::class);
        $orderService->expects($this->never())->method('cancel');

        $this->resolveStatus(
            $this->payableOrder(),
            190,
            ['payment_status' => 'success', 'status_code' => 190],
            $orderService
        );
    }

    public function testACancelErrorStillReportsTheStatus(): void
    {
        $orderService = $this->createMock(OrderService::class);
        $orderService->method('cancel')->willThrowException(new \RuntimeException('lock not acquired'));

        $result = $this->resolveStatus(
            $this->payableOrder(),
            490,
            ['payment_status' => 'failed', 'status_code' => 490],
            $orderService
        );

        $this->assertSame('failed', $result['payment_status']);
    }

    public function testMissingCredentialsGiveAConfigurationError(): void
    {
        $account = $this->createMock(Account::class);
        $account->method('getSecretKey')->willReturn('');
        $account->method('getMerchantKey')->willReturn('');

        try {
            $this->resolveStatus(
                $this->payableOrder(),
                190,
                ['payment_status' => 'success', 'status_code' => 190],
                $this->createMock(OrderService::class),
                null,
                $account
            );
            $this->fail('No error');
        } catch (GraphQlInputException $e) {
            $this->assertInstanceOf(BuckarooErrorInterface::class, $e);
            $this->assertSame(ErrorCode::CONFIGURATION, $e->getErrorCode());
            $this->assertSame(ErrorCode::CONFIGURATION, $e->getExtensions()['code']);
        }
    }

    public function testUnexpectedErrorsAreHidden(): void
    {
        $orderService = $this->createMock(OrderService::class);
        $orderService->method('cancel')->willReturn(true);
        $cartRestorer = $this->createMock(CartRestorer::class);
        $cartRestorer->method('restore')->willThrowException(new \RuntimeException('SQLSTATE secret detail'));

        try {
            $this->resolveStatus(
                $this->payableOrder(),
                490,
                ['payment_status' => 'failed', 'status_code' => 490],
                $orderService,
                $cartRestorer
            );
            $this->fail('No error');
        } catch (GraphQlInputException $e) {
            $this->assertSame(ErrorCode::UNKNOWN, $e->getErrorCode());
            $this->assertStringNotContainsString('SQLSTATE', $e->getMessage());
        }
    }

    /**
     * @dataProvider klarnaStateProvider
     */
    #[DataProvider('klarnaStateProvider')]
    public function testAKlarnaReservationIsReadFromTheOrderState(
        string $method,
        string $state,
        int $statusCode,
        string $paymentStatus
    ): void {
        $payment = $this->createMock(Payment::class);
        $payment->method('getMethod')->willReturn($method);
        $payment->method('getAdditionalInformation')->willReturn('DATAREQUEST1');
        $order = $this->createMock(Order::class);
        $order->method('getCustomerId')->willReturn(0);
        $order->method('getPayment')->willReturn($payment);
        $order->method('getState')->willReturn($state);
        $client = $this->createMock(Json::class);
        $client->expects($this->never())->method('doStatusRequest');

        $result = $this->resolveStatus(
            $order,
            $statusCode,
            ['payment_status' => $paymentStatus, 'status_code' => $statusCode],
            $this->createMock(OrderService::class),
            null,
            null,
            $client
        );

        $this->assertSame([['Status' => ['Code' => ['Code' => $statusCode]]]], $this->responseData);
        $this->assertSame($paymentStatus, $result['payment_status']);
    }

    /**
     * @return array<string, array{string, string, int, string}>
     */
    public static function klarnaStateProvider(): array
    {
        return [
            'Klarna, shopper still at Klarna' => ['buckaroo_magento2_klarna', Order::STATE_NEW, 791, 'processing'],
            'Klarna KP, reservation accepted' => [
                'buckaroo_magento2_klarnakp',
                Order::STATE_PROCESSING,
                190,
                'success',
            ],
            'Klarna, accepted then put on hold' => ['buckaroo_magento2_klarna', Order::STATE_HOLDED, 190, 'success'],
            'Klarna KP, reservation refused' => ['buckaroo_magento2_klarnakp', Order::STATE_CANCELED, 490, 'failed'],
        ];
    }

    private function keyedAccount(): Account
    {
        $account = $this->createMock(Account::class);
        $account->method('getSecretKey')->willReturn('secret');
        $account->method('getMerchantKey')->willReturn('website');

        return $account;
    }

    private function payableOrder(): Order
    {
        $payment = $this->createMock(Payment::class);
        $payment->method('getAdditionalInformation')->willReturnMap([
            ['buckaroo_original_transaction_key', 'KEY1'],
            ['buckaroo_payment_in_test_mode', true],
        ]);
        $order = $this->createMock(Order::class);
        $order->method('getCustomerId')->willReturn(0);
        $order->method('getPayment')->willReturn($payment);

        return $order;
    }

    private function resolveStatus(
        Order $order,
        int $statusCode,
        array $processResult,
        OrderService $orderService,
        ?CartRestorer $cartRestorer = null,
        ?Account $account = null,
        ?Json $client = null
    ): array {
        $paymentToken = $this->createMock(PaymentToken::class);
        $paymentToken->method('getOrderId')->willReturn(10);
        $repository = $this->createMock(OrderRepositoryInterface::class);
        $repository->method('get')->willReturn($order);
        if ($client === null) {
            $client = $this->createMock(Json::class);
            $client->method('doStatusRequest')->willReturn(['Status' => ['Code' => ['Code' => $statusCode]]]);
        }
        $statusResponse = $this->createMock(TransactionStatusResponseInterface::class);
        $statusResponse->method('getStatusCode')->willReturn($statusCode);
        $factory = $this->createMock(TransactionStatusResponseInterfaceFactory::class);
        $factory->method('create')->willReturnCallback(function (array $arguments) use ($statusResponse) {
            $this->responseData[] = $arguments['data'];
            return $statusResponse;
        });
        $processResponse = $this->createMock(ProcessResponse::class);
        $processResponse->method('process')->willReturn($processResult);
        $encryptor = $this->createMock(Encryptor::class);
        $encryptor->method('decrypt')->willReturnArgument(0);
        $context = $this->createMock(ContextInterface::class);
        $context->method('getUserId')->willReturn(0);

        return (new ProcessTransactionOutput(
            $processResponse,
            $factory,
            $client,
            $this->createMock(Log::class),
            $account ?? $this->keyedAccount(),
            new PaymentTokenOrder($paymentToken, $repository, new ErrorMapper($this->createMock(Log::class))),
            $orderService,
            $encryptor,
            $cartRestorer ?? $this->createMock(CartRestorer::class),
            new ErrorMapper($this->createMock(Log::class)),
            new KlarnaReservation()
        ))->resolve(
            $this->createMock(Field::class),
            $context,
            $this->createMock(ResolveInfo::class),
            null,
            ['input' => ['payment_token' => str_repeat('ab', 32)]]
        );
    }

    private function expectRefused(): void
    {
        $this->expectException(GraphQlNoSuchEntityException::class);
        $this->expectExceptionMessage('No order found for this payment token');
    }

    private function order(int $customerId): Order
    {
        $order = $this->createMock(Order::class);
        $order->method('getCustomerId')->willReturn($customerId);

        return $order;
    }

    private function resolve(?int $orderId, ?Order $order, int $userId): void
    {
        $cartRestorer = null;
        $paymentToken = $this->createMock(PaymentToken::class);
        $paymentToken->method('getOrderId')->willReturn($orderId);
        $repository = $this->createMock(OrderRepositoryInterface::class);
        $repository->method('get')->willReturn($order);
        $processResponse = $this->createMock(ProcessResponse::class);
        $processResponse->expects($this->never())->method('process');
        $context = $this->createMock(ContextInterface::class);
        $context->method('getUserId')->willReturn($userId);

        (new ProcessTransactionOutput(
            $processResponse,
            $this->createMock(TransactionStatusResponseInterfaceFactory::class),
            $this->createMock(Json::class),
            $this->createMock(Log::class),
            $this->createMock(Account::class),
            new PaymentTokenOrder($paymentToken, $repository, new ErrorMapper($this->createMock(Log::class))),
            $this->createMock(OrderService::class),
            $this->createMock(Encryptor::class),
            $cartRestorer ?? $this->createMock(CartRestorer::class),
            new ErrorMapper($this->createMock(Log::class)),
            new KlarnaReservation()
        ))->resolve(
            $this->createMock(Field::class),
            $context,
            $this->createMock(ResolveInfo::class),
            null,
            ['input' => ['payment_token' => str_repeat('ab', 32)]]
        );
    }
}
