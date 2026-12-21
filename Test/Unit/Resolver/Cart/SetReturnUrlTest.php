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

namespace Buckaroo\Magento2Graphql\Test\Unit\Resolver\Cart;

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2Graphql\Model\Error\BuckarooErrorInterface;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\Error\InputException;
use Buckaroo\Magento2Graphql\Model\ReturnUrl;
use Buckaroo\Magento2Graphql\Resolver\Cart\SetReturnUrl;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\GraphQl\Model\Query\ContextExtensionInterface;
use Magento\GraphQl\Model\Query\ContextInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Payment;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * setBuckarooReturnUrl (deprecated): stores an allowed return URL on the caller's cart
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class SetReturnUrlTest extends TestCase
{
    /**
     * @var GetCartForUser|MockObject
     */
    private $getCartForUser;

    /**
     * @var ReturnUrl|MockObject
     */
    private $returnUrl;

    /**
     * @var CartRepositoryInterface|MockObject
     */
    private $cartRepository;

    /**
     * @var Payment
     */
    private $payment;

    /**
     * @var Quote|MockObject
     */
    private $quote;

    protected function setUp(): void
    {
        $this->getCartForUser = $this->createMock(GetCartForUser::class);
        $this->returnUrl = $this->createMock(ReturnUrl::class);
        $this->cartRepository = $this->createMock(CartRepositoryInterface::class);
        $this->payment = $this->getMockBuilder(Payment::class)->disableOriginalConstructor()
            ->onlyMethods([])->getMock();
        $this->quote = $this->createMock(Quote::class);
        $this->quote->method('getPayment')->willReturn($this->payment);
    }

    public function testTheUrlIsStoredOnTheCallersCartWithTheCartIdAppended(): void
    {
        $this->returnUrl->expects($this->once())->method('assertAllowed')
            ->with('https://shop.example.com/result/', 1);
        $this->getCartForUser->expects($this->once())->method('execute')->with('masked id', 7, 1)
            ->willReturn($this->quote);
        $this->cartRepository->expects($this->once())->method('save')->with($this->quote);

        $result = $this->resolve(['input' => ['cart_id' => 'masked id', 'return_url' => 'https://shop.example.com/result/']]);

        $this->assertSame(['success' => true], $result);
        $this->assertSame(
            'https://shop.example.com/result/masked%20id',
            $this->payment->getAdditionalInformation(ReturnUrl::PAYMENT_KEY)
        );
    }

    public function testAUrlWithAQueryOrPlaceholdersIsStoredAsGiven(): void
    {
        $this->getCartForUser->method('execute')->willReturn($this->quote);

        foreach (['https://shop.example.com/result?cart=1', 'https://shop.example.com/{{order_number}}'] as $url) {
            $this->resolve(['input' => ['cart_id' => 'masked', 'return_url' => $url]]);
            $this->assertSame($url, $this->payment->getAdditionalInformation(ReturnUrl::PAYMENT_KEY));
        }
    }

    public function testAUrlThatIsNotAllowedIsRefusedBeforeTheCartIsLoaded(): void
    {
        $this->returnUrl->method('assertAllowed')
            ->willThrowException(new InputException(__('Not allowed'), ErrorCode::VALIDATION));
        $this->getCartForUser->expects($this->never())->method('execute');
        $this->cartRepository->expects($this->never())->method('save');

        $this->assertErrorCode(ErrorCode::VALIDATION, function () {
            $this->resolve(['input' => ['cart_id' => 'masked', 'return_url' => 'https://elsewhere.example.org/']]);
        });
    }

    public function testTheReturnUrlAndTheCartIdAreRequired(): void
    {
        $this->getCartForUser->expects($this->never())->method('execute');

        foreach ([['cart_id' => 'masked'], ['cart_id' => 'masked', 'return_url' => ''], ['return_url' => 'https://a.example/']] as $input) {
            $this->assertErrorCode(ErrorCode::VALIDATION, function () use ($input) {
                $this->resolve(['input' => $input]);
            });
        }
    }

    public function testAnotherCallersCartIsNotFound(): void
    {
        $this->getCartForUser->method('execute')
            ->willThrowException(new NoSuchEntityException(__('No cart')));
        $this->cartRepository->expects($this->never())->method('save');

        $this->assertErrorCode(ErrorCode::NOT_FOUND, function () {
            $this->resolve(['input' => ['cart_id' => 'masked', 'return_url' => 'https://shop.example.com/']]);
        });
    }

    /**
     * @param array $args
     * @return mixed
     */
    private function resolve(array $args)
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $extension = $this->createMock(ContextExtensionInterface::class);
        $extension->method('getStore')->willReturn($store);
        $context = $this->createMock(ContextInterface::class);
        $context->method('getExtensionAttributes')->willReturn($extension);
        $context->method('getUserId')->willReturn(7);

        $resolver = new SetReturnUrl(
            $this->getCartForUser,
            $this->returnUrl,
            $this->cartRepository,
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
