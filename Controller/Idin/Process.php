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

namespace Buckaroo\Magento2Graphql\Controller\Idin;

use Buckaroo\Magento2\Model\RequestPush\HttppostPushRequest;
use Buckaroo\Magento2\Model\RequestPush\RequestPushFactory;
use Buckaroo\Magento2Graphql\Model\Idin\ReturnProcessor;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Return from the iDIN issuer for a verification started with verifyBuckarooIdin(cart_id)
 *
 * Buckaroo posts the signed result here (no Magento session involved); the shopper is then sent to
 * the front-end return_url of the verification. A return that is not used goes to the store home page.
 */
class Process implements HttpPostActionInterface, CsrfAwareActionInterface
{
    /**
     * @var RequestPushFactory
     */
    private RequestPushFactory $requestPushFactory;

    /**
     * @var ReturnProcessor
     */
    private ReturnProcessor $returnProcessor;

    /**
     * @var RedirectFactory
     */
    private RedirectFactory $redirectFactory;

    /**
     * @var StoreManagerInterface
     */
    private StoreManagerInterface $storeManager;

    /**
     * @param RequestPushFactory $requestPushFactory
     * @param ReturnProcessor $returnProcessor
     * @param RedirectFactory $redirectFactory
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        RequestPushFactory $requestPushFactory,
        ReturnProcessor $returnProcessor,
        RedirectFactory $redirectFactory,
        StoreManagerInterface $storeManager
    ) {
        $this->requestPushFactory = $requestPushFactory;
        $this->returnProcessor = $returnProcessor;
        $this->redirectFactory = $redirectFactory;
        $this->storeManager = $storeManager;
    }

    /**
     * @inheritdoc
     */
    public function execute(): Redirect
    {
        $request = $this->requestPushFactory->createFromFormPost();
        $url = $request instanceof HttppostPushRequest ? $this->returnProcessor->process($request) : null;

        return $this->redirectFactory->create()->setUrl($url ?? $this->storeManager->getStore()->getBaseUrl());
    }

    /**
     * Buckaroo posts the result without a form key; the result is checked by signature and nonce instead
     *
     * @param RequestInterface $request
     *
     * @return InvalidRequestException|null
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * @inheritdoc
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}
