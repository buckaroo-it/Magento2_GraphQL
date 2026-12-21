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

namespace Buckaroo\Magento2Graphql\Model;

use Laminas\Uri\UriFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\InputException;
use Magento\Sales\Model\Order;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Headless return URL: where the shopper is sent after Magento has processed the Buckaroo return.
 *
 * Buckaroo returns the shopper to the plugin's own buckaroo/redirect/process, which checks the
 * signature and updates the order. For orders placed through GraphQL the shopper is then sent on
 * with a plain GET to this URL. The URL comes from placeOrder (buckaroo_return_url), the deprecated
 * setBuckarooReturnUrl or the store's default, and must be http(s) on an allowed host.
 */
class ReturnUrl
{
    /**
     * Payment additional information key; the plugin's own key (buckaroo_return_url) is deliberately not used
     * so that Buckaroo keeps returning to Magento
     */
    public const PAYMENT_KEY = 'buckaroo_graphql_return_url';

    /**
     * Set on the payment of every Buckaroo order placed through GraphQL placeOrder
     */
    public const GRAPHQL_ORDER_KEY = 'buckaroo_graphql_order';

    /**
     * Key used by module 1.x and setBuckarooReturnUrl before 2.0.0; still marks older orders as GraphQL orders
     */
    public const LEGACY_PAYMENT_KEY = 'buckaroo_return_url';

    public const XPATH_DEFAULT_URL = 'buckaroo_magento2_graphql/configuration/return_url';
    public const XPATH_ALLOWED_HOSTS = 'buckaroo_magento2_graphql/configuration/allowed_return_hosts';

    /**
     * @var ScopeConfigInterface
     */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @var StoreManagerInterface
     */
    private StoreManagerInterface $storeManager;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(ScopeConfigInterface $scopeConfig, StoreManagerInterface $storeManager)
    {
        $this->scopeConfig = $scopeConfig;
        $this->storeManager = $storeManager;
    }

    /**
     * The return URL to store for a new order: the given one (validated) or the store default
     *
     * @param mixed $url
     * @param int $storeId
     * @return string|null
     * @throws InputException
     */
    public function resolve($url, int $storeId): ?string
    {
        if ($url === null || $url === '') {
            $default = trim((string)$this->scopeConfig->getValue(
                self::XPATH_DEFAULT_URL,
                ScopeInterface::SCOPE_STORE,
                $storeId
            ));

            return $default !== '' && $this->isAllowed($default, $storeId) ? $default : null;
        }

        $this->assertAllowed($url, $storeId);

        return (string)$url;
    }

    /**
     * Refuse a return URL that is not http(s) on an allowed host
     *
     * @param mixed $url
     * @param int $storeId
     * @return void
     * @throws InputException
     */
    public function assertAllowed($url, int $storeId): void
    {
        if (!$this->isAllowed($url, $storeId)) {
            throw new InputException(__(
                'The return URL must be an http(s) URL on a host that is allowed in the Buckaroo GraphQL configuration.'
            ), ErrorCode::VALIDATION);
        }
    }

    /**
     * Replace the placeholders of the stored return URL for an order
     *
     * @param string $template
     * @param Order $order
     * @param string $paymentToken
     * @return string
     */
    public function render(string $template, Order $order, string $paymentToken): string
    {
        return strtr($template, [
            '{{order_number}}' => rawurlencode((string)$order->getIncrementId()),
            '{{payment_token}}' => rawurlencode($paymentToken),
        ]);
    }

    /**
     * Whether the URL is http(s) and its host is the store's own host or in the allowed hosts
     *
     * @param mixed $url
     * @param int $storeId
     * @return bool
     */
    private function isAllowed($url, int $storeId): bool
    {
        if (!is_string($url) || strlen($url) > 2048) {
            return false;
        }

        // Placeholders are not valid URL characters; check the URL as it will be sent
        $check = strtr($url, ['{{order_number}}' => '1', '{{payment_token}}' => 'token']);
        if (filter_var($check, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        try {
            $uri = UriFactory::factory($check);
        } catch (\Throwable $e) {
            return false;
        }

        $host = strtolower((string)$uri->getHost());

        return in_array(strtolower((string)$uri->getScheme()), ['http', 'https'], true)
            && $host !== ''
            && in_array($host, $this->getAllowedHosts($storeId), true);
    }

    /**
     * The store's own host plus the configured hosts (comma or newline separated)
     *
     * @param int $storeId
     * @return string[]
     */
    private function getAllowedHosts(int $storeId): array
    {
        $hosts = preg_split('/[\s,]+/', strtolower((string)$this->scopeConfig->getValue(
            self::XPATH_ALLOWED_HOSTS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ))) ?: [];

        try {
            $baseUrl = $this->storeManager->getStore($storeId)->getBaseUrl();
            $hosts[] = strtolower((string)UriFactory::factory($baseUrl)->getHost());
        } catch (\Throwable $e) {
            // An unknown store only has the configured hosts
            unset($e);
        }

        return array_values(array_filter(array_unique($hosts)));
    }
}
