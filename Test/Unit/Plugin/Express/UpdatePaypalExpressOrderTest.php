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

namespace Buckaroo\Magento2Graphql\Test\Unit\Plugin\Express;

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Model\PaypalExpress\OrderUpdate;
use Buckaroo\Magento2\Model\PaypalExpress\OrderUpdateFactory;
use Buckaroo\Magento2Graphql\Plugin\Express\UpdatePaypalExpressOrder;
use Magento\QuoteGraphQl\Model\Cart\PlaceOrder;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address;
use Magento\Sales\Model\Order\Payment;
use Magento\Sales\Api\OrderRepositoryInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class UpdatePaypalExpressOrderTest extends TestCase
{
    /**
     * @var OrderRepositoryInterface|MockObject
     */
    private $orders;

    /**
     * @var OrderUpdateFactory|MockObject
     */
    private $updateFactory;

    /**
     * @var Log|MockObject
     */
    private $logger;

    protected function setUp(): void
    {
        $this->orders = $this->createMock(OrderRepositoryInterface::class);
        $this->updateFactory = $this->createMock(OrderUpdateFactory::class);
        $this->logger = $this->createMock(Log::class);
    }

    public function testAPaypalExpressOrderGetsThePaypalAddressAndEmail(): void
    {
        $shipping = $this->createMock(Address::class);
        $billing = $this->createMock(Address::class);
        $order = $this->order('buckaroo_magento2_paypal', '5O19', $shipping, $billing);
        $update = $this->createMock(OrderUpdate::class);
        $update->expects($this->exactly(2))->method('updateAddress')
            ->with($this->logicalOr($shipping, $billing), true);
        $update->expects($this->once())->method('updateEmail')->with($order);
        $update->expects($this->once())->method('updateCustomerName')->with($order);
        $this->updateFactory->expects($this->once())->method('create')->willReturn($update);
        $this->orders->expects($this->once())->method('save')->with($order);

        $this->assertSame(12, $this->plugin()->afterExecute($this->createMock(PlaceOrder::class), 12));
    }

    /**
     * @dataProvider notExpressProvider
     */
    #[DataProvider('notExpressProvider')]
    public function testOtherOrdersAreNotChanged(string $method, ?string $expressOrderId): void
    {
        $this->order($method, $expressOrderId, $this->createMock(Address::class), $this->createMock(Address::class));
        $this->updateFactory->expects($this->never())->method('create');
        $this->orders->expects($this->never())->method('save');

        $this->assertSame(12, $this->plugin()->afterExecute($this->createMock(PlaceOrder::class), 12));
    }

    public static function notExpressProvider(): array
    {
        return [
            'paypal redirect' => ['buckaroo_magento2_paypal', null],
            'other method' => ['buckaroo_magento2_ideal', '5O19'],
        ];
    }

    public function testAFailedUpdateKeepsTheOrderPlaced(): void
    {
        $this->orders->method('get')->willThrowException(new \RuntimeException('db gone'));
        $this->logger->expects($this->once())->method('addError');

        $this->assertSame(12, $this->plugin()->afterExecute($this->createMock(PlaceOrder::class), 12));
    }

    private function order(string $method, ?string $expressOrderId, Address $shipping, Address $billing): Order
    {
        $payment = $this->createMock(Payment::class);
        $payment->method('getMethod')->willReturn($method);
        $payment->method('getAdditionalInformation')->with('express_order_id')->willReturn($expressOrderId);
        $order = $this->createMock(Order::class);
        $order->method('getPayment')->willReturn($payment);
        $order->method('getCustomerIsGuest')->willReturn(1);
        $order->method('getShippingAddress')->willReturn($shipping);
        $order->method('getBillingAddress')->willReturn($billing);
        $this->orders->method('get')->with(12)->willReturn($order);

        return $order;
    }

    private function plugin(): UpdatePaypalExpressOrder
    {
        return new UpdatePaypalExpressOrder($this->orders, $this->updateFactory, $this->logger);
    }
}
