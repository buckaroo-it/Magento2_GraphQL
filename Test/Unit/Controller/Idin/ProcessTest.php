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

namespace Buckaroo\Magento2Graphql\Test\Unit\Controller\Idin;

use Buckaroo\Magento2\Api\Data\PushRequestInterface;
use Buckaroo\Magento2\Model\RequestPush\HttppostPushRequest;
use Buckaroo\Magento2\Model\RequestPush\RequestPushFactory;
use Buckaroo\Magento2Graphql\Controller\Idin\Process;
use Buckaroo\Magento2Graphql\Model\Idin\ReturnProcessor;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class ProcessTest extends TestCase
{
    public function testSendsTheShopperToTheFrontEnd(): void
    {
        $request = $this->createMock(HttppostPushRequest::class);
        $processor = $this->createMock(ReturnProcessor::class);
        $processor->expects($this->once())->method('process')->with($request)
            ->willReturn('https://shop.test/idin?buckaroo_idin=verified');

        $this->assertSame(
            'https://shop.test/idin?buckaroo_idin=verified',
            $this->execute($request, $processor)
        );
    }

    public function testAReturnThatIsNotUsedGoesToTheStoreHomePage(): void
    {
        $processor = $this->createMock(ReturnProcessor::class);
        $processor->method('process')->willReturn(null);

        $this->assertSame(
            'https://magento.test/',
            $this->execute($this->createMock(HttppostPushRequest::class), $processor)
        );
    }

    public function testOnlyFormPostReturnsAreProcessed(): void
    {
        $processor = $this->createMock(ReturnProcessor::class);
        $processor->expects($this->never())->method('process');

        $this->assertSame(
            'https://magento.test/',
            $this->execute($this->createMock(PushRequestInterface::class), $processor)
        );
    }

    public function testAcceptsPostOnlyWithoutAFormKey(): void
    {
        $controller = $this->controller(
            $this->createMock(RequestPushFactory::class),
            $this->createMock(ReturnProcessor::class),
            $this->createMock(RedirectFactory::class)
        );

        $this->assertNotInstanceOf(HttpGetActionInterface::class, $controller);
        $this->assertTrue($controller->validateForCsrf($this->createMock(RequestInterface::class)));
        $this->assertNull($controller->createCsrfValidationException($this->createMock(RequestInterface::class)));
    }

    private function execute(PushRequestInterface $request, ReturnProcessor $processor): string
    {
        $factory = $this->createMock(RequestPushFactory::class);
        $factory->method('createFromFormPost')->willReturn($request);
        $url = null;
        $redirect = $this->createMock(Redirect::class);
        $redirect->method('setUrl')->willReturnCallback(function ($value) use (&$url, $redirect) {
            $url = $value;
            return $redirect;
        });
        $redirectFactory = $this->createMock(RedirectFactory::class);
        $redirectFactory->method('create')->willReturn($redirect);

        $this->assertSame($redirect, $this->controller($factory, $processor, $redirectFactory)->execute());

        return $url;
    }

    private function controller(
        RequestPushFactory $factory,
        ReturnProcessor $processor,
        RedirectFactory $redirectFactory
    ): Process {
        $store = $this->createMock(Store::class);
        $store->method('getBaseUrl')->willReturn('https://magento.test/');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new Process($factory, $processor, $redirectFactory, $storeManager);
    }
}
