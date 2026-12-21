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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model\Express;

use Buckaroo\Magento2\Model\ConfigProvider\Account;
use Buckaroo\Magento2\Model\ConfigProvider\Method\Ideal;
use Buckaroo\Magento2\Model\ConfigProvider\Method\Paypal;
use Buckaroo\Magento2Graphql\Model\Express\ExpressConfig;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ExpressConfigTest extends TestCase
{
    /**
     * @var Paypal|MockObject
     */
    private $paypal;

    /**
     * @var Ideal|MockObject
     */
    private $ideal;

    protected function setUp(): void
    {
        $this->paypal = $this->createMock(Paypal::class);
        $this->ideal = $this->createMock(Ideal::class);
        $this->paypal->method('getExpressButtons')->willReturn('Product,Cart');
        $this->paypal->method('getButtonColor')->willReturn('gold');
        $this->paypal->method('getButtonShape')->willReturn('pill');
        $this->paypal->method('getExpressMerchantId')->willReturn('LIVE123');
    }

    public function testPaypalInTestModeGetsTheSandboxMerchantId(): void
    {
        $this->paypal->method('isEnabled')->willReturn(true);
        $this->paypal->method('getActive')->willReturn('1');
        $this->paypal->method('getExpressSandboxMerchantId')->willReturn('SANDBOX1');

        $this->assertSame([
            ['key' => 'express.availableButtons', 'value' => 'Product,Cart'],
            ['key' => 'express.merchantId', 'value' => 'SANDBOX1'],
            ['key' => 'express.websiteKey', 'value' => 'website-key'],
            ['key' => 'express.buttonColor', 'value' => 'gold'],
            ['key' => 'express.buttonShape', 'value' => 'pill'],
            ['key' => 'express.isTestMode', 'value' => '1'],
        ], $this->config()->getEntries('buckaroo_magento2_paypal'));
    }

    public function testPaypalLiveUsesTheLiveMerchantId(): void
    {
        $this->paypal->method('isEnabled')->willReturn(true);
        $this->paypal->method('getActive')->willReturn('2');
        $this->paypal->expects($this->never())->method('getExpressSandboxMerchantId');

        $entries = array_column($this->config()->getEntries('buckaroo_magento2_paypal'), 'value', 'key');
        $this->assertSame('LIVE123', $entries['express.merchantId']);
        $this->assertSame('0', $entries['express.isTestMode']);
    }

    public function testAnEmptySandboxMerchantIdFallsBackToTheLiveOne(): void
    {
        $this->paypal->method('isEnabled')->willReturn(true);
        $this->paypal->method('getActive')->willReturn('1');
        $this->paypal->method('getExpressSandboxMerchantId')->willReturn(null);

        $entries = array_column($this->config()->getEntries('buckaroo_magento2_paypal'), 'value', 'key');
        $this->assertSame('LIVE123', $entries['express.merchantId']);
    }

    public function testIdealFastCheckoutNeedsIdealAndFastCheckout(): void
    {
        $this->ideal->method('getActive')->willReturn('1');
        $this->ideal->method('isFastCheckoutEnabled')->willReturnOnConsecutiveCalls('1', '0');
        $this->ideal->method('getExpressButtons')->willReturn('Cart');

        $this->assertSame([
            ['key' => 'fastCheckout.enabled', 'value' => '1'],
            ['key' => 'fastCheckout.availableButtons', 'value' => 'Cart'],
        ], $this->config()->getEntries('buckaroo_magento2_ideal'));
        $this->assertSame([], $this->config()->getEntries('buckaroo_magento2_ideal'));
    }

    public function testDisabledOrOtherMethodsHaveNoEntries(): void
    {
        $this->paypal->method('isEnabled')->willReturn(false);

        $this->assertSame([], $this->config()->getEntries('buckaroo_magento2_paypal'));
        $this->assertSame([], $this->config()->getEntries('buckaroo_magento2_applepay'));
        $this->assertFalse($this->config()->isEnabled('buckaroo_magento2_applepay'));
    }

    private function config(): ExpressConfig
    {
        $account = $this->createMock(Account::class);
        $account->method('getMerchantKey')->willReturn('encrypted');
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('decrypt')->with('encrypted')->willReturn('website-key');

        return new ExpressConfig($this->paypal, $this->ideal, $account, $encryptor);
    }
}
