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
use Buckaroo\Magento2Graphql\Test\Integration\Fake\BuckarooResponses;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Checkout\Test\Fixture\SetBillingAddress;
use Magento\Checkout\Test\Fixture\SetGuestEmail;
use Magento\Checkout\Test\Fixture\SetShippingAddress;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Test\Fixture\AddProductToCart;
use Magento\Quote\Test\Fixture\GuestCart;
use Magento\Quote\Test\Fixture\QuoteIdMask;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\OrderFactory;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;

/**
 * buckarooRestoreCart: the cart back after the shopper left the Buckaroo payment page without paying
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
class RestoreCartTest extends GraphQlTestCase
{
    private const PLACE_ORDER = 'mutation($cartId: String!, $returnUrl: String) {
      placeOrder(input: {cart_id: $cartId, buckaroo_return_url: $returnUrl}) {
        orderV2 { number buckaroo_additional { redirect transaction_id payment_token } }
        errors { code message }
      }
    }';

    private const RESTORE = 'mutation($token: String!) {
      buckarooRestoreCart(input: {payment_token: $token}) { cart_id }
    }';

    /**
     * @var bool|null nullable: the 2.4.7 test framework sets test properties to null after the class
     */
    private ?bool $keepCartAlive = true;

    public function testTheCartOfAnOrderLeftOnThePaymentPageIsGivenBack(): void
    {
        $placed = $this->placeIdealOrder($this->maskedId('mask'));
        $this->shopperLeftThePaymentPage($placed);

        $cartId = $this->graphQlData(self::RESTORE, ['token' => $placed['buckaroo_additional']['payment_token']])
            ['buckarooRestoreCart']['cart_id'];

        $cart = $this->graphQlData(
            'query($cartId: String!) { cart(cart_id: $cartId) { total_quantity email } }',
            ['cartId' => $cartId]
        )['cart'];
        $this->assertEquals(2, $cart['total_quantity']);
        $this->assertNotEmpty($cart['email']);

        $order = $this->order($placed['number']);
        $this->assertSame(Order::STATE_NEW, $order->getState(), 'The order stays open for a late payment');
        $quote = $this->objectManager->get(CartRepositoryInterface::class)->get((int)$order->getQuoteId());
        $this->assertTrue((bool)$quote->getIsActive());
        $this->assertEquals(
            $order->getId(),
            $quote->getPayment()->getAdditionalInformation('buckaroo_cancel_order_id')
        );
    }

    public function testPlacingTheRestoredCartCancelsTheUnpaidOrder(): void
    {
        $first = $this->placeIdealOrder($this->maskedId('mask'));
        $this->shopperLeftThePaymentPage($first);
        $cartId = $this->graphQlData(self::RESTORE, ['token' => $first['buckaroo_additional']['payment_token']])
            ['buckarooRestoreCart']['cart_id'];

        $second = $this->placeIdealOrder($cartId);

        $this->assertNotSame($first['number'], $second['number']);
        $this->assertSame(Order::STATE_CANCELED, $this->order($first['number'])->getState());
        $this->assertSame(Order::STATE_NEW, $this->order($second['number'])->getState());
    }

    public function testAnOrderPaidMeanwhileKeepsItsCart(): void
    {
        $placed = $this->placeIdealOrder($this->maskedId('mask'));
        $this->shopperLeftThePaymentPage($placed);
        $order = $this->order($placed['number']);
        $order->setState(Order::STATE_PROCESSING)->setStatus('processing');
        $this->objectManager->get(OrderRepositoryInterface::class)->save($order);

        $result = $this->graphQl(self::RESTORE, ['token' => $placed['buckaroo_additional']['payment_token']]);

        $this->assertSame(ErrorCode::CART_NOT_RESTORABLE, $this->errorCode($result));
        $quote = $this->objectManager->get(CartRepositoryInterface::class)->get((int)$order->getQuoteId());
        $this->assertFalse((bool)$quote->getIsActive());
    }

    public function testAnOrderPaidAtBuckarooBeforeThePushKeepsItsCart(): void
    {
        $placed = $this->placeIdealOrder($this->maskedId('mask'));
        $key = (string)$placed['buckaroo_additional']['transaction_id'];
        $this->buckaroo->statuses[$key] = BuckarooResponses::status($key, 190, $placed['number']);

        $result = $this->graphQl(self::RESTORE, ['token' => $placed['buckaroo_additional']['payment_token']]);

        $this->assertSame(ErrorCode::CART_NOT_RESTORABLE, $this->errorCode($result));
        $this->assertSame([$key], $this->buckaroo->statusRequests);
        $order = $this->order($placed['number']);
        $quote = $this->objectManager->get(CartRepositoryInterface::class)->get((int)$order->getQuoteId());
        $this->assertFalse((bool)$quote->getIsActive());
    }

    public function testNoCartWhenTheStoreDoesNotKeepCartsAlive(): void
    {
        $this->keepCartAlive = false;
        $this->tearDown();
        $this->setUp();
        $placed = $this->placeIdealOrder($this->maskedId('mask'));
        $this->shopperLeftThePaymentPage($placed);

        $result = $this->graphQl(self::RESTORE, ['token' => $placed['buckaroo_additional']['payment_token']]);

        $this->assertSame(ErrorCode::CART_NOT_RESTORABLE, $this->errorCode($result));
    }

    public function testAnUnknownPaymentTokenIsNotFound(): void
    {
        $result = $this->graphQl(self::RESTORE, ['token' => str_repeat('ab', 32)]);

        $this->assertSame(ErrorCode::NOT_FOUND, $this->errorCode($result));
    }

    /**
     * @inheritdoc
     */
    protected function config(): array
    {
        return parent::config() + [
            'buckaroo_magento2/account/cart_keep_alive' => $this->keepCartAlive !== false ? '1' : '0',
        ];
    }

    /**
     * Place the cart with iDEAL; Buckaroo answers with a redirect the shopper then leaves
     *
     * @param string $cartId Masked cart id
     * @return array placeOrder.orderV2
     */
    private function placeIdealOrder(string $cartId): array
    {
        $this->selectFlatRate($cartId);
        $this->graphQlData(
            'mutation($cartId: String!) {
              setPaymentMethodOnCart(input: {cart_id: $cartId, payment_method: {code: "buckaroo_magento2_ideal"}}) {
                cart { id }
              }
            }',
            ['cartId' => $cartId]
        );
        $this->buckaroo->willAnswer(fn(array $request) => BuckarooResponses::redirect($request, 'ideal'));

        $data = $this->graphQlData(self::PLACE_ORDER, ['cartId' => $cartId, 'returnUrl' => self::RETURN_URL]);
        $this->assertSame([], $data['placeOrder']['errors'] ?? []);
        return $data['placeOrder']['orderV2'];
    }

    /**
     * Buckaroo still reports the redirect as pending (791): the shopper left the payment page
     *
     * @param array $placed placeOrder.orderV2
     * @return void
     */
    protected function shopperLeftThePaymentPage(array $placed): void
    {
        $key = (string)$placed['buckaroo_additional']['transaction_id'];
        $this->buckaroo->statuses[$key] = BuckarooResponses::status($key, 791, $placed['number']);
    }

    private function order(string $incrementId): Order
    {
        return $this->objectManager->create(OrderFactory::class)->create()->loadByIncrementId($incrementId);
    }
}
