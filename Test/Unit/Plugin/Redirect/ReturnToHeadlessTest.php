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

namespace Buckaroo\Magento2Graphql\Test\Unit\Plugin\Redirect;

use Buckaroo\Magento2\Controller\Redirect\Process;
use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2Graphql\Model\PaymentToken;
use Buckaroo\Magento2Graphql\Model\ReturnUrl;
use Buckaroo\Magento2Graphql\Plugin\Redirect\ReturnToHeadless;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\TestCase;

class ReturnToHeadlessTest extends TestCase
{
    public function testRedirectsAGraphqlOrderToItsHeadlessUrlWithAFreshToken(): void
    {
        $response = $this->createMock(HttpResponse::class);
        $response->expects($this->once())->method('setRedirect')
            ->with('https://shop.example.com/r/300000001?t=TOKEN')->willReturnSelf();

        $result = $this->plugin()->afterExecute($this->controller($this->order('https://shop.example.com/r/{{order_number}}?t={{payment_token}}'), $response), 'original');

        $this->assertSame($response, $result);
    }

    public function testKeepsTheControllerResponseForOtherOrders(): void
    {
        $response = $this->createMock(HttpResponse::class);
        $response->expects($this->never())->method('setRedirect');

        $this->assertSame('original', $this->plugin()->afterExecute($this->controller($this->order(''), $response), 'original'));
        $this->assertSame('original', $this->plugin()->afterExecute($this->controller(null, $response), 'original'), 'no order: signature not accepted');
    }

    private function plugin(): ReturnToHeadless
    {
        $returnUrl = $this->createMock(ReturnUrl::class);
        $returnUrl->method('render')->willReturnCallback(
            fn(string $template, Order $order, string $token) => strtr($template, ['{{order_number}}' => $order->getIncrementId(), '{{payment_token}}' => $token])
        );
        $paymentToken = $this->createMock(PaymentToken::class);
        $paymentToken->method('issue')->willReturn('TOKEN');

        return new ReturnToHeadless($returnUrl, $paymentToken, $this->createMock(Log::class));
    }

    private function order(string $template): Order
    {
        $payment = $this->createMock(Payment::class);
        $payment->method('getAdditionalInformation')->with(ReturnUrl::PAYMENT_KEY)->willReturn($template);
        $order = $this->createMock(Order::class);
        $order->method('getId')->willReturn(10);
        $order->method('getIncrementId')->willReturn('300000001');
        $order->method('getPayment')->willReturn($payment);

        return $order;
    }

    private function controller(?Order $order, HttpResponse $response): Process
    {
        $controller = $this->createMock(Process::class);
        $controller->method('getOrder')->willReturn($order);
        $controller->method('getResponse')->willReturn($response);

        return $controller;
    }
}
