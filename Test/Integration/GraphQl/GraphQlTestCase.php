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

namespace Buckaroo\Magento2Graphql\Test\Integration\GraphQl;

use Buckaroo\Magento2\Gateway\Http\Client\Json;
use Buckaroo\Magento2\Model\Adapter\BuckarooAdapter;
use Buckaroo\Magento2Graphql\Test\Integration\Fake\FakeBuckarooAdapter;
use Buckaroo\Magento2Graphql\Test\Integration\Fake\FakeStatusClient;
use Magento\Customer\Model\Session;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\GraphQl\Schema\Type\TypeRegistry;
use Magento\GraphQl\Controller\GraphQl;
use Magento\TestFramework\Fixture\DataFixtureStorage;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\TestCase;

/**
 * Sends GraphQL requests through Magento's GraphQL controller in this process, with the Buckaroo
 * gateway replaced by fakes: no request leaves the test.
 *
 * @magentoAppArea graphql
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
abstract class GraphQlTestCase extends TestCase
{
    protected const RETURN_URL = 'https://headless.example.com/checkout/result';

    /**
     * Buckaroo settings every test needs; the test account keys are set in setUp()
     */
    private const CONFIG = [
        'buckaroo_magento2/account/active' => '1',
        'buckaroo_magento2/account/create_order_before_transaction' => '1',
        'buckaroo_magento2_graphql/configuration/allowed_return_hosts' => 'headless.example.com',
        'payment/buckaroo_magento2_ideal/active' => '1',
        'payment/buckaroo_magento2_ideal/allowspecific' => '0',
        'payment/buckaroo_magento2_ideal/ideal_fast_checkout' => '0',
        'payment/buckaroo_magento2_ideal/show_issuers' => '0',
        'currency/options/base' => 'EUR',
        'currency/options/default' => 'EUR',
        'currency/options/allow' => 'EUR',
    ];

    /**
     * @var ObjectManager
     */
    protected $objectManager;

    /**
     * @var FakeBuckarooAdapter
     */
    protected $buckaroo;

    /**
     * @var FakeStatusClient
     */
    protected $statusClient;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->assertInstanceOf(ObjectManager::class, $objectManager);
        $this->objectManager = $objectManager;
        // The test framework loads the graphql config scope but leaves the area code unset; a real request sets both
        $this->objectManager->get(State::class)->setAreaCode(Area::AREA_GRAPHQL);

        $writer = $this->objectManager->get(WriterInterface::class);
        $encryptor = $this->objectManager->get(EncryptorInterface::class);
        foreach ($this->config() as $path => $value) {
            $writer->save($path, $value);
        }
        $writer->save('buckaroo_magento2/account/merchant_key', $encryptor->encrypt('INTEGRATIONWEBSITEKEY'));
        $writer->save('buckaroo_magento2/account/secret_key', $encryptor->encrypt('integration-secret'));
        $this->objectManager->get(ReinitableConfigInterface::class)->reinit();

        // Shared, so services built in an earlier test talk to the same fakes
        $this->buckaroo = $this->objectManager->get(FakeBuckarooAdapter::class);
        $this->buckaroo->reset();
        $this->objectManager->addSharedInstance($this->buckaroo, BuckarooAdapter::class);
        $this->statusClient = $this->objectManager->get(FakeStatusClient::class);
        $this->statusClient->reset();
        $this->objectManager->addSharedInstance($this->statusClient, Json::class);
    }

    protected function tearDown(): void
    {
        $this->objectManager->removeSharedInstance(BuckarooAdapter::class);
        $this->objectManager->removeSharedInstance(Json::class);
        // A request with a customer token puts the customer in the session, which outlives the test
        $this->objectManager->get(Session::class)->clearStorage();

        $writer = $this->objectManager->get(WriterInterface::class);
        foreach (array_keys($this->config()) as $path) {
            $writer->delete($path);
        }
        $writer->delete('buckaroo_magento2/account/merchant_key');
        $writer->delete('buckaroo_magento2/account/secret_key');
        $this->objectManager->get(ReinitableConfigInterface::class)->reinit();
        parent::tearDown();
    }

    /**
     * Store configuration of the test; a test class can add to it
     *
     * @return array<string, string>
     */
    protected function config(): array
    {
        return self::CONFIG;
    }

    /**
     * Run a GraphQL query and return the decoded response
     *
     * @param string $query
     * @param array $variables
     * @param array $headers
     * @return array
     */
    protected function graphQl(string $query, array $variables = [], array $headers = []): array
    {
        // Magento builds the schema only for the fields of a query and keeps it until the request ends;
        // every call here is a new request
        $this->objectManager->get(TypeRegistry::class)->_resetState();

        $request = $this->objectManager->create(Http::class);
        $request->setPathInfo('/graphql');
        $request->setMethod('POST');
        $request->setContent((string)json_encode(['query' => $query, 'variables' => $variables ?: null]));
        $request->getHeaders()->addHeaders(['Content-Type' => 'application/json'] + $headers);
        // The controller reads the request from the object manager as well
        $this->objectManager->addSharedInstance($request, Http::class);

        $response = $this->objectManager->create(GraphQl::class)->dispatch($request);
        return $this->objectManager->get(SerializerInterface::class)->unserialize($response->getContent());
    }

    /**
     * Run a GraphQL query that must succeed and return its data
     *
     * @param string $query
     * @param array $variables
     * @param array $headers
     * @return array
     */
    protected function graphQlData(string $query, array $variables = [], array $headers = []): array
    {
        $result = $this->graphQl($query, $variables, $headers);
        $this->assertArrayNotHasKey('errors', $result, (string)json_encode($result['errors'] ?? null));
        return $result['data'];
    }

    /**
     * The Buckaroo error code of the first error of a GraphQL response
     *
     * @param array $result
     * @return string|null
     */
    protected function errorCode(array $result): ?string
    {
        return $result['errors'][0]['extensions']['code'] ?? null;
    }

    /**
     * The masked id of a cart created by a QuoteIdMask fixture
     *
     * @param string $name
     * @return string
     */
    protected function maskedId(string $name): string
    {
        return (string)$this->fixtures()->get($name)->getMaskedId();
    }

    protected function fixtures(): DataFixtureStorage
    {
        return DataFixtureStorageManager::getStorage();
    }

    /**
     * Select the flat rate shipping method on the cart through GraphQL
     *
     * @param string $cartId
     * @param array $headers
     * @return void
     */
    protected function selectFlatRate(string $cartId, array $headers = []): void
    {
        $this->graphQlData(
            'mutation($cartId: String!) {
              setShippingMethodsOnCart(input: {cart_id: $cartId, shipping_methods: [{carrier_code: "flatrate", method_code: "flatrate"}]}) {
                cart { id }
              }
            }',
            ['cartId' => $cartId],
            $headers
        );
    }
}
