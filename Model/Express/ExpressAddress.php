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

use Buckaroo\Magento2\Model\ConfigProvider\Method\Paypal;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\AllowedCountries;
use Magento\Directory\Model\RegionFactory;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Store\Model\ScopeInterface;

/**
 * Address of a cart paid with an express method that returns the shopper's address only after payment
 * (PayPal Express, iDEAL Fast Checkout)
 *
 * The cart gets the part of the address the shopper has shared so far (country, postcode, city,
 * region), so shipping methods and totals can be calculated. The fields Magento requires but the
 * shopper has not shared yet get the same placeholders as the plugin's express buttons. For PayPal
 * Express, the plugin replaces them with the PayPal address after payment.
 *
 * iDEAL Fast Checkout without a shared address keeps an address the cart already has (for example a
 * customer's default address), as the plugin's button does for a logged-in customer.
 */
class ExpressAddress
{
    /**
     * Placeholders of the plugin's PayPal Express flow (Model\PaypalExpress\OrderCreate)
     */
    private const PAYPAL = [
        'firstname' => 'PayPal',
        'lastname' => 'Customer',
        'street' => 'Pending',
        'city' => 'Pending',
        'postcode' => '00000',
        'telephone' => '000-000-0000',
        'email' => 'pending@paypal.customer',
        'country_id' => null,
    ];

    /**
     * Placeholders of the plugin's iDEAL Fast Checkout flow (Model\Ideal\QuoteCreate)
     *
     * iDEAL is a Dutch payment method: like the plugin, its placeholder country is NL when the store allows it, not
     * the store's default country (which may need a region, e.g. US when no default is configured).
     */
    private const IDEAL = [
        'firstname' => 'Guest',
        'lastname' => 'User',
        'street' => '123 Placeholder St',
        'city' => 'Placeholder City',
        'postcode' => '00000',
        'telephone' => '0000000000',
        'email' => 'guest@example.com',
        'country_id' => 'NL',
    ];

    /**
     * @var CartRepositoryInterface
     */
    private CartRepositoryInterface $cartRepository;

    /**
     * @var RegionFactory
     */
    private RegionFactory $regionFactory;

    /**
     * @var DirectoryHelper
     */
    private DirectoryHelper $directoryHelper;

    /**
     * @var AllowedCountries
     */
    private AllowedCountries $allowedCountries;

    /**
     * @param CartRepositoryInterface $cartRepository
     * @param RegionFactory $regionFactory
     * @param DirectoryHelper $directoryHelper
     * @param AllowedCountries $allowedCountries
     */
    public function __construct(
        CartRepositoryInterface $cartRepository,
        RegionFactory $regionFactory,
        DirectoryHelper $directoryHelper,
        AllowedCountries $allowedCountries
    ) {
        $this->cartRepository = $cartRepository;
        $this->regionFactory = $regionFactory;
        $this->directoryHelper = $directoryHelper;
        $this->allowedCountries = $allowedCountries;
    }

    /**
     * Set the shared part of the address with placeholders, select a shipping method and collect totals
     *
     * @param Quote $quote
     * @param string $methodCode buckaroo_magento2_paypal or buckaroo_magento2_ideal
     * @param array $input country_code, postcode, city, region, region_id; all optional
     *
     * @return Quote
     */
    public function apply(Quote $quote, string $methodCode, array $input): Quote
    {
        $placeholders = $methodCode === Paypal::CODE ? self::PAYPAL : self::IDEAL;
        $values = $this->values($quote, $input, $placeholders);
        $keepReal = $methodCode !== Paypal::CODE && $this->isEmpty($input);

        if (!$keepReal || !$this->isReal($quote->getBillingAddress())) {
            $this->fill($quote->getBillingAddress(), $values);
        }
        if (!$quote->isVirtual()) {
            $shippingAddress = $quote->getShippingAddress();
            if (!$keepReal || !$this->isReal($shippingAddress)) {
                $this->fill($shippingAddress, $values);
            }
            $shippingAddress->setSameAsBilling(0);
            $shippingAddress->setCollectShippingRates(true);
            $shippingAddress->collectShippingRates();
            $this->selectShippingMethod($shippingAddress);
        }
        if (!$quote->getCustomerEmail()) {
            $quote->setCustomerEmail($placeholders['email']);
        }

        $quote->setTotalsCollectedFlag(false);
        $quote->collectTotals();
        $this->cartRepository->save($quote);

        return $quote;
    }

    /**
     * Country of the placeholder address: the method's own country when the store allows it, else the store default
     *
     * @param Quote $quote
     * @param string|null $methodCountry
     *
     * @return string
     */
    private function placeholderCountry(Quote $quote, ?string $methodCountry): string
    {
        $storeId = $quote->getStoreId();
        if ($methodCountry !== null && in_array(
            $methodCountry,
            $this->allowedCountries->getAllowedCountries(ScopeInterface::SCOPE_STORE, $storeId),
            true
        )) {
            return $methodCountry;
        }

        return (string)$this->directoryHelper->getDefaultCountry($storeId);
    }

    /**
     * Address values: what the shopper shared, placeholders for the rest
     *
     * @param Quote $quote
     * @param array $input
     * @param array $placeholders
     *
     * @return array
     */
    private function values(Quote $quote, array $input, array $placeholders): array
    {
        $countryId = strtoupper(trim((string)($input['country_code'] ?? '')));
        if ($countryId === '') {
            $countryId = $this->placeholderCountry($quote, $placeholders['country_id']);
        }

        $values = [
            'country_id' => $countryId,
            'firstname' => $placeholders['firstname'],
            'lastname' => $placeholders['lastname'],
            'street' => [$placeholders['street']],
            'city' => $this->text($input['city'] ?? null) ?? $placeholders['city'],
            'postcode' => $this->text($input['postcode'] ?? null) ?? $placeholders['postcode'],
            'telephone' => $placeholders['telephone'],
            'email' => $quote->getCustomerEmail() ?: $placeholders['email'],
            'region_id' => null,
            'region' => null,
        ];

        $region = $this->text($input['region'] ?? null);
        $regionId = (int)($input['region_id'] ?? 0);
        $model = $this->regionFactory->create();
        if ($regionId > 0) {
            $model->load($regionId);
        } elseif ($region !== null) {
            $model->loadByCode($region, $countryId);
            if (!$model->getId()) {
                $model->loadByName($region, $countryId);
            }
        }
        if ($model->getId() && $model->getCountryId() === $countryId) {
            $values['region_id'] = (int)$model->getId();
            $values['region'] = (string)$model->getName();
        } elseif ($region !== null) {
            $values['region'] = $region;
        }

        return $values;
    }

    /**
     * Fill an address of the cart
     *
     * @param Address $address
     * @param array $values
     *
     * @return void
     */
    private function fill(Address $address, array $values): void
    {
        $address->setCustomerAddressId(null);
        $address->setSaveInAddressBook(0);
        $address->addData($values);
    }

    /**
     * Keep the selected shipping method when it is still offered, otherwise take the first one
     *
     * @param Address $address
     *
     * @return void
     */
    private function selectShippingMethod(Address $address): void
    {
        $codes = [];
        foreach ($address->getAllShippingRates() as $rate) {
            if (!$rate->getErrorMessage()) {
                $codes[] = (string)$rate->getCode();
            }
        }

        $selected = (string)$address->getShippingMethod();
        if (!in_array($selected, $codes, true)) {
            $address->setShippingMethod($codes[0] ?? null);
        }
    }

    /**
     * Whether no part of an address was shared
     *
     * @param array $input
     *
     * @return bool
     */
    private function isEmpty(array $input): bool
    {
        foreach ($input as $value) {
            if ($this->text($value) !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the address is complete and not made of placeholders
     *
     * @param Address $address
     *
     * @return bool
     */
    private function isReal(Address $address): bool
    {
        $street = (array)$address->getStreet();
        $firstname = (string)$address->getFirstname();
        $streetLine = (string)($street[0] ?? '');
        foreach ([$firstname, $streetLine, (string)$address->getLastname(), (string)$address->getCity(),
                     (string)$address->getCountryId()] as $value) {
            if (trim($value) === '') {
                return false;
            }
        }

        return !in_array($firstname, [self::PAYPAL['firstname'], self::IDEAL['firstname']], true)
            && !in_array($streetLine, [self::PAYPAL['street'], self::IDEAL['street']], true);
    }

    /**
     * Trimmed text, or null when empty
     *
     * @param mixed $value
     *
     * @return string|null
     */
    private function text($value): ?string
    {
        $value = trim((string)$value);

        return $value === '' ? null : $value;
    }
}
