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

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\Error\InputException;
use Buckaroo\Magento2Graphql\Model\Idin\CartRequestBuilder;
use Buckaroo\Magento2Graphql\Resolver\IdinOutputResolver;
use Buckaroo\Transaction\Response\TransactionResponse;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlAuthorizationException;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\GraphQl\Model\Query\ContextExtensionInterface;
use Magento\GraphQl\Model\Query\ContextInterface;
use Magento\Payment\Gateway\Http\ClientInterface;
use Magento\Payment\Gateway\Http\TransferFactoryInterface;
use Magento\Payment\Gateway\Http\TransferInterface;
use Magento\Payment\Gateway\Request\BuilderInterface;
use Magento\Quote\Model\Quote;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class IdinOutputResolverTest extends TestCase
{
    private const RETURN_URL = 'https://shop.example.com/idin';

    /**
     * @var BuilderInterface|MockObject
     */
    private $builder;

    /**
     * @var TransferFactoryInterface|MockObject
     */
    private $transferFactory;

    /**
     * @var GetCartForUser|MockObject
     */
    private $getCartForUser;

    /**
     * @var CartRequestBuilder|MockObject
     */
    private $cartRequestBuilder;

    protected function setUp(): void
    {
        $this->builder = $this->createMock(BuilderInterface::class);
        $this->transferFactory = $this->createMock(TransferFactoryInterface::class);
        $this->getCartForUser = $this->createMock(GetCartForUser::class);
        $this->cartRequestBuilder = $this->createMock(CartRequestBuilder::class);
    }

    public function testACartRequestIsBuiltForTheCartOfTheCurrentUser(): void
    {
        $quote = $this->createMock(Quote::class);
        $this->getCartForUser->expects($this->once())->method('execute')->with('masked', 34, 1)->willReturn($quote);
        $this->cartRequestBuilder->expects($this->once())->method('build')
            ->with($quote, 'BANKNL2Y', self::RETURN_URL, 1)
            ->willReturn(['cart' => 1]);
        $this->builder->expects($this->never())->method('build');
        $this->transferFactory->expects($this->once())->method('create')->with(['cart' => 1])
            ->willReturn($this->createMock(TransferInterface::class));

        $this->assertSame(
            ['redirect' => 'https://issuer.example/r'],
            $this->resolve(['issuer' => 'BANKNL2Y', 'cart_id' => 'masked', 'return_url' => self::RETURN_URL], 34)
        );
    }

    public function testACartOfAnotherUserIsRefusedBeforeAnythingIsStarted(): void
    {
        $this->getCartForUser->method('execute')
            ->willThrowException(new GraphQlAuthorizationException(__('The current user cannot use this cart')));
        $this->cartRequestBuilder->expects($this->never())->method('build');
        $this->transferFactory->expects($this->never())->method('create');

        try {
            $this->resolve(['issuer' => 'BANKNL2Y', 'cart_id' => 'masked', 'return_url' => self::RETURN_URL], null);
            $this->fail('The cart of another user was used');
        } catch (LocalizedException $e) {
            $this->assertSame(ErrorCode::UNAUTHORIZED, $e->getExtensions()['code'] ?? null);
        }
    }

    public function testAFailureWhileStartingTheVerificationIsAMappedError(): void
    {
        $this->getCartForUser->method('execute')->willReturn($this->createMock(Quote::class));
        $this->cartRequestBuilder->method('build')->willThrowException(new \RuntimeException('SQLSTATE[HY000] gone'));
        $this->transferFactory->expects($this->never())->method('create');

        try {
            $this->resolve(['issuer' => 'BANKNL2Y', 'cart_id' => 'masked', 'return_url' => self::RETURN_URL], 34);
            $this->fail('No error');
        } catch (LocalizedException $e) {
            $this->assertSame(ErrorCode::UNKNOWN, $e->getExtensions()['code'] ?? null);
            $this->assertStringNotContainsString('SQLSTATE', $e->getMessage());
        }
    }

    public function testAReturnUrlThatIsNotAllowedKeepsItsValidationError(): void
    {
        $this->getCartForUser->method('execute')->willReturn($this->createMock(Quote::class));
        $this->cartRequestBuilder->method('build')
            ->willThrowException(new InputException(__('not allowed'), ErrorCode::VALIDATION));

        try {
            $this->resolve(['issuer' => 'BANKNL2Y', 'cart_id' => 'masked', 'return_url' => 'https://other.test/'], 34);
            $this->fail('No error');
        } catch (LocalizedException $e) {
            $this->assertSame(ErrorCode::VALIDATION, $e->getExtensions()['code'] ?? null);
            $this->assertSame('not allowed', $e->getMessage());
        }
    }

    public function testAReturnUrlIsRequiredWithACart(): void
    {
        $this->getCartForUser->expects($this->never())->method('execute');
        $this->cartRequestBuilder->expects($this->never())->method('build');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('return_url');
        $this->resolve(['issuer' => 'BANKNL2Y', 'cart_id' => 'masked'], 34);
    }

    public function testWithoutACartTheSessionRequestIsSent(): void
    {
        $this->builder->expects($this->once())->method('build')->with(['issuer' => 'BANKNL2Y'])->willReturn(['x' => 1]);
        $this->transferFactory->expects($this->once())->method('create')->with(['x' => 1])
            ->willReturn($this->createMock(TransferInterface::class));
        $this->cartRequestBuilder->expects($this->never())->method('build');

        $this->assertSame(['redirect' => 'https://issuer.example/r'], $this->resolve(['issuer' => 'BANKNL2Y'], null));
    }

    /**
     * @dataProvider invalidIssuerProvider
     */
    #[DataProvider('invalidIssuerProvider')]
    public function testAnIssuerIsRequired(array $input): void
    {
        $this->transferFactory->expects($this->never())->method('create');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('issuer');
        $this->resolve($input, null);
    }

    public static function invalidIssuerProvider(): array
    {
        return [
            'missing' => [[]],
            'empty' => [['issuer' => '']],
            'not a string' => [['issuer' => ['BANKNL2Y']]],
        ];
    }

    public function testNoRedirectIsAnError(): void
    {
        $this->builder->method('build')->willReturn([]);
        $this->transferFactory->method('create')->willReturn($this->createMock(TransferInterface::class));

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Unfortunately iDIN not verified!');
        $this->resolve(['issuer' => 'BANKNL2Y'], null, null);
    }

    private function resolve(array $input, ?int $userId, ?string $redirect = 'https://issuer.example/r'): array
    {
        $response = $this->createMock(TransactionResponse::class);
        $response->method('get')->with('RequiredAction')
            ->willReturn($redirect !== null ? ['RedirectURL' => $redirect] : null);
        $client = $this->createMock(ClientInterface::class);
        $client->method('placeRequest')->willReturn(['object' => $response]);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $extension = $this->createMock(ContextExtensionInterface::class);
        $extension->method('getStore')->willReturn($store);
        $context = $this->createMock(ContextInterface::class);
        $context->method('getExtensionAttributes')->willReturn($extension);
        $context->method('getUserId')->willReturn($userId);

        return (new IdinOutputResolver(
            $this->builder,
            $this->transferFactory,
            $client,
            new ErrorMapper($this->createMock(Log::class)),
            $this->getCartForUser,
            $this->cartRequestBuilder
        ))->resolve(
            $this->createMock(Field::class),
            $context,
            $this->createMock(ResolveInfo::class),
            null,
            ['input' => $input]
        );
    }
}
