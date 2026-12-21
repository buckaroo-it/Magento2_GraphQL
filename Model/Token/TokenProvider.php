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

use Buckaroo\Magento2\Model\ConfigProvider\Method\Clicktopay;
use Buckaroo\Magento2\Model\ConfigProvider\Method\Creditcards;
use Buckaroo\Magento2\Model\ConfigProvider\Method\Mrcash;
use Buckaroo\Magento2\Service\Creditcard\HostedFieldsTokenClient;
use Buckaroo\Magento2\Service\OauthTokenService;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Gets Hosted Fields and Click to Pay tokens with the store's credentials, through the plugin's token
 * services (the ones the storefront routes use). Only the token is returned, never the credentials.
 */
class TokenProvider
{
    public const CLICKTOPAY_SCOPE = 'clicktopay:save';

    /**
     * @var Creditcards
     */
    private Creditcards $creditcards;

    /**
     * @var Mrcash
     */
    private Mrcash $mrcash;

    /**
     * @var Clicktopay
     */
    private Clicktopay $clicktopay;

    /**
     * @var HostedFieldsTokenClient
     */
    private HostedFieldsTokenClient $hostedFieldsClient;

    /**
     * @var OauthTokenService
     */
    private OauthTokenService $tokenService;

    /**
     * @var EncryptorInterface
     */
    private EncryptorInterface $encryptor;

    /**
     * @var ErrorMapper
     */
    private ErrorMapper $errorMapper;

    /**
     * @param Creditcards $creditcards
     * @param Mrcash $mrcash
     * @param Clicktopay $clicktopay
     * @param HostedFieldsTokenClient $hostedFieldsClient
     * @param OauthTokenService $tokenService
     * @param EncryptorInterface $encryptor
     * @param ErrorMapper $errorMapper
     */
    public function __construct(
        Creditcards $creditcards,
        Mrcash $mrcash,
        Clicktopay $clicktopay,
        HostedFieldsTokenClient $hostedFieldsClient,
        OauthTokenService $tokenService,
        EncryptorInterface $encryptor,
        ErrorMapper $errorMapper
    ) {
        $this->creditcards = $creditcards;
        $this->mrcash = $mrcash;
        $this->clicktopay = $clicktopay;
        $this->hostedFieldsClient = $hostedFieldsClient;
        $this->tokenService = $tokenService;
        $this->encryptor = $encryptor;
        $this->errorMapper = $errorMapper;
    }

    /**
     * Hosted Fields token and the card services it may be used for
     *
     * @param string $methodCode buckaroo_magento2_creditcards or buckaroo_magento2_mrcash
     * @param int $storeId
     *
     * @return array{access_token: string, expires_in: int, issuers: string[]}
     */
    public function hostedFields(string $methodCode, int $storeId): array
    {
        $config = $methodCode === Mrcash::CODE ? $this->mrcash : $this->creditcards;
        $issuers = array_values(array_map('strval', $config->getSupportedServices()));
        if ($issuers === []) {
            throw $this->errorMapper->create(
                ErrorCode::CONFIGURATION,
                __('No card types are enabled for Hosted Fields.')
            );
        }

        $token = $this->hostedFieldsClient->fetchToken(
            $this->credential($config->getHostedFieldsClientId($storeId)),
            $this->credential($config->getHostedFieldsClientSecret($storeId))
        );

        return $this->toOutput($token) + ['issuers' => $issuers];
    }

    /**
     * Click to Pay token
     *
     * @param int $storeId
     *
     * @return array{access_token: string, expires_in: int}
     */
    public function clickToPay(int $storeId): array
    {
        return $this->toOutput($this->tokenService->getToken(
            $this->credential($this->clicktopay->getClientId($storeId)),
            $this->credential($this->clicktopay->getClientSecret($storeId)),
            self::CLICKTOPAY_SCOPE
        ));
    }

    /**
     * Decrypt a stored credential; refuse when it is missing
     *
     * @param mixed $value
     *
     * @return string
     */
    private function credential($value): string
    {
        $plain = '';
        if (is_string($value) && $value !== '') {
            try {
                $plain = (string)$this->encryptor->decrypt($value);
            } catch (\Exception $e) {
                $plain = '';
            }
        }
        if ($plain === '') {
            throw $this->errorMapper->create(
                ErrorCode::CONFIGURATION,
                __('The Buckaroo credentials for this payment method are not configured.')
            );
        }

        return $plain;
    }

    /**
     * Token and lifetime, or a configuration error when Buckaroo gave no token
     *
     * @param array|null $token
     *
     * @return array{access_token: string, expires_in: int}
     */
    private function toOutput(?array $token): array
    {
        if (empty($token['access_token'])) {
            throw $this->errorMapper->create(
                ErrorCode::CONFIGURATION,
                __('Buckaroo did not issue a token. Check the credentials of this payment method.')
            );
        }

        return ['access_token' => (string)$token['access_token'], 'expires_in' => (int)($token['expires_in'] ?? 0)];
    }
}
