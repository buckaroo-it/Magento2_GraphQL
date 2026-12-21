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

namespace Buckaroo\Magento2Graphql\Model\Idin;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;

/**
 * iDIN age verifications started through GraphQL.
 *
 * The plugin keeps the iDIN result in the PHP session, which a front end that authenticates with a
 * bearer token does not have. Here each verification belongs to one cart (and to the customer that
 * owns it, or to no customer for a guest cart). Buckaroo returns the request id and a random nonce
 * as signed additional parameters; the result is accepted once, within the validity window, and only
 * when the nonce matches. Only the hash of the nonce is stored.
 */
class CartVerification
{
    public const TABLE = 'buckaroo_graphql_idin_request';

    public const STATUS_STARTED = 0;
    public const STATUS_VERIFIED = 1;
    public const STATUS_NOT_VERIFIED = 2;

    /**
     * Seconds a started verification can be completed
     */
    public const VALIDITY = 3600;

    /**
     * @var ResourceConnection
     */
    private ResourceConnection $resource;

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(ResourceConnection $resource)
    {
        $this->resource = $resource;
    }

    /**
     * Record a new verification for a cart and return its id and nonce
     *
     * @param int $quoteId
     * @param int|null $customerId
     * @param string $returnUrl
     *
     * @return array{id: int, nonce: string}
     */
    public function start(int $quoteId, ?int $customerId, string $returnUrl): array
    {
        $nonce = bin2hex(random_bytes(32));
        $connection = $this->resource->getConnection();
        $connection->insert($this->resource->getTableName(self::TABLE), [
            'quote_id' => $quoteId,
            'customer_id' => $customerId,
            'nonce_hash' => hash('sha256', $nonce),
            'return_url' => $returnUrl,
            'status' => self::STATUS_STARTED,
        ]);

        return ['id' => (int)$connection->lastInsertId($this->resource->getTableName(self::TABLE)), 'nonce' => $nonce];
    }

    /**
     * Store the result of a started verification, once
     *
     * Returns the verification (quote_id, customer_id, return_url) when the id and nonce belong to a
     * verification that was started and not completed yet, otherwise null.
     *
     * @param mixed $requestId
     * @param mixed $nonce
     * @param bool $verified
     *
     * @return array{quote_id: int, customer_id: int|null, return_url: string}|null
     */
    public function complete($requestId, $nonce, bool $verified): ?array
    {
        if (!$this->isWellFormed($requestId, $nonce)) {
            return null;
        }

        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $row = $connection->fetchRow(
            $connection->select()
                ->from($table, ['quote_id', 'customer_id', 'nonce_hash', 'return_url'])
                ->where('entity_id = ?', (int)$requestId)
        );
        if (!is_array($row) || !hash_equals((string)$row['nonce_hash'], hash('sha256', $nonce))) {
            return null;
        }

        // Only the first result counts; the status condition makes a second one update nothing
        $updated = $connection->update(
            $table,
            ['status' => $verified ? self::STATUS_VERIFIED : self::STATUS_NOT_VERIFIED],
            [
                'entity_id = ?' => (int)$requestId,
                'status = ?' => self::STATUS_STARTED,
                'created_at >= ?' => new Expression(sprintf('NOW() - INTERVAL %d SECOND', self::VALIDITY)),
            ]
        );
        if ($updated !== 1) {
            return null;
        }

        return [
            'quote_id' => (int)$row['quote_id'],
            'customer_id' => $row['customer_id'] !== null ? (int)$row['customer_id'] : null,
            'return_url' => (string)$row['return_url'],
        ];
    }

    /**
     * Has the cart been verified for this customer (null: guest)
     *
     * @param int $quoteId
     * @param int|null $customerId
     *
     * @return bool
     */
    public function isVerified(int $quoteId, ?int $customerId): bool
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE), ['entity_id'])
            ->where('quote_id = ?', $quoteId)
            ->where('status = ?', self::STATUS_VERIFIED)
            ->limit(1);
        $select->where($customerId === null ? 'customer_id IS NULL' : 'customer_id = ?', $customerId);

        return (bool)$connection->fetchOne($select);
    }

    /**
     * Are the values shaped like a request id and a nonce (strings only: request values can be arrays)
     *
     * @param mixed $requestId
     * @param mixed $nonce
     *
     * @return bool
     */
    private function isWellFormed($requestId, $nonce): bool
    {
        return is_string($requestId) && preg_match('/^[1-9][0-9]{0,9}$/', $requestId) === 1
            && is_string($nonce) && preg_match('/^[a-f0-9]{64}$/', $nonce) === 1;
    }
}
