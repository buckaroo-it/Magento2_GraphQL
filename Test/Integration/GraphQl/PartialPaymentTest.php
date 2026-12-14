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
use Magento\Quote\Test\Fixture\AddProductToCart;
use Magento\Quote\Test\Fixture\GuestCart;
use Magento\Quote\Test\Fixture\QuoteIdMask;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;

/**
 * buckarooProcessGiftcardTransaction, buckarooProcessVoucherTransaction and getBuckarooGiftcardTransactions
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
class PartialPaymentTest extends GraphQlTestCase
{
    private const GIFTCARD = 'mutation($cartId: String!, $card: String!, $number: String!, $pin: String!) {
      buckarooProcessGiftcardTransaction(input: {cart_id: $cartId, giftcard_id: $card, card_number: $number, card_pin: $pin}) {
        remainder_amount already_paid
        transaction { amount currency name transaction_id }
        available_payment_methods { code title }
      }
    }';

    private const VOUCHER = 'mutation($cartId: String!, $code: String!) {
      buckarooProcessVoucherTransaction(input: {cart_id: $cartId, voucher_code: $code}) {
        remainder_amount already_paid
        transaction { amount currency transaction_id }
      }
    }';

    protected function config(): array
    {
        return parent::config() + [
            'payment/buckaroo_magento2_giftcards/active' => '1',
            'payment/buckaroo_magento2_giftcards/allowspecific' => '0',
            'payment/buckaroo_magento2_giftcards/allowed_giftcards' => 'boekenbon',
            'payment/buckaroo_magento2_voucher/active' => '1',
            'payment/buckaroo_magento2_voucher/allowspecific' => '0',
        ];
    }

    public function testGiftcardPaysPartOfTheCartAndIsListed(): void
    {
        $cartId = $this->prepareCart();
        $this->buckaroo->willAnswer(fn(array $request) => BuckarooResponses::partialPayment($request, 'boekenbon', 20, 40));

        $result = $this->graphQlData(self::GIFTCARD, [
            'cartId' => $cartId,
            'card' => 'boekenbon',
            'number' => '0000000000000000001',
            'pin' => '1234',
        ])['buckarooProcessGiftcardTransaction'];

        $this->assertCount(1, $this->buckaroo->requests);
        $this->assertSame('giftcards', $this->buckaroo->requests[0]['method']);
        $this->assertEquals(40, $result['remainder_amount']);
        $this->assertEquals(20, $result['already_paid']);
        $this->assertEquals(20, $result['transaction']['amount']);
        $this->assertSame('EUR', $result['transaction']['currency']);
        $this->assertNotEmpty($result['transaction']['transaction_id']);
        $this->assertNotEmpty($result['available_payment_methods'], 'methods to pay the rest with');

        $list = $this->graphQlData(
            'query($cartId: String!) {
              getBuckarooGiftcardTransactions(cart_id: $cartId) {
                remainder_amount already_paid
                transactions { amount transaction_id }
              }
            }',
            ['cartId' => $cartId]
        )['getBuckarooGiftcardTransactions'];

        $this->assertEquals(20, $list['already_paid']);
        $this->assertEquals(40, $list['remainder_amount']);
        $this->assertSame(
            [$result['transaction']['transaction_id']],
            array_column($list['transactions'], 'transaction_id')
        );

        $cart = $this->graphQlData(
            'query($cartId: String!) {
              cart(cart_id: $cartId) {
                prices { buckaroo_already_paid { value } buckaroo_remaining_amount { value } }
              }
            }',
            ['cartId' => $cartId]
        );
        $this->assertEquals(20, $cart['cart']['prices']['buckaroo_already_paid']['value']);
        $this->assertEquals(40, $cart['cart']['prices']['buckaroo_remaining_amount']['value']);
    }

    public function testGiftcardThatTheStoreDoesNotAcceptIsRefusedWithoutCallingBuckaroo(): void
    {
        $result = $this->graphQl(self::GIFTCARD, [
            'cartId' => $this->prepareCart(),
            'card' => 'fashioncheque',
            'number' => '0000000000000000001',
            'pin' => '1234',
        ]);

        $this->assertSame(ErrorCode::PAYMENT_REJECTED, $this->errorCode($result));
        $this->assertSame([], $this->buckaroo->requests);
    }

    public function testVoucherPaysPartOfTheCart(): void
    {
        $cartId = $this->prepareCart();
        $this->buckaroo->willAnswer(
            fn(array $request) => BuckarooResponses::partialPayment($request, 'buckaroovoucher', 10, 50)
        );

        $result = $this->graphQlData(self::VOUCHER, ['cartId' => $cartId, 'code' => 'VOUCHER10'])
            ['buckarooProcessVoucherTransaction'];

        $this->assertCount(1, $this->buckaroo->requests);
        $this->assertSame('VOUCHER10', $this->buckaroo->requests[0]['data']['vouchercode']);
        $this->assertEquals(50, $result['remainder_amount']);
        $this->assertEquals(10, $result['already_paid']);
        $this->assertEquals(10, $result['transaction']['amount']);
    }

    public function testVoucherThatBuckarooDeclinesIsReportedAndPaysNothing(): void
    {
        $cartId = $this->prepareCart();
        $this->buckaroo->willAnswer(fn(array $request) => BuckarooResponses::rejected($request, 'buckaroovoucher'));

        $result = $this->graphQl(self::VOUCHER, ['cartId' => $cartId, 'code' => 'UNKNOWN']);

        // A decline, not a failure to process Buckaroo's answer (that would be BUCKAROO_UNKNOWN)
        $this->assertSame(ErrorCode::PAYMENT_REJECTED, $this->errorCode($result));
        $this->assertCount(1, $this->buckaroo->requests);

        $list = $this->graphQlData(
            'query($cartId: String!) {
              getBuckarooGiftcardTransactions(cart_id: $cartId) { already_paid transactions { transaction_id } }
            }',
            ['cartId' => $cartId]
        )['getBuckarooGiftcardTransactions'];
        $this->assertEquals(0, $list['already_paid']);
        $this->assertSame([], $list['transactions'] ?? []);
    }

    /**
     * Select shipping on the fixture cart so its total is known (2 x 25 plus 2 x 5 flat rate)
     *
     * @return string Masked cart id
     */
    private function prepareCart(): string
    {
        $cartId = $this->maskedId('mask');
        $this->selectFlatRate($cartId);
        return $cartId;
    }
}
