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
namespace Buckaroo\Magento2Graphql\Plugin;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Session\SessionManager;
use Magento\Framework\Stdlib\Cookie\PhpCookieManager;
use Magento\Framework\Stdlib\Cookie\PublicCookieMetadata;
use Magento\Store\Model\ScopeInterface;

/**
 * Sends the session cookie of GraphQL requests with SameSite=None, when the merchant turns this on
 *
 * Only needed by front ends on another domain that keep the Magento session cookie between requests.
 * Front ends that use a customer token or a masked cart id do not need a session and should leave it off.
 *
 * @SuppressWarnings(PHPMD.CookieAndSessionMisuse)
 */
class FixSession
{
    public const XPATH_SAMESITE_NONE = 'buckaroo_magento2_graphql/configuration/session_cookie_samesite_none';

    /**
     * @var SessionManager
     */
    private $sessionManager;

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @param SessionManager $sessionManager
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        SessionManager $sessionManager,
        ScopeConfigInterface $scopeConfig
    ) {
        $this->sessionManager = $sessionManager;
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Mark the session cookie SameSite=None and Secure when enabled
     *
     * @param PhpCookieManager $subject
     * @param string $name
     * @param string $value
     * @param PublicCookieMetadata|null $metadata
     * @return array
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeSetPublicCookie(
        PhpCookieManager $subject,
        $name,
        $value,
        ?PublicCookieMetadata $metadata = null
    ) {
        if ($metadata
            && $this->scopeConfig->isSetFlag(self::XPATH_SAMESITE_NONE, ScopeInterface::SCOPE_STORE)
            && $name == $this->sessionManager->getName()
            && $metadata->getSameSite() != 'None'
        ) {
            $metadata->setSecure(true);
            $metadata->setSameSite('None');
        }
        return [$name, $value, $metadata];
    }
}
