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

namespace Buckaroo\Magento2Graphql\Test\Unit\Resolver\Giftcard;

use Buckaroo\Magento2\Model\GroupTransaction;
use Buckaroo\Magento2Graphql\Model\Error\BuckarooErrorInterface;
use Buckaroo\Magento2Graphql\Model\Error\ErrorCode;
use Buckaroo\Magento2Graphql\Resolver\Giftcard\Amount;
use Buckaroo\Magento2Graphql\Resolver\Giftcard\Currency;
use Buckaroo\Magento2Graphql\Resolver\Giftcard\TransactionId;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use PHPUnit\Framework\TestCase;

class GroupTransactionFieldsTest extends TestCase
{
    public function testEachResolverReadsItsFieldOfTheGroupTransaction(): void
    {
        $value = ['model' => $this->transaction([
            'amount' => '10.00',
            'currency' => 'EUR',
            'transaction_id' => 'ABC123',
        ])];

        $this->assertSame('10.00', $this->resolve(new Amount(), $value));
        $this->assertSame('EUR', $this->resolve(new Currency(), $value));
        $this->assertSame('ABC123', $this->resolve(new TransactionId(), $value));
    }

    public function testAMissingFieldIsNull(): void
    {
        $this->assertNull($this->resolve(new Amount(), ['model' => $this->transaction([])]));
    }

    public function testAValueWithoutGroupTransactionIsRefused(): void
    {
        foreach ([null, [], ['model' => new \stdClass()]] as $value) {
            try {
                $this->resolve(new Currency(), $value);
                $this->fail('Expected an error');
            } catch (BuckarooErrorInterface $e) {
                $this->assertSame(ErrorCode::UNKNOWN, $e->getErrorCode());
            }
        }
    }

    private function transaction(array $data): GroupTransaction
    {
        $transaction = $this->getMockBuilder(GroupTransaction::class)->disableOriginalConstructor()
            ->onlyMethods([])->getMock();
        $transaction->setData($data);
        return $transaction;
    }

    /**
     * @param ResolverInterface $resolver
     * @param array|null $value
     * @return mixed
     */
    private function resolve(ResolverInterface $resolver, ?array $value)
    {
        return $resolver->resolve($this->createMock(Field::class), null, $this->createMock(ResolveInfo::class), $value);
    }
}
