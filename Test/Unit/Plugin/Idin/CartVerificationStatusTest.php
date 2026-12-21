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

namespace Buckaroo\Magento2Graphql\Test\Unit\Plugin\Idin;

use Buckaroo\Magento2\Model\ConfigProvider\Idin;
use Buckaroo\Magento2Graphql\Model\Idin\CartVerification;
use Buckaroo\Magento2Graphql\Plugin\Idin\CartVerificationStatus;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CartVerificationStatusTest extends TestCase
{
    private const REQUIRED = ['active' => true, 'verified' => false];

    public function testAVerifiedGuestCartIsVerified(): void
    {
        $verification = $this->createMock(CartVerification::class);
        $verification->expects($this->once())->method('isVerified')->with(12, null)->willReturn(true);

        $this->assertSame(
            ['active' => false, 'verified' => true],
            $this->after($verification, self::REQUIRED, $this->quote(12), null)
        );
    }

    public function testTheCartIsCheckedForTheCustomerOfTheStatus(): void
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getId')->willReturn('34');
        $verification = $this->createMock(CartVerification::class);
        $verification->expects($this->once())->method('isVerified')->with(12, 34)->willReturn(false);

        $this->assertSame(self::REQUIRED, $this->after($verification, self::REQUIRED, $this->quote(12), $customer));
    }

    public function testACustomerWithoutAnIdIsCheckedAsAGuest(): void
    {
        $customer = $this->createMock(CustomerInterface::class);
        $verification = $this->createMock(CartVerification::class);
        $verification->expects($this->once())->method('isVerified')->with(12, null)->willReturn(false);

        $this->assertSame(self::REQUIRED, $this->after($verification, self::REQUIRED, $this->quote(12), $customer));
    }

    /**
     * @dataProvider unchangedProvider
     */
    #[DataProvider('unchangedProvider')]
    public function testOtherStatusesAreNotLookedUp(array $result, ?int $quoteId): void
    {
        $verification = $this->createMock(CartVerification::class);
        $verification->expects($this->never())->method('isVerified');

        $this->assertSame($result, $this->after($verification, $result, $this->quote($quoteId), null));
    }

    public static function unchangedProvider(): array
    {
        return [
            'not required' => [['active' => false, 'verified' => false], 12],
            'already verified' => [['active' => false, 'verified' => true], 12],
            'verified and active' => [['active' => true, 'verified' => true], 12],
            'unsaved cart' => [self::REQUIRED, null],
        ];
    }

    private function after(
        CartVerification $verification,
        array $result,
        Quote $quote,
        ?CustomerInterface $customer
    ): array {
        return (new CartVerificationStatus($verification))
            ->afterGetIdinStatus($this->createMock(Idin::class), $result, $quote, $customer);
    }

    private function quote(?int $quoteId): Quote
    {
        $quote = $this->createMock(Quote::class);
        $quote->method('getId')->willReturn($quoteId);

        return $quote;
    }
}
