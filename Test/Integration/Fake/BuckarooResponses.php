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

namespace Buckaroo\Magento2Graphql\Test\Integration\Fake;

/**
 * Buckaroo JSON responses in the shape the test environment returns them, built from the request
 */
class BuckarooResponses
{
    public const REDIRECT_URL = 'https://testcheckout.buckaroo.nl/html/redirect.ashx?r=INTEGRATIONTEST';

    /**
     * A pay request waiting for the shopper at their bank
     *
     * @param array $request
     * @param string $serviceCode
     * @return array
     */
    public static function redirect(array $request, string $serviceCode): array
    {
        return self::response($request, $serviceCode, 791, 'Pending processing', [
            'RedirectURL' => self::REDIRECT_URL,
            'RequestedInformation' => null,
            'PayRemainderDetails' => null,
            'Name' => 'Redirect',
            'TypeDeprecated' => 0,
        ]);
    }

    /**
     * A giftcard or voucher that paid part of the order
     *
     * @param array $request
     * @param string $serviceCode
     * @param float $paid
     * @param float $remainder
     * @return array
     */
    public static function partialPayment(array $request, string $serviceCode, float $paid, float $remainder): array
    {
        $response = self::response($request, $serviceCode, 190, 'Success', [
            'RedirectURL' => self::REDIRECT_URL,
            'RequestedInformation' => null,
            'PayRemainderDetails' => [
                'RemainderAmount' => $remainder,
                'Currency' => 'EUR',
                'GroupTransaction' => self::key('group' . ($request['invoice'] ?? '')),
            ],
            'Name' => 'PayRemainder',
            'TypeDeprecated' => 0,
        ]);
        $response['AmountDebit'] = $paid;
        $response['RelatedTransactions'] = [[
            'RelationType' => 'partialpayment',
            'RelatedTransactionKey' => $response['RequiredAction']['PayRemainderDetails']['GroupTransaction'],
        ]];
        return $response;
    }

    /**
     * A payment Buckaroo declined
     *
     * @param array $request
     * @param string $serviceCode
     * @return array
     */
    public static function rejected(array $request, string $serviceCode): array
    {
        $response = self::response($request, $serviceCode, 490, 'Failed', null);
        $response['AmountDebit'] = 0;
        return $response;
    }

    /**
     * A status lookup of a transaction
     *
     * @param string $transactionKey
     * @param int $code
     * @param string $invoice
     * @return array
     */
    public static function status(string $transactionKey, int $code, string $invoice): array
    {
        $response = self::response(['invoice' => $invoice], 'ideal', $code, $code === 190 ? 'Success' : 'Pending', null);
        $response['Key'] = $transactionKey;
        return $response;
    }

    /**
     * A transaction key derived from a seed, so each order gets its own
     *
     * @param string $seed
     * @return string
     */
    public static function key(string $seed): string
    {
        return strtoupper(md5($seed));
    }

    private static function response(array $request, string $serviceCode, int $code, string $description, ?array $requiredAction): array
    {
        $invoice = (string)($request['invoice'] ?? '');
        return [
            'Key' => self::key($serviceCode . $invoice . microtime()),
            'Status' => [
                'Code' => ['Code' => $code, 'Description' => $description],
                'SubCode' => null,
                'DateTime' => date('Y-m-d\TH:i:s'),
            ],
            'RequiredAction' => $requiredAction,
            'Services' => [['Name' => $serviceCode, 'Action' => null, 'Parameters' => []]],
            'CustomParameters' => null,
            'AdditionalParameters' => null,
            'RequestErrors' => null,
            'Invoice' => $invoice,
            'ServiceCode' => $serviceCode,
            'IsTest' => true,
            'Currency' => 'EUR',
            'AmountDebit' => (float)($request['amountDebit'] ?? 0),
            'TransactionType' => 'C021',
            'MutationType' => 1,
            'RelatedTransactions' => null,
            'ConsumerMessage' => null,
            'Order' => $invoice,
            'IssuingCountry' => null,
            'StartRecurrent' => false,
            'Recurring' => false,
            'CustomerName' => null,
            'PayerHash' => null,
            'PaymentKey' => self::key('payment' . $invoice),
        ];
    }
}
