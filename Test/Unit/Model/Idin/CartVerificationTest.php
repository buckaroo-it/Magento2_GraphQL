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

use Buckaroo\Magento2Graphql\Model\Idin\CartVerification;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CartVerificationTest extends TestCase
{
    private const NONCE = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function testStartStoresOnlyTheHashOfANewNonce(): void
    {
        $connection = $this->createMock(Mysql::class);
        $stored = null;
        $connection->expects($this->once())->method('insert')
            ->with(CartVerification::TABLE, $this->callback(function ($row) use (&$stored) {
                $stored = $row;
                return true;
            }));
        $connection->method('lastInsertId')->willReturn('7');

        $result = (new CartVerification($this->resource($connection)))->start(12, 34, 'https://shop.test/r');

        $this->assertSame(7, $result['id']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $result['nonce']);
        $this->assertSame([
            'quote_id' => 12,
            'customer_id' => 34,
            'nonce_hash' => hash('sha256', $result['nonce']),
            'return_url' => 'https://shop.test/r',
            'status' => CartVerification::STATUS_STARTED,
        ], $stored);
    }

    public function testCompleteStoresTheResultOnceForAMatchingNonce(): void
    {
        $connection = $this->connectionWithRow($this->row(null));
        $connection->expects($this->once())->method('update')
            ->with(
                CartVerification::TABLE,
                ['status' => CartVerification::STATUS_VERIFIED],
                $this->callback(function ($where) {
                    return $where['entity_id = ?'] === 5
                        && $where['status = ?'] === CartVerification::STATUS_STARTED
                        && (string)$where['created_at >= ?'] === 'NOW() - INTERVAL 3600 SECOND';
                })
            )
            ->willReturn(1);

        $this->assertSame(
            ['quote_id' => 12, 'customer_id' => null, 'return_url' => 'https://shop.test/r'],
            (new CartVerification($this->resource($connection)))->complete('5', self::NONCE, true)
        );
    }

    public function testCompleteStoresANegativeResultForTheCustomer(): void
    {
        $connection = $this->connectionWithRow($this->row('34'));
        $connection->expects($this->once())->method('update')
            ->with(CartVerification::TABLE, ['status' => CartVerification::STATUS_NOT_VERIFIED], $this->anything())
            ->willReturn(1);

        $result = (new CartVerification($this->resource($connection)))->complete('5', self::NONCE, false);

        $this->assertSame(34, $result['customer_id']);
    }

    public function testCompleteRefusesAResultThatWasAlreadyStoredOrExpired(): void
    {
        $connection = $this->connectionWithRow($this->row(null));
        $connection->method('update')->willReturn(0);

        $this->assertNull((new CartVerification($this->resource($connection)))->complete('5', self::NONCE, true));
    }

    public function testCompleteRefusesAnotherNonce(): void
    {
        $connection = $this->connectionWithRow($this->row(null));
        $connection->expects($this->never())->method('update');

        $this->assertNull(
            (new CartVerification($this->resource($connection)))->complete('5', str_repeat('b', 64), true)
        );
    }

    public function testCompleteRefusesAnUnknownRequest(): void
    {
        $connection = $this->connectionWithRow(false);
        $connection->expects($this->never())->method('update');

        $this->assertNull((new CartVerification($this->resource($connection)))->complete('5', self::NONCE, true));
    }

    public function testCompleteRefusesMalformedValuesWithoutQuerying(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->never())->method('fetchRow');
        $verification = new CartVerification($this->resource($connection));

        $values = [
            [null, self::NONCE], ['0', self::NONCE], ['5a', self::NONCE], [['5'], self::NONCE],
            ['12345678901', self::NONCE], ['5', null], ['5', strtoupper(self::NONCE)],
            ['5', substr(self::NONCE, 1)], ['5', [self::NONCE]],
        ];
        foreach ($values as [$requestId, $nonce]) {
            $this->assertNull($verification->complete($requestId, $nonce, true));
        }
    }

    public function testIsVerifiedForAGuestCartOnlyMatchesGuestResults(): void
    {
        $select = $this->select();
        $select->expects($this->exactly(3))->method('where')
            ->willReturnCallback(function ($condition, $value = null) use ($select) {
                static $calls = [];
                $calls[] = [$condition, $value];
                if (count($calls) === 3) {
                    $this->assertSame([
                        ['quote_id = ?', 12],
                        ['status = ?', CartVerification::STATUS_VERIFIED],
                        ['customer_id IS NULL', null],
                    ], $calls);
                }
                return $select;
            });
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturn('3');

        $this->assertTrue((new CartVerification($this->resource($connection)))->isVerified(12, null));
    }

    public function testIsVerifiedForACustomerMatchesThatCustomer(): void
    {
        $select = $this->select();
        $select->expects($this->exactly(3))->method('where')
            ->willReturnCallback(function ($condition, $value = null) use ($select) {
                if ($condition === 'customer_id = ?') {
                    $this->assertSame(34, $value);
                }
                $this->assertNotSame('customer_id IS NULL', $condition);
                return $select;
            });
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturn(false);

        $this->assertFalse((new CartVerification($this->resource($connection)))->isVerified(12, 34));
    }

    private function row(?string $customerId): array
    {
        return [
            'quote_id' => '12',
            'customer_id' => $customerId,
            'nonce_hash' => hash('sha256', self::NONCE),
            'return_url' => 'https://shop.test/r',
        ];
    }

    /**
     * @param array|false $row
     */
    private function connectionWithRow($row): MockObject
    {
        $select = $this->select();
        $select->method('where')->with('entity_id = ?', 5)->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchRow')->willReturn($row);

        return $connection;
    }

    private function select(): MockObject
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('limit')->willReturnSelf();

        return $select;
    }

    private function resource(AdapterInterface $connection): ResourceConnection
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return $resource;
    }
}
