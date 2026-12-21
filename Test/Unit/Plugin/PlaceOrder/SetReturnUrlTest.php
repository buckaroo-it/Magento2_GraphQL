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

namespace Buckaroo\Magento2Graphql\Test\Unit\Plugin\PlaceOrder;

use Buckaroo\Magento2Graphql\Model\ReturnUrl;
use Buckaroo\Magento2Graphql\Plugin\PlaceOrder\SetReturnUrl;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\GraphQl\Model\Query\ContextExtensionInterface;
use Magento\GraphQl\Model\Query\ContextInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Payment;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;
use Magento\QuoteGraphQl\Model\Resolver\PlaceOrder;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class SetReturnUrlTest extends TestCase
{
    public function testMarksEveryBuckarooGraphqlOrderEvenWithoutReturnUrl(): void
    {
        $payment = $this->payment('buckaroo_magento2_ideal');
        $this->placeOrder($payment, null, null);

        $this->assertTrue($payment->getAdditionalInformation(ReturnUrl::GRAPHQL_ORDER_KEY));
        $this->assertNull($payment->getAdditionalInformation(ReturnUrl::PAYMENT_KEY));
    }

    public function testStoresTheResolvedReturnUrl(): void
    {
        $payment = $this->payment('buckaroo_magento2_ideal');
        $this->placeOrder($payment, 'https://shop/r', 'https://shop/r');

        $this->assertSame('https://shop/r', $payment->getAdditionalInformation(ReturnUrl::PAYMENT_KEY));
    }

    public function testLeavesOtherPaymentMethodsAlone(): void
    {
        $payment = $this->payment('checkmo');
        $this->placeOrder($payment, 'https://shop/r', 'https://shop/r', false);

        $this->assertNull($payment->getAdditionalInformation(ReturnUrl::GRAPHQL_ORDER_KEY));
    }

    private function payment(string $method): Payment
    {
        $payment = $this->getMockBuilder(Payment::class)->disableOriginalConstructor()
            ->onlyMethods(['getMethod'])->getMock();
        $payment->method('getMethod')->willReturn($method);

        return $payment;
    }

    private function placeOrder(Payment $payment, ?string $input, ?string $resolved, bool $saved = true): void
    {
        $quote = $this->createMock(Quote::class);
        $quote->method('getPayment')->willReturn($payment);
        $getCart = $this->createMock(GetCartForUser::class);
        $getCart->method('execute')->willReturn($quote);
        $repository = $this->createMock(CartRepositoryInterface::class);
        $repository->expects($saved ? $this->once() : $this->never())->method('save');
        $returnUrl = $this->createMock(ReturnUrl::class);
        $returnUrl->method('resolve')->willReturn($resolved);
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $extension = $this->createMock(ContextExtensionInterface::class);
        $extension->method('getStore')->willReturn($store);
        $context = $this->createMock(ContextInterface::class);
        $context->method('getExtensionAttributes')->willReturn($extension);
        $context->method('getUserId')->willReturn(0);

        (new SetReturnUrl($getCart, $repository, $returnUrl))->beforeResolve(
            $this->createMock(PlaceOrder::class),
            $this->createMock(Field::class),
            $context,
            $this->createMock(ResolveInfo::class),
            null,
            ['input' => array_filter(['cart_id' => 'MASK', 'buckaroo_return_url' => $input])]
        );
    }
}
