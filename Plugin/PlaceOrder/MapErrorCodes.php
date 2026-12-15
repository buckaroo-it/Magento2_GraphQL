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

namespace Buckaroo\Magento2Graphql\Plugin\PlaceOrder;

use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\GatewayOutcome;
use Buckaroo\Magento2Graphql\Model\Error\PlaceOrderException;
use GraphQL\Error\ClientAware;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Magento\QuoteGraphQl\Model\Resolver\PlaceOrder;

/**
 * Gives placeOrder errors of Buckaroo payments and of the iDIN check a Buckaroo code instead of Magento's
 * general one
 *
 * Magento 2.4.7 and 2.4.8 return the error in placeOrder.errors with code UNDEFINED; the message stays
 * Magento's, which for a refusal already holds the message Buckaroo returned for the shopper. Magento 2.4.9
 * throws a GraphQL error with error_code UNABLE_TO_PLACE_ORDER or UNDEFINED and replaces the message by a
 * general one; that error is replaced by one with the Buckaroo code and the message of the original error.
 */
class MapErrorCodes
{
    private const CORE_UNDEFINED = 'UNDEFINED';
    private const CORE_UNABLE_TO_PLACE_ORDER = 'UNABLE_TO_PLACE_ORDER';
    private const METHOD_NOT_AVAILABLE = 'The requested Payment Method is not available';
    private const BUCKAROO_METHOD_PREFIX = 'buckaroo_magento2_';

    /**
     * @var GatewayOutcome
     */
    private GatewayOutcome $gatewayOutcome;

    /**
     * @var MaskedQuoteIdToQuoteIdInterface
     */
    private MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId;

    /**
     * @var CartRepositoryInterface
     */
    private CartRepositoryInterface $cartRepository;

    /**
     * @param GatewayOutcome $gatewayOutcome
     * @param MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId
     * @param CartRepositoryInterface $cartRepository
     */
    public function __construct(
        GatewayOutcome $gatewayOutcome,
        MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId,
        CartRepositoryInterface $cartRepository
    ) {
        $this->gatewayOutcome = $gatewayOutcome;
        $this->maskedQuoteIdToQuoteId = $maskedQuoteIdToQuoteId;
        $this->cartRepository = $cartRepository;
    }

    /**
     * Start every placeOrder without the outcome of an earlier one
     *
     * @param PlaceOrder $subject
     * @return null
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeResolve(PlaceOrder $subject)
    {
        $this->gatewayOutcome->_resetState();
        return null;
    }

    /**
     * Replace the general GraphQL error of Magento 2.4.9 by one with the Buckaroo code
     *
     * @param PlaceOrder $subject
     * @param callable $proceed
     * @param Field $field
     * @param mixed $context
     * @param ResolveInfo $info
     * @param array|null $value
     * @param array|null $args
     * @return mixed
     * @throws GraphQlInputException
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundResolve(
        PlaceOrder $subject,
        callable $proceed,
        Field $field,
        $context,
        ResolveInfo $info,
        ?array $value = null,
        ?array $args = null
    ) {
        try {
            return $proceed($field, $context, $info, $value, $args);
        } catch (GraphQlInputException $exception) {
            throw $this->mapException($exception, $args['input']['cart_id'] ?? null);
        }
    }

    /**
     * Replace UNDEFINED by the Buckaroo code
     *
     * @param PlaceOrder $subject
     * @param mixed $result
     * @param Field $field
     * @param mixed $context
     * @param ResolveInfo $info
     * @param array|null $value
     * @param array|null $args
     * @return mixed
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterResolve(
        PlaceOrder $subject,
        $result,
        Field $field,
        $context,
        ResolveInfo $info,
        ?array $value = null,
        ?array $args = null
    ) {
        if (!is_array($result) || empty($result['errors']) || !is_array($result['errors'])) {
            return $result;
        }

        foreach ($result['errors'] as $i => $error) {
            if (($error['code'] ?? null) !== self::CORE_UNDEFINED) {
                continue;
            }
            $code = $this->getErrorCode((string)($error['message'] ?? ''), $args['input']['cart_id'] ?? null);
            if ($code !== null) {
                $result['errors'][$i]['code'] = $code;
            }
        }

        return $result;
    }

    /**
     * The error with the Buckaroo code, or the same error when it is not about a Buckaroo payment
     *
     * @param GraphQlInputException $exception
     * @param mixed $maskedCartId
     * @return GraphQlInputException
     */
    private function mapException(GraphQlInputException $exception, $maskedCartId): GraphQlInputException
    {
        $coreExtensions = $exception->getExtensions();
        $coreCode = $coreExtensions['error_code'] ?? self::CORE_UNDEFINED;
        if ($coreCode !== self::CORE_UNDEFINED && $coreCode !== self::CORE_UNABLE_TO_PLACE_ORDER) {
            return $exception;
        }

        $cause = $this->getCause($exception);
        $code = $this->getErrorCode($cause->getMessage(), $maskedCartId);
        if ($code === null) {
            return $exception;
        }

        // Only Magento errors carry a message meant for the client; for anything else Magento's general one stays
        $message = $code !== ErrorCode::UNKNOWN && $cause instanceof LocalizedException
            ? $cause->getMessage()
            : $exception->getMessage();

        return new PlaceOrderException(__($message), $code, $exception, $coreExtensions);
    }

    /**
     * The error the order failed with, before Magento turned it into a GraphQL error
     *
     * @param \Throwable $exception
     * @return \Throwable
     */
    private function getCause(\Throwable $exception): \Throwable
    {
        for ($cause = $exception->getPrevious(); $cause !== null; $cause = $cause->getPrevious()) {
            if (!$cause instanceof ClientAware) {
                return $cause;
            }
        }

        return $exception;
    }

    /**
     * The Buckaroo code for this error, or null when it is not about a Buckaroo payment
     *
     * @param string $message
     * @param mixed $maskedCartId
     * @return string|null
     */
    private function getErrorCode(string $message, $maskedCartId): ?string
    {
        $gatewayError = $this->gatewayOutcome->getErrorCode();
        if ($gatewayError !== null) {
            return $gatewayError;
        }

        if (strpos($message, self::METHOD_NOT_AVAILABLE) !== false && $this->hasBuckarooMethod($maskedCartId)) {
            return ErrorCode::METHOD_UNAVAILABLE;
        }

        return null;
    }

    /**
     * Whether a Buckaroo method is selected on the cart
     *
     * Only used to choose the error code; nothing of the cart is returned.
     *
     * @param mixed $maskedCartId
     * @return bool
     */
    private function hasBuckarooMethod($maskedCartId): bool
    {
        if (!is_string($maskedCartId) || $maskedCartId === '') {
            return false;
        }

        try {
            $quote = $this->cartRepository->get($this->maskedQuoteIdToQuoteId->execute($maskedCartId));
            $method = (string)$quote->getPayment()->getMethod();
        } catch (\Throwable $throwable) {
            return false;
        }

        return strpos($method, self::BUCKAROO_METHOD_PREFIX) === 0;
    }
}
