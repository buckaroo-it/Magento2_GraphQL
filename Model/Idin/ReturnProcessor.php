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

namespace Buckaroo\Magento2Graphql\Model\Idin;

use Buckaroo\Magento2\Logging\BuckarooLoggerInterface;
use Buckaroo\Magento2\Model\RequestPush\HttppostPushRequest;
use Magento\Customer\Model\CustomerRegistry;
use Magento\Customer\Model\ResourceModel\CustomerFactory;

/**
 * Stores the iDIN result Buckaroo returns for a verification started with verifyBuckarooIdin(cart_id)
 *
 * The result is used only when the return is signed by Buckaroo and carries the id and nonce of a
 * started verification (CartVerification::complete()). It is stored for that cart; for a customer cart
 * it is also saved on that customer, like the plugin does after a session verification.
 */
class ReturnProcessor
{
    public const RESULT_PARAM = 'buckaroo_idin';
    public const RESULT_VERIFIED = 'verified';
    public const RESULT_NOT_VERIFIED = 'not_verified';

    /**
     * @var CartVerification
     */
    private CartVerification $cartVerification;

    /**
     * @var CustomerRegistry
     */
    private CustomerRegistry $customerRegistry;

    /**
     * @var CustomerFactory
     */
    private CustomerFactory $resourceFactory;

    /**
     * @var BuckarooLoggerInterface
     */
    private BuckarooLoggerInterface $logger;

    /**
     * @param CartVerification $cartVerification
     * @param CustomerRegistry $customerRegistry
     * @param CustomerFactory $resourceFactory
     * @param BuckarooLoggerInterface $logger
     */
    public function __construct(
        CartVerification $cartVerification,
        CustomerRegistry $customerRegistry,
        CustomerFactory $resourceFactory,
        BuckarooLoggerInterface $logger
    ) {
        $this->cartVerification = $cartVerification;
        $this->customerRegistry = $customerRegistry;
        $this->resourceFactory = $resourceFactory;
        $this->logger = $logger;
    }

    /**
     * Store the result and return the front-end URL to send the shopper to, or null when it is not used
     *
     * @param HttppostPushRequest $request
     *
     * @return string|null
     */
    public function process(HttppostPushRequest $request): ?string
    {
        if (count($request->getData()) === 0 || !$request->validate()) {
            $this->logger->addError(sprintf('[iDIN - GraphQL] | [%s:%s] - Return not signed', __METHOD__, __LINE__));
            return null;
        }

        $verified = $this->isVerified($request);
        $verification = $this->cartVerification->complete(
            $request->getAdditionalInformation('idin_request'),
            $request->getAdditionalInformation('idin_nonce'),
            $verified
        );
        if ($verification === null) {
            $this->logger->addError(sprintf(
                '[iDIN - GraphQL] | [%s:%s] - Return does not match a started verification',
                __METHOD__,
                __LINE__
            ));
            return null;
        }

        if ($verified && $verification['customer_id'] !== null) {
            $this->saveOnCustomer($verification['customer_id'], (string)$request->getServiceIdinConsumerbin());
        }

        return $this->withResult(
            $verification['return_url'],
            $verified ? self::RESULT_VERIFIED : self::RESULT_NOT_VERIFIED
        );
    }

    /**
     * Did the issuer confirm that the shopper is 18 or older
     *
     * @param HttppostPushRequest $request
     *
     * @return bool
     */
    private function isVerified(HttppostPushRequest $request): bool
    {
        return $request->hasPostData('primary_service', 'IDIN')
            && (string)$request->getStatusCode() === '190'
            && !empty($request->getServiceIdinConsumerbin())
            && $request->getServiceIdinIseighteenorolder() === 'True';
    }

    /**
     * Save the verification on the customer the cart belongs to
     *
     * @param int $customerId
     * @param string $consumerBin
     *
     * @return void
     */
    private function saveOnCustomer(int $customerId, string $consumerBin): void
    {
        try {
            $customer = $this->customerRegistry->retrieve($customerId);
            $customer->setData('buckaroo_idin', $consumerBin);
            $customer->setData('buckaroo_idin_iseighteenorolder', 1);
            $resource = $this->resourceFactory->create();
            $resource->saveAttribute($customer, 'buckaroo_idin');
            $resource->saveAttribute($customer, 'buckaroo_idin_iseighteenorolder');
        } catch (\Exception $e) {
            // The cart stays verified; the customer verifies again for a next cart
            $this->logger->addError(sprintf(
                '[iDIN - GraphQL] | [%s:%s] - Could not save the verification on customer %s | [ERROR]: %s',
                __METHOD__,
                __LINE__,
                $customerId,
                $e->getMessage()
            ));
        }
    }

    /**
     * Add the result to the front-end URL, before any fragment
     *
     * @param string $url
     * @param string $result
     *
     * @return string
     */
    private function withResult(string $url, string $result): string
    {
        $parts = explode('#', $url, 2);
        $parts[0] .= (strpos($parts[0], '?') === false ? '?' : '&') . self::RESULT_PARAM . '=' . $result;

        return implode('#', $parts);
    }
}
