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
use Buckaroo\Magento2Graphql\Resolver\Cart\PaymentMethodIssuers;
use Buckaroo\Magento2Graphql\Resolver\Cart\PaymentMethodLogo;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\Resolver\ContextInterface;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use PHPUnit\Framework\TestCase;

/**
 * buckaroo_logo and buckaroo_issuers on the payment methods
 */
class PaymentMethodFieldsTest extends TestCase
{
    public function testTheLogoOfTheMethodIsReturned(): void
    {
        $config = $this->createMock(MethodConfig::class);
        $config->expects($this->once())->method('getLogo')->with('buckaroo_magento2_ideal')
            ->willReturn('https://shop/ideal.svg');

        $this->assertSame(
            'https://shop/ideal.svg',
            $this->resolve(new PaymentMethodLogo($config, $this->createMock(Log::class)), 'buckaroo_magento2_ideal')
        );
    }

    public function testTheIssuersOfTheMethodAreReturned(): void
    {
        $issuers = [['code' => 'visa', 'name' => 'Visa', 'logo' => null]];
        $config = $this->createMock(MethodConfig::class);
        $config->expects($this->once())->method('getIssuers')->with('buckaroo_magento2_creditcards')
            ->willReturn($issuers);

        $this->assertSame(
            $issuers,
            $this->resolve(
                new PaymentMethodIssuers($config, $this->createMock(Log::class)),
                'buckaroo_magento2_creditcards'
            )
        );
    }

    public function testAFailingMethodIsLoggedAndGivesNull(): void
    {
        $config = $this->createMock(MethodConfig::class);
        $config->method('getLogo')->willThrowException(new \RuntimeException('config missing'));
        $config->method('getIssuers')->willThrowException(new \RuntimeException('config missing'));
        $logger = $this->createMock(Log::class);
        $logger->expects($this->exactly(2))->method('addError')
            ->with($this->stringContains('buckaroo_magento2_klarna|config missing'));

        $this->assertNull($this->resolve(new PaymentMethodLogo($config, $logger), 'buckaroo_magento2_klarna'));
        $this->assertNull($this->resolve(new PaymentMethodIssuers($config, $logger), 'buckaroo_magento2_klarna'));
    }

    /**
     * @param ResolverInterface $resolver
     * @param string $code
     * @return mixed
     */
    private function resolve(ResolverInterface $resolver, string $code)
    {
        return $resolver->resolve(
            $this->createMock(Field::class),
            $this->createMock(ContextInterface::class),
            $this->createMock(ResolveInfo::class),
            ['code' => $code]
        );
    }
}
