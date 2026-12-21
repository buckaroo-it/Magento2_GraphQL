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

namespace Buckaroo\Magento2Graphql\Model\Error;

use Buckaroo\Exceptions\AuthenticationException as SdkAuthenticationException;
use Buckaroo\Magento2\Logging\Log;
use Magento\Framework\Exception\AuthorizationException as MagentoAuthorizationException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\Phrase;

/**
 * Builds the GraphQL errors of the Buckaroo resolvers, each with a Buckaroo error code
 *
 * Errors from Magento keep their message, which Magento already shows to API clients. Anything else is
 * logged in full and answered with a general message, so no stack trace, key or raw gateway response
 * reaches the client.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ErrorMapper
{
    /**
     * @var Log
     */
    private Log $logger;

    /**
     * @param Log $logger
     */
    public function __construct(Log $logger)
    {
        $this->logger = $logger;
    }

    /**
     * A GraphQL error with this code and message
     *
     * @param string $code One of the ErrorCode constants
     * @param Phrase $message
     * @param \Throwable|null $cause
     * @return LocalizedException
     */
    public function create(string $code, Phrase $message, ?\Throwable $cause = null): LocalizedException
    {
        $cause = $cause instanceof \Exception ? $cause : null;

        switch ($code) {
            case ErrorCode::NOT_FOUND:
                return new NotFoundException($message, $code, $cause);
            case ErrorCode::UNAUTHORIZED:
                return new AuthorizationException($message, $code, $cause);
            default:
                return new InputException($message, $code, $cause);
        }
    }

    /**
     * The GraphQL error for anything a resolver caught
     *
     * @param \Throwable $throwable
     * @param string $context Where it was caught, for the log
     * @return LocalizedException
     */
    public function fromThrowable(\Throwable $throwable, string $context): LocalizedException
    {
        if ($throwable instanceof BuckarooErrorInterface && $throwable instanceof LocalizedException) {
            return $throwable;
        }

        $this->logger->addDebug($context . '|' . $throwable);

        if ($throwable instanceof NoSuchEntityException) {
            return $this->create(ErrorCode::NOT_FOUND, __($throwable->getMessage()), $throwable);
        }
        if ($throwable instanceof MagentoAuthorizationException) {
            return $this->create(ErrorCode::UNAUTHORIZED, __($throwable->getMessage()), $throwable);
        }
        if ($this->isConfigurationError($throwable)) {
            return $this->configurationError($throwable);
        }
        if ($throwable instanceof GraphQlInputException) {
            return $this->create(ErrorCode::VALIDATION, __($throwable->getMessage()), $throwable);
        }

        return $this->create(
            ErrorCode::UNKNOWN,
            __('The payment service could not process the request. Please try again.'),
            $throwable
        );
    }

    /**
     * The error for missing or rejected Buckaroo credentials
     *
     * @param \Throwable|null $cause
     * @return LocalizedException
     */
    public function configurationError(?\Throwable $cause = null): LocalizedException
    {
        return $this->create(
            ErrorCode::CONFIGURATION,
            __('The payment service is not configured correctly. Please contact the shop.'),
            $cause
        );
    }

    /**
     * Whether Buckaroo refused the credentials, anywhere in the chain of causes
     *
     * @param \Throwable $throwable
     * @return bool
     */
    public function isConfigurationError(\Throwable $throwable): bool
    {
        for ($cause = $throwable; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof SdkAuthenticationException) {
                return true;
            }
        }

        return false;
    }
}
