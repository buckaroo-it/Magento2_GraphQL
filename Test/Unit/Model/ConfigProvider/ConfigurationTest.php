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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model\ConfigProvider;

use Buckaroo\Magento2Graphql\Model\ConfigProvider\Configuration;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;

class ConfigurationTest extends TestCase
{
    public function testWithoutTheOverrideTheStorePushUrlIsUsed(): void
    {
        $config = $this->configuration(['override_enabled' => '0', 'static_push_url' => 'https://push.example.com']);

        $this->assertFalse($config->isOverrideEnabled(3));
        $this->assertNull($config->getStaticPushUrl(3));
        $this->assertFalse($config->useStaticPushUrl(3));
        $this->assertTrue($config->useDynamicPushUrl(3));
    }

    public function testTheOverrideUsesTheTrimmedStaticUrl(): void
    {
        $config = $this->configuration(['override_enabled' => '1', 'static_push_url' => ' https://push.example.com/ ']);

        $this->assertSame('https://push.example.com/', $config->getStaticPushUrl(3));
        $this->assertTrue($config->useStaticPushUrl(3));
        $this->assertFalse($config->useDynamicPushUrl(3));
    }

    public function testTheOverrideWithoutAUrlUsesNeither(): void
    {
        $config = $this->configuration(['override_enabled' => '1', 'static_push_url' => '']);

        $this->assertNull($config->getStaticPushUrl(3));
        $this->assertFalse($config->useStaticPushUrl(3));
        $this->assertFalse($config->useDynamicPushUrl(3));
    }

    private function configuration(array $values): Configuration
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            function (string $path, string $scope, $store) use ($values) {
                $this->assertSame(ScopeInterface::SCOPE_STORE, $scope);
                $this->assertSame(3, $store);
                return $values[substr($path, strlen('buckaroo_magento2_graphql/configuration/'))] ?? null;
            }
        );

        return new Configuration($scopeConfig);
    }
}
