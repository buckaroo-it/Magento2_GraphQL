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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model\Idin;

use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\InputException;
use Buckaroo\Magento2Graphql\Model\Idin\CartRequestBuilder;
use Buckaroo\Magento2Graphql\Model\Idin\CartVerification;
use Buckaroo\Magento2Graphql\Model\ReturnUrl;
use Magento\Framework\UrlInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CartRequestBuilderTest extends TestCase
{
    private const RETURN_URL = 'https://shop.example.com/idin';
    private const PROCESS_URL = 'https://magento.example.com/buckaroo_graphql/idin/process/';

    /**
     * @var ReturnUrl|MockObject
     */
    private $returnUrl;

    /**
     * @var CartVerification|MockObject
     */
    private $cartVerification;

    protected function setUp(): void
    {
        $this->returnUrl = $this->createMock(ReturnUrl::class);
        $this->cartVerification = $this->createMock(CartVerification::class);
    }

    public function testTheVerificationIsStartedForTheCartAndItsCustomer(): void
    {
        $this->returnUrl->expects($this->once())->method('assertAllowed')->with(self::RETURN_URL, 1);
        $this->cartVerification->expects($this->once())->method('start')->with(12, 34, self::RETURN_URL)
            ->willReturn(['id' => 7, 'nonce' => 'n0nce']);

        $this->assertSame([
            'payment_method' => 'idin',
            'returnURL' => self::PROCESS_URL,
            'returnURLError' => self::PROCESS_URL,
            'returnURLCancel' => self::PROCESS_URL,
            'returnURLReject' => self::PROCESS_URL,
            'issuer' => 'BANKNL2Y',
            'additionalParameters' => [
                'service_action_from_magento' => 'verify',
                'initiated_by_magento' => 1,
                'idin_request' => 7,
                'idin_nonce' => 'n0nce',
            ],
        ], $this->builder()->build($this->quote(12, 34, false), 'BANKNL2Y', self::RETURN_URL, 1));
    }

    /**
     * @dataProvider guestProvider
     */
    #[DataProvider('guestProvider')]
    public function testAGuestCartHasNoCustomer(?int $customerId, bool $guest): void
    {
        $this->cartVerification->expects($this->once())->method('start')->with(12, null, self::RETURN_URL)
            ->willReturn(['id' => 7, 'nonce' => 'n0nce']);

        $this->builder()->build($this->quote(12, $customerId, $guest), 'BANKNL2Y', self::RETURN_URL, 1);
    }

    public static function guestProvider(): array
    {
        return [
            'guest' => [null, true],
            'guest flag with a customer id' => [34, true],
            'no customer' => [null, false],
        ];
    }

    public function testAReturnUrlThatIsNotAllowedStartsNothing(): void
    {
        $this->returnUrl->method('assertAllowed')
            ->willThrowException(new InputException(__('not allowed'), ErrorCode::VALIDATION));
        $this->cartVerification->expects($this->never())->method('start');

        $this->expectException(InputException::class);
        $this->builder()->build($this->quote(12, 34, false), 'BANKNL2Y', 'https://other.test/', 1);
    }

    private function builder(): CartRequestBuilder
    {
        $url = $this->createMock(UrlInterface::class);
        $url->method('getUrl')->with('buckaroo_graphql/idin/process', ['_scope' => 1, '_nosid' => true])
            ->willReturn(self::PROCESS_URL);

        return new CartRequestBuilder($this->returnUrl, $this->cartVerification, $url);
    }

    private function quote(int $quoteId, ?int $customerId, bool $guest): Quote
    {
        $quote = $this->getMockBuilder(Quote::class)->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getCustomerIsGuest'])->getMock();
        $quote->method('getId')->willReturn($quoteId);
        $quote->method('getCustomerIsGuest')->willReturn($guest);
        $quote->setData('customer_id', $customerId);

        return $quote;
    }
}
