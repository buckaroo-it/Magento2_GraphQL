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

namespace Buckaroo\Magento2Graphql\Test\Unit\Resolver\Order;

use Buckaroo\Magento2Graphql\Model\PaymentFee as PaymentFeeFormatter;
use Buckaroo\Magento2Graphql\Resolver\Order\PaymentFee;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;

class PaymentFeeTest extends TestCase
{
    public function testReadsTheFeeStoredOnTheOrder(): void
    {
        $order = $this->createMock(Order::class);
        $order->method('getData')->willReturnMap([
            ['buckaroo_fee', null, '2.0700'],
            ['buckaroo_fee_tax_amount', null, '0.4300'],
            ['buckaroo_fee_incl_tax', null, '2.5000'],
        ]);
        $order->method('getOrderCurrencyCode')->willReturn('EUR');
        $order->method('getStoreId')->willReturn(1);
        $formatter = $this->createMock(PaymentFeeFormatter::class);
        $formatter->expects($this->once())->method('format')
            ->with('2.0700', '0.4300', '2.5000', 'EUR', 1)
            ->willReturn(['label' => 'Payment Fee']);

        $this->assertSame(['label' => 'Payment Fee'], (new PaymentFee($formatter))->resolve(
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            ['model' => $order]
        ));
    }

    public function testWithoutAnOrderThereIsNoFee(): void
    {
        $this->assertNull((new PaymentFee($this->createMock(PaymentFeeFormatter::class)))->resolve(
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            []
        ));
    }
}
