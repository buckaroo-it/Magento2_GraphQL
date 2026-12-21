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

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2Graphql\Model\Payment\MethodConfig;
use Buckaroo\Magento2Graphql\Resolver\Cart\AdditionalData;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use PHPUnit\Framework\TestCase;

/**
 * available_payment_methods.buckaroo_additional
 */
class AdditionalDataTest extends TestCase
{
    public function testReturnsTheConfigurationOfTheMethod(): void
    {
        $config = $this->createMock(MethodConfig::class);
        $config->expects($this->once())->method('get')->with('buckaroo_magento2_ideal')
            ->willReturn([['key' => 'title', 'value' => 'iDEAL']]);

        $this->assertSame(
            [['key' => 'title', 'value' => 'iDEAL']],
            $this->resolve($config, $this->createMock(Log::class), ['code' => 'buckaroo_magento2_ideal'])
        );
    }

    public function testAFailingMethodIsLoggedAndDoesNotBreakTheList(): void
    {
        $config = $this->createMock(MethodConfig::class);
        $config->method('get')->willThrowException(new \RuntimeException('config missing'));
        $logger = $this->createMock(Log::class);
        $logger->expects($this->once())->method('addError')
            ->with($this->stringContains('buckaroo_magento2_klarna|config missing'));

        $this->assertSame([], $this->resolve($config, $logger, ['code' => 'buckaroo_magento2_klarna']));
    }

    public function testWithoutAMethodCodeTheEmptyCodeIsAsked(): void
    {
        $config = $this->createMock(MethodConfig::class);
        $config->expects($this->once())->method('get')->with('')->willReturn([]);

        $this->assertSame([], $this->resolve($config, $this->createMock(Log::class), null));
    }

    private function resolve(MethodConfig $config, Log $logger, ?array $value): array
    {
        return (new AdditionalData($config, $logger))->resolve(
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            $value
        );
    }
}
