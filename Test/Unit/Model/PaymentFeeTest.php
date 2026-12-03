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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model;

use Buckaroo\Magento2\Model\ConfigProvider\Account;
use Buckaroo\Magento2Graphql\Model\PaymentFee;
use PHPUnit\Framework\TestCase;

class PaymentFeeTest extends TestCase
{
    public function testFormatsTheFeeWithTax(): void
    {
        $this->assertSame([
            'label' => 'Payment Fee',
            'amount_excluding_tax' => ['value' => 2.07, 'currency' => 'EUR'],
            'tax_amount' => ['value' => 0.43, 'currency' => 'EUR'],
            'amount_including_tax' => ['value' => 2.5, 'currency' => 'EUR'],
        ], $this->fee('Payment Fee')->format('2.0661', '0.4339', '2.5000', 'EUR', 1));
    }

    public function testInclTaxIsTheSumWhenItWasNotStored(): void
    {
        $fee = $this->fee('Fee')->format(3.4, 0, null, 'EUR', 1);

        $this->assertSame(3.4, $fee['amount_including_tax']['value']);
        $this->assertSame('Fee', $fee['label']);
    }

    public function testNoFeeIsNull(): void
    {
        $this->assertNull($this->fee('Fee')->format(0, 0, 0, 'EUR', 1));
        $this->assertNull($this->fee('Fee')->format(null, null, null, 'EUR', 1));
        $this->assertNull($this->fee('Fee')->format(0.004, 0, 0, 'EUR', 1));
    }

    public function testFallsBackToTheDefaultLabel(): void
    {
        $this->assertSame('Payment Fee', $this->fee(null)->format(1, 0, 1, 'EUR', 1)['label']);
    }

    private function fee(?string $label): PaymentFee
    {
        $account = $this->createMock(Account::class);
        $account->method('getPaymentFeeLabel')->willReturn($label);

        return new PaymentFee($account);
    }
}
