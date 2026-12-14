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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model\Token;

use Buckaroo\Magento2\Logging\Log;
use Buckaroo\Magento2\Model\ConfigProvider\Method\Clicktopay;
use Buckaroo\Magento2\Model\ConfigProvider\Method\Creditcards;
use Buckaroo\Magento2\Model\ConfigProvider\Method\Mrcash;
use Buckaroo\Magento2\Service\Creditcard\HostedFieldsTokenClient;
use Buckaroo\Magento2\Service\OauthTokenService;
use Buckaroo\Magento2Graphql\Model\Error\BuckarooErrorInterface;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Model\Error\ErrorMapper;
use Buckaroo\Magento2Graphql\Model\Token\TokenProvider;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TokenProviderTest extends TestCase
{
    /**
     * @var Creditcards|MockObject
     */
    private $creditcards;

    /**
     * @var Mrcash|MockObject
     */
    private $mrcash;

    /**
     * @var Clicktopay|MockObject
     */
    private $clicktopay;

    /**
     * @var HostedFieldsTokenClient|MockObject
     */
    private $hostedFieldsClient;

    /**
     * @var OauthTokenService|MockObject
     */
    private $tokenService;

    protected function setUp(): void
    {
        $this->creditcards = $this->createMock(Creditcards::class);
        $this->mrcash = $this->createMock(Mrcash::class);
        $this->clicktopay = $this->createMock(Clicktopay::class);
        $this->hostedFieldsClient = $this->createMock(HostedFieldsTokenClient::class);
        $this->tokenService = $this->createMock(OauthTokenService::class);
    }

    public function testAHostedFieldsTokenIsFetchedWithTheStoreCredentials(): void
    {
        $this->creditcards->method('getSupportedServices')->willReturn(['visa', 'mastercard']);
        $this->creditcards->expects($this->once())->method('getHostedFieldsClientId')->with(2)->willReturn('enc:id');
        $this->creditcards->expects($this->once())->method('getHostedFieldsClientSecret')->with(2)
            ->willReturn('enc:secret');
        $this->hostedFieldsClient->expects($this->once())->method('fetchToken')->with('id', 'secret')
            ->willReturn(['access_token' => 'tok', 'expires_in' => '840', 'scope' => 'x']);

        $this->assertSame(
            ['access_token' => 'tok', 'expires_in' => 840, 'issuers' => ['visa', 'mastercard']],
            $this->provider()->hostedFields('buckaroo_magento2_creditcards', 2)
        );
    }

    public function testBancontactUsesItsOwnConfiguration(): void
    {
        $this->mrcash->method('getSupportedServices')->willReturn(['bancontactmrcash']);
        $this->mrcash->method('getHostedFieldsClientId')->willReturn('enc:bid');
        $this->mrcash->method('getHostedFieldsClientSecret')->willReturn('enc:bsecret');
        $this->creditcards->expects($this->never())->method('getHostedFieldsClientId');
        $this->hostedFieldsClient->expects($this->once())->method('fetchToken')->with('bid', 'bsecret')
            ->willReturn(['access_token' => 'tok', 'expires_in' => 60]);

        $this->assertSame(['bancontactmrcash'], $this->provider()->hostedFields('buckaroo_magento2_mrcash', 1)['issuers']);
    }

    public function testNoEnabledCardTypesIsAConfigurationError(): void
    {
        $this->creditcards->method('getSupportedServices')->willReturn([]);
        $this->hostedFieldsClient->expects($this->never())->method('fetchToken');

        $this->assertErrorCode(ErrorCode::CONFIGURATION, function () {
            $this->provider()->hostedFields('buckaroo_magento2_creditcards', 1);
        });
    }

    /**
     * @dataProvider missingCredentialProvider
     */
    #[DataProvider('missingCredentialProvider')]
    public function testAMissingCredentialIsAConfigurationError($clientId): void
    {
        $this->creditcards->method('getSupportedServices')->willReturn(['visa']);
        $this->creditcards->method('getHostedFieldsClientId')->willReturn($clientId);
        $this->creditcards->method('getHostedFieldsClientSecret')->willReturn('enc:secret');
        $this->hostedFieldsClient->expects($this->never())->method('fetchToken');

        $this->assertErrorCode(ErrorCode::CONFIGURATION, function () {
            $this->provider()->hostedFields('buckaroo_magento2_creditcards', 1);
        });
    }

    public static function missingCredentialProvider(): array
    {
        return ['null' => [null], 'empty' => [''], 'decrypts to empty' => ['enc:'], 'undecryptable' => ['broken']];
    }

    public function testNoTokenFromBuckarooIsAConfigurationError(): void
    {
        $this->creditcards->method('getSupportedServices')->willReturn(['visa']);
        $this->creditcards->method('getHostedFieldsClientId')->willReturn('enc:id');
        $this->creditcards->method('getHostedFieldsClientSecret')->willReturn('enc:secret');
        $this->hostedFieldsClient->method('fetchToken')->willReturn(null);

        $this->assertErrorCode(ErrorCode::CONFIGURATION, function () {
            $this->provider()->hostedFields('buckaroo_magento2_creditcards', 1);
        });
    }

    public function testAClickToPayTokenUsesItsScope(): void
    {
        $this->clicktopay->method('getClientId')->with(3)->willReturn('enc:cid');
        $this->clicktopay->method('getClientSecret')->with(3)->willReturn('enc:csecret');
        $this->tokenService->expects($this->once())->method('getToken')
            ->with('cid', 'csecret', TokenProvider::CLICKTOPAY_SCOPE)
            ->willReturn(['access_token' => 'ctp', 'expires_in' => 300]);

        $this->assertSame(['access_token' => 'ctp', 'expires_in' => 300], $this->provider()->clickToPay(3));
    }

    private function provider(): TokenProvider
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('decrypt')->willReturnCallback(function (string $value) {
            if (strpos($value, 'enc:') !== 0) {
                throw new \Exception('cannot decrypt');
            }
            return substr($value, 4);
        });

        return new TokenProvider(
            $this->creditcards,
            $this->mrcash,
            $this->clicktopay,
            $this->hostedFieldsClient,
            $this->tokenService,
            $encryptor,
            new ErrorMapper($this->createMock(Log::class))
        );
    }

    private function assertErrorCode(string $code, callable $call): void
    {
        try {
            $call();
        } catch (BuckarooErrorInterface $e) {
            $this->assertSame($code, $e->getErrorCode());
            return;
        }
        $this->fail('Expected error ' . $code);
    }
}
