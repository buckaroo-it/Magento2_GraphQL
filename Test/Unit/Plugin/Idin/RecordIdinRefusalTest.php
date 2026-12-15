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

use Buckaroo\Magento2\Model\Idin\VerificationGuard;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\GatewayOutcome;
use Buckaroo\Magento2Graphql\Plugin\Idin\RecordIdinRefusal;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RecordIdinRefusalTest extends TestCase
{
    /**
     * @dataProvider refusals
     */
    #[DataProvider('refusals')]
    public function testARefusalIsRecordedAndThrownOn(string $message, string $code): void
    {
        $outcome = new GatewayOutcome();
        $refusal = new LocalizedException(__($message));

        try {
            (new RecordIdinRefusal($outcome))->aroundAssertVerified(
                $this->createMock(VerificationGuard::class),
                function () use ($refusal) {
                    throw $refusal;
                },
                $this->createMock(Quote::class)
            );
            $this->fail('No error');
        } catch (LocalizedException $e) {
            $this->assertSame($refusal, $e);
        }
        $this->assertSame($code, $outcome->getErrorCode());
    }

    public static function refusals(): array
    {
        return [
            'not verified' => ['Please verify your age with iDIN before placing this order.', ErrorCode::IDIN_REQUIRED],
            'check failed' => [
                'We could not check the age verification for your order. Please try again.',
                ErrorCode::UNKNOWN,
            ],
        ];
    }

    public function testAVerifiedCartRecordsNothing(): void
    {
        $outcome = new GatewayOutcome();
        $quote = $this->createMock(Quote::class);
        $checked = null;

        (new RecordIdinRefusal($outcome))->aroundAssertVerified(
            $this->createMock(VerificationGuard::class),
            function ($cart) use (&$checked) {
                $checked = $cart;
            },
            $quote
        );

        $this->assertSame($quote, $checked);
        $this->assertNull($outcome->getErrorCode());
    }
}
