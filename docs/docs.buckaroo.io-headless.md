---
title: Headless and GraphQL
---

<!--
Source for https://docs.buckaroo.io/docs/magento-2-headless (ReadMe). Paste the content below this comment over the
page body; it keeps the page's existing images, callout and cards. Keep it in line with README.md of
buckaroo-it/Magento2_GraphQL: requirements, licence and the method table are the same in both.

The payment flow image is docs/images/headless-payment-flow.png in this repository (redrawn for 2.0.0 in the design of
the other images; its source is headless-payment-flow.html next to it, rendered at 1880x406). Upload it to ReadMe and
replace the src of the "Payment flow" image below with the uploaded file's URL.
-->

<Divider />

Build your own checkout on a PWA or custom storefront, with Magento and Buckaroo handling payments behind it.

<Callout icon="fad fa-book-open-lines" theme="info">
  This page is for developers who build their own storefront on Magento 2 (PWA Studio, Vue Storefront, Next.js or a custom app) and take payments with Buckaroo through Magento's GraphQL API. If you use the standard Magento checkout or Hyvä Checkout, you don't need any of this. See [Additional modules](https://docs.buckaroo.io/docs/magento-2-additional-modules).
</Callout>

<Callout icon="⚠️" theme="warn">
  The [Hyvä React Checkout module](https://github.com/buckaroo-it/Magento2_Hyva) is not supported with GraphQL module 2.0.0: it was built on the 1.x schema.
</Callout>

## How it works

The Buckaroo GraphQL module adds Buckaroo's payment methods to Magento's GraphQL API. Your front end uses Magento's own cart and checkout mutations, plus a few Buckaroo additions:

1. List the payment methods of the cart, with each method's checkout configuration.
2. Set the method on the cart, with the method's fields.
3. Place the order. Magento sends the payment to Buckaroo and returns a redirect URL and a payment token.
4. Send the shopper to the redirect URL. After paying, Buckaroo returns the shopper to Magento, which sends them on to your return URL.
5. On your return page, ask the payment status with the payment token.

<Image src="https://files.readme.io/c2b202b4f011c4bd4c08988f5d4c98ee8df993fb3247f5b8d6f724006dfb78fc-01-headless-how-it-works.png" alt="Headless - How it works" align="center" />

Buckaroo confirms every payment to Magento with a push. Magento owns the order status, refunds and captures, the same as in a Luma shop. Second Chance, refunds, order statuses and push handling all run in Magento and behave normally.

## Requirements

| Requirement | Supported versions |
|---|---|
| Magento | 2.4.7 up to 2.4.9 |
| PHP | 8.1 up to 8.5 |
| Composer | 2.x |
| Buckaroo Magento 2 plugin | 2.8.1 or higher, installed and configured with your website key and secret key |
| Buckaroo GraphQL module | 2.0.0 |

Only the latest release of the GraphQL module is supported. Module 1.1.x, for plugin 1.x, is no longer supported. The module is open source under the MIT licence: [buckaroo-it/Magento2_GraphQL](https://github.com/buckaroo-it/Magento2_GraphQL).

Also make sure that:

- the payment methods you want to offer are enabled in the plugin (methods that are off are not returned);
- Buckaroo can reach Magento for the push, and Buckaroo's push IPs are allowlisted on your **Magento backend** (see [Push URL](#push-url) and [Connect your Buckaroo account](https://docs.buckaroo.io/docs/magento-2-connect-your-account#push-messages));
- your storefront has a page the shopper returns to after paying.

<Callout icon="⚠️" theme="warn">
  The push and the return go to different servers. The push URL points at Magento; the return URL points at your storefront. In a headless setup it's your Magento backend that needs to be reachable by Buckaroo, which is easy to overlook when your storefront is the only thing you think of as "the site".
</Callout>

## Install

Install the Buckaroo Magento 2 plugin first, then run from the Magento root:

```bash
composer require buckaroo/magento2graphql
php bin/magento module:enable Buckaroo_Magento2Graphql
php bin/magento setup:upgrade
php bin/magento cache:flush
```

From module 1.1.x and plugin 1.x, upgrade both with `composer require buckaroo/magento2:^2.8.1 buckaroo/magento2graphql:^2.0 -W`, then run `setup:upgrade` and `cache:flush`.

## Configuration

The settings are under **Stores → Configuration → Buckaroo → General Information → GraphQL Configuration**:

| Setting | What it does |
|---|---|
| Allowed Return Hosts | Hosts a return URL may point to, for example `shop.example.com`. The store's own host is always allowed; other return URLs are refused. |
| Headless Return URL | Return URL used when `placeOrder` sends none. Placeholders: `{{order_number}}`, `{{payment_token}}`. |
| Enable GraphQL Push URL Override, Static Push URL | A fixed push URL for GraphQL payments; see [Push URL](#push-url). |
| Session Cookie SameSite=None | Only for front ends on another domain that keep the Magento session cookie between requests. Leave it off when you use a customer token or a cart id. |

## Checkout with iDEAL | Wero

<Image src="https://raw.githubusercontent.com/buckaroo-it/Magento2_GraphQL/develop/docs/images/headless-payment-flow.png" alt="Payment flow" align="center" />

The example uses a guest cart. For a logged-in customer, send the customer token in the `Authorization: Bearer <token>` header and use `customerCart` instead of `createGuestCart`.

### 1. Prepare the cart

Use Magento's own mutations: `createGuestCart`, `addProductsToCart`, `setShippingAddressesOnCart`, `setBillingAddressOnCart`, `setGuestEmailOnCart` (guests only: a customer cart uses the customer's e-mail) and `setShippingMethodsOnCart`. See [Magento's checkout tutorial](https://developer.adobe.com/commerce/webapi/graphql/tutorials/checkout/).

### 2. List the payment methods

```graphql
query {
  cart(cart_id: "<cart id>") {
    available_payment_methods {
      code
      title
      buckaroo_logo
      buckaroo_issuers { code name logo }
      buckaroo_additional { key value values { name code img } }
    }
  }
}
```

Each Buckaroo method returns its checkout configuration in `buckaroo_additional`: title, logo, test mode and the keys in the [Payment method reference](#payment-method-reference). Other payment providers' methods return an empty list.

`buckaroo_logo` is the method's logo URL, also on `selected_payment_method`. `buckaroo_issuers` lists what the shopper chooses from (card brands for the card methods, giftcards for Giftcards), with `code`, `name` and `logo`; send the chosen `code` as `card_type` for Credit card, `customer_creditcardcompany` for Credit cards (Hosted Fields) or `giftcard_method` for Giftcards. Both carry the same values as `buckaroo_additional`, and are null where a method has none.

### 3. Set the method and place the order

Both mutations can go in one request. iDEAL | Wero needs no fields: the shopper chooses their bank on Buckaroo's page.

```graphql
mutation {
  setPaymentMethodOnCart(input: {
    cart_id: "<cart id>"
    payment_method: { code: "buckaroo_magento2_ideal" }
  }) {
    cart { selected_payment_method { code title } }
  }
  placeOrder(input: {
    cart_id: "<cart id>"
    buckaroo_return_url: "https://shop.example.com/checkout/result?order={{order_number}}&token={{payment_token}}"
  }) {
    errors { code message }
    orderV2 {
      number
      buckaroo_additional { redirect transaction_id payment_token }
    }
  }
}
```

```json
{ "data": {
  "setPaymentMethodOnCart": { "cart": { "selected_payment_method": { "code": "buckaroo_magento2_ideal", "title": "iDEAL | Wero" } } },
  "placeOrder": {
    "errors": [],
    "orderV2": {
      "number": "300000992",
      "buckaroo_additional": {
        "redirect": "https://testcheckout.buckaroo.nl/html/redirect.ashx?r=7DE79E2D23B9456881AD285922FA83AB",
        "transaction_id": "B90EFFDA64E84EC89C7ACC60EC31A9B4",
        "payment_token": "91bd63b86018b1a3c89b4e0d503f0af6e35738922ceecf6db1ba7028ebc253b3"
      }
    }
  }
} }
```

`placeOrder.errors` is an empty list on Magento 2.4.7 and 2.4.8 and null on 2.4.9 when the order is placed: treat both as no errors.

- Store `payment_token` with the order in your front end, so you can ask the status even when the shopper doesn't come back through the return URL.
- A refused payment comes back in `placeOrder.errors`, with code `BUCKAROO_PAYMENT_REJECTED`, `BUCKAROO_METHOD_UNAVAILABLE` or `BUCKAROO_UNKNOWN`. Always request `errors { code message }`. Magento 2.4.9 also returns it as a GraphQL error, with the same code in `extensions.code`.
- A return URL on a host that is not allowed is refused with a GraphQL error, code `BUCKAROO_VALIDATION`, before anything is sent to Buckaroo.

### 4. Send the shopper to the bank

Redirect the shopper to `redirect`. After paying (or cancelling), Buckaroo returns the shopper to Magento, which checks Buckaroo's signature and updates the order. Magento then sends the shopper to your return URL with the placeholders filled in, for example `https://shop.example.com/checkout/result?order=300000992&token=<payment token>`. Magento issues a new token for the return URL: it belongs to the same order and works the same way, but it is not the string `placeOrder` returned, so don't compare the two.

### 5. Show the result

<Image src="https://files.readme.io/8e3fe9fde289e003600136a5204fa12c70669ccb10c984522d8c91d76782a676-03-headless-return.png" align="center" />

The return alone doesn't prove the payment: the shopper may come back before the push is processed, or not come back at all while the payment still succeeds. On the return page, ask the status with the token:

```graphql
mutation {
  buckarooPaymentTransactionStatus(input: { payment_token: "<payment_token>" }) {
    payment_status
    status_code
    order_number
    cart_id
    redirect_to_success_page
    redirect_to_cart
    awaiting_confirmation
  }
}
```

```json
{ "data": { "buckarooPaymentTransactionStatus": {
  "payment_status": "processing", "status_code": 790, "order_number": null, "cart_id": null,
  "redirect_to_success_page": false, "redirect_to_cart": false, "awaiting_confirmation": true
} } }
```

| Field | What to do |
|---|---|
| `redirect_to_success_page` | The payment succeeded (`payment_status` `success`, `status_code` 190). Show the success page for `order_number`. |
| `redirect_to_cart` | The payment failed or was cancelled. The order is cancelled and `cart_id` is the shopper's cart, active again: let them pay with another method. |
| `awaiting_confirmation` | Not final yet, as above. Show a processing state and ask again in a few seconds; the push updates the order. |

`cart_id` is null when the cart cannot be given back: it was already placed again, or the customer already put items in another cart. Use `customerCart` or a new cart then.

For Klarna and Klarna KP, Buckaroo reports the reservation only by push, so the status follows the order: `success` once the reservation is accepted, `failed` when the order is cancelled, and `awaiting_confirmation` until the push arrives. `buckarooRestoreCart` gives a Klarna order's cart back only once the order is cancelled.

For a customer order, send the customer's token with this request as well.

### 6. The shopper left the payment page

If the shopper comes back without paying (browser back button, closed bank page), the order is still pending and the status keeps returning `awaiting_confirmation`. Give the shopper the cart back with the same token:

```graphql
mutation {
  buckarooRestoreCart(input: { payment_token: "<payment_token>" }) {
    cart_id
  }
}
```

`cart_id` is the shopper's cart, active again. It works when **Keep cart alive** is on (the default) and the method sends the shopper to a payment page. The unpaid order stays open for a late payment, and is cancelled when the next order is placed from the cart, unless Buckaroo has paid it by then. Giftcards and vouchers already paid are given back once the payment is cancelled or expired; until then, an order with a giftcard or voucher keeps its cart. If one cannot be given back, the mutation returns `BUCKAROO_CART_NOT_RESTORABLE` with a message to try again, and the next call finishes it. A paid or processing order returns the error code `BUCKAROO_CART_NOT_RESTORABLE`.

## Push URL

By default the push goes to the push URL of the store, built from its base URL, the same as for the Magento checkout. If Buckaroo cannot reach that address, for example because Magento runs on an internal host behind your storefront, turn on **Enable GraphQL Push URL Override** and set **Static Push URL** to Magento's push endpoint with the store code, for example `https://magento.example.com/rest/default/V1/buckaroo/push` for store view `default`. Set it per store view when the store views have their own codes. It applies to every payment placed through GraphQL in that store, including later captures and refunds from the admin.

## Partial payments: giftcards and vouchers

A shopper can pay part of the order with Buckaroo giftcards and vouchers before placing it:

```graphql
mutation {
  buckarooProcessGiftcardTransaction(input: {
    cart_id: "<cart id>", giftcard_id: "boekenbon", card_number: "<card number>", card_pin: "<pin>"
  }) {
    remainder_amount
    already_paid
    transaction { amount currency name transaction_id }
    available_payment_methods { code title }
  }
}
```

```json
{ "data": { "buckarooProcessGiftcardTransaction": {
  "remainder_amount": 30.05, "already_paid": 10,
  "transaction": { "amount": 10, "currency": "EUR", "name": "Boekenbon", "transaction_id": "F167E5BAFF4B4CBA94A10D83B7F0CEE2" },
  "available_payment_methods": [{ "code": "buckaroo_magento2_ideal", "title": "iDEAL | Wero" }]
} } }
```

- `giftcard_id` is one of the codes in `availableGiftcards` of the `buckaroo_magento2_giftcards` method.
- `buckarooProcessVoucherTransaction(input: { cart_id, voucher_code })` works the same way for vouchers.
- `getBuckarooGiftcardTransactions(cart_id)` lists what was paid so far, and the cart's `prices.buckaroo_already_paid` and `prices.buckaroo_remaining_amount` show the amounts.
- A refused card or code is a GraphQL error with code `BUCKAROO_PAYMENT_REJECTED` and Buckaroo's reason as the message.

Then place the order for `remainder_amount` with one of `available_payment_methods`, as in the checkout above.

## Age verification (iDIN)

When iDIN is on and the cart holds a product that needs it, `placeOrder` is refused until the shopper has verified their age, with code `BUCKAROO_IDIN_REQUIRED` in `placeOrder.errors` and the message "Please verify your age with iDIN before placing this order.":

1. `getBuckarooIdin(cart_id) { active verified issuers { code name } }`: `active` is true while a verification is needed.
2. `verifyBuckarooIdin(input: { cart_id, issuer, return_url }) { redirect }`: send the shopper to `redirect`.
3. The shopper comes back to `return_url` with `buckaroo_idin=verified` or `buckaroo_idin=not_verified`. Ask `getBuckarooIdin` again and place the order.

This needs no Magento session: it works with a customer token and for guest carts. `return_url` must be on an allowed host.

## Payment method reference

Every Buckaroo method returns these keys in `buckaroo_additional`: `title`, `logo`, `isTestMode`, `allowedCurrencies`, `paymentFeeLabel`, `display_subtext`, `subtext_style` and `subtext_color`. The table lists the keys a method adds, the fields it takes in `payment_method.<code>` (required ones in bold), and what `placeOrder` returns:

- **Redirect**: send the shopper to `buckaroo_additional.redirect`.
- **No redirect**: the order is placed without one; show the result and, where listed, the details in `buckaroo_additional.data`.

| Method | Code (`buckaroo_magento2_…`) | Fields | Extra configuration | Result of `placeOrder` |
|---|---|---|---|---|
| iDEAL \| Wero | `ideal` | `issuer` (only `fastcheckout`, for iDEAL Fast Checkout) | `fastCheckout.enabled`, `fastCheckout.availableButtons` | Redirect |
| Wero | `wero` | — | — | Redirect |
| PayByBank | `paybybank` | — | — | Redirect |
| Bancontact | `mrcash` | `client_side_mode` (`cc`) and `customer_encrypteddata` for the card form | `hostedFields`, `qrCode`, `placeholders.*`, `styling.*` | Redirect |
| Belfius | `belfius` | — | — | Redirect |
| KBC | `kbc` | — | — | Redirect |
| EPS | `eps` | — | `sendEmail` | Redirect<sup>1</sup> |
| Przelewy24 | `p24` | — | — | Redirect |
| Bizum | `bizum` | — | — | Redirect |
| Multibanco | `multibanco` | — | — | Redirect |
| MB WAY | `mbway` | — | `sendEmail` | Redirect |
| Trustly | `trustly` | — | — | Redirect<sup>2</sup> |
| Swish, Twint, Blik | `swish`, `twint`, `blik` | — | — | Redirect<sup>2</sup> |
| Alipay | `alipay` | — | — | Redirect |
| WeChat Pay | `wechatpay` | — | — | Redirect |
| PayPal | `paypal` | **`express_order_id`**, only for PayPal Express | `express.availableButtons`, `express.merchantId`, `express.websiteKey`, `express.isTestMode`, `express.buttonColor`, `express.buttonShape` | Redirect; none for PayPal Express |
| Credit and debit card (redirect) | `creditcard` | `card_type` (a code from `cards`) | `cards`, `groupCreditcards`, `selectionType`, `paymentFlow` | Redirect |
| Credit and debit cards (Hosted Fields) | `creditcards` | **`customer_encrypteddata`**, `customer_creditcardcompany` | `creditcards`, `defaultCardImage`, `placeholders.*`, `styling.*` | Redirect only for 3-D Secure<sup>2</sup> |
| Click to Pay | `clicktopay` | **`transient_token`**, `identifier` | `merchantIdentifier`, `storeName`, `currency`, `country`, `locale`, `targetOrigins` | Redirect only for 3-D Secure<sup>2</sup> |
| Apple Pay | `applepay` | **`applepayTransaction`**, `applepayCardNetwork`, `billingContact` | `availableButtons`, `guid`, `supportedNetworks`, `storeName`, `currency`, `cultureCode`, `country`, `buttonStyle`, `buttonType`, `dontAskBillingInfoInCheckout`, `integrationMode` | No redirect<sup>2</sup> |
| Google Pay | `googlepay` | **`googlepayPaymentData`** | `availableButtons`, `merchantId`, `gatewayMerchantId`, `merchantName`, `allowedCardNetworks`, `storeName`, `currency`, `cultureCode`, `country`, `countryCode`, `locale`, `buttonStyle`, `buttonType`, `dontAskBillingInfoInCheckout`, `integrationMode`, `guid` | No redirect<sup>2</sup> |
| Bank transfer | `transfer` | — | `sendEmail` | No redirect; `data` holds `IBAN`, `BIC`, `AccountHolderName`, `AccountHolderCity`, `AccountHolderCountry`, `BankAccount` and `PaymentReference` to show the shopper |
| SEPA Direct Debit | `sepadirectdebit` | **`customer_iban`**, **`customer_account_name`**, `customer_bic` (outside the Netherlands) | — | No redirect; `data` holds the mandate (`MandateReference`, `MandateDate`, `CollectDate`, ...) |
| PayPerEmail | `payperemail` | `customer_gender`, `customer_billingFirstName`, `customer_billingMiddleName`, `customer_billingLastName`, `customer_email` | `genderList` | No redirect; `data` holds `PayLink` and `ExpirationDate`; the shopper gets the payment link by e-mail |
| Riverty | `afterpay20` | `customer_DoB` (DD/MM/YYYY), `customer_telephone`, `customer_identificationNumber` (Finland), `customer_coc` (business orders) | `sendEmail`, `is_b2b`, `showFinancialWarning` | Redirect |
| Riverty \| Afterpay (legacy) | `afterpay`, `afterpay2` | **`termsCondition`**, `customer_DoB`, `customer_telephone`, `customer_gender`; for business orders `selectedBusiness`, `COCNumber`, `CompanyName` | `sendEmail`, `businessMethod`, `paymentMethod`, `showFinancialWarning` | Redirect |
| Billink | `billink` | `customer_gender`, `customer_DoB`, `customer_telephone`; for business orders `customer_chamberOfCommerce`, `customer_VATNumber` | `sendEmail`, `is_b2b`, `genderList`, `businessMethod` | Redirect |
| In3 | `capayablein3` | `customer_DoB`, `customer_telephone`; `customer_chamberOfCommerce` for business orders | `showFinancialWarning` | Redirect |
| Zakelijk op Rekening (In3 business) | `zakelijkoprekening` | `customer_telephone`, `customer_chamberOfCommerce` | — | Redirect<sup>2</sup> |
| Klarna | `klarna`, `klarnakp` | — | `showFinancialWarning`; `genderList` on `klarna` | Redirect |
| Giftcards | `giftcards` | `giftcard_method` (a code from `availableGiftcards`) | `availableGiftcards`, `groupGiftcards` | Redirect to the giftcard page; to pay part of the order with a card in your own form, see [Payment fee and partial payments](https://github.com/buckaroo-it/Magento2_GraphQL#payment-fee-and-partial-payments) |
| Voucher | `voucher` | — | — | Paid with `buckarooProcessVoucherTransaction` before `placeOrder` |
| Point of Sale | `pospayment` | — (the terminal comes from the `Pos-Terminal-Id` cookie) | — | No redirect; the shopper pays on the terminal (see [Point of Sale](https://github.com/buckaroo-it/Magento2_GraphQL#point-of-sale-pos)) |

The business fields (`is_b2b`, `businessMethod`) depend on the method's settings: send the business fields when the billing address has a company.

<sup>1</sup> In Buckaroo's test environment EPS completes without a redirect.
<sup>2</sup> From the code, not from a test order: the test account used for this table does not offer the method or its currency, or the method needs a token from a front-end SDK.

## Cards, wallets, express buttons and Point of Sale

These need a front-end SDK or a device, and are described with examples in the [module README](https://github.com/buckaroo-it/Magento2_GraphQL#usage):

- cards with Hosted Fields and Click to Pay (`buckarooHostedFieldsToken`, `buckarooClickToPayToken`);
- express buttons for Apple Pay, Google Pay, PayPal Express and iDEAL Fast Checkout: `buckarooCreateExpressCart` creates the separate cart a product-page button needs; PayPal Express and iDEAL Fast Checkout set the address with `buckarooSetExpressAddress` on either page; Apple Pay and Google Pay use Magento's `estimateShippingMethods` and `estimateTotals`;
- the payment fee (`prices.buckaroo_fee`);
- Point of Sale (`Pos-Terminal-Id` cookie);
- error codes in `extensions.code`.

Google Analytics client ID tracking reads the shopper's browser cookies on the request to Magento and passes them through the payment redirect. A storefront on another domain doesn't send those cookies to Magento, so handle that tracking in your own front end.

## Not supported

- The Hyvä React Checkout module with GraphQL module 2.0.0.
- PayLink: the plugin offers it in the Magento admin only. `setPaymentMethodOnCart` refuses it.
- GraphQL module 1.1.x and plugin 1.x.

## Narrowing down a problem

Place the same order in a Luma checkout on the same shop. If it fails there too, the cause is in the plugin or its configuration; if it works there, look at the GraphQL requests of your storefront. When you contact [support@buckaroo.nl](mailto:support@buckaroo.nl), include the Magento, plugin and module versions, the request you sent and the response you got.

<Image src="https://files.readme.io/9995326aa9846e2520916873c783e6a5e28585ab40dbd8d60886039e549e2b35-04-headless-narrow-down.png" alt="Headless - Narrow down" align="center" />

<Divider color="stone" />

<Cards columns="3">
  <Card title="Connect your account" href="/docs/magento-2-connect-your-account" icon="fa-key">
    Push URLs and credentials.
  </Card>

  <Card title="Troubleshooting" href="/docs/magento-2-troubleshooting" icon="fa-wrench">
    Diagnose payment problems.
  </Card>

  <Card title="GraphQL module" href="https://github.com/buckaroo-it/Magento2_GraphQL" icon="fa-github" target="_blank">
    Source and issues on GitHub.
  </Card>
</Cards>
