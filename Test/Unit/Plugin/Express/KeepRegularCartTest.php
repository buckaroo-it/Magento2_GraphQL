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

namespace Buckaroo\Magento2Graphql\Test\Unit\Plugin\Express;

use Buckaroo\Magento2Graphql\Model\Express\ExpressCart;
use Buckaroo\Magento2Graphql\Plugin\Express\KeepRegularCart;
use Magento\Framework\Model\Context;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class KeepRegularCartTest extends TestCase
{
    /**
     * @var ExpressCart|MockObject
     */
    private $expressCart;

    /**
     * @var QuoteResource|MockObject
     */
    private $resource;

    protected function setUp(): void
    {
        $this->expressCart = $this->createMock(ExpressCart::class);
        $this->resource = $this->createMock(QuoteResource::class);
    }

    public function testARegularCartIsLeftAlone(): void
    {
        $quote = $this->quote(['entity_id' => 9, 'is_active' => 1]);
        $this->expressCart->method('isExpressCart')->with(9)->willReturn(false);
        $this->expressCart->expects($this->never())->method('findRegularCart');

        $this->assertSame($this->resource, (new KeepRegularCart($this->expressCart))
            ->afterLoadByCustomerId($this->resource, $this->resource, $quote, 5));
        $this->assertSame(9, $quote->getData('entity_id'));
    }

    public function testAnExpressCartIsReplacedByTheRegularCart(): void
    {
        $quote = $this->quote(['entity_id' => 77, 'shared_store_ids' => [1], 'items_count' => 1]);
        $this->expressCart->method('isExpressCart')->with(77)->willReturn(true);
        $this->expressCart->expects($this->once())->method('findRegularCart')->with(5, [1])
            ->willReturn(['entity_id' => 9, 'items_count' => 2]);

        (new KeepRegularCart($this->expressCart))->afterLoadByCustomerId($this->resource, $this->resource, $quote, '5');

        $this->assertSame(9, $quote->getData('entity_id'));
        $this->assertSame(2, $quote->getData('items_count'));
        $this->assertSame([1], $quote->getData('shared_store_ids'));
        $this->assertSame(9, $quote->getOrigData('entity_id'));
    }

    public function testWithoutARegularCartNoCartIsLoaded(): void
    {
        $quote = $this->quote(['entity_id' => 77, 'items_count' => 1]);
        $this->expressCart->method('isExpressCart')->willReturn(true);
        $this->expressCart->method('findRegularCart')->willReturn(null);

        (new KeepRegularCart($this->expressCart))->afterLoadByCustomerId($this->resource, $this->resource, $quote, 5);

        $this->assertNull($quote->getId());
        $this->assertNull($quote->getData('items_count'));
    }

    public function testNothingFoundIsLeftAlone(): void
    {
        $quote = $this->quote([]);
        $this->expressCart->expects($this->never())->method('isExpressCart');

        (new KeepRegularCart($this->expressCart))->afterLoadByCustomerId($this->resource, $this->resource, $quote, 5);
        $this->assertNull($quote->getId());
    }

    /**
     * Quote that keeps its data; shared store ids come from the data, as when Magento sets them
     *
     * @param array $data
     * @return Quote
     */
    private function quote(array $data): Quote
    {
        $quote = $this->getMockBuilder(Quote::class)->disableOriginalConstructor()
            ->onlyMethods(['getSharedStoreIds', 'getId'])->getMock();
        $quote->method('getId')->willReturnCallback(fn () => $quote->getData('entity_id'));
        $quote->method('getSharedStoreIds')->willReturnCallback(fn () => $quote->getData('shared_store_ids') ?? []);
        $quote->setData($data);

        return $quote;
    }
}
