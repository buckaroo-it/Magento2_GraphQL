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

use Buckaroo\Magento2\Helper\PaymentGroupTransaction;
use Buckaroo\Magento2Graphql\Model\PaymentFee as PaymentFeeFormatter;
use Buckaroo\Magento2Graphql\Resolver\Cart\PartialPayments;
use Buckaroo\Magento2Graphql\Resolver\Cart\PaymentFee;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use PHPUnit\Framework\TestCase;

class PaymentFeeTest extends TestCase
{
    public function testReadsTheFeeFromTheShippingAddress(): void
    {
        $formatter = $this->createMock(PaymentFeeFormatter::class);
        $formatter->expects($this->once())->method('format')
            ->with('2.07', '0.43', '2.5', 'EUR', 1)
            ->willReturn(['label' => 'Payment Fee']);

        $result = (new PaymentFee($formatter))->resolve(
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            ['model' => $this->quote(false)]
        );

        $this->assertSame(['label' => 'Payment Fee'], $result);
    }

    public function testAVirtualCartUsesTheBillingAddress(): void
    {
        $formatter = $this->createMock(PaymentFeeFormatter::class);
        $formatter->expects($this->once())->method('format')->with('1.00', '0', '1.00', 'EUR', 1);

        (new PaymentFee($formatter))->resolve(
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            ['model' => $this->quote(true)]
        );
    }

    public function testAlreadyPaidAndRemainingAmount(): void
    {
        $groupTransaction = $this->createMock(PaymentGroupTransaction::class);
        $groupTransaction->method('getAlreadyPaid')->with('300000900')->willReturn(10.0);
        $resolver = new PartialPayments($groupTransaction);
        $quote = $this->quoteMock();
        $quote->method('getQuoteCurrencyCode')->willReturn('EUR');
        $quote->method('getReservedOrderId')->willReturn('300000900');
        $value = ['model' => $quote, 'grand_total' => ['value' => 80.1, 'currency' => 'EUR']];

        $this->assertSame(
            ['value' => 10.0, 'currency' => 'EUR'],
            $resolver->resolve($this->field('buckaroo_already_paid'), null, $this->info(), $value)
        );
        $this->assertSame(
            ['value' => 70.1, 'currency' => 'EUR'],
            $resolver->resolve($this->field('buckaroo_remaining_amount'), null, $this->info(), $value)
        );
    }

    public function testNothingPaidWithoutAReservedOrder(): void
    {
        $groupTransaction = $this->createMock(PaymentGroupTransaction::class);
        $groupTransaction->expects($this->never())->method('getAlreadyPaid');
        $quote = $this->quoteMock();
        $quote->method('getQuoteCurrencyCode')->willReturn('EUR');
        $value = ['model' => $quote, 'grand_total' => ['value' => 82.6, 'currency' => 'EUR']];

        $this->assertSame(
            ['value' => 82.6, 'currency' => 'EUR'],
            (new PartialPayments($groupTransaction))->resolve(
                $this->field('buckaroo_remaining_amount'),
                null,
                $this->createMock(ResolveInfo::class),
                $value
            )
        );
    }

    /**
     * @return Quote|\PHPUnit\Framework\MockObject\MockObject
     */
    private function quoteMock()
    {
        return $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->addMethods(['getQuoteCurrencyCode'])
            ->onlyMethods(['isVirtual', 'getShippingAddress', 'getBillingAddress', 'getStoreId', 'getReservedOrderId'])
            ->getMock();
    }

    private function info(): ResolveInfo
    {
        return $this->createMock(ResolveInfo::class);
    }

    private function field(string $name): Field
    {
        $field = $this->createMock(Field::class);
        $field->method('getName')->willReturn($name);

        return $field;
    }

    private function quote(bool $virtual): Quote
    {
        $shipping = $this->createMock(Address::class);
        $shipping->method('getData')->willReturnMap([
            ['buckaroo_fee', null, '2.07'],
            ['buckaroo_fee_tax_amount', null, '0.43'],
            ['buckaroo_fee_incl_tax', null, '2.5'],
        ]);
        $billing = $this->createMock(Address::class);
        $billing->method('getData')->willReturnMap([
            ['buckaroo_fee', null, '1.00'],
            ['buckaroo_fee_tax_amount', null, '0'],
            ['buckaroo_fee_incl_tax', null, '1.00'],
        ]);
        $quote = $this->quoteMock();
        $quote->method('isVirtual')->willReturn($virtual);
        $quote->method('getShippingAddress')->willReturn($shipping);
        $quote->method('getBillingAddress')->willReturn($billing);
        $quote->method('getQuoteCurrencyCode')->willReturn('EUR');
        $quote->method('getStoreId')->willReturn(1);

        return $quote;
    }
}
