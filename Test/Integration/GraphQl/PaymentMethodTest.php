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

namespace Buckaroo\Magento2Graphql\Test\Integration\GraphQl;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Checkout\Test\Fixture\SetBillingAddress;
use Magento\Checkout\Test\Fixture\SetGuestEmail;
use Magento\Checkout\Test\Fixture\SetShippingAddress;
use Magento\Quote\Test\Fixture\AddProductToCart;
use Magento\Quote\Test\Fixture\GuestCart;
use Magento\Quote\Test\Fixture\QuoteIdMask;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;

/**
 * available_payment_methods with buckaroo_additional, and setPaymentMethodOnCart
 */
#[
    AppArea('graphql'),
    DataFixture(ProductFixture::class, ['sku' => 'buckaroo-simple', 'price' => 25], as: 'product'),
    DataFixture(GuestCart::class, as: 'cart'),
    DataFixture(AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$', 'qty' => 2]),
    DataFixture(SetBillingAddress::class, ['cart_id' => '$cart.id$']),
    DataFixture(SetShippingAddress::class, ['cart_id' => '$cart.id$']),
    DataFixture(SetGuestEmail::class, ['cart_id' => '$cart.id$']),
    DataFixture(QuoteIdMask::class, ['cart_id' => '$cart.id$'], as: 'mask'),
]
class PaymentMethodTest extends GraphQlTestCase
{
    public function testIdealIsAvailableWithItsCheckoutConfiguration(): void
    {
        $data = $this->graphQlData(
            'query($cartId: String!) {
              cart(cart_id: $cartId) {
                available_payment_methods { code title buckaroo_additional { key value } }
              }
            }',
            ['cartId' => $this->maskedId('mask')]
        );

        $methods = array_column($data['cart']['available_payment_methods'], null, 'code');
        $this->assertArrayHasKey('buckaroo_magento2_ideal', $methods);
        $additional = array_column($methods['buckaroo_magento2_ideal']['buckaroo_additional'], 'value', 'key');
        $this->assertNotEmpty($additional, 'iDEAL has its checkout configuration');
        // Methods of other payment providers have no Buckaroo configuration
        foreach ($methods as $code => $method) {
            if (strpos($code, 'buckaroo_magento2_') !== 0) {
                $this->assertSame([], $method['buckaroo_additional'] ?? [], $code);
            }
        }
        $this->assertSame([], $this->buckaroo->requests, 'listing methods calls nothing at Buckaroo');
    }

    public function testEveryBuckarooMethodHasItsLogoAsATypedField(): void
    {
        $data = $this->graphQlData(
            'query($cartId: String!) {
              cart(cart_id: $cartId) {
                available_payment_methods {
                  code buckaroo_logo buckaroo_issuers { code name logo } buckaroo_additional { key value }
                }
              }
            }',
            ['cartId' => $this->maskedId('mask')]
        );

        $methods = array_column($data['cart']['available_payment_methods'], null, 'code');
        $this->assertArrayHasKey('buckaroo_magento2_ideal', $methods);
        foreach ($methods as $code => $method) {
            if (strpos($code, 'buckaroo_magento2_') !== 0) {
                $this->assertNull($method['buckaroo_logo'], $code);
                $this->assertNull($method['buckaroo_issuers'], $code);
                continue;
            }
            $additional = array_column($method['buckaroo_additional'], 'value', 'key');
            $this->assertNotEmpty($method['buckaroo_logo'], $code . ' has a logo');
            $this->assertSame($additional['logo'], $method['buckaroo_logo'], $code . ': same as buckaroo_additional');
        }
        $this->assertNull($methods['buckaroo_magento2_ideal']['buckaroo_issuers'], 'iDEAL has no issuer list in 2.x');
    }

    public function testIdealCanBeSetOnTheCart(): void
    {
        $cartId = $this->maskedId('mask');
        $this->selectFlatRate($cartId);

        $data = $this->graphQlData(
            'mutation($cartId: String!) {
              setPaymentMethodOnCart(input: {cart_id: $cartId, payment_method: {code: "buckaroo_magento2_ideal"}}) {
                cart { selected_payment_method { code title buckaroo_logo } }
              }
            }',
            ['cartId' => $cartId]
        );

        $this->assertSame(
            'buckaroo_magento2_ideal',
            $data['setPaymentMethodOnCart']['cart']['selected_payment_method']['code']
        );
        $this->assertStringContainsString(
            'ideal',
            (string)$data['setPaymentMethodOnCart']['cart']['selected_payment_method']['buckaroo_logo']
        );
        $this->assertSame([], $this->buckaroo->requests);
    }
}
