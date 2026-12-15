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
use Buckaroo\Magento2Graphql\Model\ReturnUrl;
use Buckaroo\Magento2Graphql\Test\Integration\Fake\BuckarooResponses;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Checkout\Test\Fixture\SetBillingAddress;
use Magento\Checkout\Test\Fixture\SetGuestEmail;
use Magento\Checkout\Test\Fixture\SetShippingAddress;
use Magento\Quote\Test\Fixture\AddProductToCart;
use Magento\Quote\Test\Fixture\GuestCart;
use Magento\Quote\Test\Fixture\QuoteIdMask;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use Magento\Sales\Model\OrderFactory;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;

/**
 * placeOrder with iDEAL, its return URL and buckarooPaymentTransactionStatus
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
class PlaceOrderTest extends GraphQlTestCase
{
    private const PLACE_ORDER = 'mutation($cartId: String!, $returnUrl: String) {
      placeOrder(input: {cart_id: $cartId, buckaroo_return_url: $returnUrl}) {
        orderV2 { number buckaroo_additional { redirect transaction_id payment_token } }
        errors { code message }
      }
    }';

    private const STATUS = 'mutation($token: String!) {
      buckarooPaymentTransactionStatus(input: {payment_token: $token}) {
        payment_status status_code order_number cart_id
        redirect_to_success_page redirect_to_cart awaiting_confirmation
      }
    }';

    public function testPlaceOrderSendsThePaymentToBuckarooAndReturnsTheRedirect(): void
    {
        $returnUrl = self::RETURN_URL . '?order={{order_number}}';
        $placed = $this->placeIdealOrder($returnUrl);

        $this->assertSame(BuckarooResponses::REDIRECT_URL, $placed['buckaroo_additional']['redirect']);
        $this->assertNotEmpty($placed['buckaroo_additional']['transaction_id']);
        $this->assertNotEmpty($placed['buckaroo_additional']['payment_token']);

        $this->assertCount(1, $this->buckaroo->requests);
        $request = $this->buckaroo->requests[0];
        $this->assertSame('ideal', $request['method']);
        $this->assertSame($placed['number'], (string)$request['data']['invoice']);
        $this->assertEqualsWithDelta(60.0, (float)$request['data']['amountDebit'], 0.001, '2 x 25 plus 2 x 5 flat rate');

        $order = $this->order($placed['number']);
        // Unpaid until Buckaroo pushes or the front end asks for the status
        $this->assertSame(Order::STATE_NEW, $order->getState());
        $payment = $this->payment($order);
        $this->assertSame($returnUrl, $payment->getAdditionalInformation(ReturnUrl::PAYMENT_KEY));
        $this->assertTrue((bool)$payment->getAdditionalInformation(ReturnUrl::GRAPHQL_ORDER_KEY));
    }

    public function testDeprecatedSetBuckarooReturnUrlIsUsedWhenPlaceOrderSendsNone(): void
    {
        $cartId = $this->prepareIdealCart();
        $data = $this->graphQlData(
            'mutation($cartId: String!, $url: String!) {
              setBuckarooReturnUrl(input: {cart_id: $cartId, return_url: $url}) { success }
            }',
            ['cartId' => $cartId, 'url' => self::RETURN_URL]
        );
        $this->assertTrue($data['setBuckarooReturnUrl']['success']);

        $this->buckaroo->willAnswer(fn(array $request) => BuckarooResponses::redirect($request, 'ideal'));
        $placed = $this->graphQlData(self::PLACE_ORDER, ['cartId' => $cartId])['placeOrder'];

        $order = $this->order($placed['orderV2']['number']);
        // As in 1.x, a URL without a query or placeholders gets the cart id appended
        $this->assertSame(
            self::RETURN_URL . '/' . rawurlencode($cartId),
            $this->payment($order)->getAdditionalInformation(ReturnUrl::PAYMENT_KEY)
        );
    }

    public function testReturnUrlOnAHostThatIsNotAllowedIsRefusedBeforeBuckarooIsCalled(): void
    {
        $cartId = $this->prepareIdealCart();

        $result = $this->graphQl(self::PLACE_ORDER, [
            'cartId' => $cartId,
            'returnUrl' => 'https://shop.example.org/checkout/result',
        ]);

        $this->assertSame(ErrorCode::VALIDATION, $this->errorCode($result), 'the return URL is refused');
        $this->assertSame([], $this->buckaroo->requests, 'nothing was sent to Buckaroo');
        $this->assertNull($result['data']['placeOrder']['orderV2'] ?? null, 'no order was placed');
    }

    public function testARefusedPaymentComesBackWithTheBuckarooCode(): void
    {
        $cartId = $this->prepareIdealCart();
        $this->buckaroo->willAnswer(fn(array $request) => BuckarooResponses::rejected($request, 'ideal'));

        $result = $this->graphQl(self::PLACE_ORDER, ['cartId' => $cartId, 'returnUrl' => self::RETURN_URL]);

        $this->assertNull($result['data']['placeOrder']['orderV2'] ?? null);
        $errors = $result['data']['placeOrder']['errors'];
        $this->assertSame(ErrorCode::PAYMENT_REJECTED, $errors[0]['code']);
        $this->assertStringNotContainsString('A server error stopped your order', $errors[0]['message']);
        // Magento 2.4.9 also returns a GraphQL error
        if (isset($result['errors'])) {
            $this->assertSame(ErrorCode::PAYMENT_REJECTED, $this->errorCode($result));
        }
    }

    public function testStatusOfAPaidOrderSendsTheShopperToTheSuccessPage(): void
    {
        $placed = $this->placeIdealOrder(self::RETURN_URL);
        $key = (string)$placed['buckaroo_additional']['transaction_id'];
        $this->statusClient->statuses[$key] = BuckarooResponses::status($key, 190, $placed['number']);

        $status = $this->graphQlData(
            self::STATUS,
            ['token' => $placed['buckaroo_additional']['payment_token']]
        )['buckarooPaymentTransactionStatus'];

        $this->assertSame([$key], $this->statusClient->asked);
        $this->assertSame('success', $status['payment_status']);
        $this->assertSame(190, $status['status_code']);
        $this->assertSame($placed['number'], $status['order_number']);
        $this->assertTrue($status['redirect_to_success_page']);
        $this->assertFalse($status['redirect_to_cart']);
        $this->assertFalse($status['awaiting_confirmation']);
        $this->assertNull($status['cart_id']);
    }

    public function testStatusOfAPendingOrderAsksTheFrontEndToWait(): void
    {
        $placed = $this->placeIdealOrder(self::RETURN_URL);
        $key = (string)$placed['buckaroo_additional']['transaction_id'];
        $this->statusClient->statuses[$key] = BuckarooResponses::status($key, 791, $placed['number']);

        $status = $this->graphQlData(
            self::STATUS,
            ['token' => $placed['buckaroo_additional']['payment_token']]
        )['buckarooPaymentTransactionStatus'];

        $this->assertSame('processing', $status['payment_status']);
        $this->assertTrue($status['awaiting_confirmation']);
        $this->assertFalse($status['redirect_to_success_page']);
        $this->assertFalse($status['redirect_to_cart']);
        $this->assertNull($status['order_number']);
    }

    public function testStatusOfACancelledPaymentCancelsTheOrderAndGivesBackACart(): void
    {
        $placed = $this->placeIdealOrder(self::RETURN_URL);
        $key = (string)$placed['buckaroo_additional']['transaction_id'];
        $this->statusClient->statuses[$key] = BuckarooResponses::status($key, 890, $placed['number']);

        $status = $this->graphQlData(
            self::STATUS,
            ['token' => $placed['buckaroo_additional']['payment_token']]
        )['buckarooPaymentTransactionStatus'];

        $this->assertSame('failed', $status['payment_status']);
        $this->assertTrue($status['redirect_to_cart']);
        $this->assertFalse($status['redirect_to_success_page']);
        $this->assertNotEmpty($status['cart_id']);
        $this->assertSame(Order::STATE_CANCELED, $this->order($placed['number'])->getState());

        $cart = $this->graphQlData(
            'query($cartId: String!) { cart(cart_id: $cartId) { total_quantity } }',
            ['cartId' => $status['cart_id']]
        );
        $this->assertEquals(2, $cart['cart']['total_quantity']);
    }

    public function testStatusOfAnUnknownPaymentTokenIsNotFound(): void
    {
        // Malformed, and well-formed but issued for no order
        foreach (['not-a-payment-token', str_repeat('ab', 32)] as $token) {
            $result = $this->graphQl(self::STATUS, ['token' => $token]);
            $this->assertSame(ErrorCode::NOT_FOUND, $this->errorCode($result), $token);
        }
        $this->assertSame([], $this->statusClient->asked);
    }

    /**
     * Select shipping and iDEAL on the fixture cart
     *
     * @return string Masked cart id
     */
    private function prepareIdealCart(): string
    {
        $cartId = $this->maskedId('mask');
        $this->selectFlatRate($cartId);
        $this->graphQlData(
            'mutation($cartId: String!) {
              setPaymentMethodOnCart(input: {cart_id: $cartId, payment_method: {code: "buckaroo_magento2_ideal"}}) {
                cart { id }
              }
            }',
            ['cartId' => $cartId]
        );
        return $cartId;
    }

    /**
     * Place the fixture cart with iDEAL; Buckaroo answers with a redirect
     *
     * @param string $returnUrl
     * @return array placeOrder.orderV2
     */
    private function placeIdealOrder(string $returnUrl): array
    {
        $cartId = $this->prepareIdealCart();
        $this->buckaroo->willAnswer(fn(array $request) => BuckarooResponses::redirect($request, 'ideal'));

        $data = $this->graphQlData(self::PLACE_ORDER, ['cartId' => $cartId, 'returnUrl' => $returnUrl]);
        $this->assertSame([], $data['placeOrder']['errors'] ?? []);
        return $data['placeOrder']['orderV2'];
    }

    private function order(string $incrementId): Order
    {
        return $this->objectManager->create(OrderFactory::class)->create()->loadByIncrementId($incrementId);
    }

    private function payment(Order $order): Payment
    {
        $payment = $order->getPayment();
        $this->assertInstanceOf(Payment::class, $payment);
        return $payment;
    }
}
