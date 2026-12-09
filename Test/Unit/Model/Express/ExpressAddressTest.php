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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model\Express;

use Buckaroo\Magento2Graphql\Model\Express\ExpressAddress;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\AllowedCountries;
use Magento\Directory\Model\Region;
use Magento\Directory\Model\RegionFactory;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\Rate;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ExpressAddressTest extends TestCase
{
    /**
     * @var CartRepositoryInterface|MockObject
     */
    private $cartRepository;

    /**
     * @var Region|MockObject
     */
    private $region;

    /**
     * @var Address
     */
    private Address $billing;

    /**
     * @var Address
     */
    private Address $shipping;

    /**
     * @var Quote|MockObject
     */
    private $quote;

    protected function setUp(): void
    {
        $this->cartRepository = $this->createMock(CartRepositoryInterface::class);
        $this->region = $this->getMockBuilder(Region::class)->disableOriginalConstructor()
            ->onlyMethods(['load', 'loadByCode', 'loadByName', 'getId', 'getName'])
            ->addMethods(['getCountryId'])->getMock();
        $this->billing = $this->address([]);
        $this->shipping = $this->address(['flatrate_flatrate', 'freeshipping_freeshipping']);
        $this->quote = $this->getMockBuilder(Quote::class)->disableOriginalConstructor()
            ->onlyMethods(['getBillingAddress', 'getShippingAddress', 'isVirtual', 'collectTotals', 'getStoreId'])
            ->addMethods(['getCustomerEmail', 'setCustomerEmail', 'setTotalsCollectedFlag'])->getMock();
        $this->quote->method('getBillingAddress')->willReturn($this->billing);
        $this->quote->method('getShippingAddress')->willReturn($this->shipping);
        $this->quote->method('getStoreId')->willReturn(1);
        $this->quote->method('setTotalsCollectedFlag')->willReturnSelf();
    }

    public function testThePayPalAddressGetsTheSharedPartAndThePluginPlaceholders(): void
    {
        $this->region->method('getId')->willReturn(12);
        $this->region->method('getName')->willReturn('California');
        $this->region->method('getCountryId')->willReturn('US');
        $this->region->expects($this->once())->method('loadByCode')->with('CA', 'US');
        $this->quote->method('getCustomerEmail')->willReturn(null);
        $this->quote->expects($this->once())->method('setCustomerEmail')->with('pending@paypal.customer');
        $this->quote->expects($this->once())->method('collectTotals');
        $this->cartRepository->expects($this->once())->method('save')->with($this->quote);

        $this->service()->apply($this->quote, 'buckaroo_magento2_paypal', [
            'country_code' => 'us', 'postcode' => ' 95131 ', 'city' => 'San Jose', 'region' => 'CA',
        ]);

        foreach ([$this->billing, $this->shipping] as $address) {
            $this->assertSame('US', $address->getData('country_id'));
            $this->assertSame('95131', $address->getData('postcode'));
            $this->assertSame('San Jose', $address->getData('city'));
            $this->assertSame(12, $address->getData('region_id'));
            $this->assertSame('California', $address->getData('region'));
            $this->assertSame('PayPal', $address->getData('firstname'));
            $this->assertSame('Customer', $address->getData('lastname'));
            $this->assertSame(['Pending'], $address->getStreet());
            $this->assertSame('000-000-0000', $address->getData('telephone'));
            $this->assertNull($address->getData('customer_address_id'));
        }
        // The first offered method is selected when none was selected yet
        $this->assertSame('flatrate_flatrate', $this->shipping->getData('shipping_method'));
    }

    public function testIdealWithoutAddressUsesTheNetherlandsAndKeepsTheCustomerEmail(): void
    {
        // A store without a configured default country falls back to US, which needs a region
        $this->defaultCountry = 'US';
        $this->quote->method('getCustomerEmail')->willReturn('shopper@example.com');
        $this->quote->expects($this->never())->method('setCustomerEmail');
        $this->shipping->setData('shipping_method', 'freeshipping_freeshipping');

        $this->service()->apply($this->quote, 'buckaroo_magento2_ideal', []);

        $this->assertSame('NL', $this->shipping->getData('country_id'));
        $this->assertSame('Guest', $this->shipping->getData('firstname'));
        $this->assertSame(['123 Placeholder St'], $this->shipping->getStreet());
        $this->assertSame('Placeholder City', $this->shipping->getData('city'));
        $this->assertSame('00000', $this->shipping->getData('postcode'));
        $this->assertSame('shopper@example.com', $this->shipping->getData('email'));
        $this->assertNull($this->shipping->getData('region_id'));
        // A selected method that is still offered is kept
        $this->assertSame('freeshipping_freeshipping', $this->shipping->getData('shipping_method'));
    }

    public function testIdealUsesTheStoreCountryWhenTheStoreDoesNotAllowTheNetherlands(): void
    {
        $this->defaultCountry = 'BE';
        $this->allowedCountries = ['BE', 'DE'];

        $this->service()->apply($this->quote, 'buckaroo_magento2_ideal', []);

        $this->assertSame('BE', $this->shipping->getData('country_id'));
    }

    public function testPaypalWithoutCountryUsesTheStoreCountry(): void
    {
        $this->defaultCountry = 'BE';

        $this->service()->apply($this->quote, 'buckaroo_magento2_paypal', ['postcode' => '1000']);

        $this->assertSame('BE', $this->shipping->getData('country_id'));
        $this->assertSame('1000', $this->shipping->getData('postcode'));
    }

    public function testAnUnknownRegionIsKeptAsText(): void
    {
        $this->region->method('getId')->willReturn(null);
        $this->region->expects($this->once())->method('loadByName')->with('Noord-Holland', 'NL');
        $this->quote->method('getCustomerEmail')->willReturn('a@example.com');

        $this->service()->apply($this->quote, 'buckaroo_magento2_ideal', ['country_code' => 'NL', 'region' => 'Noord-Holland']);

        $this->assertNull($this->billing->getData('region_id'));
        $this->assertSame('Noord-Holland', $this->billing->getData('region'));
    }

    public function testARegionOfAnotherCountryIsNotUsed(): void
    {
        $this->region->method('getId')->willReturn(12);
        $this->region->method('getCountryId')->willReturn('US');
        $this->quote->method('getCustomerEmail')->willReturn('a@example.com');

        $this->service()->apply($this->quote, 'buckaroo_magento2_ideal', ['country_code' => 'NL', 'region_id' => 12]);

        $this->assertNull($this->billing->getData('region_id'));
    }

    public function testAVirtualCartOnlyGetsABillingAddress(): void
    {
        $quote = $this->getMockBuilder(Quote::class)->disableOriginalConstructor()
            ->onlyMethods(['getBillingAddress', 'getShippingAddress', 'isVirtual', 'collectTotals', 'getStoreId'])
            ->addMethods(['getCustomerEmail', 'setCustomerEmail', 'setTotalsCollectedFlag'])->getMock();
        $quote->method('getBillingAddress')->willReturn($this->billing);
        $quote->method('isVirtual')->willReturn(true);
        $quote->method('setTotalsCollectedFlag')->willReturnSelf();
        $quote->expects($this->never())->method('getShippingAddress');

        $this->service()->apply($quote, 'buckaroo_magento2_paypal', ['country_code' => 'NL']);

        $this->assertSame('NL', $this->billing->getData('country_id'));
    }

    public function testIdealWithoutAddressKeepsARealAddress(): void
    {
        $this->quote->method('getCustomerEmail')->willReturn('shopper@example.com');
        foreach ([$this->billing, $this->shipping] as $address) {
            $address->addData(['firstname' => 'Jane', 'lastname' => 'Doe', 'street' => 'Main 1', 'city' => 'Utrecht',
                'country_id' => 'NL', 'postcode' => '3511AA', 'customer_address_id' => 4]);
        }

        $this->service()->apply($this->quote, 'buckaroo_magento2_ideal', ['country_code' => ' ']);

        $this->assertSame('Jane', $this->shipping->getData('firstname'));
        $this->assertSame(['Main 1'], $this->billing->getStreet());
        $this->assertSame(4, $this->shipping->getData('customer_address_id'));
        $this->assertSame('flatrate_flatrate', $this->shipping->getData('shipping_method'));
    }

    public function testIdealReplacesPlaceholdersOfAnEarlierPaypalAttempt(): void
    {
        $this->quote->method('getCustomerEmail')->willReturn('a@example.com');
        $this->shipping->addData(['firstname' => 'PayPal', 'lastname' => 'Customer', 'street' => 'Pending',
            'city' => 'Utrecht', 'country_id' => 'NL']);

        $this->service()->apply($this->quote, 'buckaroo_magento2_ideal', []);

        $this->assertSame('Guest', $this->shipping->getData('firstname'));
    }

    public function testPaypalAlwaysUsesPlaceholdersSoThePaypalAddressReplacesThem(): void
    {
        $this->quote->method('getCustomerEmail')->willReturn('a@example.com');
        $this->shipping->addData(['firstname' => 'Jane', 'lastname' => 'Doe', 'street' => 'Main 1', 'city' => 'Utrecht',
            'country_id' => 'NL']);

        $this->service()->apply($this->quote, 'buckaroo_magento2_paypal', ['country_code' => 'NL']);

        $this->assertSame('PayPal', $this->shipping->getData('firstname'));
    }

    /**
     * @var string
     */
    private $defaultCountry = 'NL';

    /**
     * @var string[]
     */
    private $allowedCountries = ['BE', 'DE', 'NL', 'US'];

    private function service(): ExpressAddress
    {
        $factory = $this->createMock(RegionFactory::class);
        $factory->method('create')->willReturn($this->region);
        $directory = $this->createMock(DirectoryHelper::class);
        $directory->method('getDefaultCountry')->with(1)->willReturn($this->defaultCountry);

        $allowed = $this->createMock(AllowedCountries::class);
        $allowed->method('getAllowedCountries')->with('store', 1)->willReturn($this->allowedCountries);

        return new ExpressAddress($this->cartRepository, $factory, $directory, $allowed);
    }

    /**
     * Address that keeps its data and offers the given shipping rates
     *
     * @param string[] $rateCodes
     * @return Address
     */
    private function address(array $rateCodes): Address
    {
        $rates = [];
        foreach ($rateCodes as $code) {
            $rate = $this->getMockBuilder(Rate::class)->disableOriginalConstructor()
                ->addMethods(['getCode', 'getErrorMessage'])->getMock();
            $rate->method('getCode')->willReturn($code);
            $rates[] = $rate;
        }
        $address = $this->getMockBuilder(Address::class)->disableOriginalConstructor()
            ->onlyMethods(['collectShippingRates', 'getAllShippingRates'])->getMock();
        $address->method('collectShippingRates')->willReturnSelf();
        $address->method('getAllShippingRates')->willReturn($rates);

        return $address;
    }
}
