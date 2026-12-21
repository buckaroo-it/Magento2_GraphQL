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

namespace Buckaroo\Magento2Graphql\Test\Unit\Resolver\Token;

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2Graphql\Model\Error\BuckarooErrorInterface;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\Token\TokenGuard;
use Buckaroo\Magento2Graphql\Model\Token\TokenProvider;
use Buckaroo\Magento2Graphql\Resolver\Token\ClickToPayToken;
use Buckaroo\Magento2Graphql\Resolver\Token\HostedFieldsToken;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\GraphQl\Model\Query\ContextExtensionInterface;
use Magento\GraphQl\Model\Query\ContextInterface;
use Magento\Quote\Model\Quote;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class TokenResolversTest extends TestCase
{
    /**
     * @var GetCartForUser|MockObject
     */
    private $getCartForUser;

    /**
     * @var TokenGuard|MockObject
     */
    private $guard;

    /**
     * @var TokenProvider|MockObject
     */
    private $provider;

    /**
     * @var Quote|MockObject
     */
    private $quote;

    protected function setUp(): void
    {
        $this->getCartForUser = $this->createMock(GetCartForUser::class);
        $this->guard = $this->createMock(TokenGuard::class);
        $this->provider = $this->createMock(TokenProvider::class);
        $this->quote = $this->createMock(Quote::class);
        $this->quote->method('getStoreId')->willReturn(1);
    }

    public function testAHostedFieldsTokenIsIssuedForTheCallersCart(): void
    {
        $this->getCartForUser->expects($this->once())->method('execute')->with('masked', 7, 1)
            ->willReturn($this->quote);
        $this->guard->expects($this->once())->method('assertAvailable')
            ->with($this->quote, HostedFieldsToken::CREDITCARDS);
        $this->guard->expects($this->once())->method('consume')->with('hostedfields', $this->quote);
        $token = ['access_token' => 'tok', 'expires_in' => 840, 'issuers' => ['visa']];
        $this->provider->expects($this->once())->method('hostedFields')
            ->with(HostedFieldsToken::CREDITCARDS, 1)->willReturn($token);

        $this->assertSame($token, $this->resolve($this->hostedFields(), ['cart_id' => 'masked']));
    }

    public function testBancontactHasItsOwnCounter(): void
    {
        $this->getCartForUser->method('execute')->willReturn($this->quote);
        $this->guard->expects($this->once())->method('assertAvailable')->with($this->quote, HostedFieldsToken::MRCASH);
        $this->guard->expects($this->once())->method('consume')->with('hostedfields_bancontact', $this->quote);
        $this->provider->expects($this->once())->method('hostedFields')->with(HostedFieldsToken::MRCASH, 1)
            ->willReturn([]);

        $this->resolve($this->hostedFields(), ['cart_id' => 'masked', 'payment_method' => HostedFieldsToken::MRCASH]);
    }

    public function testOtherMethodsAreRefusedBeforeTheCartIsLoaded(): void
    {
        $this->getCartForUser->expects($this->never())->method('execute');
        $this->provider->expects($this->never())->method('hostedFields');

        $this->assertErrorCode(ErrorCode::VALIDATION, function () {
            $this->resolve($this->hostedFields(), ['cart_id' => 'masked', 'payment_method' => 'checkmo']);
        });
    }

    public function testACartIdIsRequired(): void
    {
        $this->getCartForUser->expects($this->never())->method('execute');

        $this->assertErrorCode(ErrorCode::VALIDATION, function () {
            $this->resolve($this->clickToPay(), ['cart_id' => '']);
        });
    }

    public function testAnUnknownCartIsNotFoundAndNoTokenIsIssued(): void
    {
        $this->getCartForUser->method('execute')->willThrowException(new NoSuchEntityException(__('No cart')));
        $this->guard->expects($this->never())->method('consume');
        $this->provider->expects($this->never())->method('clickToPay');

        $this->assertErrorCode(ErrorCode::NOT_FOUND, function () {
            $this->resolve($this->clickToPay(), ['cart_id' => 'masked']);
        });
    }

    public function testAnUnavailableMethodIsNotCountedAndNoTokenIsIssued(): void
    {
        $this->getCartForUser->method('execute')->willReturn($this->quote);
        $this->guard->method('assertAvailable')->willThrowException(
            (new ErrorMapper($this->createMock(Log::class)))->create(ErrorCode::METHOD_UNAVAILABLE, __('No'))
        );
        $this->guard->expects($this->never())->method('consume');
        $this->provider->expects($this->never())->method('clickToPay');

        $this->assertErrorCode(ErrorCode::METHOD_UNAVAILABLE, function () {
            $this->resolve($this->clickToPay(), ['cart_id' => 'masked']);
        });
    }

    public function testAClickToPayTokenIsIssuedForTheCallersCart(): void
    {
        $this->getCartForUser->method('execute')->willReturn($this->quote);
        $this->guard->expects($this->once())->method('assertAvailable')->with($this->quote, ClickToPayToken::CLICKTOPAY);
        $this->guard->expects($this->once())->method('consume')->with('clicktopay', $this->quote);
        $this->provider->method('clickToPay')->with(1)->willReturn(['access_token' => 'ctp', 'expires_in' => 300]);

        $this->assertSame(
            ['access_token' => 'ctp', 'expires_in' => 300],
            $this->resolve($this->clickToPay(), ['cart_id' => 'masked'])
        );
    }

    public function testAnUnexpectedFailureIsAMappedError(): void
    {
        $this->getCartForUser->method('execute')->willReturn($this->quote);
        $this->provider->method('clickToPay')->willThrowException(new \RuntimeException('connection reset'));

        $this->assertErrorCode(ErrorCode::UNKNOWN, function () {
            $this->resolve($this->clickToPay(), ['cart_id' => 'masked']);
        });
    }

    private function hostedFields(): HostedFieldsToken
    {
        return new HostedFieldsToken(
            $this->getCartForUser,
            new ErrorMapper($this->createMock(Log::class)),
            $this->guard,
            $this->provider
        );
    }

    private function clickToPay(): ClickToPayToken
    {
        return new ClickToPayToken(
            $this->getCartForUser,
            new ErrorMapper($this->createMock(Log::class)),
            $this->guard,
            $this->provider
        );
    }

    /**
     * @param HostedFieldsToken|ClickToPayToken $resolver
     * @param array $args
     * @return mixed
     */
    private function resolve($resolver, array $args)
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $extension = $this->createMock(ContextExtensionInterface::class);
        $extension->method('getStore')->willReturn($store);
        $context = $this->createMock(ContextInterface::class);
        $context->method('getExtensionAttributes')->willReturn($extension);
        $context->method('getUserId')->willReturn(7);

        return $resolver->resolve(
            $this->createMock(Field::class),
            $context,
            $this->createMock(ResolveInfo::class),
            null,
            $args
        );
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
