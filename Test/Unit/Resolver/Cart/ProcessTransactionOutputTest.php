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

use Buckaroo\Magento2\Api\Data\TransactionStatusResponseInterfaceFactory;
use Buckaroo\Magento2\Gateway\Http\Client\Json;
use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Model\ConfigProvider\Account;
use Buckaroo\Magento2\Model\Transaction\Status\ProcessResponse;
use Buckaroo\Magento2Graphql\Model\PaymentToken;
use Buckaroo\Magento2Graphql\Resolver\Cart\ProcessTransactionOutput;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\GraphQl\Model\Query\ContextInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ProcessTransactionOutputTest extends TestCase
{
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

    private function expectRefused(): void
    {
        $this->expectException(GraphQlInputException::class);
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
            $paymentToken,
            $repository,
            $this->createMock(Encryptor::class)
        ))->resolve(
            $this->createMock(Field::class),
            $context,
            $this->createMock(ResolveInfo::class),
            null,
            ['input' => ['payment_token' => str_repeat('ab', 32)]]
        );
    }
}
