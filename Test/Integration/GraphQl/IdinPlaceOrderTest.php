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

use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Idin\CartVerification;
use Buckaroo\Magento2Graphql\Test\Integration\Fake\BuckarooResponses;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Checkout\Test\Fixture\SetBillingAddress;
use Magento\Checkout\Test\Fixture\SetGuestEmail;
use Magento\Checkout\Test\Fixture\SetShippingAddress;
use Magento\Customer\Test\Fixture\Customer;
use Magento\Integration\Api\CustomerTokenServiceInterface;
use Magento\Quote\Test\Fixture\AddProductToCart;
use Magento\Quote\Test\Fixture\CustomerCart;
use Magento\Quote\Test\Fixture\GuestCart;
use Magento\Quote\Test\Fixture\QuoteIdMask;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;

/**
 * placeOrder on a cart that needs iDIN age verification
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
#[AppArea('graphql')]
class IdinPlaceOrderTest extends GraphQlTestCase
{
    private const PLACE_ORDER = 'mutation($cartId: String!) {
      placeOrder(input: {cart_id: $cartId, buckaroo_return_url: "' . self::RETURN_URL . '"}) {
        orderV2 { number }
        errors { code message }
      }
    }';

    private const IDIN_MESSAGE = 'Please verify your age with iDIN before placing this order.';

    protected function config(): array
    {
        // iDIN for every product
        return parent::config() + [
            'buckaroo_magento2/account/idin' => '1',
            'buckaroo_magento2/account/idin_mode' => '0',
        ];
    }

    #[
        DataFixture(ProductFixture::class, ['price' => 25], as: 'product'),
        DataFixture(GuestCart::class, as: 'cart'),
        DataFixture(AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$', 'qty' => 1]),
        DataFixture(SetBillingAddress::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetShippingAddress::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetGuestEmail::class, ['cart_id' => '$cart.id$']),
        DataFixture(QuoteIdMask::class, ['cart_id' => '$cart.id$'], as: 'mask'),
    ]
    public function testAnUnverifiedGuestCartIsRefusedWithTheIdinCode(): void
    {
        $this->assertIdinRefusal($this->graphQl(self::PLACE_ORDER, ['cartId' => $this->prepareIdealCart()]));
    }

    #[
        DataFixture(ProductFixture::class, ['price' => 25], as: 'product'),
        DataFixture(Customer::class, as: 'customer'),
        DataFixture(CustomerCart::class, ['customer_id' => '$customer.id$'], as: 'cart'),
        DataFixture(AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$', 'qty' => 1]),
        DataFixture(SetBillingAddress::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetShippingAddress::class, ['cart_id' => '$cart.id$']),
        DataFixture(QuoteIdMask::class, ['cart_id' => '$cart.id$'], as: 'mask'),
    ]
    public function testAnUnverifiedCustomerCartIsRefusedWithTheIdinCode(): void
    {
        $token = $this->objectManager->get(CustomerTokenServiceInterface::class)
            ->createCustomerAccessToken($this->fixtures()->get('customer')->getEmail(), 'password');
        $headers = ['Authorization' => 'Bearer ' . $token];

        $result = $this->graphQl(self::PLACE_ORDER, ['cartId' => $this->prepareIdealCart($headers)], $headers);

        $this->assertIdinRefusal($result);
    }

    #[
        DataFixture(ProductFixture::class, ['price' => 25], as: 'product'),
        DataFixture(GuestCart::class, as: 'cart'),
        DataFixture(AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$', 'qty' => 1]),
        DataFixture(SetBillingAddress::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetShippingAddress::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetGuestEmail::class, ['cart_id' => '$cart.id$']),
        DataFixture(QuoteIdMask::class, ['cart_id' => '$cart.id$'], as: 'mask'),
    ]
    public function testAVerifiedCartIsPlaced(): void
    {
        $cartId = $this->prepareIdealCart();
        $verification = $this->objectManager->get(CartVerification::class);
        $started = $verification->start((int)$this->fixtures()->get('cart')->getId(), null, self::RETURN_URL);
        $this->assertNotNull($verification->complete((string)$started['id'], $started['nonce'], true));
        $this->buckaroo->willAnswer(fn(array $request) => BuckarooResponses::redirect($request, 'ideal'));

        $data = $this->graphQlData(self::PLACE_ORDER, ['cartId' => $cartId]);

        $this->assertSame([], $data['placeOrder']['errors'] ?? []);
        $this->assertNotEmpty($data['placeOrder']['orderV2']['number']);
        $this->assertCount(1, $this->buckaroo->requests);
    }

    /**
     * placeOrder.errors holds the code on every Magento version; 2.4.9 also returns a GraphQL error
     *
     * @param array $result
     * @return void
     */
    private function assertIdinRefusal(array $result): void
    {
        $this->assertNull($result['data']['placeOrder']['orderV2'] ?? null);
        $this->assertSame(
            [['code' => ErrorCode::IDIN_REQUIRED, 'message' => self::IDIN_MESSAGE]],
            array_map(
                fn(array $error) => ['code' => $error['code'], 'message' => $error['message']],
                $result['data']['placeOrder']['errors']
            )
        );
        if (isset($result['errors'])) {
            $this->assertSame(ErrorCode::IDIN_REQUIRED, $this->errorCode($result));
            $this->assertSame(self::IDIN_MESSAGE, $result['errors'][0]['message']);
        }
        $this->assertSame([], $this->buckaroo->requests);
    }

    /**
     * Select flat rate and iDEAL
     *
     * @param array $headers
     * @return string
     */
    private function prepareIdealCart(array $headers = []): string
    {
        $cartId = $this->maskedId('mask');
        $this->selectFlatRate($cartId, $headers);
        $this->graphQlData(
            'mutation($cartId: String!) {
              setPaymentMethodOnCart(input: {cart_id: $cartId, payment_method: {code: "buckaroo_magento2_ideal"}}) {
                cart { id }
              }
            }',
            ['cartId' => $cartId],
            $headers
        );
        return $cartId;
    }
}
