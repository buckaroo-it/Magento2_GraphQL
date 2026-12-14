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

use Buckaroo\Magento2Graphql\Model\ReturnUrl;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Sales\Model\Order;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReturnUrlTest extends TestCase
{
    public static function allowedUrls(): array
    {
        return [
            'configured host' => ['https://shop.example.com/result?o={{order_number}}&t={{payment_token}}'],
            'second configured host' => ['http://other.example.com/r'],
            'store host' => ['https://store.example.com/checkout/result'],
            'host is case-insensitive' => ['https://SHOP.example.com/r'],
        ];
    }

    /**
     * @dataProvider allowedUrls
     */
    #[DataProvider('allowedUrls')]
    public function testAcceptsHttpUrlsOnAllowedHosts(string $url): void
    {
        $this->assertSame($url, $this->returnUrl()->resolve($url, 1));
    }

    public static function refusedUrls(): array
    {
        return [
            'other host' => ['https://evil.example.org/r'],
            'subdomain of an allowed host' => ['https://x.shop.example.com/r'],
            'allowed host in the path' => ['https://evil.example.org/shop.example.com'],
            'javascript' => ['javascript:alert(1)'],
            'ftp' => ['ftp://shop.example.com/r'],
            'no host' => ['https:///r'],
            'not a string' => [['https://shop.example.com']],
        ];
    }

    /**
     * @dataProvider refusedUrls
     */
    #[DataProvider('refusedUrls')]
    public function testRefusesOtherUrls($url): void
    {
        $this->expectException(GraphQlInputException::class);
        $this->returnUrl()->resolve($url, 1);
    }

    public function testUsesTheStoreDefaultWithoutInput(): void
    {
        $this->assertSame('https://shop.example.com/default', $this->returnUrl('https://shop.example.com/default')->resolve(null, 1));
        $this->assertNull($this->returnUrl('')->resolve(null, 1));
        $this->assertNull($this->returnUrl('https://evil.example.org/default')->resolve(null, 1), 'a default on another host is ignored');
    }

    public function testRendersThePlaceholdersUrlEncoded(): void
    {
        $order = $this->createMock(Order::class);
        $order->method('getIncrementId')->willReturn('3000 01');

        $this->assertSame(
            'https://shop.example.com/r/3000%2001?t=abc',
            $this->returnUrl()->render('https://shop.example.com/r/{{order_number}}?t={{payment_token}}', $order, 'abc')
        );
    }

    private function returnUrl(string $default = ''): ReturnUrl
    {
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnMap([
            [ReturnUrl::XPATH_ALLOWED_HOSTS, 'store', 1, "shop.example.com,\nother.example.com"],
            [ReturnUrl::XPATH_DEFAULT_URL, 'store', 1, $default],
        ]);
        $store = $this->createMock(Store::class);
        $store->method('getBaseUrl')->willReturn('https://store.example.com/');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new ReturnUrl($config, $storeManager);
    }
}
