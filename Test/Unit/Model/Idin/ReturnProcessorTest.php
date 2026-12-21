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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model\Idin;

use Buckaroo\Magento2\Logging\BuckarooLoggerInterface;
use Buckaroo\Magento2\Model\RequestPush\HttppostPushRequest;
use Buckaroo\Magento2\Model\Validator\Push as PushValidator;
use Buckaroo\Magento2Graphql\Model\Idin\CartVerification;
use Buckaroo\Magento2Graphql\Model\Idin\ReturnProcessor;
use Magento\Customer\Model\Customer;
use Magento\Customer\Model\CustomerRegistry;
use Magento\Customer\Model\ResourceModel\Customer as CustomerResource;
use Magento\Customer\Model\ResourceModel\CustomerFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReturnProcessorTest extends TestCase
{
    private const NONCE = 'f71d8ae8df884aeba7b5d3c5e11f811e585374ed62eeca6c93eb838550e74968';

    /**
     * @var CartVerification|MockObject
     */
    private $cartVerification;

    /**
     * @var CustomerRegistry|MockObject
     */
    private $customerRegistry;

    /**
     * @var CustomerResource|MockObject
     */
    private $customerResource;

    protected function setUp(): void
    {
        $this->cartVerification = $this->createMock(CartVerification::class);
        $this->customerRegistry = $this->createMock(CustomerRegistry::class);
        $this->customerResource = $this->createMock(CustomerResource::class);
    }

    public function testAVerifiedGuestReturnIsStoredAndGoesToTheFrontEnd(): void
    {
        $this->cartVerification->expects($this->once())->method('complete')
            ->with('3', self::NONCE, true)
            ->willReturn(['quote_id' => 12, 'customer_id' => null, 'return_url' => 'https://shop.test/idin?x=1#top']);
        $this->customerRegistry->expects($this->never())->method('retrieve');

        $this->assertSame(
            'https://shop.test/idin?x=1&buckaroo_idin=verified#top',
            $this->processor()->process($this->request($this->fields()))
        );
    }

    public function testAVerifiedCustomerReturnIsSavedOnThatCustomer(): void
    {
        $this->cartVerification->method('complete')
            ->willReturn(['quote_id' => 12, 'customer_id' => 34, 'return_url' => 'https://shop.test/idin']);
        $customer = $this->getMockBuilder(Customer::class)->disableOriginalConstructor()
            ->onlyMethods(['setData'])->getMock();
        $customer->expects($this->exactly(2))->method('setData')
            ->willReturnCallback(function ($key, $value) use ($customer) {
                $this->assertContains([$key, $value], [
                    ['buckaroo_idin', 'FANTASYBANK1234567890'],
                    ['buckaroo_idin_iseighteenorolder', 1],
                ]);
                return $customer;
            });
        $this->customerRegistry->expects($this->once())->method('retrieve')->with(34)->willReturn($customer);
        $this->customerResource->expects($this->exactly(2))->method('saveAttribute');

        $this->assertSame(
            'https://shop.test/idin?buckaroo_idin=verified',
            $this->processor()->process($this->request($this->fields()))
        );
    }

    public function testTheCartStaysVerifiedWhenTheCustomerCannotBeSaved(): void
    {
        $this->cartVerification->method('complete')
            ->willReturn(['quote_id' => 12, 'customer_id' => 34, 'return_url' => 'https://shop.test/idin']);
        $this->customerRegistry->method('retrieve')->willThrowException(new NoSuchEntityException(__('gone')));

        $this->assertSame(
            'https://shop.test/idin?buckaroo_idin=verified',
            $this->processor()->process($this->request($this->fields()))
        );
    }

    /**
     * @dataProvider notVerifiedProvider
     */
    #[DataProvider('notVerifiedProvider')]
    public function testAReturnWithoutAConfirmedAgeIsStoredAsNotVerified(array $override): void
    {
        $this->cartVerification->expects($this->once())->method('complete')
            ->with('3', self::NONCE, false)
            ->willReturn(['quote_id' => 12, 'customer_id' => 34, 'return_url' => 'https://shop.test/idin']);
        $this->customerRegistry->expects($this->never())->method('retrieve');

        $this->assertSame(
            'https://shop.test/idin?buckaroo_idin=not_verified',
            $this->processor()->process($this->request(array_merge($this->fields(), $override)))
        );
    }

    public static function notVerifiedProvider(): array
    {
        return [
            'under 18' => [['brq_SERVICE_idin_IsEighteenOrOlder' => 'False']],
            'no consumer' => [['brq_SERVICE_idin_ConsumerBIN' => '']],
            'cancelled' => [['brq_statuscode' => '890']],
            'other service' => [['brq_primary_service' => 'ideal']],
        ];
    }

    public function testAnUnsignedReturnIsNotUsed(): void
    {
        $this->cartVerification->expects($this->never())->method('complete');

        $this->assertNull($this->processor()->process($this->unsignedRequest($this->fields())));
    }

    public function testAnEmptyReturnIsNotUsed(): void
    {
        $this->cartVerification->expects($this->never())->method('complete');

        $this->assertNull($this->processor()->process($this->request([])));
    }

    public function testAReturnThatDoesNotMatchAStartedVerificationIsNotUsed(): void
    {
        $this->cartVerification->method('complete')->willReturn(null);
        $this->customerRegistry->expects($this->never())->method('retrieve');

        $this->assertNull($this->processor()->process($this->request($this->fields())));
    }

    private function fields(): array
    {
        // As Buckaroo posts them back (test environment, iDIN simulator)
        return [
            'ADD_idin_nonce' => self::NONCE,
            'ADD_idin_request' => '3',
            'ADD_initiated_by_magento' => '1',
            'ADD_service_action_from_magento' => 'verify',
            'brq_primary_service' => 'IDIN',
            'brq_SERVICE_idin_ConsumerBIN' => 'FANTASYBANK1234567890',
            'brq_SERVICE_idin_IsEighteenOrOlder' => 'True',
            'brq_statuscode' => '190',
            'brq_signature' => 'd9ee28d750b8df565bf71e67ec2cfc337783519d',
        ];
    }

    private function request(array $fields): HttppostPushRequest
    {
        $validator = $this->createMock(PushValidator::class);
        $validator->method('validateSignature')->willReturn(true);

        return new HttppostPushRequest($fields, $validator);
    }

    private function unsignedRequest(array $fields): HttppostPushRequest
    {
        $validator = $this->createMock(PushValidator::class);
        $validator->method('validateSignature')->willReturn(false);

        return new HttppostPushRequest($fields, $validator);
    }

    private function processor(): ReturnProcessor
    {
        $factory = $this->createMock(CustomerFactory::class);
        $factory->method('create')->willReturn($this->customerResource);

        return new ReturnProcessor(
            $this->cartVerification,
            $this->customerRegistry,
            $factory,
            $this->createMock(BuckarooLoggerInterface::class)
        );
    }
}
