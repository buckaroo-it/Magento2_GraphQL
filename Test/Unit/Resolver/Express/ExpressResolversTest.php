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

namespace Buckaroo\Magento2Graphql\Test\Unit\Resolver\Express;

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2Graphql\Model\Error\BuckarooErrorInterface;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\Express\ExpressAddress;
use Buckaroo\Magento2Graphql\Model\Express\ExpressCart;
use Buckaroo\Magento2Graphql\Model\Express\ExpressConfig;
use Buckaroo\Magento2Graphql\Resolver\Express\CreateExpressCart;
use Buckaroo\Magento2Graphql\Resolver\Express\SetExpressAddress;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlAuthorizationException;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\GraphQl\Model\Query\ContextExtensionInterface;
use Magento\GraphQl\Model\Query\ContextInterface;
use Magento\Quote\Model\Quote;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ExpressResolversTest extends TestCase
{
    /**
     * @var GetCartForUser|MockObject
     */
    private $getCartForUser;

    /**
     * @var ExpressConfig|MockObject
     */
    private $expressConfig;

    /**
     * @var ExpressAddress|MockObject
     */
    private $expressAddress;

    /**
     * @var Quote|MockObject
     */
    private $quote;

    protected function setUp(): void
    {
        $this->getCartForUser = $this->createMock(GetCartForUser::class);
        $this->expressConfig = $this->createMock(ExpressConfig::class);
        $this->expressAddress = $this->createMock(ExpressAddress::class);
        $this->quote = $this->createMock(Quote::class);
        $this->quote->method('getStoreId')->willReturn(1);
    }

    public function testACustomerGetsAnExpressCartForTheirAccount(): void
    {
        $expressCart = $this->createMock(ExpressCart::class);
        $expressCart->expects($this->once())->method('create')->with(7, 1)->willReturn('masked');

        $this->assertSame('masked', $this->resolve(new CreateExpressCart($expressCart, $this->mapper()), [], 7, true));
    }

    public function testAGuestGetsAGuestExpressCart(): void
    {
        $expressCart = $this->createMock(ExpressCart::class);
        $expressCart->expects($this->once())->method('create')->with(null, 1)->willReturn('masked');

        $this->assertSame('masked', $this->resolve(new CreateExpressCart($expressCart, $this->mapper()), [], 0, false));
    }

    public function testTheAddressIsSetOnTheCallersCart(): void
    {
        $this->quote->method('getItemsCount')->willReturn(1);
        $this->getCartForUser->expects($this->once())->method('execute')->with('masked', 7, 1)->willReturn($this->quote);
        $this->expressConfig->method('isEnabled')->with('buckaroo_magento2_paypal', 1)->willReturn(true);
        $address = ['country_code' => 'US', 'postcode' => '95131'];
        $this->expressAddress->expects($this->once())->method('apply')
            ->with($this->quote, 'buckaroo_magento2_paypal', $address)->willReturn($this->quote);

        $this->assertSame(['cart' => ['model' => $this->quote]], $this->resolve($this->setAddress(), ['input' => [
            'cart_id' => 'masked', 'payment_method' => 'buckaroo_magento2_paypal', 'address' => $address,
        ]], 7, true));
    }

    public function testOtherMethodsAreRefusedBeforeTheCartIsLoaded(): void
    {
        $this->getCartForUser->expects($this->never())->method('execute');

        $this->assertErrorCode(ErrorCode::VALIDATION, function () {
            $this->resolve($this->setAddress(), ['input' => [
                'cart_id' => 'masked', 'payment_method' => 'buckaroo_magento2_applepay',
            ]], 0, false);
        });
    }

    public function testAnotherUsersCartIsRefused(): void
    {
        $this->getCartForUser->method('execute')->willThrowException(new GraphQlAuthorizationException(__('No')));
        $this->expressAddress->expects($this->never())->method('apply');

        $this->assertErrorCode(ErrorCode::UNAUTHORIZED, function () {
            $this->resolve($this->setAddress(), ['input' => [
                'cart_id' => 'masked', 'payment_method' => 'buckaroo_magento2_ideal',
            ]], 0, false);
        });
    }

    /**
     * @dataProvider unavailableProvider
     */
    #[DataProvider('unavailableProvider')]
    public function testADisabledMethodOrAnEmptyCartIsRefused(bool $enabled, int $items): void
    {
        $this->quote->method('getItemsCount')->willReturn($items);
        $this->getCartForUser->method('execute')->willReturn($this->quote);
        $this->expressConfig->method('isEnabled')->willReturn($enabled);
        $this->expressAddress->expects($this->never())->method('apply');

        $this->assertErrorCode(ErrorCode::METHOD_UNAVAILABLE, function () {
            $this->resolve($this->setAddress(), ['input' => [
                'cart_id' => 'masked', 'payment_method' => 'buckaroo_magento2_ideal',
            ]], 0, false);
        });
    }

    public static function unavailableProvider(): array
    {
        return ['disabled' => [false, 1], 'empty cart' => [true, 0]];
    }

    private function setAddress(): SetExpressAddress
    {
        return new SetExpressAddress($this->getCartForUser, $this->mapper(), $this->expressConfig, $this->expressAddress);
    }

    private function mapper(): ErrorMapper
    {
        return new ErrorMapper($this->createMock(Log::class));
    }

    /**
     * @param CreateExpressCart|SetExpressAddress $resolver
     * @param array $args
     * @param int $userId
     * @param bool $isCustomer
     * @return mixed
     */
    private function resolve($resolver, array $args, int $userId, bool $isCustomer)
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $extension = $this->createMock(ContextExtensionInterface::class);
        $extension->method('getStore')->willReturn($store);
        $extension->method('getIsCustomer')->willReturn($isCustomer);
        $context = $this->createMock(ContextInterface::class);
        $context->method('getExtensionAttributes')->willReturn($extension);
        $context->method('getUserId')->willReturn($userId);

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
