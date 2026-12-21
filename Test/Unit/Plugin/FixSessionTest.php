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

namespace Buckaroo\Magento2Graphql\Test\Unit\Plugin;

use Buckaroo\Magento2Graphql\Plugin\FixSession;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Session\SessionManager;
use Magento\Framework\Stdlib\Cookie\PhpCookieManager;
use Magento\Framework\Stdlib\Cookie\PublicCookieMetadata;
use PHPUnit\Framework\TestCase;

class FixSessionTest extends TestCase
{
    public function testLeavesTheSessionCookieAloneByDefault(): void
    {
        $metadata = $this->metadata();
        $metadata->expects($this->never())->method('setSameSite');

        $this->plugin(false)->beforeSetPublicCookie($this->cookieManager(), 'PHPSESSID', 'x', $metadata);
    }

    public function testSetsSameSiteNoneWhenEnabled(): void
    {
        $metadata = $this->metadata();
        $metadata->expects($this->once())->method('setSameSite')->with('None');
        $metadata->expects($this->once())->method('setSecure')->with(true);

        $this->plugin(true)->beforeSetPublicCookie($this->cookieManager(), 'PHPSESSID', 'x', $metadata);
    }

    public function testOtherCookiesAreNotChanged(): void
    {
        $metadata = $this->metadata();
        $metadata->expects($this->never())->method('setSameSite');

        $this->plugin(true)->beforeSetPublicCookie($this->cookieManager(), 'form_key', 'x', $metadata);
    }

    private function cookieManager(): PhpCookieManager
    {
        return $this->createMock(PhpCookieManager::class);
    }

    private function metadata(): PublicCookieMetadata
    {
        $metadata = $this->createMock(PublicCookieMetadata::class);
        $metadata->method('getSameSite')->willReturn('Lax');

        return $metadata;
    }

    private function plugin(bool $enabled): FixSession
    {
        $session = $this->createMock(SessionManager::class);
        $session->method('getName')->willReturn('PHPSESSID');
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn($enabled);

        return new FixSession($session, $config);
    }
}
