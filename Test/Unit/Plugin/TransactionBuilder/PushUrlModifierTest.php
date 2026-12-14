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

namespace Buckaroo\Magento2Graphql\Test\Unit\Plugin\TransactionBuilder;

use Buckaroo\Magento2\Gateway\Request\BasicParameter\PushUrlDataBuilder;
use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Service\Store\PushUrlBuilder;
use Buckaroo\Magento2Graphql\Helper\GraphqlDetector;
use Buckaroo\Magento2Graphql\Model\ConfigProvider\Configuration;
use Buckaroo\Magento2Graphql\Plugin\TransactionBuilder\PushUrlModifier;
use Magento\Payment\Gateway\Data\PaymentDataObjectInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PushUrlModifierTest extends TestCase
{
    private const STORE_URL = 'https://shop.example.com/buckaroo/push';
    private const STATIC_URL = 'https://push.example.com/buckaroo/push';

    /**
     * @var Configuration|MockObject
     */
    private $config;

    /**
     * @var GraphqlDetector|MockObject
     */
    private $detector;

    protected function setUp(): void
    {
        $this->config = $this->createMock(Configuration::class);
        $this->detector = $this->createMock(GraphqlDetector::class);
    }

    public function testAGraphqlRequestGetsTheStaticPushUrl(): void
    {
        $this->detector->method('isGraphqlRequest')->willReturn(true);
        $this->staticUrlFor(2);

        $this->assertSame(self::STATIC_URL, $this->plugin()->afterGetPushUrl($this->pushUrlBuilder(), self::STORE_URL, 2));
    }

    public function testOtherRequestsKeepTheStorePushUrl(): void
    {
        $this->detector->method('isGraphqlRequest')->willReturn(false);
        $this->config->expects($this->never())->method('useStaticPushUrl');

        $this->assertSame(self::STORE_URL, $this->plugin()->afterGetPushUrl($this->pushUrlBuilder(), self::STORE_URL, 2));
    }

    public function testWithoutAStaticUrlTheStorePushUrlIsKept(): void
    {
        $this->detector->method('isGraphqlRequest')->willReturn(true);
        $this->config->method('useStaticPushUrl')->willReturn(false);

        $this->assertSame(self::STORE_URL, $this->plugin()->afterGetPushUrl($this->pushUrlBuilder(), self::STORE_URL, 2));
    }

    public function testAFailureKeepsTheStorePushUrl(): void
    {
        $this->detector->method('isGraphqlRequest')->willThrowException(new \RuntimeException('no request'));
        $logger = $this->createMock(Log::class);
        $logger->expects($this->once())->method('addError');

        $plugin = new PushUrlModifier($this->config, $this->detector, $logger);
        $this->assertSame(self::STORE_URL, $plugin->afterGetPushUrl($this->pushUrlBuilder(), self::STORE_URL, 2));
    }

    public function testRequestsAboutAGraphqlOrderGetTheStaticPushUrlOfItsStore(): void
    {
        $order = $this->createMock(Order::class);
        $order->method('getStoreId')->willReturn(4);
        $this->detector->expects($this->once())->method('isGraphqlRequest')->with($order)->willReturn(true);
        $this->staticUrlFor(4);

        $result = $this->plugin()->afterBuild(
            $this->createMock(PushUrlDataBuilder::class),
            ['pushURL' => self::STORE_URL, 'pushURLFailure' => self::STORE_URL, 'other' => 'kept'],
            ['payment' => $this->paymentFor($order)]
        );

        $this->assertSame(
            ['pushURL' => self::STATIC_URL, 'pushURLFailure' => self::STATIC_URL, 'other' => 'kept'],
            $result
        );
    }

    public function testRequestsAboutOtherOrdersAreNotChanged(): void
    {
        $order = $this->createMock(Order::class);
        $this->detector->method('isGraphqlRequest')->with($order)->willReturn(false);
        $result = ['pushURL' => self::STORE_URL, 'pushURLFailure' => self::STORE_URL];

        $this->assertSame($result, $this->plugin()->afterBuild(
            $this->createMock(PushUrlDataBuilder::class),
            $result,
            ['payment' => $this->paymentFor($order)]
        ));
    }

    public function testABuildWithoutPaymentIsNotChanged(): void
    {
        $this->detector->expects($this->never())->method('isGraphqlRequest');
        $result = ['pushURL' => self::STORE_URL];

        $this->assertSame(
            $result,
            $this->plugin()->afterBuild($this->createMock(PushUrlDataBuilder::class), $result, [])
        );
    }

    private function staticUrlFor(int $store): void
    {
        $this->config->method('useStaticPushUrl')->with($store)->willReturn(true);
        $this->config->method('getStaticPushUrl')->with($store)->willReturn(self::STATIC_URL);
    }

    private function paymentFor(Order $order): PaymentDataObjectInterface
    {
        $payment = $this->createMock(Payment::class);
        $payment->method('getOrder')->willReturn($order);
        $paymentDO = $this->createMock(PaymentDataObjectInterface::class);
        $paymentDO->method('getPayment')->willReturn($payment);
        return $paymentDO;
    }

    private function pushUrlBuilder(): PushUrlBuilder
    {
        return $this->createMock(PushUrlBuilder::class);
    }

    private function plugin(): PushUrlModifier
    {
        return new PushUrlModifier($this->config, $this->detector, $this->createMock(Log::class));
    }
}
