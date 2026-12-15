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
use Buckaroo\Magento2Graphql\Model\Error\PlaceOrderException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Payment;
use Magento\QuoteGraphQl\Model\Resolver\PlaceOrder;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class MapErrorCodesTest extends TestCase
{
    private const REFUSAL = 'An error occurred while processing the transaction: LocalDecline: Generic decline.';
    private const NOT_AVAILABLE = 'The requested Payment Method is not available.';
    private const IDIN = 'Please verify your age with iDIN before placing this order.';
    private const CORE_MESSAGE = 'Unable to place order: A server error stopped your order from being placed. '
        . 'Please try to place your order again';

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

    public function testAnIdinRefusalGetsItsCode(): void
    {
        $outcome = new GatewayOutcome();
        $outcome->recordFailure(ErrorCode::IDIN_REQUIRED);

        $result = $this->after($outcome, 'buckaroo_magento2_ideal', self::IDIN);

        $this->assertSame([['message' => self::IDIN, 'code' => ErrorCode::IDIN_REQUIRED]], $result['errors']);
    }

    public function testTheCoreErrorOfMagento249GetsTheCodeAndTheMessageOfTheCause(): void
    {
        $outcome = new GatewayOutcome();
        $outcome->recordFailure(ErrorCode::IDIN_REQUIRED);
        $coreError = $this->coreError('UNABLE_TO_PLACE_ORDER', new LocalizedException(__(self::IDIN)));

        $error = $this->around($outcome, 'buckaroo_magento2_ideal', $coreError);

        $this->assertInstanceOf(PlaceOrderException::class, $error);
        $this->assertSame(self::IDIN, $error->getMessage());
        $this->assertSame($coreError, $error->getPrevious());
        $this->assertSame(
            ['category' => 'graphql-input', 'error_code' => ErrorCode::IDIN_REQUIRED, 'code' => ErrorCode::IDIN_REQUIRED],
            $error->getExtensions()
        );
    }

    public function testAnUnavailableBuckarooMethodIsFoundInTheCauseOnMagento249(): void
    {
        $error = $this->around(
            new GatewayOutcome(),
            'buckaroo_magento2_paypal',
            $this->coreError('UNDEFINED', new LocalizedException(__(self::NOT_AVAILABLE)))
        );

        $this->assertSame(self::NOT_AVAILABLE, $error->getMessage());
        $this->assertSame(ErrorCode::METHOD_UNAVAILABLE, $error->getExtensions()['code']);
    }

    public function testAnUnknownFailureKeepsTheCoreMessageOnMagento249(): void
    {
        $outcome = new GatewayOutcome();
        $outcome->recordFailure(ErrorCode::UNKNOWN);

        $error = $this->around(
            $outcome,
            'buckaroo_magento2_ideal',
            $this->coreError('UNABLE_TO_PLACE_ORDER', new LocalizedException(__('Gateway secret 1234 failed')))
        );

        $this->assertSame(self::CORE_MESSAGE, $error->getMessage());
        $this->assertSame(ErrorCode::UNKNOWN, $error->getExtensions()['code']);
    }

    public function testTheMessageOfAnErrorFromOutsideMagentoIsNotShownOnMagento249(): void
    {
        $outcome = new GatewayOutcome();
        $outcome->recordFailure(ErrorCode::PAYMENT_REJECTED);

        $error = $this->around(
            $outcome,
            'buckaroo_magento2_ideal',
            $this->coreError('UNABLE_TO_PLACE_ORDER', new \RuntimeException('SQLSTATE[23000] sales_order'))
        );

        $this->assertSame(self::CORE_MESSAGE, $error->getMessage());
        $this->assertSame(ErrorCode::PAYMENT_REJECTED, $error->getExtensions()['code']);
    }

    public function testSpecificCoreErrorsOfMagento249AreThrownUnchanged(): void
    {
        $outcome = new GatewayOutcome();
        $outcome->recordFailure(ErrorCode::IDIN_REQUIRED);
        $coreError = $this->coreError('CART_NOT_FOUND', new LocalizedException(__('Could not find a cart')));

        $this->assertSame($coreError, $this->around($outcome, 'buckaroo_magento2_ideal', $coreError));
    }

    public function testOtherInputErrorsAreThrownUnchanged(): void
    {
        $inputError = new GraphQlInputException(__('Required parameter "cart_id" is missing'));

        $this->assertSame($inputError, $this->around(new GatewayOutcome(), 'checkmo', $inputError));
    }

    public function testAPlacedOrderIsReturnedUnchanged(): void
    {
        $plugin = new MapErrorCodes(
            new GatewayOutcome(),
            $this->createMock(MaskedQuoteIdToQuoteIdInterface::class),
            $this->createMock(CartRepositoryInterface::class)
        );
        $field = $this->createMock(Field::class);
        $info = $this->createMock(ResolveInfo::class);
        $args = ['input' => ['cart_id' => 'MASK']];

        $result = $plugin->aroundResolve(
            $this->createMock(PlaceOrder::class),
            function (...$received) use ($field, $info, $args) {
                $this->assertSame([$field, 'context', $info, ['v'], $args], $received);
                return ['orderV2' => ['number' => '1']];
            },
            $field,
            'context',
            $info,
            ['v'],
            $args
        );

        $this->assertSame(['orderV2' => ['number' => '1']], $result);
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

    /**
     * Magento 2.4.9's placeOrder error: a QuoteException around the formatted error around the cause
     */
    private function coreError(string $errorCode, \Exception $cause): GraphQlInputException
    {
        $formatted = new GraphQlInputException(__(self::CORE_MESSAGE), $cause);

        return new class (__(self::CORE_MESSAGE), $formatted, $errorCode) extends GraphQlInputException {
            private string $errorCode;

            public function __construct($phrase, \Exception $cause, string $errorCode)
            {
                $this->errorCode = $errorCode;
                parent::__construct($phrase, $cause);
            }

            public function getExtensions(): array
            {
                return ['category' => 'graphql-input', 'error_code' => $this->errorCode];
            }
        };
    }

    private function around(GatewayOutcome $outcome, string $method, GraphQlInputException $coreError): GraphQlInputException
    {
        try {
            $this->plugin($outcome, $method)->aroundResolve(
                $this->createMock(PlaceOrder::class),
                function () use ($coreError) {
                    throw $coreError;
                },
                $this->createMock(Field::class),
                null,
                $this->createMock(ResolveInfo::class),
                null,
                ['input' => ['cart_id' => 'MASK']]
            );
        } catch (GraphQlInputException $e) {
            return $e;
        }
        $this->fail('No error');
    }

    private function plugin(GatewayOutcome $outcome, string $method): MapErrorCodes
    {
        $masks = $this->createMock(MaskedQuoteIdToQuoteIdInterface::class);
        $masks->method('execute')->with('MASK')->willReturn(7);
        $payment = $this->createMock(Payment::class);
        $payment->method('getMethod')->willReturn($method);
        $quote = $this->createMock(Quote::class);
        $quote->method('getPayment')->willReturn($payment);
        $carts = $this->createMock(CartRepositoryInterface::class);
        $carts->method('get')->with(7)->willReturn($quote);

        return new MapErrorCodes($outcome, $masks, $carts);
    }

    private function after(GatewayOutcome $outcome, string $method, string $message, string $code = 'UNDEFINED'): array
    {
        return $this->plugin($outcome, $method)->afterResolve(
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
