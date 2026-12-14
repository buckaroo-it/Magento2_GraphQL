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

use Buckaroo\Magento2Graphql\Resolver\Giftcard\AvailablePaymentMethods;
use Magento\Checkout\Api\Data\PaymentDetailsInterface;
use Magento\Checkout\Api\PaymentInformationManagementInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Quote\Api\Data\PaymentMethodInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;

class AvailablePaymentMethodsTest extends TestCase
{
    private const METHODS = [
        'checkmo' => 'Check / Money order',
        'buckaroo_magento2_ideal' => 'iDEAL',
        'buckaroo_magento2_transfer' => 'Bank transfer',
        'buckaroo_magento2_creditcards' => 'Credit cards',
    ];

    public function testBeforeAPartialPaymentEveryAvailableMethodIsListed(): void
    {
        $this->assertSame(
            array_keys(self::METHODS),
            array_column($this->resolve(['quote' => $this->quote(), 'already_paid' => 0.0]), 'code')
        );
    }

    public function testAfterAPartialPaymentOnlyBuckarooMethodsThatCanPayTheRestAreListed(): void
    {
        $this->assertSame(
            [
                ['title' => 'iDEAL', 'code' => 'buckaroo_magento2_ideal'],
                ['title' => 'Credit cards', 'code' => 'buckaroo_magento2_creditcards'],
            ],
            $this->resolve(['quote' => $this->quote(), 'already_paid' => 10.0])
        );
    }

    public function testWithoutAlreadyPaidNothingWasPaidYet(): void
    {
        $this->assertCount(4, $this->resolve(['quote' => $this->quote()]));
    }

    public function testTheParentMustGiveTheCart(): void
    {
        $this->expectException(LocalizedException::class);
        $this->resolve(['already_paid' => 0.0]);
    }

    private function quote(): Quote
    {
        $quote = $this->createMock(Quote::class);
        $quote->method('getId')->willReturn(5);
        return $quote;
    }

    private function resolve(array $value): array
    {
        $methods = [];
        foreach (self::METHODS as $code => $title) {
            $method = $this->createMock(PaymentMethodInterface::class);
            $method->method('getCode')->willReturn($code);
            $method->method('getTitle')->willReturn($title);
            $methods[] = $method;
        }
        $details = $this->createMock(PaymentDetailsInterface::class);
        $details->method('getPaymentMethods')->willReturn($methods);
        $management = $this->createMock(PaymentInformationManagementInterface::class);
        $management->method('getPaymentInformation')->with(5)->willReturn($details);

        return (new AvailablePaymentMethods($management))->resolve(
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            $value
        );
    }
}
