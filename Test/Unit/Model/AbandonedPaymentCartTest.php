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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model;

use Buckaroo\Magento2\Helper\PaymentGroupTransaction;
use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Model\ConfigProvider\Account;
use Buckaroo\Magento2\Model\Giftcard\Remove as GiftcardRemove;
use Buckaroo\Magento2\Model\Method\BuckarooAdapter;
use Buckaroo\Magento2\Service\Order\CancelGuard;
use Buckaroo\Magento2Graphql\Model\AbandonedPaymentCart;
use Buckaroo\Magento2Graphql\Model\CartRestorer;
use Buckaroo\Magento2Graphql\Model\Error\BuckarooErrorInterface;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\UnpaidPaymentCheck;
use Magento\Framework\DataObject;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Payment as QuotePayment;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class AbandonedPaymentCartTest extends TestCase
{
    /**
     * @var CartRestorer|MockObject
     */
    private $cartRestorer;

    /**
     * @var CartRepositoryInterface|MockObject
     */
    private $cartRepository;

    /**
     * @var Account|MockObject
     */
    private $account;

    /**
     * @var PaymentGroupTransaction|MockObject
     */
    private $groupTransaction;

    /**
     * @var GiftcardRemove|MockObject
     */
    private $giftcardRemove;

    /**
     * @var QuotePayment|MockObject
     */
    private $quotePayment;

    /**
     * @var array
     */
    private array $quotePaymentInfo = [];

    /**
     * @var UnpaidPaymentCheck|MockObject
     */
    private $unpaidCheck;

    /**
     * @var CancelGuard|MockObject
     */
    private $cancelGuard;

    /**
     * @var bool
     */
    private bool $quoteActive = false;

    /**
     * @var Order|null The order as read again under the order lock; the order itself when null
     */
    private ?Order $lockedOrder = null;

    /**
     * @var DataObject[] The order's paid giftcard and voucher transactions
     */
    private array $partialPayments = [];

    /**
     * @var int|null The unpaid Buckaroo status, null when Buckaroo does not report the payment unpaid
     */
    private ?int $status = 791;

    protected function setUp(): void
    {
        $this->cartRestorer = $this->createMock(CartRestorer::class);
        $this->cartRepository = $this->createMock(CartRepositoryInterface::class);
        $this->account = $this->createMock(Account::class);
        $this->account->method('getCartKeepAlive')->willReturn('1');
        $this->groupTransaction = $this->createMock(PaymentGroupTransaction::class);
        $this->groupTransaction->method('getGroupTransactionItems')->with('300000900')
            ->willReturnCallback(fn() => $this->partialPayments);
        $this->giftcardRemove = $this->createMock(GiftcardRemove::class);

        $this->quotePayment = $this->createMock(QuotePayment::class);
        $this->quotePayment->method('setAdditionalInformation')->willReturnCallback(function ($key, $value) {
            $this->quotePaymentInfo[$key] = $value;
            return $this->quotePayment;
        });
        $this->quotePayment->method('getAdditionalInformation')
            ->willReturnCallback(fn($key) => $this->quotePaymentInfo[$key] ?? null);
        $quote = $this->createMock(Quote::class);
        $quote->method('getPayment')->willReturn($this->quotePayment);
        $quote->method('getIsActive')->willReturnCallback(fn() => $this->quoteActive);
        $this->cartRepository->method('get')->with(7)->willReturn($quote);

        $this->unpaidCheck = $this->createMock(UnpaidPaymentCheck::class);
        $this->unpaidCheck->method('getUnpaidStatus')->willReturnCallback(fn() => $this->status);
        $this->unpaidCheck->method('isFinal')
            ->willReturnCallback(fn(int $code) => in_array($code, [0, 490, 491, 492, 690, 890, 891], true));
        $this->cancelGuard = $this->createMock(CancelGuard::class);
        $this->cancelGuard->method('runLocked')
            ->willReturnCallback(fn(...$args) => $args[2]($this->lockedOrder));
    }


    public function testThePendingOrderOfALeftPaymentPageGivesItsCartBack(): void
    {
        $order = $this->order(Order::STATE_NEW);
        $this->cartRestorer->expects($this->once())->method('restore')->with($order)->willReturn('MASKED');
        $this->cartRepository->expects($this->once())->method('save');

        $this->assertSame('MASKED', $this->service()->restore($order));
        $this->assertSame(['buckaroo_cancel_order_id' => 42], $this->quotePaymentInfo);
    }

    public function testThePaymentAttemptLimitCarriesOverToTheCart(): void
    {
        $order = $this->order(Order::STATE_NEW, true, [BuckarooAdapter::PAYMENT_ATTEMPTS_REACHED_MESSAGE => 'limit']);
        $this->cartRestorer->method('restore')->willReturn('MASKED');

        $this->service()->restore($order);

        $this->assertSame([
            'buckaroo_cancel_order_id' => 42,
            'buckaroo_spam_limit_reached_buckaroo_magento2_ideal' => true,
        ], $this->quotePaymentInfo);
    }

    public function testTheGiftcardsAlreadyPaidAreGivenBack(): void
    {
        $order = $this->order(Order::STATE_NEW);
        $this->status = 890;
        $this->cartRestorer->method('restore')->willReturn('MASKED');
        $this->partialPayments = [
            new DataObject(['transaction_id' => 'GC1']),
            new DataObject(['transaction_id' => 'GC2']),
        ];
        $removed = [];
        $this->giftcardRemove->expects($this->exactly(2))->method('remove')
            ->willReturnCallback(function ($transactionId, $incrementId) use (&$removed) {
                $removed[] = $transactionId . '@' . $incrementId;
            });

        $this->assertSame('MASKED', $this->service()->restore($order));
        $this->assertSame(['GC1@300000900', 'GC2@300000900'], $removed);
    }

    public function testAGiftcardThatCouldNotBeGivenBackAsksForARetry(): void
    {
        $this->status = 890;
        $this->cartRestorer->method('restore')->willReturn('MASKED');
        $this->partialPayments = [
            new DataObject(['transaction_id' => 'GC1']),
            new DataObject(['transaction_id' => 'GC2']),
        ];
        $removed = [];
        $this->giftcardRemove->expects($this->exactly(2))->method('remove')
            ->willReturnCallback(function ($transactionId) use (&$removed) {
                if ($transactionId === 'GC1') {
                    throw new \RuntimeException('Buckaroo refused the refund');
                }
                $removed[] = $transactionId;
            });

        try {
            $this->service()->restore($this->order(Order::STATE_NEW));
            $this->fail('The cart was given back as if every giftcard was returned');
        } catch (BuckarooErrorInterface $e) {
            $this->assertSame(ErrorCode::CART_NOT_RESTORABLE, $e->getErrorCode());
            $this->assertStringContainsString('Try again', $e->getMessage());
        }
        $this->assertSame(['GC2'], $removed);
        $this->assertSame(42, $this->quotePaymentInfo['buckaroo_cancel_order_id']);
    }

    public function testThePartialPaymentsStayWhileTheBankPaymentCanStillBeCompleted(): void
    {
        $this->partialPayments = [new DataObject(['transaction_id' => 'GC1'])];
        $this->cartRestorer->expects($this->never())->method('restore');
        $this->giftcardRemove->expects($this->never())->method('remove');

        try {
            $this->service()->restore($this->order(Order::STATE_NEW));
            $this->fail('A cart was given back');
        } catch (BuckarooErrorInterface $e) {
            $this->assertSame(ErrorCode::CART_NOT_RESTORABLE, $e->getErrorCode());
            $this->assertStringContainsString('still open at the bank', $e->getMessage());
        }
    }

    public function testARetryGivesBackTheGiftcardsAnInterruptedCallLeft(): void
    {
        $this->quoteActive = true;
        $this->status = 890;
        $this->partialPayments = [new DataObject(['transaction_id' => 'GC1'])];
        $this->cartRestorer->method('restore')->willReturn('MASKED');
        $this->giftcardRemove->expects($this->once())->method('remove')->with('GC1', '300000900');

        $this->assertSame('MASKED', $this->service()->restore($this->order(Order::STATE_NEW)));
        $this->assertSame(42, $this->quotePaymentInfo['buckaroo_cancel_order_id']);
    }

    public function testACartReopenedByAnInterruptedCallIsStillLinked(): void
    {
        $this->quoteActive = true;
        $this->cartRestorer->method('restore')->willReturn('MASKED');
        $this->cartRepository->expects($this->once())->method('save');

        $this->assertSame('MASKED', $this->service()->restore($this->order(Order::STATE_NEW)));
        $this->assertSame(42, $this->quotePaymentInfo['buckaroo_cancel_order_id']);
    }

    public function testACancelledOrderGetsItsCartBackWithoutLinkingIt(): void
    {
        $order = $this->order(Order::STATE_CANCELED);
        $this->cartRestorer->method('restore')->willReturn('MASKED');
        $this->cartRepository->expects($this->never())->method('save');
        $this->giftcardRemove->expects($this->never())->method('remove');

        $this->assertSame('MASKED', $this->service()->restore($order));
    }

    public function testACancelledOrderGivesBackTheGiftcardsAFailedCallLeft(): void
    {
        $this->status = 890;
        $this->partialPayments = [new DataObject(['transaction_id' => 'GC1'])];
        $this->cartRestorer->method('restore')->willReturn('MASKED');
        $this->cartRepository->expects($this->never())->method('save');
        $this->giftcardRemove->expects($this->once())->method('remove')->with('GC1', '300000900');

        $this->assertSame('MASKED', $this->service()->restore($this->order(Order::STATE_CANCELED)));
    }

    public function testACancelledOrderAsksForARetryWhenAGiftcardIsNotGivenBack(): void
    {
        $this->status = 890;
        $this->partialPayments = [new DataObject(['transaction_id' => 'GC1'])];
        $this->cartRestorer->method('restore')->willReturn('MASKED');
        $this->giftcardRemove->method('remove')->willThrowException(new \RuntimeException('refused'));

        try {
            $this->service()->restore($this->order(Order::STATE_CANCELED));
            $this->fail('The cart was given back as if every giftcard was returned');
        } catch (BuckarooErrorInterface $e) {
            $this->assertSame(ErrorCode::CART_NOT_RESTORABLE, $e->getErrorCode());
            $this->assertStringContainsString('Try again', $e->getMessage());
        }
    }

    /**
     * @dataProvider notRestorableProvider
     */
    #[DataProvider('notRestorableProvider')]
    public function testNoCartForAnOrderThatIsPaidOrKeepsItsCart(
        string $state,
        bool $redirect,
        string $method,
        string $keepAlive
    ): void {
        $this->account = $this->createMock(Account::class);
        $this->account->method('getCartKeepAlive')->willReturn($keepAlive);
        $this->cartRestorer->expects($this->never())->method('restore');

        $this->assertNotRestorable($this->order($state, $redirect, [], $method));
    }

    public static function notRestorableProvider(): array
    {
        return [
            'paid'              => [Order::STATE_PROCESSING, true, 'buckaroo_magento2_ideal', '1'],
            'awaiting transfer' => [Order::STATE_PENDING_PAYMENT, true, 'buckaroo_magento2_ideal', '1'],
            'no redirect'       => [Order::STATE_NEW, false, 'buckaroo_magento2_transfer', '1'],
            'other provider'    => [Order::STATE_NEW, true, 'checkmo', '1'],
            'keep alive off'    => [Order::STATE_NEW, true, 'buckaroo_magento2_ideal', '0'],
        ];
    }

    public function testNoCartWhenBuckarooDoesNotReportThePaymentUnpaid(): void
    {
        $this->status = null;
        $this->partialPayments = [new DataObject(['transaction_id' => 'GC1'])];
        $this->cartRestorer->expects($this->never())->method('restore');
        $this->giftcardRemove->expects($this->never())->method('remove');

        $this->assertNotRestorable($this->order(Order::STATE_NEW));
    }

    public function testNoCartWhenTheOrderWasPaidBeforeTheLockWasTaken(): void
    {
        $order = $this->order(Order::STATE_NEW);
        $this->lockedOrder = $this->order(Order::STATE_PROCESSING);
        $this->cartRestorer->expects($this->never())->method('restore');
        $this->giftcardRemove->expects($this->never())->method('remove');

        $this->assertNotRestorable($order);
    }

    public function testNoCartWhenTheLockedOrderMayNotBeCancelled(): void
    {
        $this->cancelGuard->method('getCancelBlocker')->willReturn('the order is paid');
        $this->cartRestorer->expects($this->never())->method('restore');

        $this->assertNotRestorable($this->order(Order::STATE_NEW));
    }

    public function testNoCartWhenTheOrderLockIsNotAcquired(): void
    {
        $this->cancelGuard = $this->createMock(CancelGuard::class);
        $this->cancelGuard->method('runLocked')->willReturn(null);
        $this->cartRestorer->expects($this->never())->method('restore');

        $this->assertNotRestorable($this->order(Order::STATE_NEW));
    }

    public function testARepeatedCallReturnsTheSameCartWithoutGivingBackTheGiftcardsAgain(): void
    {
        $this->quoteActive = true;
        $this->status = 890;
        $this->quotePaymentInfo = ['buckaroo_cancel_order_id' => 42];
        // Given back by the first call, so no longer among the paid transactions
        $this->partialPayments = [];
        $this->cartRestorer->method('restore')->willReturn('MASKED');
        $this->giftcardRemove->expects($this->never())->method('remove');
        $this->cartRepository->expects($this->never())->method('save');

        $this->assertSame('MASKED', $this->service()->restore($this->order(Order::STATE_NEW)));
    }

    public function testACancelledOrderKeepsItsGiftcardsWhileTheBankPaymentIsOpen(): void
    {
        $this->partialPayments = [new DataObject(['transaction_id' => 'GC1'])];
        $this->cartRestorer->method('restore')->willReturn('MASKED');
        $this->giftcardRemove->expects($this->never())->method('remove');

        $this->assertSame('MASKED', $this->service()->restore($this->order(Order::STATE_CANCELED)));
    }

    public function testAnOrderCancelledWhileWaitingForTheLockGetsItsCartBack(): void
    {
        $order = $this->order(Order::STATE_NEW);
        $this->lockedOrder = $this->order(Order::STATE_CANCELED);
        $this->partialPayments = [new DataObject(['transaction_id' => 'GC1'])];
        $this->cartRestorer->method('restore')->with($this->lockedOrder)->willReturn('MASKED');
        $this->giftcardRemove->expects($this->never())->method('remove');
        $this->cartRepository->expects($this->never())->method('save');

        $this->assertSame('MASKED', $this->service()->restore($order));
    }

    public function testACartThatGaveWayTellsTheShopperToStartANewCart(): void
    {
        $this->cartRestorer->method('restore')->willReturn(null);

        try {
            $this->service()->restore($this->order(Order::STATE_NEW));
            $this->fail('A cart was given back');
        } catch (BuckarooErrorInterface $e) {
            $this->assertSame(ErrorCode::CART_NOT_RESTORABLE, $e->getErrorCode());
            $this->assertStringContainsString('Start a new cart', $e->getMessage());
        }
    }

    public function testNoCartWhenTheCartCannotBeReopened(): void
    {
        $this->cartRestorer->method('restore')->willReturn(null);
        $this->cartRepository->expects($this->never())->method('save');

        $this->assertNotRestorable($this->order(Order::STATE_NEW));
    }

    public function testNoCartWhenACancelledOrderHasNoCartLeft(): void
    {
        $this->cartRestorer->method('restore')->willReturn(null);

        $this->assertNotRestorable($this->order(Order::STATE_CANCELED));
    }

    private function assertNotRestorable(Order $order): void
    {
        try {
            $this->service()->restore($order);
            $this->fail('A cart was given back');
        } catch (BuckarooErrorInterface $e) {
            $this->assertSame(ErrorCode::CART_NOT_RESTORABLE, $e->getErrorCode());
        }
    }

    private function service(): AbandonedPaymentCart
    {
        return new AbandonedPaymentCart(
            $this->cartRestorer,
            $this->cartRepository,
            $this->account,
            $this->groupTransaction,
            $this->giftcardRemove,
            $this->unpaidCheck,
            $this->cancelGuard,
            new ErrorMapper($this->createMock(Log::class)),
            $this->createMock(Log::class)
        );
    }

    /**
     * @param string $state
     * @param bool $redirect
     * @param array $paymentInfo
     * @param string $method
     * @return Order&MockObject
     */
    private function order(
        string $state,
        bool $redirect = true,
        array $paymentInfo = [],
        string $method = 'buckaroo_magento2_ideal'
    ): Order {
        $methodInstance = $this->createMock(BuckarooAdapter::class);
        $methodInstance->usesRedirect = $redirect;

        $payment = $this->createMock(Payment::class);
        $payment->method('getMethod')->willReturn($method);
        $payment->method('getMethodInstance')->willReturn($methodInstance);
        $payment->method('getAdditionalInformation')->willReturnCallback(function ($key) use ($paymentInfo) {
            return $paymentInfo[$key] ?? null;
        });

        $order = $this->createMock(Order::class);
        $order->method('getState')->willReturn($state);
        $order->method('getPayment')->willReturn($payment);
        $order->method('getId')->willReturn(42);
        $order->method('getQuoteId')->willReturn(7);
        $order->method('getStoreId')->willReturn(1);
        $order->method('getIncrementId')->willReturn('300000900');
        $this->lockedOrder ??= $order;

        return $order;
    }
}
