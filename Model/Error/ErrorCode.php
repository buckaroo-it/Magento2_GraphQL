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

namespace Buckaroo\Magento2Graphql\Model\Error;

/**
 * Error codes returned in the extensions of a Buckaroo GraphQL error, and in placeOrder errors
 */
class ErrorCode
{
    /** Missing or invalid input */
    public const VALIDATION = 'BUCKAROO_VALIDATION';

    /** Buckaroo refused or failed the payment */
    public const PAYMENT_REJECTED = 'BUCKAROO_PAYMENT_REJECTED';

    /** The payment method is not active or not allowed for this cart */
    public const METHOD_UNAVAILABLE = 'BUCKAROO_METHOD_UNAVAILABLE';

    /** Cart, order or transaction not found, or not the caller's */
    public const NOT_FOUND = 'BUCKAROO_NOT_FOUND';

    /** The caller may not use this cart */
    public const UNAUTHORIZED = 'BUCKAROO_UNAUTHORIZED';

    /** The Buckaroo credentials or configuration are missing or invalid */
    public const CONFIGURATION = 'BUCKAROO_CONFIGURATION';

    /** The cart needs iDIN age verification before the order can be placed */
    public const IDIN_REQUIRED = 'BUCKAROO_IDIN_REQUIRED';

    /** Too many requests for this cart or address; try again later */
    public const TOO_MANY_REQUESTS = 'BUCKAROO_TOO_MANY_REQUESTS';

    /** The cart of the order cannot be given back: the order is paid, being paid, or keeps its cart */
    public const CART_NOT_RESTORABLE = 'BUCKAROO_CART_NOT_RESTORABLE';

    /** Anything else */
    public const UNKNOWN = 'BUCKAROO_UNKNOWN';
}
