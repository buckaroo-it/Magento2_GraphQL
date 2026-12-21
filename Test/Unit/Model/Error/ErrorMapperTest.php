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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model\Error;

use Buckaroo\Exceptions\AuthenticationException as SdkAuthenticationException;
use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2Graphql\Model\Error\AuthorizationException;
use Buckaroo\Magento2Graphql\Model\Error\BuckarooErrorInterface;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\Error\InputException;
use Buckaroo\Magento2Graphql\Model\Error\NotFoundException;
use Magento\Framework\GraphQl\Exception\GraphQlAuthorizationException;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ErrorMapperTest extends TestCase
{
    /**
     * @dataProvider codeClasses
     */
    #[DataProvider('codeClasses')]
    public function testCreatesTheGraphQlErrorClassForTheCode(string $code, string $class, string $category): void
    {
        $error = $this->mapper()->create($code, __('Message'));

        $this->assertInstanceOf($class, $error);
        $this->assertSame(['category' => $category, 'code' => $code], $error->getExtensions());
        $this->assertSame('Message', $error->getMessage());
    }

    public static function codeClasses(): array
    {
        return [
            [ErrorCode::NOT_FOUND, NotFoundException::class, 'graphql-no-such-entity'],
            [ErrorCode::UNAUTHORIZED, AuthorizationException::class, 'graphql-authorization'],
            [ErrorCode::VALIDATION, InputException::class, 'graphql-input'],
            [ErrorCode::PAYMENT_REJECTED, InputException::class, 'graphql-input'],
            [ErrorCode::METHOD_UNAVAILABLE, InputException::class, 'graphql-input'],
            [ErrorCode::CONFIGURATION, InputException::class, 'graphql-input'],
            [ErrorCode::UNKNOWN, InputException::class, 'graphql-input'],
        ];
    }

    /**
     * @dataProvider caught
     */
    #[DataProvider('caught')]
    public function testMapsCaughtErrors(\Throwable $caught, string $code, ?string $message): void
    {
        $error = $this->mapper()->fromThrowable($caught, 'test');

        $this->assertInstanceOf(BuckarooErrorInterface::class, $error);
        $this->assertSame($code, $error->getErrorCode());
        if ($message !== null) {
            $this->assertSame($message, $error->getMessage());
        }
    }

    public static function caught(): array
    {
        return [
            'cart not found' => [
                new GraphQlNoSuchEntityException(__('Could not find a cart with ID "x"')),
                ErrorCode::NOT_FOUND,
                'Could not find a cart with ID "x"',
            ],
            'not the owner' => [
                new GraphQlAuthorizationException(__('The current user cannot perform operations on cart "x"')),
                ErrorCode::UNAUTHORIZED,
                'The current user cannot perform operations on cart "x"',
            ],
            'input' => [
                new GraphQlInputException(__("The cart isn't active.")),
                ErrorCode::VALIDATION,
                "The cart isn't active.",
            ],
            'credentials' => [
                new \RuntimeException('wrapped', 0, new SdkAuthenticationException('401 Unauthorized')),
                ErrorCode::CONFIGURATION,
                'The payment service is not configured correctly. Please contact the shop.',
            ],
            'anything else' => [
                new \RuntimeException('SQLSTATE[42S02] secret detail'),
                ErrorCode::UNKNOWN,
                'The payment service could not process the request. Please try again.',
            ],
        ];
    }

    public function testKeepsAnErrorThatAlreadyHasACode(): void
    {
        $error = new InputException(__('Parameter `pin` is required'), ErrorCode::VALIDATION);

        $this->assertSame($error, $this->mapper()->fromThrowable($error, 'test'));
    }

    public function testLogsTheFullCause(): void
    {
        $logger = $this->createMock(Log::class);
        $logger->expects($this->once())->method('addDebug')
            ->with($this->stringContains('SQLSTATE[42S02] secret detail'));

        (new ErrorMapper($logger))->fromThrowable(new \RuntimeException('SQLSTATE[42S02] secret detail'), 'test');
    }

    private function mapper(): ErrorMapper
    {
        return new ErrorMapper($this->createMock(Log::class));
    }
}
