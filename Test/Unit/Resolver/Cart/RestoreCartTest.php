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

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2Graphql\Model\AbandonedPaymentCart;
use Buckaroo\Magento2Graphql\Model\Error\BuckarooErrorInterface;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\PaymentToken;
use Buckaroo\Magento2Graphql\Model\PaymentTokenOrder;
use Buckaroo\Magento2Graphql\Resolver\Cart\RestoreCart;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\GraphQl\Model\Query\ContextInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class RestoreCartTest extends TestCase
{
    private const TOKEN = 'abababababababababababababababababababababababababababababababab';

    public function testTheGuestGetsTheCartOfItsOrderBack(): void
    {
        $order = $this->order(0);
        $service = $this->createMock(AbandonedPaymentCart::class);
        $service->expects($this->once())->method('restore')->with($order)->willReturn('MASKED');

        $this->assertSame(['cart_id' => 'MASKED'], $this->resolve($order, $service, 0));
    }

    public function testTheCustomerGetsTheCartOfItsOrderBack(): void
    {
        $order = $this->order(5);
        $service = $this->createMock(AbandonedPaymentCart::class);
        $service->method('restore')->willReturn('MASKED');

        $this->assertSame(['cart_id' => 'MASKED'], $this->resolve($order, $service, 5));
    }

    /**
     * @dataProvider notTheCallersProvider
     */
    #[DataProvider('notTheCallersProvider')]
    public function testNoCartForAnUnknownTokenOrAnotherCustomersOrder(?int $orderCustomer, int $caller): void
    {
        $service = $this->createMock(AbandonedPaymentCart::class);
        $service->expects($this->never())->method('restore');

        try {
            $this->resolve($orderCustomer === null ? null : $this->order($orderCustomer), $service, $caller);
            $this->fail('A cart was given back');
        } catch (BuckarooErrorInterface $e) {
            $this->assertSame(ErrorCode::NOT_FOUND, $e->getErrorCode());
        }
    }

    public static function notTheCallersProvider(): array
    {
        return [
            'unknown token'          => [null, 0],
            'customer order, guest'  => [5, 0],
            'other customer'         => [5, 6],
        ];
    }

    public function testTheErrorOfTheServiceIsPassedOn(): void
    {
        $service = $this->createMock(AbandonedPaymentCart::class);
        $service->method('restore')->willThrowException(
            (new ErrorMapper($this->createMock(Log::class)))->create(ErrorCode::CART_NOT_RESTORABLE, __('No cart'))
        );

        try {
            $this->resolve($this->order(0), $service, 0);
            $this->fail('A cart was given back');
        } catch (BuckarooErrorInterface $e) {
            $this->assertSame(ErrorCode::CART_NOT_RESTORABLE, $e->getErrorCode());
        }
    }

    private function order(int $customerId): Order
    {
        $order = $this->createMock(Order::class);
        $order->method('getCustomerId')->willReturn($customerId ?: null);

        return $order;
    }

    /**
     * @param Order|null $order
     * @param AbandonedPaymentCart $service
     * @param int $userId
     * @return mixed
     */
    private function resolve(?Order $order, AbandonedPaymentCart $service, int $userId)
    {
        $paymentToken = $this->createMock(PaymentToken::class);
        $paymentToken->method('getOrderId')->with(self::TOKEN)->willReturn($order ? 10 : null);
        $repository = $this->createMock(OrderRepositoryInterface::class);
        $repository->method('get')->with(10)->willReturn($order);
        $context = $this->createMock(ContextInterface::class);
        $context->method('getUserId')->willReturn($userId);
        $errorMapper = new ErrorMapper($this->createMock(Log::class));

        return (new RestoreCart(
            new PaymentTokenOrder($paymentToken, $repository, $errorMapper),
            $service,
            $errorMapper
        ))->resolve(
            $this->createMock(Field::class),
            $context,
            $this->createMock(ResolveInfo::class),
            null,
            ['input' => ['payment_token' => self::TOKEN]]
        );
    }
}
