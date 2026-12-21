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

namespace Buckaroo\Magento2Graphql\Test\Unit\Model;

use Buckaroo\Magento2Graphql\Model\PaymentToken;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\TestCase;

class PaymentTokenTest extends TestCase
{
    public function testIssuesA64CharacterTokenAndStoresOnlyItsHash(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())->method('insert')
            ->with('buckaroo_graphql_payment_token', $this->callback(function ($row) use (&$stored) {
                $stored = $row;
                return $row['order_id'] === 42 && strlen($row['token_hash']) === 64;
            }));

        $service = new PaymentToken($this->resource($connection));
        $token = $service->issue(42);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $this->assertSame(hash('sha256', $token), $stored['token_hash']);
        $this->assertNotSame($token, $stored['token_hash']);
        $this->assertSame($token, $service->issue(42), 'order and orderV2 in one request get the same token');
    }

    public function testIssuesANewTokenAfterTheRequestStateIsReset(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->exactly(2))->method('insert');

        $service = new PaymentToken($this->resource($connection));
        $first = $service->issue(42);
        $service->_resetState();

        $this->assertNotSame($first, $service->issue(42));
    }

    public function testLooksUpTheOrderByTheHashOfTheToken(): void
    {
        $token = str_repeat('ab', 32);
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->expects($this->once())->method('where')
            ->with('token_hash = ?', hash('sha256', $token))
            ->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturn('42');

        $this->assertSame(42, (new PaymentToken($this->resource($connection)))->getOrderId($token));
    }

    public function testRejectsMalformedTokensWithoutQuerying(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->never())->method('fetchOne');
        $service = new PaymentToken($this->resource($connection));

        foreach ([null, '', 'abc', str_repeat('g', 64), ['x'], str_repeat('a', 63) . "'"] as $token) {
            $this->assertNull($service->getOrderId($token));
        }
    }

    private function resource(AdapterInterface $connection): ResourceConnection
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return $resource;
    }
}
