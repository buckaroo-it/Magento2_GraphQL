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

namespace Buckaroo\Magento2Graphql\Test\Unit\Resolver;

use Buckaroo\Magento2\Helper\PaymentGroupTransaction;
use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Model\GroupTransaction;
use Buckaroo\Magento2\Model\PartialPayment\Instrument\Giftcard;
use Buckaroo\Magento2\Model\PartialPayment\Instrument\GiftcardFactory;
use Buckaroo\Magento2\Model\PartialPayment\Instrument\Voucher;
use Buckaroo\Magento2\Model\PartialPayment\Instrument\VoucherFactory;
use Buckaroo\Magento2Graphql\Model\Error\BuckarooErrorInterface;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\PartialPayment\Applier;
use Buckaroo\Magento2Graphql\Resolver\GiftcardTransactionListResolver;
use Buckaroo\Magento2Graphql\Resolver\GiftcardTransactionResolver;
use Buckaroo\Magento2Graphql\Resolver\VoucherTransactionResolver;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\GraphQl\Model\Query\ContextExtensionInterface;
use Magento\GraphQl\Model\Query\ContextInterface;
use Magento\Quote\Model\Quote;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * buckarooProcessGiftcardTransaction, buckarooProcessVoucherTransaction and getBuckarooGiftcardTransactions
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class PartialPaymentResolversTest extends TestCase
{
    /**
     * @var GetCartForUser|MockObject
     */
    private $getCartForUser;

    /**
     * @var Applier|MockObject
     */
    private $applier;

    /**
     * @var Quote|MockObject
     */
    private $quote;

    protected function setUp(): void
    {
        $this->getCartForUser = $this->createMock(GetCartForUser::class);
        $this->applier = $this->createMock(Applier::class);
        $this->quote = $this->getMockBuilder(Quote::class)->disableOriginalConstructor()
            ->onlyMethods([])->getMock();
        $this->quote->setData(['grand_total' => 50.0, 'reserved_order_id' => '300000900']);
    }

    public function testAGiftcardIsAppliedToTheCallersCartWithTrimmedValues(): void
    {
        $this->getCartForUser->expects($this->once())->method('execute')->with('masked', 7, 1)
            ->willReturn($this->quote);
        $giftcard = $this->createMock(Giftcard::class);
        $factory = $this->createMock(GiftcardFactory::class);
        $factory->expects($this->once())->method('create')
            ->with(['cardId' => 'fashioncheque', 'cardNumber' => '6000123', 'pin' => '1234'])
            ->willReturn($giftcard);
        $this->applier->expects($this->once())->method('apply')->with($this->quote, $giftcard)
            ->willReturn(['remainder_amount' => 40.0]);

        $this->assertSame(['remainder_amount' => 40.0], $this->resolve($this->giftcard($factory), ['input' => [
            'cart_id' => 'masked', 'giftcard_id' => ' fashioncheque ', 'card_number' => ' 6000123 ', 'card_pin' => '1234 ',
        ]]));
    }

    public function testEachGiftcardFieldIsRequiredBeforeTheCartIsLoaded(): void
    {
        $this->getCartForUser->expects($this->never())->method('execute');
        $this->applier->expects($this->never())->method('apply');
        $complete = ['cart_id' => 'masked', 'giftcard_id' => 'fashioncheque', 'card_number' => '6000123', 'card_pin' => '1234'];

        foreach (['giftcard_id', 'card_number', 'card_pin'] as $name) {
            foreach (['', '  ', null, 123] as $invalid) {
                $input = $complete;
                $input[$name] = $invalid;
                $this->assertErrorCode(ErrorCode::VALIDATION, function () use ($input) {
                    $this->resolve($this->giftcard($this->createMock(GiftcardFactory::class)), ['input' => $input]);
                });
            }
        }
    }

    public function testACartIdIsRequired(): void
    {
        $this->getCartForUser->expects($this->never())->method('execute');

        $this->assertErrorCode(ErrorCode::VALIDATION, function () {
            $this->resolve($this->voucher($this->createMock(VoucherFactory::class)), ['input' => ['voucher_code' => 'ABC']]);
        });
    }

    public function testAVoucherIsAppliedWithItsTrimmedCode(): void
    {
        $this->getCartForUser->method('execute')->willReturn($this->quote);
        $voucher = $this->createMock(Voucher::class);
        $factory = $this->createMock(VoucherFactory::class);
        $factory->expects($this->once())->method('create')->with(['code' => 'ABC-123'])->willReturn($voucher);
        $this->applier->expects($this->once())->method('apply')->with($this->quote, $voucher)->willReturn([]);

        $this->resolve($this->voucher($factory), ['input' => ['cart_id' => 'masked', 'voucher_code' => ' ABC-123 ']]);
    }

    public function testAnEmptyVoucherCodeIsRefused(): void
    {
        $this->getCartForUser->expects($this->never())->method('execute');

        $this->assertErrorCode(ErrorCode::VALIDATION, function () {
            $this->resolve(
                $this->voucher($this->createMock(VoucherFactory::class)),
                ['input' => ['cart_id' => 'masked', 'voucher_code' => ' ']]
            );
        });
    }

    public function testAnotherCallersCartIsNotFoundAndNothingIsApplied(): void
    {
        $this->getCartForUser->method('execute')->willThrowException(new NoSuchEntityException(__('No cart')));
        $this->applier->expects($this->never())->method('apply');

        $this->assertErrorCode(ErrorCode::NOT_FOUND, function () {
            $this->resolve(
                $this->voucher($this->createMock(VoucherFactory::class)),
                ['input' => ['cart_id' => 'masked', 'voucher_code' => 'ABC']]
            );
        });
    }

    public function testTheTransactionListShowsWhatIsPaidAndWhatIsLeft(): void
    {
        $this->getCartForUser->expects($this->once())->method('execute')->with('masked', 7, 1)
            ->willReturn($this->quote);
        $first = $this->createMock(GroupTransaction::class);
        $second = $this->createMock(GroupTransaction::class);
        $groupTransaction = $this->createMock(PaymentGroupTransaction::class);
        $groupTransaction->method('getGroupTransactionAmount')->with('300000900')->willReturn(15.0);
        $groupTransaction->method('getActiveItemsWithName')->with('300000900')->willReturn([$first, $second]);

        $result = $this->resolve(
            new GiftcardTransactionListResolver($this->getCartForUser, $groupTransaction, $this->errorMapper()),
            ['cart_id' => 'masked']
        );

        $this->assertSame(35.0, $result['remainder_amount']);
        $this->assertSame(15.0, $result['already_paid']);
        $this->assertSame([['model' => $first], ['model' => $second]], $result['transactions']);
        $this->assertSame($this->quote, $result['quote']);
    }

    public function testTheTransactionListNeedsACartId(): void
    {
        $this->getCartForUser->expects($this->never())->method('execute');

        $this->assertErrorCode(ErrorCode::VALIDATION, function () {
            $this->resolve(
                new GiftcardTransactionListResolver(
                    $this->getCartForUser,
                    $this->createMock(PaymentGroupTransaction::class),
                    $this->errorMapper()
                ),
                []
            );
        });
    }

    private function giftcard(GiftcardFactory $factory): GiftcardTransactionResolver
    {
        return new GiftcardTransactionResolver($this->getCartForUser, $factory, $this->applier, $this->errorMapper());
    }

    private function voucher(VoucherFactory $factory): VoucherTransactionResolver
    {
        return new VoucherTransactionResolver($this->getCartForUser, $factory, $this->applier, $this->errorMapper());
    }

    private function errorMapper(): ErrorMapper
    {
        return new ErrorMapper($this->createMock(Log::class));
    }

    /**
     * @param ResolverInterface $resolver
     * @param array $args
     * @return mixed
     */
    private function resolve(ResolverInterface $resolver, array $args)
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $extension = $this->createMock(ContextExtensionInterface::class);
        $extension->method('getStore')->willReturn($store);
        $context = $this->createMock(ContextInterface::class);
        $context->method('getExtensionAttributes')->willReturn($extension);
        $context->method('getUserId')->willReturn(7);

        return $resolver->resolve($this->createMock(Field::class), $context, $this->createMock(ResolveInfo::class), null, $args);
    }

    private function assertErrorCode(string $code, callable $call): void
    {
        try {
            $call();
        } catch (BuckarooErrorInterface $e) {
            $this->assertSame($code, $e->getErrorCode());
            return;
        }
        $this->fail('Expected error ' . $code);
    }
}
