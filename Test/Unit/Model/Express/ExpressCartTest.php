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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model\Express;

use Buckaroo\Magento2Graphql\Model\Express\ExpressCart;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\GuestCartManagementInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\QuoteIdMask;
use Magento\Quote\Model\QuoteIdMaskFactory;
use Magento\Quote\Model\ResourceModel\Quote\QuoteIdMask as QuoteIdMaskResource;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ExpressCartTest extends TestCase
{
    /**
     * @var QuoteIdMask
     */
    private $mask;

    /**
     * @var GuestCartManagementInterface|MockObject
     */
    private $guestCartManagement;

    /**
     * @var CartRepositoryInterface|MockObject
     */
    private $cartRepository;

    /**
     * @var AdapterInterface|MockObject
     */
    private $connection;

    /**
     * @var Select|MockObject
     */
    private $select;

    /**
     * @var Quote|MockObject
     */
    private $quote;

    protected function setUp(): void
    {
        $this->guestCartManagement = $this->createMock(GuestCartManagementInterface::class);
        $this->cartRepository = $this->createMock(CartRepositoryInterface::class);
        $this->connection = $this->createMock(AdapterInterface::class);
        $this->select = $this->createMock(Select::class);
        foreach (['from', 'join', 'joinLeft', 'where', 'order', 'limit'] as $method) {
            $this->select->method($method)->willReturnSelf();
        }
        $this->connection->method('select')->willReturn($this->select);
        $this->quote = $this->getMockBuilder(Quote::class)->disableOriginalConstructor()
            ->onlyMethods(['setStoreId', 'assignCustomer', 'setIsActive', 'getId'])->getMock();
        $this->quote->method('getId')->willReturn(77);
    }

    public function testAGuestGetsANewGuestCart(): void
    {
        $this->guestCartManagement->expects($this->once())->method('createEmptyCart')->willReturn('masked-guest');
        $this->cartRepository->expects($this->never())->method('save');
        $this->connection->expects($this->never())->method('insert');

        $this->assertSame('masked-guest', $this->service()->create(null, 1));
    }

    public function testACustomerGetsAMarkedSeparateCartAndEarlierOpenOnesAreClosed(): void
    {
        $earlier = $this->getMockBuilder(Quote::class)->disableOriginalConstructor()
            ->onlyMethods(['setIsActive'])->getMock();
        $steps = [];
        $earlier->expects($this->once())->method('setIsActive')->with(false)
            ->willReturnCallback(function () use (&$steps, $earlier) {
                $steps[] = 'close 70';
                return $earlier;
            });
        // Open express carts of the customer, newest first: the new one stays open
        $this->connection->method('fetchCol')->willReturnCallback(function () use (&$steps) {
            $steps[] = 'find open';
            return ['77', '70'];
        });
        $this->cartRepository->method('get')->with(70)->willReturn($earlier);

        $this->quote->expects($this->once())->method('setStoreId')->with(2);
        $this->quote->expects($this->once())->method('assignCustomer');
        $this->quote->expects($this->exactly(2))->method('setIsActive')
            ->willReturnCallback(function (bool $active) use (&$steps) {
                $steps[] = $active ? 'activate' : 'deactivate';
                return $this->quote;
            });
        $this->cartRepository->expects($this->exactly(3))->method('save')
            ->willReturnCallback(function ($quote) use (&$steps) {
                $steps[] = $quote === $this->quote ? 'save' : 'save 70';
            });
        $this->connection->expects($this->once())->method('insert')
            ->with('buckaroo_graphql_express_cart', ['quote_id' => 77, 'customer_id' => 5])
            ->willReturnCallback(function () use (&$steps) {
                $steps[] = 'mark';
                return 1;
            });
        $this->guestCartManagement->expects($this->never())->method('createEmptyCart');

        $this->assertSame('masked-77', $this->service()->create(5, 2));
        $this->assertSame(77, $this->mask->getData('quote_id'));
        // Marked before it becomes active; earlier carts are closed after that
        $this->assertSame(
            ['deactivate', 'save', 'mark', 'activate', 'save', 'find open', 'close 70', 'save 70'],
            $steps
        );
    }

    public function testAFailedMarkLeavesTheNewCartInactive(): void
    {
        $this->connection->method('fetchCol')->willReturn([]);
        $this->connection->method('insert')->willThrowException(new \RuntimeException('db error'));
        $this->quote->expects($this->once())->method('setIsActive')->with(false);
        $this->cartRepository->expects($this->once())->method('save');

        $this->expectException(\RuntimeException::class);
        $this->service()->create(5, 2);
    }

    public function testTheRegularCartQueryLeavesExpressCartsOut(): void
    {
        $this->select->expects($this->exactly(4))->method('where')->willReturnCallback(
            function (string $condition) {
                $this->assertContains($condition, [
                    'quote.customer_id = ?', 'quote.is_active = ?', 'express.quote_id IS NULL', 'quote.store_id IN (?)',
                ]);
                return $this->select;
            }
        );
        $this->connection->method('fetchRow')->willReturn(['entity_id' => 9]);

        $this->assertSame(['entity_id' => 9], $this->service()->findRegularCart(5, [1, 2]));
    }

    public function testNoStoresMeansNoRegularCart(): void
    {
        $this->connection->expects($this->never())->method('fetchRow');

        $this->assertNull($this->service()->findRegularCart(5, []));
    }

    public function testAnExpressCartIsRecognised(): void
    {
        $this->connection->method('fetchOne')->willReturnOnConsecutiveCalls('77', false);

        $this->assertTrue($this->service()->isExpressCart(77));
        $this->assertFalse($this->service()->isExpressCart(78));
    }

    private function service(): ExpressCart
    {
        $quoteFactory = $this->createMock(QuoteFactory::class);
        $quoteFactory->method('create')->willReturn($this->quote);
        $customers = $this->createMock(CustomerRepositoryInterface::class);
        $customers->method('getById')->with(5)->willReturn($this->createMock(CustomerInterface::class));
        $this->mask = $this->getMockBuilder(QuoteIdMask::class)->disableOriginalConstructor()
            ->onlyMethods([])->getMock();
        $this->mask->setData('masked_id', 'masked-77');
        $maskFactory = $this->createMock(QuoteIdMaskFactory::class);
        $maskFactory->method('create')->willReturn($this->mask);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new ExpressCart(
            $this->guestCartManagement,
            $quoteFactory,
            $this->cartRepository,
            $customers,
            $maskFactory,
            $this->createMock(QuoteIdMaskResource::class),
            $resource
        );
    }
}
