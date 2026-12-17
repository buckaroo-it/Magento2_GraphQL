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

namespace Buckaroo\Magento2Graphql\Model\Payment;

use Buckaroo\Magento2\Model\ConfigProvider\Method\Factory as MethodConfigProviderFactory;
use Buckaroo\Magento2Graphql\Model\Express\ExpressConfig;
use Magento\Framework\App\Area;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\View\DesignInterface;

/**
 * Checkout configuration of a Buckaroo payment method for available_payment_methods.buckaroo_additional.
 *
 * Plugin 2.x builds the Luma checkout configuration of every method in one place
 * (AbstractConfigProvider::fullConfig(), under payment.buckaroo.<method code>). This class returns
 * that same configuration, so every method, including new ones, is covered without a class per
 * method. Values are flattened into the key/value(s) list of BuckarooAdditionalData:
 * scalars become value, lists of objects with a code (issuers, cards, giftcards, genders) become
 * values, lists of scalars become a comma separated value and nested objects become "parent.child" keys.
 *
 * The configuration is built with the store's frontend theme, as in the Luma checkout, so logo and image
 * URLs point to the storefront theme instead of the graphql area, which has no theme and no static files.
 *
 * buckaroo_logo and buckaroo_issuers read the same entries, so the typed fields never differ from
 * buckaroo_additional. Each method is built once per request.
 */
class MethodConfig implements ResetAfterRequestInterface
{
    /**
     * Keys that only make sense in the Luma checkout (they carry a session form key)
     */
    private const SKIPPED_KEYS = ['redirecturl'];

    /**
     * Keys of the option lists that are the method's issuers (card brands, giftcards)
     */
    private const ISSUER_KEYS = ['cards', 'creditcards', 'availableGiftcards'];

    /**
     * @var array[] Entries per method code, for this request
     */
    private array $entries = [];

    /**
     * @var MethodConfigProviderFactory
     */
    private MethodConfigProviderFactory $configProviderFactory;

    /**
     * @var ExpressConfig
     */
    private ExpressConfig $expressConfig;

    /**
     * @var DesignInterface
     */
    private DesignInterface $design;

    /**
     * @param MethodConfigProviderFactory $configProviderFactory
     * @param ExpressConfig $expressConfig
     * @param DesignInterface $design
     */
    public function __construct(
        MethodConfigProviderFactory $configProviderFactory,
        ExpressConfig $expressConfig,
        DesignInterface $design
    ) {
        $this->configProviderFactory = $configProviderFactory;
        $this->expressConfig = $expressConfig;
        $this->design = $design;
    }

    /**
     * Get the checkout configuration of a Buckaroo method as BuckarooAdditionalData entries
     *
     * @param string $methodCode
     * @return array
     */
    public function get(string $methodCode): array
    {
        if (!array_key_exists($methodCode, $this->entries)) {
            $this->entries[$methodCode] = $this->build($methodCode);
        }

        return $this->entries[$methodCode];
    }

    /**
     * The logo URL of a Buckaroo method, the "logo" entry of its configuration
     *
     * @param string $methodCode
     * @return string|null null for other methods, or when the method has no logo
     */
    public function getLogo(string $methodCode): ?string
    {
        foreach ($this->get($methodCode) as $entry) {
            if ($entry['key'] === 'logo') {
                return ($entry['value'] ?? '') !== '' ? $entry['value'] : null;
            }
        }

        return null;
    }

    /**
     * The issuers of a Buckaroo method (card brands, giftcards) with code, name and logo
     *
     * @param string $methodCode
     * @return array[]|null null when the method has no issuer list
     */
    public function getIssuers(string $methodCode): ?array
    {
        foreach ($this->get($methodCode) as $entry) {
            if (in_array($entry['key'], self::ISSUER_KEYS, true) && isset($entry['values'])) {
                return array_map(
                    static fn(array $option): array => [
                        'code' => $option['code'],
                        'name' => $option['name'],
                        'logo' => $option['img'],
                    ],
                    $entry['values']
                );
            }
        }

        return null;
    }

    /**
     * @inheritdoc
     */
    public function _resetState(): void
    {
        $this->entries = [];
    }

    /**
     * Build the BuckarooAdditionalData entries of a method
     *
     * @param string $methodCode
     * @return array
     */
    private function build(string $methodCode): array
    {
        if (strpos($methodCode, 'buckaroo_magento2_') !== 0
            || !$this->configProviderFactory->has($methodCode)
        ) {
            return [];
        }

        $config = $this->getFrontendConfig($methodCode);
        $methodConfig = $config['payment']['buckaroo'][$methodCode] ?? [];

        if (!is_array($methodConfig) || $methodConfig === []) {
            return [];
        }

        // The express button settings are not part of the checkout configuration in the plugin
        return array_merge($this->flatten($methodConfig), $this->expressConfig->getEntries($methodCode));
    }

    /**
     * The checkout configuration of a method, built with the store's frontend theme
     *
     * Only the design area and theme are switched (not a full store emulation), so locale and translations
     * are not reloaded for every method in available_payment_methods.
     *
     * @param string $methodCode
     * @return array
     */
    private function getFrontendConfig(string $methodCode): array
    {
        $configProvider = $this->configProviderFactory->get($methodCode);

        $area = $this->design->getArea();
        $theme = $this->design->getDesignTheme();
        try {
            try {
                $this->design->setDesignTheme(
                    $this->design->getConfigurationDesignTheme(Area::AREA_FRONTEND),
                    Area::AREA_FRONTEND
                );
            } catch (\Exception $e) {
                // No storefront theme can be loaded (e.g. a headless shop without one): keep the current design
                $this->design->setDesignTheme($theme, $area);
            }

            return $configProvider->getConfig();
        } finally {
            $this->design->setDesignTheme($theme, $area);
        }
    }

    /**
     * Flatten a configuration array into key/value(s) entries
     *
     * @param array $config
     * @param string $prefix
     * @return array
     */
    private function flatten(array $config, string $prefix = ''): array
    {
        $entries = [];
        foreach ($config as $key => $value) {
            if ($value === null || in_array($key, self::SKIPPED_KEYS, true)) {
                continue;
            }

            $name = $prefix . $key;
            if (!is_array($value)) {
                $entries[] = ['key' => $name, 'value' => $this->toString($value)];
                continue;
            }

            if ($this->isListOfOptions($value)) {
                $entries[] = ['key' => $name, 'values' => $this->toOptions($value)];
                continue;
            }

            if ($this->isList($value)) {
                $entries[] = [
                    'key' => $name,
                    'value' => implode(',', array_map([$this, 'toString'], array_filter($value, 'is_scalar')))
                ];
                continue;
            }

            array_push($entries, ...$this->flatten($value, $name . '.'));
        }

        return $entries;
    }

    /**
     * Map option lists (issuers, cards, giftcards, genders) to BuckarooMultipleValues
     *
     * @param array $options
     * @return array
     */
    private function toOptions(array $options): array
    {
        $values = [];
        foreach ($options as $option) {
            $code = $option['code'] ?? $option['genderType'] ?? null;
            if ($code === null || $code === '') {
                continue;
            }
            $img = $option['img'] ?? $option['logo'] ?? null;
            $values[] = [
                'code' => (string)$code,
                'name' => (string)($option['name'] ?? $option['title'] ?? $option['genderTitle'] ?? $code),
                'img' => is_string($img) && $img !== '' ? $img : null,
            ];
        }

        return $values;
    }

    /**
     * Whether the value is a list of objects that carry a code
     *
     * @param array $value
     * @return bool
     */
    private function isListOfOptions(array $value): bool
    {
        if (!$this->isList($value) || $value === []) {
            return false;
        }

        $first = reset($value);

        return is_array($first) && (isset($first['code']) || isset($first['genderType']));
    }

    /**
     * Whether the array is a list (0..n-1 keys)
     *
     * @param array $value
     * @return bool
     */
    private function isList(array $value): bool
    {
        return $value === [] || array_keys($value) === range(0, count($value) - 1);
    }

    /**
     * Convert a scalar to the string GraphQL returns
     *
     * @param mixed $value
     * @return string
     */
    private function toString($value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return is_scalar($value) ? (string)$value : '';
    }
}
