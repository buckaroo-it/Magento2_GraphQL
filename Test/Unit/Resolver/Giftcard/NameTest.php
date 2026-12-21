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

namespace Buckaroo\Magento2Graphql\Test\Unit\Resolver\Giftcard;

use Buckaroo\Magento2\Model\GroupTransaction;
use Buckaroo\Magento2\Model\PartialPayment\PartialPaymentMethods;
use Buckaroo\Magento2Graphql\Resolver\Giftcard\Name;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use PHPUnit\Framework\TestCase;

class NameTest extends TestCase
{
    public function testAGiftcardUsesItsLabel(): void
    {
        $methods = $this->createMock(PartialPaymentMethods::class);
        $methods->expects($this->never())->method('getLabel');

        $this->assertSame(
            'VVV Giftcard',
            $this->resolve($methods, ['label' => 'VVV Giftcard', 'servicecode' => 'vvvgiftcard'])
        );
    }

    public function testAVoucherUsesThePluginLabel(): void
    {
        $methods = $this->createMock(PartialPaymentMethods::class);
        $methods->method('getLabel')->with('buckaroovoucher')->willReturn('Voucher');

        $this->assertSame('Voucher', $this->resolve($methods, ['label' => null, 'servicecode' => 'buckaroovoucher']));
        $this->assertSame('Voucher', $this->resolve($methods, ['label' => '', 'servicecode' => 'buckaroovoucher']));
    }

    public function testAnUnknownServiceShowsItsCode(): void
    {
        $methods = $this->createMock(PartialPaymentMethods::class);
        $methods->method('getLabel')->willReturn(null);

        $this->assertSame('oldcard', $this->resolve($methods, ['servicecode' => 'oldcard']));
    }

    private function resolve(PartialPaymentMethods $methods, array $data): string
    {
        $transaction = $this->getMockBuilder(GroupTransaction::class)->disableOriginalConstructor()
            ->onlyMethods([])->getMock();
        $transaction->setData($data);

        return (string)(new Name($methods))->resolve(
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            ['model' => $transaction]
        );
    }
}
