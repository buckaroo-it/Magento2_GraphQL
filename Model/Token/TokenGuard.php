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

namespace Buckaroo\Magento2Graphql\Model\Token;

use Buckaroo\Magento2\Model\ConfigProvider\Account;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Quote\Api\PaymentMethodManagementInterface;
use Magento\Quote\Model\Quote;

/**
 * Checks before a Hosted Fields or Click to Pay token is issued to a headless front end
 *
 * The storefront routes for these tokens only serve a checkout session with a form key. Here the
 * caller must own the cart (checked by the resolver), the cart must hold items and the method must
 * be available for it. Like the storefront, tokens are limited per cart and per IP address.
 */
class TokenGuard
{
    public const WINDOW = 600;
    public const CART_LIMIT = 10;
    private const CACHE_PREFIX = 'buckaroo_graphql_token_rl_';

    /**
     * @var PaymentMethodManagementInterface
     */
    private PaymentMethodManagementInterface $paymentMethods;

    /**
     * @var CacheInterface
     */
    private CacheInterface $cache;

    /**
     * @var Account
     */
    private Account $accountConfig;

    /**
     * @var Http
     */
    private Http $request;

    /**
     * @var ErrorMapper
     */
    private ErrorMapper $errorMapper;

    /**
     * @param PaymentMethodManagementInterface $paymentMethods
     * @param CacheInterface $cache
     * @param Account $accountConfig
     * @param Http $request
     * @param ErrorMapper $errorMapper
     */
    public function __construct(
        PaymentMethodManagementInterface $paymentMethods,
        CacheInterface $cache,
        Account $accountConfig,
        Http $request,
        ErrorMapper $errorMapper
    ) {
        $this->paymentMethods = $paymentMethods;
        $this->cache = $cache;
        $this->accountConfig = $accountConfig;
        $this->request = $request;
        $this->errorMapper = $errorMapper;
    }

    /**
     * Refuse when the cart is empty or the method is not available for it
     *
     * @param Quote $quote
     * @param string $methodCode
     *
     * @return void
     */
    public function assertAvailable(Quote $quote, string $methodCode): void
    {
        if ((int)$quote->getItemsCount() > 0) {
            foreach ($this->paymentMethods->getList((int)$quote->getId()) as $method) {
                if ($method->getCode() === $methodCode) {
                    return;
                }
            }
        }

        throw $this->errorMapper->create(
            ErrorCode::METHOD_UNAVAILABLE,
            __('This payment method is not available for this cart.')
        );
    }

    /**
     * Count a token for the cart and the caller's address, or refuse when a limit is reached
     *
     * @param string $scope
     * @param Quote $quote
     *
     * @return void
     */
    public function consume(string $scope, Quote $quote): void
    {
        $window = (int)floor(time() / self::WINDOW);
        $counters = [[$this->key($scope, $window, 'cart', (string)$quote->getId()), self::CART_LIMIT]];
        $ipLimit = (int)$this->accountConfig->getOauthTokenIpLimit($quote->getStoreId());
        if ($ipLimit > 0) {
            $counters[] = [$this->key($scope, $window, 'ip', $this->getClientIp($quote->getStoreId())), $ipLimit];
        }

        $counts = [];
        foreach ($counters as [$key, $limit]) {
            $counts[$key] = (int)$this->cache->load($key);
            if ($counts[$key] >= $limit) {
                throw $this->errorMapper->create(
                    ErrorCode::TOO_MANY_REQUESTS,
                    __('Too many token requests. Please try again later.')
                );
            }
        }
        // Not atomic: parallel requests can overshoot a limit slightly, as on the storefront
        foreach ($counts as $key => $count) {
            $this->cache->save((string)($count + 1), $key, [], self::WINDOW);
        }
    }

    /**
     * Cache key of one counter
     *
     * @param string $scope
     * @param int $window
     * @param string $type
     * @param string $subject
     *
     * @return string
     */
    private function key(string $scope, int $window, string $type, string $subject): string
    {
        return self::CACHE_PREFIX . $scope . '_' . $type . '_' . $window . '_' . hash('sha256', $subject);
    }

    /**
     * Address of the caller, read from the headers configured in the Buckaroo account settings
     *
     * @param int|string|null $storeId
     *
     * @return string
     */
    private function getClientIp($storeId): string
    {
        $headers = [];
        foreach (explode(',', strtoupper((string)$this->accountConfig->getIpHeader($storeId))) as $header) {
            $header = trim($header);
            if ($header !== '') {
                $headers[] = 'HTTP_' . str_replace('-', '_', $header);
            }
        }

        return (string)(new RemoteAddress($this->request, $headers))->getRemoteAddress();
    }
}
