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
use Buckaroo\Magento2\Model\ConfigProvider\Idin;
use Buckaroo\Magento2Graphql\Model\Error\BuckarooErrorInterface;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Resolver\IdinResolver;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\ResourceModel\CustomerRepository;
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
 * getBuckarooIdin
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class IdinResolverTest extends TestCase
{
    private const ISSUERS = [['name' => 'Test bank', 'code' => 'BANKNL2Y']];

    /**
     * @var GetCartForUser|MockObject
     */
    private $getCartForUser;

    /**
     * @var Idin|MockObject
     */
    private $idin;

    /**
     * @var CustomerRepository|MockObject
     */
    private $customers;

    protected function setUp(): void
    {
        $this->getCartForUser = $this->createMock(GetCartForUser::class);
        $this->idin = $this->createMock(Idin::class);
        $this->idin->method('getIssuers')->willReturn(self::ISSUERS);
        $this->customers = $this->createMock(CustomerRepository::class);
    }

    public function testAGuestGetsTheStatusOfTheirCart(): void
    {
        $quote = $this->createMock(Quote::class);
        $this->getCartForUser->expects($this->once())->method('execute')->with('masked', 0, 1)->willReturn($quote);
        $this->customers->expects($this->never())->method('getById');
        $this->idin->expects($this->once())->method('getIdinStatus')->with($quote, null)
            ->willReturn(['active' => true, 'verified' => false]);

        $this->assertSame(
            ['issuers' => self::ISSUERS, 'active' => true, 'verified' => false],
            $this->resolve(['cart_id' => 'masked'], 0)
        );
    }

    public function testACustomerIsCheckedTogetherWithTheirCart(): void
    {
        $quote = $this->createMock(Quote::class);
        $customer = $this->createMock(CustomerInterface::class);
        $this->getCartForUser->method('execute')->with('masked', 9, 1)->willReturn($quote);
        $this->customers->expects($this->once())->method('getById')->with(9)->willReturn($customer);
        $this->idin->expects($this->once())->method('getIdinStatus')->with($quote, $customer)
            ->willReturn(['active' => true, 'verified' => true]);

        $this->assertTrue($this->resolve(['cart_id' => 'masked'], 9)['verified']);
    }

    public function testACartIdIsRequired(): void
    {
        $this->getCartForUser->expects($this->never())->method('execute');

        $this->assertErrorCode(ErrorCode::VALIDATION, function () {
            $this->resolve([], 0);
        });
    }

    public function testAnotherCallersCartIsNotFound(): void
    {
        $this->getCartForUser->method('execute')->willThrowException(new NoSuchEntityException(__('No cart')));
        $this->idin->expects($this->never())->method('getIdinStatus');

        $this->assertErrorCode(ErrorCode::NOT_FOUND, function () {
            $this->resolve(['cart_id' => 'masked'], 0);
        });
    }

    private function resolve(array $args, int $userId): array
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $extension = $this->createMock(ContextExtensionInterface::class);
        $extension->method('getStore')->willReturn($store);
        $context = $this->createMock(ContextInterface::class);
        $context->method('getExtensionAttributes')->willReturn($extension);
        $context->method('getUserId')->willReturn($userId);

        $resolver = new IdinResolver(
            $this->getCartForUser,
            $this->idin,
            $this->customers,
            new ErrorMapper($this->createMock(Log::class))
        );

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
