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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model\Token;

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Model\ConfigProvider\Account;
use Buckaroo\Magento2Graphql\Model\Error\BuckarooErrorInterface;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\Token\TokenGuard;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Request\Http;
use Magento\Quote\Api\Data\PaymentMethodInterface;
use Magento\Quote\Api\PaymentMethodManagementInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class TokenGuardTest extends TestCase
{
    /**
     * @var PaymentMethodManagementInterface|MockObject
     */
    private $paymentMethods;

    /**
     * @var Account|MockObject
     */
    private $account;

    /**
     * @var array<string, string>
     */
    private array $store = [];

    /**
     * @var array<string, string>
     */
    private array $server = ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '84.22.47.206'];

    protected function setUp(): void
    {
        $this->paymentMethods = $this->createMock(PaymentMethodManagementInterface::class);
        $this->account = $this->createMock(Account::class);
        $this->account->method('getIpHeader')->willReturn('X-Forwarded-For');
    }

    public function testAnAvailableMethodOnACartWithItemsIsAccepted(): void
    {
        $this->paymentMethods->expects($this->once())->method('getList')->with(5)
            ->willReturn([$this->method('checkmo'), $this->method('buckaroo_magento2_creditcards')]);

        $this->guard()->assertAvailable($this->quote(5, 1), 'buckaroo_magento2_creditcards');
    }

    public function testAMethodThatIsNotAvailableIsRefused(): void
    {
        $this->paymentMethods->method('getList')->willReturn([$this->method('checkmo')]);

        $this->assertErrorCode(ErrorCode::METHOD_UNAVAILABLE, function () {
            $this->guard()->assertAvailable($this->quote(5, 1), 'buckaroo_magento2_creditcards');
        });
    }

    public function testAnEmptyCartIsRefusedWithoutLookingUpMethods(): void
    {
        $this->paymentMethods->expects($this->never())->method('getList');

        $this->assertErrorCode(ErrorCode::METHOD_UNAVAILABLE, function () {
            $this->guard()->assertAvailable($this->quote(5, 0), 'buckaroo_magento2_creditcards');
        });
    }

    public function testTheCartLimitRefusesTheNextToken(): void
    {
        $this->account->method('getOauthTokenIpLimit')->willReturn(0);
        $guard = $this->guard();
        for ($i = 0; $i < TokenGuard::CART_LIMIT; $i++) {
            $guard->consume('hostedfields', $this->quote(5, 1));
        }

        $this->assertErrorCode(ErrorCode::TOO_MANY_REQUESTS, function () use ($guard) {
            $guard->consume('hostedfields', $this->quote(5, 1));
        });
        // Another cart and another scope keep their own counters
        $guard->consume('hostedfields', $this->quote(6, 1));
        $guard->consume('clicktopay', $this->quote(5, 1));
        $this->assertCount(3, $this->store);
    }

    public function testTheIpLimitCountsAllCartsOfTheSameAddress(): void
    {
        $this->account->method('getOauthTokenIpLimit')->willReturn(2);
        $guard = $this->guard();
        $guard->consume('hostedfields', $this->quote(5, 1));
        $guard->consume('hostedfields', $this->quote(6, 1));

        $this->assertErrorCode(ErrorCode::TOO_MANY_REQUESTS, function () use ($guard) {
            $guard->consume('hostedfields', $this->quote(7, 1));
        });

        $this->server['HTTP_X_FORWARDED_FOR'] = '84.22.47.207';
        $this->guard()->consume('hostedfields', $this->quote(7, 1));
    }

    public function testARefusedRequestIsNotCounted(): void
    {
        $this->account->method('getOauthTokenIpLimit')->willReturn(1);
        $guard = $this->guard();
        $guard->consume('hostedfields', $this->quote(5, 1));
        $before = $this->store;

        $this->assertErrorCode(ErrorCode::TOO_MANY_REQUESTS, function () use ($guard) {
            $guard->consume('hostedfields', $this->quote(5, 1));
        });
        $this->assertSame($before, $this->store);
    }

    private function guard(): TokenGuard
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturnCallback(fn (string $key) => $this->store[$key] ?? false);
        $cache->method('save')->willReturnCallback(function (string $data, string $key, array $tags, int $ttl) {
            $this->assertSame([], $tags);
            $this->assertSame(TokenGuard::WINDOW, $ttl);
            $this->store[$key] = $data;
            return true;
        });
        $request = $this->createMock(Http::class);
        $request->method('getServer')->willReturnCallback(
            fn (string $name, $default = null) => $this->server[$name] ?? $default
        );

        return new TokenGuard(
            $this->paymentMethods,
            $cache,
            $this->account,
            $request,
            new ErrorMapper($this->createMock(Log::class))
        );
    }

    private function quote(int $id, int $items): Quote
    {
        $quote = $this->createMock(Quote::class);
        $quote->method('getId')->willReturn($id);
        $quote->method('getItemsCount')->willReturn($items);
        $quote->method('getStoreId')->willReturn(1);

        return $quote;
    }

    private function method(string $code): PaymentMethodInterface
    {
        $method = $this->createMock(PaymentMethodInterface::class);
        $method->method('getCode')->willReturn($code);

        return $method;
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
