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

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Service\Sales\Quote\Recreate;
use Buckaroo\Magento2Graphql\Model\CartRestorer;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteIdMask;
use Magento\Quote\Model\QuoteIdMaskFactory;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use Magento\Quote\Model\ResourceModel\Quote\QuoteIdMask as QuoteIdMaskResource;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class CartRestorerTest extends TestCase
{
    /**
     * @var CartRepositoryInterface|MockObject
     */
    private $cartRepository;

    /**
     * @var Recreate|MockObject
     */
    private $recreate;

    /**
     * @var QuoteIdToMaskedQuoteIdInterface|MockObject
     */
    private $toMasked;

    /**
     * @var QuoteIdMaskFactory|MockObject
     */
    private $maskFactory;

    protected function setUp(): void
    {
        $this->cartRepository = $this->createMock(CartRepositoryInterface::class);
        $this->recreate = $this->createMock(Recreate::class);
        $this->toMasked = $this->createMock(QuoteIdToMaskedQuoteIdInterface::class);
        $this->toMasked->method('execute')->willReturn('MASKED');
        $this->maskFactory = $this->createMock(QuoteIdMaskFactory::class);
    }

    public function testReopensTheGuestCartOfTheOrder(): void
    {
        $quote = $this->quote(7, false, '300000784', 0);
        $this->cartRepository->method('get')->with(7)->willReturn($quote);
        $this->recreate->expects($this->once())->method('recreate')->with($quote);
        $this->cartRepository->expects($this->once())->method('save')->with($quote);

        $this->assertSame('MASKED', $this->restorer()->restore($this->order(7, '300000784', 0)));
    }

    public function testAnActiveCartIsReturnedAsItIs(): void
    {
        $this->cartRepository->method('get')->willReturn($this->quote(7, true, null, 0));
        $this->recreate->expects($this->never())->method('recreate');
        $this->cartRepository->expects($this->never())->method('save');

        $this->assertSame('MASKED', $this->restorer()->restore($this->order(7, '300000784', 0)));
    }

    public function testACartPlacedAgainIsNotReopened(): void
    {
        $this->cartRepository->method('get')->willReturn($this->quote(7, false, '300000786', 0));
        $this->recreate->expects($this->never())->method('recreate');

        $this->assertNull($this->restorer()->restore($this->order(7, '300000784', 0)));
    }

    public function testACartOfAnotherOwnerIsNotReturned(): void
    {
        $this->cartRepository->method('get')->willReturn($this->quote(7, true, null, 5));

        $this->assertNull($this->restorer()->restore($this->order(7, '300000784', 6)));
    }

    public function testAMissingCartReturnsNull(): void
    {
        $this->cartRepository->method('get')->willThrowException(new NoSuchEntityException());

        $this->assertNull($this->restorer()->restore($this->order(7, '300000784', 0)));
    }

    public function testAnEmptyCustomerCartGivesWay(): void
    {
        $quote = $this->quote(7, false, '300000788', 5);
        $empty = $this->quote(8, true, null, 5, 0);
        $empty->expects($this->once())->method('setIsActive')->with(false);
        $this->cartRepository->method('get')->willReturn($quote);
        $this->cartRepository->method('getActiveForCustomer')->with(5)->willReturn($empty);
        $this->cartRepository->expects($this->exactly(2))->method('save');
        $this->recreate->expects($this->once())->method('recreate')->with($quote);

        $this->assertSame('MASKED', $this->restorer()->restore($this->order(7, '300000788', 5)));
    }

    public function testAFilledCustomerCartIsKept(): void
    {
        $this->cartRepository->method('get')->willReturn($this->quote(7, false, '300000788', 5));
        $this->cartRepository->method('getActiveForCustomer')->willReturn($this->quote(8, true, null, 5, 2));
        $this->recreate->expects($this->never())->method('recreate');
        $this->cartRepository->expects($this->never())->method('save');

        $this->assertNull($this->restorer()->restore($this->order(7, '300000788', 5)));
    }

    public function testCreatesAMaskWhenTheCartHasNone(): void
    {
        $this->toMasked = $this->createMock(QuoteIdToMaskedQuoteIdInterface::class);
        $this->toMasked->method('execute')->willReturn('');
        $mask = $this->getMockBuilder(QuoteIdMask::class)
            ->disableOriginalConstructor()
            ->addMethods(['setQuoteId', 'getMaskedId'])
            ->getMock();
        $mask->expects($this->once())->method('setQuoteId')->with(7);
        $mask->method('getMaskedId')->willReturn('NEWMASK');
        $this->maskFactory->method('create')->willReturn($mask);
        $this->cartRepository->method('get')->willReturn($this->quote(7, true, null, 5));

        $this->assertSame('NEWMASK', $this->restorer()->restore($this->order(7, '300000784', 5)));
    }

    private function restorer(): CartRestorer
    {
        return new CartRestorer(
            $this->cartRepository,
            $this->recreate,
            $this->toMasked,
            $this->maskFactory,
            $this->createMock(QuoteIdMaskResource::class),
            $this->createMock(Log::class)
        );
    }

    /**
     * @return Quote|MockObject
     */
    private function quote(int $id, bool $active, ?string $reserved, int $customerId, int $items = 1)
    {
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->addMethods(['getCustomerId'])
            ->onlyMethods([
                'getId', 'getIsActive', 'setIsActive', 'collectTotals',
                'getReservedOrderId', 'getItemsCount',
            ])
            ->getMock();
        $quote->method('getId')->willReturn($id);
        $quote->method('getIsActive')->willReturn($active);
        $quote->method('getReservedOrderId')->willReturn($reserved);
        $quote->method('getCustomerId')->willReturn($customerId ?: null);
        $quote->method('getItemsCount')->willReturn($items);

        return $quote;
    }

    private function order(int $quoteId, string $incrementId, int $customerId): Order
    {
        $order = $this->createMock(Order::class);
        $order->method('getQuoteId')->willReturn($quoteId);
        $order->method('getIncrementId')->willReturn($incrementId);
        $order->method('getCustomerId')->willReturn($customerId ?: null);

        return $order;
    }
}
