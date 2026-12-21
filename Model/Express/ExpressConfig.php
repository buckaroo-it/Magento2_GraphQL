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

namespace Buckaroo\Magento2Graphql\Model\Express;

use Buckaroo\Magento2\Model\ConfigProvider\Account;
use Buckaroo\Magento2\Model\ConfigProvider\Method\Ideal;
use Buckaroo\Magento2\Model\ConfigProvider\Method\Paypal;
use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Settings a headless front end needs for the PayPal Express and iDEAL Fast Checkout buttons,
 * the same values the plugin's product and cart page buttons get
 */
class ExpressConfig
{
    /**
     * @var Paypal
     */
    private Paypal $paypal;

    /**
     * @var Ideal
     */
    private Ideal $ideal;

    /**
     * @var Account
     */
    private Account $account;

    /**
     * @var EncryptorInterface
     */
    private EncryptorInterface $encryptor;

    /**
     * @param Paypal $paypal
     * @param Ideal $ideal
     * @param Account $account
     * @param EncryptorInterface $encryptor
     */
    public function __construct(Paypal $paypal, Ideal $ideal, Account $account, EncryptorInterface $encryptor)
    {
        $this->paypal = $paypal;
        $this->ideal = $ideal;
        $this->account = $account;
        $this->encryptor = $encryptor;
    }

    /**
     * Whether the express flow of the method is turned on
     *
     * @param string $methodCode
     * @param int|string|null $store
     *
     * @return bool
     */
    public function isEnabled(string $methodCode, $store = null): bool
    {
        if ($methodCode === Paypal::CODE) {
            return $this->paypal->isEnabled($store);
        }
        if ($methodCode === Ideal::CODE) {
            return (bool)$this->ideal->getActive($store) && (bool)$this->ideal->isFastCheckoutEnabled($store);
        }

        return false;
    }

    /**
     * Express settings as buckaroo_additional entries (key/value), empty for other methods
     *
     * @param string $methodCode
     * @param int|string|null $store
     *
     * @return array<int, array{key: string, value: string}>
     */
    public function getEntries(string $methodCode, $store = null): array
    {
        if (!$this->isEnabled($methodCode, $store)) {
            return [];
        }

        if ($methodCode === Ideal::CODE) {
            return $this->toEntries('fastCheckout.', [
                'enabled' => '1',
                'availableButtons' => (string)$this->ideal->getExpressButtons($store),
            ]);
        }

        $testMode = (int)$this->paypal->getActive($store) === 1;
        $merchantId = $testMode ? (string)$this->paypal->getExpressSandboxMerchantId($store) : '';
        if ($merchantId === '') {
            $merchantId = (string)$this->paypal->getExpressMerchantId($store);
        }

        return $this->toEntries('express.', [
            'availableButtons' => (string)$this->paypal->getExpressButtons($store),
            'merchantId' => $merchantId,
            'websiteKey' => (string)$this->encryptor->decrypt((string)$this->account->getMerchantKey($store)),
            'buttonColor' => $this->paypal->getButtonColor($store),
            'buttonShape' => $this->paypal->getButtonShape($store),
            'isTestMode' => $testMode ? '1' : '0',
        ]);
    }

    /**
     * Key/value entries with a key prefix
     *
     * @param string $prefix
     * @param array $values Setting name => value
     *
     * @return array<int, array{key: string, value: string}>
     */
    private function toEntries(string $prefix, array $values): array
    {
        $entries = [];
        foreach ($values as $key => $value) {
            $entries[] = ['key' => $prefix . $key, 'value' => $value];
        }

        return $entries;
    }
}
