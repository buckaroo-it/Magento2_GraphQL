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

namespace Buckaroo\Magento2Graphql\Test\Unit\Plugin\PlaceOrder;

use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\GatewayOutcome;
use Buckaroo\Magento2Graphql\Plugin\PlaceOrder\MapErrorCodes;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Payment;
use Magento\QuoteGraphQl\Model\Resolver\PlaceOrder;
use PHPUnit\Framework\TestCase;

class MapErrorCodesTest extends TestCase
{
    private const REFUSAL = 'An error occurred while processing the transaction: LocalDecline: Generic decline.';
    private const NOT_AVAILABLE = 'The requested Payment Method is not available.';

    public function testARecordedRejectionReplacesUndefined(): void
    {
        $outcome = new GatewayOutcome();
        $outcome->recordFailure(ErrorCode::PAYMENT_REJECTED);

        $result = $this->after($outcome, 'buckaroo_magento2_trustly', self::REFUSAL);

        $this->assertSame(
            [['message' => self::REFUSAL, 'code' => ErrorCode::PAYMENT_REJECTED]],
            $result['errors']
        );
    }

    public function testAnUnavailableBuckarooMethodGetsItsCode(): void
    {
        $result = $this->after(new GatewayOutcome(), 'buckaroo_magento2_paypal', self::NOT_AVAILABLE);

        $this->assertSame(ErrorCode::METHOD_UNAVAILABLE, $result['errors'][0]['code']);
    }

    public function testOtherMethodsKeepTheCoreCode(): void
    {
        $result = $this->after(new GatewayOutcome(), 'checkmo', self::NOT_AVAILABLE);

        $this->assertSame('UNDEFINED', $result['errors'][0]['code']);
    }

    public function testSpecificCoreCodesAreKept(): void
    {
        $outcome = new GatewayOutcome();
        $outcome->recordFailure(ErrorCode::UNKNOWN);

        $result = $this->after(
            $outcome,
            'buckaroo_magento2_ideal',
            'Guest email for cart is missing.',
            'GUEST_EMAIL_MISSING'
        );

        $this->assertSame('GUEST_EMAIL_MISSING', $result['errors'][0]['code']);
    }

    public function testASuccessfulResultIsUntouched(): void
    {
        $result = ['orderV2' => ['number' => '1'], 'errors' => []];
        $plugin = new MapErrorCodes(
            new GatewayOutcome(),
            $this->createMock(MaskedQuoteIdToQuoteIdInterface::class),
            $this->createMock(CartRepositoryInterface::class)
        );

        $this->assertSame($result, $plugin->afterResolve(
            $this->createMock(PlaceOrder::class),
            $result,
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class)
        ));
    }

    public function testEveryPlaceOrderStartsWithoutAnOutcome(): void
    {
        $outcome = new GatewayOutcome();
        $outcome->recordFailure(ErrorCode::PAYMENT_REJECTED);
        $plugin = new MapErrorCodes(
            $outcome,
            $this->createMock(MaskedQuoteIdToQuoteIdInterface::class),
            $this->createMock(CartRepositoryInterface::class)
        );

        $plugin->beforeResolve($this->createMock(PlaceOrder::class));

        $this->assertNull($outcome->getErrorCode());
    }

    private function after(GatewayOutcome $outcome, string $method, string $message, string $code = 'UNDEFINED'): array
    {
        $masks = $this->createMock(MaskedQuoteIdToQuoteIdInterface::class);
        $masks->method('execute')->with('MASK')->willReturn(7);
        $payment = $this->createMock(Payment::class);
        $payment->method('getMethod')->willReturn($method);
        $quote = $this->createMock(Quote::class);
        $quote->method('getPayment')->willReturn($payment);
        $carts = $this->createMock(CartRepositoryInterface::class);
        $carts->method('get')->with(7)->willReturn($quote);

        return (new MapErrorCodes($outcome, $masks, $carts))->afterResolve(
            $this->createMock(PlaceOrder::class),
            ['errors' => [['message' => $message, 'code' => $code]]],
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            null,
            ['input' => ['cart_id' => 'MASK']]
        );
    }
}
