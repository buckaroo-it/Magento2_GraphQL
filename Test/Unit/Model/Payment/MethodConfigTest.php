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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model\Payment;

use Buckaroo\Magento2\Model\ConfigProvider\Method\AbstractConfigProvider;
use Buckaroo\Magento2\Model\ConfigProvider\Method\Factory;
use Buckaroo\Magento2Graphql\Model\Express\ExpressConfig;
use Buckaroo\Magento2Graphql\Model\Payment\MethodConfig;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MethodConfigTest extends TestCase
{
    public function testFlattensThePluginCheckoutConfigOfTheMethod(): void
    {
        $config = $this->methodConfig('buckaroo_magento2_creditcards', [
            'title' => 'Cards',
            'isTestMode' => true,
            'redirecturl' => 'https://shop/buckaroo/mrcash/pay?form_key=abc',
            'allowedCurrencies' => ['EUR', 'USD'],
            'creditcards' => [
                ['name' => 'Visa', 'code' => 'visa', 'img' => 'https://shop/visa.svg', 'sort' => 1],
                ['name' => 'No code'],
            ],
            'genderList' => [['genderType' => 'male', 'genderTitle' => 'He/him']],
            'placeholders' => ['cardNumber' => '1234'],
            'logo' => null,
        ]);

        $this->assertSame([
            ['key' => 'title', 'value' => 'Cards'],
            ['key' => 'isTestMode', 'value' => '1'],
            ['key' => 'allowedCurrencies', 'value' => 'EUR,USD'],
            ['key' => 'creditcards', 'values' => [['code' => 'visa', 'name' => 'Visa', 'img' => 'https://shop/visa.svg']]],
            ['key' => 'genderList', 'values' => [['code' => 'male', 'name' => 'He/him', 'img' => null]]],
            ['key' => 'placeholders.cardNumber', 'value' => '1234'],
        ], $config->get('buckaroo_magento2_creditcards'));
    }

    public function testTheLogoAndIssuersAreTheValuesOfTheConfiguration(): void
    {
        $config = $this->methodConfig('buckaroo_magento2_giftcards', [
            'logo' => 'https://shop/giftcards.svg',
            'genderList' => [['genderType' => 'male', 'genderTitle' => 'He/him']],
            'availableGiftcards' => [
                ['code' => 'boekenbon', 'title' => 'Boekenbon', 'logo' => 'https://shop/boekenbon.svg'],
                ['code' => 'vvvgiftcard', 'title' => 'VVV'],
            ],
        ]);

        $this->assertSame('https://shop/giftcards.svg', $config->getLogo('buckaroo_magento2_giftcards'));
        $this->assertSame([
            ['code' => 'boekenbon', 'name' => 'Boekenbon', 'logo' => 'https://shop/boekenbon.svg'],
            ['code' => 'vvvgiftcard', 'name' => 'VVV', 'logo' => null],
        ], $config->getIssuers('buckaroo_magento2_giftcards'));
    }

    /**
     * @dataProvider issuerKeyProvider
     */
    #[DataProvider('issuerKeyProvider')]
    public function testCardBrandsAreIssuers(string $code, string $key): void
    {
        $config = $this->methodConfig($code, [$key => [['code' => 'visa', 'name' => 'Visa', 'img' => 'https://shop/visa.svg']]]);

        $this->assertSame(
            [['code' => 'visa', 'name' => 'Visa', 'logo' => 'https://shop/visa.svg']],
            $config->getIssuers($code)
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function issuerKeyProvider(): array
    {
        return [
            'Creditcards' => ['buckaroo_magento2_creditcards', 'creditcards'],
            'Creditcard' => ['buckaroo_magento2_creditcard', 'cards'],
        ];
    }

    public function testAMethodWithoutLogoOrIssuersGivesNull(): void
    {
        $config = $this->methodConfig('buckaroo_magento2_ideal', [
            'logo' => '',
            'genderList' => [['genderType' => 'male', 'genderTitle' => 'He/him']],
        ]);

        $this->assertNull($config->getLogo('buckaroo_magento2_ideal'));
        $this->assertNull($config->getIssuers('buckaroo_magento2_ideal'));
        $this->assertNull($config->getLogo('checkmo'));
    }

    public function testAMethodIsBuiltOncePerRequest(): void
    {
        $provider = $this->createMock(AbstractConfigProvider::class);
        $provider->expects($this->exactly(2))->method('getConfig')
            ->willReturn(['payment' => ['buckaroo' => ['buckaroo_magento2_ideal' => ['logo' => 'https://shop/ideal.svg']]]]);
        $config = new MethodConfig(
            $this->factory('buckaroo_magento2_ideal', $provider),
            $this->createMock(ExpressConfig::class),
            $this->createMock(DesignInterface::class)
        );

        $config->get('buckaroo_magento2_ideal');
        $config->getLogo('buckaroo_magento2_ideal');
        $config->getIssuers('buckaroo_magento2_ideal');
        $config->_resetState();
        $this->assertSame('https://shop/ideal.svg', $config->getLogo('buckaroo_magento2_ideal'));
    }

    public function testReturnsNothingForOtherOrUnknownMethods(): void
    {
        $factory = $this->createMock(Factory::class);
        $factory->method('has')->willReturn(false);
        $factory->expects($this->never())->method('get');
        $design = $this->createMock(DesignInterface::class);
        $design->expects($this->never())->method('setDesignTheme');
        $config = new MethodConfig($factory, $this->createMock(ExpressConfig::class), $design);

        $this->assertSame([], $config->get('checkmo'));
        $this->assertSame([], $config->get('buckaroo_magento2_unknown'));
    }

    public function testTheExpressSettingsFollowTheCheckoutConfig(): void
    {
        $express = $this->createMock(ExpressConfig::class);
        $express->method('getEntries')->with('buckaroo_magento2_paypal')
            ->willReturn([['key' => 'express.merchantId', 'value' => 'M1']]);

        $this->assertSame(
            [['key' => 'title', 'value' => 'PayPal'], ['key' => 'express.merchantId', 'value' => 'M1']],
            $this->methodConfig('buckaroo_magento2_paypal', ['title' => 'PayPal'], $express)->get('buckaroo_magento2_paypal')
        );
    }

    public function testAnInactiveMethodHasNoExpressSettings(): void
    {
        $express = $this->createMock(ExpressConfig::class);
        $express->expects($this->never())->method('getEntries');

        $this->assertSame([], $this->methodConfig('buckaroo_magento2_paypal', [], $express)->get('buckaroo_magento2_paypal'));
    }

    public function testTheConfigIsBuiltWithTheFrontendThemeOfTheStore(): void
    {
        $graphqlTheme = $this->createMock(ThemeInterface::class);
        $state = ['area' => 'graphql', 'theme' => $graphqlTheme];
        $design = $this->design($state);
        $design->method('getConfigurationDesignTheme')->with('frontend')->willReturn('7');

        $provider = $this->createMock(AbstractConfigProvider::class);
        $provider->method('getConfig')->willReturnCallback(function () use (&$state) {
            $logo = $state['area'] . '/' . $state['theme'];
            return ['payment' => ['buckaroo' => ['buckaroo_magento2_ideal' => ['logo' => $logo]]]];
        });

        $config = new MethodConfig(
            $this->factory('buckaroo_magento2_ideal', $provider),
            $this->createMock(ExpressConfig::class),
            $design
        );

        $this->assertSame([['key' => 'logo', 'value' => 'frontend/7']], $config->get('buckaroo_magento2_ideal'));
        $this->assertSame(['area' => 'graphql', 'theme' => $graphqlTheme], $state);
    }

    public function testTheDesignIsRestoredWhenTheConfigFails(): void
    {
        $graphqlTheme = $this->createMock(ThemeInterface::class);
        $state = ['area' => 'graphql', 'theme' => $graphqlTheme];
        $design = $this->design($state);
        $design->method('getConfigurationDesignTheme')->willReturn('7');

        $provider = $this->createMock(AbstractConfigProvider::class);
        $provider->method('getConfig')->willThrowException(new \RuntimeException('config failed'));

        $config = new MethodConfig(
            $this->factory('buckaroo_magento2_ideal', $provider),
            $this->createMock(ExpressConfig::class),
            $design
        );

        try {
            $config->get('buckaroo_magento2_ideal');
            $this->fail('The config error was swallowed');
        } catch (\RuntimeException $e) {
            $this->assertSame('config failed', $e->getMessage());
        }
        $this->assertSame(['area' => 'graphql', 'theme' => $graphqlTheme], $state);
    }

    public function testTheCurrentDesignIsKeptWhenTheFrontendThemeCannotBeLoaded(): void
    {
        $graphqlTheme = $this->createMock(ThemeInterface::class);
        $state = ['area' => 'graphql', 'theme' => $graphqlTheme];
        $design = $this->createMock(DesignInterface::class);
        $design->method('getArea')->willReturnCallback(function () use (&$state) {
            return $state['area'];
        });
        $design->method('getDesignTheme')->willReturnCallback(function () use (&$state) {
            return $state['theme'];
        });
        $design->method('getConfigurationDesignTheme')->willReturn('Magento/luma');
        // Like Magento's Design: the area changes first, then loading the theme fails
        $design->method('setDesignTheme')->willReturnCallback(function ($theme, $area) use (&$state, $design) {
            $state = ['area' => $area, 'theme' => null];
            if (is_string($theme)) {
                throw new \LogicException('Unable to load theme by specified key');
            }
            $state['theme'] = $theme;
            return $design;
        });

        $provider = $this->createMock(AbstractConfigProvider::class);
        $provider->method('getConfig')->willReturnCallback(function () use (&$state) {
            $logo = $state['area'] . ($state['theme'] === null ? ' without theme' : '');
            return ['payment' => ['buckaroo' => ['buckaroo_magento2_ideal' => ['logo' => $logo]]]];
        });

        $config = new MethodConfig(
            $this->factory('buckaroo_magento2_ideal', $provider),
            $this->createMock(ExpressConfig::class),
            $design
        );

        $this->assertSame([['key' => 'logo', 'value' => 'graphql']], $config->get('buckaroo_magento2_ideal'));
        $this->assertSame(['area' => 'graphql', 'theme' => $graphqlTheme], $state);
    }

    /**
     * A design mock that keeps its area and theme in $state
     *
     * @param array $state
     * @return DesignInterface&\PHPUnit\Framework\MockObject\MockObject
     */
    private function design(array &$state): DesignInterface
    {
        $design = $this->createMock(DesignInterface::class);
        $design->method('getArea')->willReturnCallback(function () use (&$state) {
            return $state['area'];
        });
        $design->method('getDesignTheme')->willReturnCallback(function () use (&$state) {
            return $state['theme'];
        });
        $design->method('setDesignTheme')->willReturnCallback(function ($theme, $area) use (&$state, $design) {
            $state = ['area' => $area, 'theme' => $theme];
            return $design;
        });

        return $design;
    }

    private function factory(string $code, AbstractConfigProvider $provider): Factory
    {
        $factory = $this->createMock(Factory::class);
        $factory->method('has')->willReturn(true);
        $factory->method('get')->with($code)->willReturn($provider);

        return $factory;
    }

    private function methodConfig(string $code, array $methodConfig, ?ExpressConfig $express = null): MethodConfig
    {
        $provider = $this->createMock(AbstractConfigProvider::class);
        $provider->method('getConfig')->willReturn(['payment' => ['buckaroo' => [$code => $methodConfig]]]);

        return new MethodConfig(
            $this->factory($code, $provider),
            $express ?? $this->createMock(ExpressConfig::class),
            $this->createMock(DesignInterface::class)
        );
    }
}
