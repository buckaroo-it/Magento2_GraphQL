<p align="center">
  <a href="https://www.buckaroo.nl">
    <img src="https://raw.githubusercontent.com/buckaroo-it/Media/main/Buckaroo/README.md%20Headers/buckaroo-magento2-graphql-header-rounded.png" alt="Buckaroo — GraphQL for Magento 2" width="100%">
  </a>
</p>

<h1 align="center">Buckaroo GraphQL module for Magento 2</h1>

<p align="center">
  <a href="#about">About</a> &middot;
  <a href="#requirements">Requirements</a> &middot;
  <a href="#installation">Installation</a> &middot;
  <a href="#upgrade">Upgrade</a> &middot;
  <a href="#usage">Usage</a> &middot;
  <a href="#support">Support</a> &middot;
  <a href="#contribute">Contribute</a>
</p>

---

## About

GraphQL is a query language for APIs. It describes the data your API exposes, lets a client ask for exactly what it needs and nothing more, and makes it easier to evolve the API over time.

This module exposes Buckaroo's payment methods through Magento's GraphQL API, so a headless or single-page storefront can list the available methods, set one on the cart, place the order and check the payment status.

> [!IMPORTANT]
> The [Buckaroo Magento 2 plugin](https://github.com/buckaroo-it/Magento2) is required. This module extends it and cannot be used on its own — install and configure the payments plugin first.

> [!NOTE]
> The [Hyvä React Checkout module](https://github.com/buckaroo-it/Magento2_Hyva) is not supported with module 2.0.0. It was built on the 1.x schema.

[Headless and GraphQL on docs.buckaroo.io](https://docs.buckaroo.io/docs/magento-2-headless)

---

## Requirements

| Requirement | Supported versions |
|---|---|
| Magento | 2.4.7 up to 2.4.9 |
| PHP | 8.1 up to 8.5 |
| Composer | 2.x |
| [Buckaroo Magento 2 plugin](https://github.com/buckaroo-it/Magento2) | 2.8.1 or higher |

The module needs Magento's GraphQL modules `Magento_GraphQl`, `Magento_QuoteGraphQl`, `Magento_SalesGraphQl`, `Magento_CustomerGraphQl` and `Magento_StoreGraphQl`. They are part of every Magento 2.4 install. Composer refuses the module on Magento older than 2.4.7, on PHP older than 8.1 and next to plugin 1.x. Newer Magento and PHP versions are allowed, but only the versions in the table are tested.

Only the latest release of this module is supported. Module 1.1.x, for plugin 1.x, is no longer supported: upgrade to plugin 2.8.1 and module 2.0.0 with the command under [Upgrade](#upgrade), and read the upgrade notes under [Placing an order](#placing-an-order). You also need a Buckaroo account — don't have one yet? [Request an account](https://www.buckaroo.nl/start).

---

## Installation

Run the following commands from your Magento 2 root folder:

```bash
composer require buckaroo/magento2graphql
php bin/magento module:enable Buckaroo_Magento2Graphql
php bin/magento setup:upgrade
php bin/magento cache:flush
```

---

## Upgrade

```bash
composer update buckaroo/magento2graphql
php bin/magento setup:upgrade
php bin/magento cache:flush
```

From module 1.1.x and plugin 1.x, change both constraints:

```bash
composer require buckaroo/magento2:^2.8.1 buckaroo/magento2graphql:^2.0 -W
php bin/magento setup:upgrade
php bin/magento cache:flush
```

> [!TIP]
> Always test an upgrade on a staging environment first.

---

## Usage

Payment methods are enabled and configured in the main plugin, under **Stores → Configuration → Buckaroo → Payment Methods** in the Magento admin. This module exposes them. Its own settings (allowed return hosts, return URL, push URL, session cookie) are under **Stores → Configuration → Buckaroo → General Information → GraphQL Configuration**: see [Placing an order](#placing-an-order), [Push URL](#push-url) and [Front ends without a Magento session](#front-ends-without-a-magento-session).

### Postman collection

[`postman/Buckaroo-Magento2-GraphQL.postman_collection.json`](postman/Buckaroo-Magento2-GraphQL.postman_collection.json) has a request for every flow below. Import it in Postman together with [`postman/Buckaroo-Magento2-GraphQL.postman_environment.json`](postman/Buckaroo-Magento2-GraphQL.postman_environment.json), and set `base_url` to your store and `return_url` to a URL on an allowed host. The requests store what the next one needs (`cart_id`, `bk_order_number`, `bk_payment_token`, `redirect_url`, ...).

A checkout runs like this:

- **0. Setup** (customers only): set `customer_email` and `customer_password`, then create an account and log in. With `customer_token` set, every request runs as that customer; "Customer logout" goes back to guest.
- **1. Cart**: "Create guest cart" (or "Customer cart") → "Add product" → "Set addresses" → "Set guest e-mail" (guests only) → "Set shipping method". The other requests in this folder show the payment methods with their Buckaroo configuration, the cart and the payment fee.
- **2. Place order**: run one request, for the payment method you test. Open `redirect_url` in a browser to pay.
- **3. After payment**: `buckarooPaymentTransactionStatus` with the stored token.

The other folders are separate flows on the cart from folder 1: **4. Giftcards and vouchers**, **5. iDIN age verification** and **6. Tokens** (Hosted Fields, Click to Pay). **7. Express payments** has four subfolders (iDEAL Fast Checkout, PayPal Express, Apple Pay, Google Pay), each starting with its own express cart. Requests that need a token from a front-end SDK are skipped until the token variable is set.

Requests that need a token from a front-end SDK (Hosted Fields, Click to Pay, Apple Pay, Google Pay, PayPal Express) say so in their description.

### Listing the available payment methods

Each Buckaroo method comes back with its checkout configuration under `buckaroo_additional` (the same values the Magento checkout uses: title, logo, test mode, and per method for example the card list, giftcards or the Apple Pay button settings). Lists of options such as cards come back in `values`:

```graphql
query {
    cart(cart_id: "{ CART_ID }") {
        available_payment_methods {
            code
            title
            buckaroo_logo
            buckaroo_issuers {
                code
                name
                logo
            }
            buckaroo_additional {
                key
                values {
                    name
                    code
                    img
                }
                value
            }
        }
    }
}
```

For the logo and the issuers there are typed fields as well, with the same values as in `buckaroo_additional`:

- `buckaroo_logo`: the logo URL of the method. Also on `selected_payment_method`.
- `buckaroo_issuers`: what the shopper chooses from, with `code`, `name` and `logo`: the card brands for Credit card (`cards`) and Credit cards (`creditcards`), the giftcards for Giftcards (`availableGiftcards`). Send the chosen `code` as `card_type` for Credit card, `customer_creditcardcompany` for Credit cards (Hosted Fields) or `giftcard_method` for Giftcards. Null for methods without such a list; iDEAL has none in plugin 2.x, the shopper chooses the bank on Buckaroo's page.

Both are null for other payment providers' methods.

### Placing an order

> [!IMPORTANT]
> **Upgrading from 1.1.x:** `buckarooPaymentTransactionStatus` now takes the `payment_token` from `placeOrder` instead of the transaction id; method fields moved from `payment_method.buckaroo_additional.<method code>` to `payment_method.<method code>`, fields that plugin 2.x does not use were removed, and the retired methods Emandate, iDEAL Processing, Klarna (klarnain), Knaken and Payconiq are gone. The session cookie is no longer sent with SameSite=None unless you turn on **Session Cookie SameSite=None** (see [Front ends without a Magento session](#front-ends-without-a-magento-session)). Errors now carry a code in `extensions.code` (see [Errors](#errors)); the general message "Unknown buckaroo error occurred" is gone.

Placing an order takes two steps, which can be combined into one request:

1. Set the payment method on the cart with the standard `setPaymentMethodOnCart`. Methods that need extra fields take them in the `PaymentMethodInput` field named after the method code, for example `buckaroo_magento2_sepadirectdebit: { ... }`. Methods without extra fields (iDEAL | Wero, PayPal, Bancontact, Klarna, …) only need the `code`.
2. Call the standard `placeOrder` with `buckaroo_return_url`: where the customer is sent after the payment completes, is cancelled or fails. It returns the redirect URL and a `payment_token`.

Buckaroo first returns the customer to Magento, which checks the Buckaroo signature and updates the order; Magento then sends the customer on to your return URL with a normal GET. The URL can use two placeholders: `{{order_number}}` and `{{payment_token}}`, for example `https://shop.example.com/checkout/result?order={{order_number}}&token={{payment_token}}`. On that page, call `buckarooPaymentTransactionStatus` with the token to show the result. The token in the return URL is issued for the return: it belongs to the same order and works the same way, but it is not the string `placeOrder` returned, so don't compare the two.

Return URLs must be http(s) on the store's own host or on a host listed under **Stores → Configuration → Buckaroo → General Information → GraphQL Configuration → Allowed Return Hosts**. A default URL can be set there too (**Headless Return URL**); it is used when `placeOrder` does not send one. `setBuckarooReturnUrl` still works but is deprecated.

```graphql
mutation doBuckarooPayment(
  $cartId: String!
  $returnUrl: String
  $methodCode: String!
) {
  setPaymentMethodOnCart(
    input: {
      cart_id: $cartId
      payment_method: {
        code: $methodCode
      }
    }
  ) {
    cart {
      items {
        product {
          name
          sku
        }
      }
    }
  }
  placeOrder(input: { cart_id: $cartId, buckaroo_return_url: $returnUrl }) {
    errors {
      code
      message
    }
    orderV2 {
      number
      buckaroo_additional {
        redirect
        transaction_id
        payment_token
        data {
          key
          value
        }
      }
    }
  }
}
```

With `methodCode` `buckaroo_magento2_ideal`, the response looks like this:

```json
{ "data": {
  "setPaymentMethodOnCart": { "cart": { "items": [{ "product": { "name": "Joust Duffle Bag", "sku": "24-MB01" } }] } },
  "placeOrder": {
    "errors": [],
    "orderV2": {
      "number": "300000992",
      "buckaroo_additional": {
        "redirect": "https://testcheckout.buckaroo.nl/html/redirect.ashx?r=7DE79E2D23B9456881AD285922FA83AB",
        "transaction_id": "B90EFFDA64E84EC89C7ACC60EC31A9B4",
        "payment_token": "91bd63b86018b1a3c89b4e0d503f0af6e35738922ceecf6db1ba7028ebc253b3",
        "data": [{ "key": "transactionId", "value": "0000000000000001" }]
      }
    }
  }
} }
```

`placeOrder.errors` is an empty list on Magento 2.4.7 and 2.4.8 and null on 2.4.9 when the order is placed: treat both as no errors.

A refused payment comes back in `placeOrder.errors`. Store the returned `payment_token` with the order in your front end, so you can ask the status even when the shopper doesn't come back through the return URL, then redirect the customer to the `redirect` URL to complete the payment.

> [!NOTE]
> iDEAL no longer requires an issuer: send only the code. The customer picks their bank on the redirect page.
>
> `buckaroo_additional` is also available on the deprecated `placeOrder.order`; use `orderV2` for new integrations.

<details>
<summary>SEPA Direct Debit example</summary>

SEPA Direct Debit needs the mandate details passed as additional fields:

```graphql
mutation doSepaPayment($cartId: String!, $returnUrl: String) {
  setPaymentMethodOnCart(
    input: {
      cart_id: $cartId
      payment_method: {
        code: "buckaroo_magento2_sepadirectdebit"
        buckaroo_magento2_sepadirectdebit: {
          customer_iban: "NL13TEST0123456789"
          customer_bic: "TESTNL2A"
          customer_account_name: "Test Account Holder"
        }
      }
    }
  ) {
    cart {
      selected_payment_method {
        code
      }
    }
  }
  placeOrder(input: { cart_id: $cartId, buckaroo_return_url: $returnUrl }) {
    errors {
      message
    }
    orderV2 {
      number
      buckaroo_additional {
        transaction_id
        payment_token
      }
    }
  }
}
```

</details>

### Payment method reference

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
| Giftcards | `giftcards` | `giftcard_method` (a code from `availableGiftcards`) | `availableGiftcards`, `groupGiftcards` | Redirect to the giftcard page; to pay part of the order with a card in your own form, see [Payment fee and partial payments](#payment-fee-and-partial-payments) |
| Voucher | `voucher` | — | — | Paid with `buckarooProcessVoucherTransaction` before `placeOrder` |
| Point of Sale | `pospayment` | — (the terminal comes from the `Pos-Terminal-Id` cookie) | — | No redirect; the shopper pays on the terminal (see [Point of Sale](#point-of-sale-pos)) |

The business fields (`is_b2b`, `businessMethod`) depend on the method's settings: send the business fields when the billing address has a company.

<sup>1</sup> In Buckaroo's test environment EPS completes without a redirect.
<sup>2</sup> From the code, not from a test order: the test account used for this table does not offer the method or its currency, or the method needs a token from a front-end SDK.

### Point of Sale (POS)

The POS terminal belongs to the device the shop runs on, not to the order. The plugin reads it from the `Pos-Terminal-Id` cookie, the same as in the Magento checkout, and there is no GraphQL field for it. To pair a device, open `/buckaroo/pos/setTerminal?id=<terminal id>` on it once, or set the cookie yourself.

- Send the cookie with the cart and checkout requests: `cart { available_payment_methods }`, `setPaymentMethodOnCart` and `placeOrder`. A front end served from the same site as Magento sends it automatically. A server-side front end must forward it as a `Cookie: Pos-Terminal-Id=<terminal id>` header.
- POS is only offered while the cookie is present. While it is present, the other Buckaroo methods are hidden, except the ones selected under **Other payment methods** in the POS settings.
- If **User Agent** is set in the POS settings, the request's `User-Agent` must match it exactly. A server-side front end must forward the device's user agent.
- `placeOrder` returns no redirect for POS: the customer pays on the terminal. Poll `buckarooPaymentTransactionStatus` with the `payment_token` until `awaiting_confirmation` is false (see [Retrieving the payment status](#retrieving-the-payment-status)).

### Cards with Hosted Fields and Click to Pay

Card details never pass through your front end or Magento. The card form runs in Buckaroo's iframes (Hosted Fields), and Click to Pay runs in Buckaroo's Click to Pay SDK. Both need a short-lived access token, which the front end gets for its cart:

```graphql
query {
  buckarooHostedFieldsToken(cart_id: "<cart id>") {
    access_token
    expires_in
    issuers
  }
}
```

- `buckarooHostedFieldsToken` takes an optional `payment_method`: `buckaroo_magento2_creditcards` (default), or `buckaroo_magento2_mrcash` for Bancontact when Hosted Fields is turned on for it. `issuers` lists the card services to pass to the SDK's `setSupportedServices`.
- `buckarooClickToPayToken(cart_id: "<cart id>") { access_token expires_in }` returns the token for Click to Pay.
- The cart must belong to the caller, hold items, and have the method available. Tokens are limited to 10 per cart and per method every 10 minutes, and per address to **Card Token Requests per IP** in the Buckaroo account settings. Over a limit, the query returns `BUCKAROO_TOO_MANY_REQUESTS`.
- The client id and secret stay in Magento; only the token is returned.

With the token, load the SDK from `https://hostedfields-externalapi.prod-pci.buckaroo.io/v1/sdk`, mount the fields and, when the shopper clicks pay, call `submitSession()`. The fields save their values when they lose focus, so call it from the shopper's click, not right after typing. The other settings for the form (card types, placeholders and styling) are in `buckaroo_additional` of `available_payment_methods`. Send the result with the order:

```graphql
mutation {
  setPaymentMethodOnCart(input: {
    cart_id: "<cart id>"
    payment_method: {
      code: "buckaroo_magento2_creditcards"
      buckaroo_magento2_creditcards: {
        customer_encrypteddata: "<result of submitSession()>"
        customer_creditcardcompany: "<result of getService()>"
      }
    }
  }) { cart { id } }
  placeOrder(input: { cart_id: "<cart id>", buckaroo_return_url: "<return url>" }) {
    errors { code message }
    orderV2 { number buckaroo_additional { redirect payment_token } }
  }
}
```

`placeOrder` returns a `redirect` when the card needs 3-D Secure. For Click to Pay, send the SDK's result as `buckaroo_magento2_clicktopay: { transient_token, identifier }`. Its `targetOrigins` in `buckaroo_additional` is the Magento store URL; a front end on another origin passes its own origin to the SDK.

### Express payments (Apple Pay, Google Pay, PayPal Express, iDEAL Fast Checkout)

Express buttons on a product page or the cart page use Magento's own cart mutations plus a few Buckaroo additions. The button settings are in `buckaroo_additional` of `available_payment_methods`:

- Apple Pay: `availableButtons`, `guid`, `supportedNetworks` and the button style.
- Google Pay: `availableButtons`, `merchantId`, `gatewayMerchantId`, `allowedCardNetworks` and the button style.
- PayPal Express: `express.availableButtons`, `express.merchantId`, `express.websiteKey`, `express.isTestMode`, `express.buttonColor` and `express.buttonShape`.
- iDEAL Fast Checkout: `fastCheckout.enabled` and `fastCheckout.availableButtons`.

`availableButtons` lists the pages the merchant turned the button on for (`Product`, `Cart`).

**The cart.** The cart page uses the shopper's cart. A product page needs a separate cart, so the shopper's cart is not paid or changed. `buckarooCreateExpressCart` returns its masked id; add the product with `addProductsToCart`.

- For a logged-in customer (send the customer token), the cart belongs to the customer but never replaces their regular cart. `customerCart` keeps returning the regular cart.
- A new express cart closes the customer's earlier open ones.

```graphql
mutation {
  buckarooCreateExpressCart
}
```

**Apple Pay and Google Pay.** The wallet sheet shares only part of the address until the shopper pays.

1. While the sheet is open, call `estimateShippingMethods` and `estimateTotals` with the country, postcode and region from the sheet, and pass the methods and totals back to the sheet.
2. When the shopper pays, send in one request:
   - `setShippingAddressesOnCart` and `setBillingAddressOnCart` with the contact from the sheet;
   - `setGuestEmailOnCart` for a guest;
   - `setShippingMethodsOnCart`;
   - `setPaymentMethodOnCart` with the wallet token:
     - `buckaroo_magento2_applepay: { applepayTransaction, applepayCardNetwork, billingContact }`: `applepayTransaction` is `JSON.stringify({paymentData: payment.token.paymentData})`, `applepayCardNetwork` is `payment.token.paymentMethod.network` and `billingContact` is `JSON.stringify(payment.billingContact)`;
     - `buckaroo_magento2_googlepay: { googlepayPaymentData }`, the full Google Pay payment data as JSON;
   - `placeOrder`.

**PayPal Express and iDEAL Fast Checkout.** The shopper's name and address are only known after payment.

1. Call `buckarooSetExpressAddress` with what the shopper has shared:
   - PayPal: country, postcode, city and region from `onShippingChange`.
   - iDEAL Fast Checkout: nothing. An address the cart already has is kept (for example a customer's default address set with `setShippingAddressesOnCart`); otherwise the placeholder address gets NL as its country (the store's default country when the store does not allow NL).

   The mutation fills the rest with the same placeholders as the plugin's express buttons, selects a shipping method (the current one when it is still offered, otherwise the first) and returns the cart. Read the totals from `prices`, and change the method with `setShippingMethodsOnCart` if the shopper picks another one. On the cart page this replaces the addresses of the shopper's cart: when the shopper cancels the express payment, set their address again before the normal checkout.
2. After the shopper approves, pay with `setPaymentMethodOnCart` and `placeOrder`:
   - PayPal: `buckaroo_magento2_paypal: { express_order_id: "<PayPal order id>" }`. After the order is placed, its name, address and e-mail are replaced with the ones PayPal returned. Without `express_order_id`, PayPal is a normal redirect payment.
   - iDEAL Fast Checkout: `buckaroo_magento2_ideal: { issuer: "fastcheckout" }`. The shopper goes to the `redirect` URL to pay.

```graphql
mutation {
  buckarooSetExpressAddress(input: {
    cart_id: "<cart id>"
    payment_method: "buckaroo_magento2_paypal"
    address: { country_code: "NL", postcode: "3511AA", city: "Utrecht" }
  }) {
    cart {
      prices { grand_total { value currency } }
      shipping_addresses {
        selected_shipping_method { carrier_code method_code amount { value } }
        available_shipping_methods { carrier_code method_code amount { value } }
      }
    }
  }
}
```

> [!NOTE]
> iDEAL Fast Checkout: after payment, the plugin (2.8.0 and later) writes the name, address and e-mail the shopper chose at the bank to the order. A customer order keeps the account e-mail and name.

The plugin's checks still apply: iDIN age verification, product stock and options (by `addProductsToCart`), and the method's availability for the cart.

### Payment fee and partial payments

When a payment fee is configured for the selected Buckaroo method, `cart.prices.grand_total` includes it, the same as in the Magento checkout. The fee itself is in `prices.buckaroo_fee`, and updates as soon as `setPaymentMethodOnCart` changes the method. It is null for methods without a fee. Amounts already paid with Buckaroo giftcards or vouchers are in `buckaroo_already_paid`; `buckaroo_remaining_amount` is what is left to pay with the selected method.

```graphql
query {
  cart(cart_id: "<cart id>") {
    prices {
      grand_total { value currency }
      buckaroo_fee {
        label
        amount_excluding_tax { value currency }
        tax_amount { value currency }
        amount_including_tax { value currency }
      }
      buckaroo_already_paid { value currency }
      buckaroo_remaining_amount { value currency }
    }
  }
}
```

The fee is calculated with the fee tax class of the Buckaroo account settings. No fee is charged once a giftcard or voucher has been used on the cart. Orders return the fee they were placed with in `total.buckaroo_fee`, both on `placeOrder.orderV2` and on `customer.orders`.

**Giftcards and vouchers.** A shopper can pay part of the order with Buckaroo giftcards (the codes allowed in the Giftcards settings, from `availableGiftcards`) and vouchers before placing it. Each card is charged at once:

```graphql
mutation {
  buckarooProcessGiftcardTransaction(input: {
    cart_id: "<cart id>"
    giftcard_id: "boekenbon"
    card_number: "<card number>"
    card_pin: "<pin>"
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
  "remainder_amount": 30.05,
  "already_paid": 10,
  "transaction": { "amount": 10, "currency": "EUR", "name": "Boekenbon", "transaction_id": "F167E5BAFF4B4CBA94A10D83B7F0CEE2" },
  "available_payment_methods": [{ "code": "buckaroo_magento2_ideal", "title": "iDEAL | Wero" }]
} } }
```

`buckarooProcessVoucherTransaction(input: { cart_id, voucher_code })` returns the same fields. A refused card or code is a GraphQL error with `BUCKAROO_PAYMENT_REJECTED` and Buckaroo's reason, for example "Insufficient funds" or "No voucher found for given voucher code.". `getBuckarooGiftcardTransactions(cart_id)` lists what was paid so far. Place the order for `remainder_amount` with one of `available_payment_methods`, the same way as any other order.


### Retrieving the payment status

Once the customer is redirected back, query the status with the stored `payment_token`. For a customer order, send the request with that customer's token as well.

```graphql
mutation {
  buckarooPaymentTransactionStatus(input: { payment_token: "<payment_token from placeOrder>" }) {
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

While the shopper has not paid yet, or the bank has not confirmed it:

```json
{ "data": { "buckarooPaymentTransactionStatus": {
  "payment_status": "processing", "status_code": 790, "order_number": null, "cart_id": null,
  "redirect_to_success_page": false, "redirect_to_cart": false, "awaiting_confirmation": true
} } }
```

After a successful payment, `payment_status` is `success`, `status_code` 190, `order_number` the order number and `redirect_to_success_page` true.

| Field | Meaning |
| --- | --- |
| `redirect_to_success_page` | The payment succeeded. `order_number` holds the order number. |
| `redirect_to_cart` | The payment failed or was cancelled. The order is cancelled and `cart_id` holds the masked id of the shopper's cart, active again, so the shopper can pay with another method. |
| `awaiting_confirmation` | The outcome is not final yet: Buckaroo has not confirmed it (for example a bank transfer), or the payment failed but the order stays open because it was paid or is being processed meanwhile. Ask again later; the push updates the order. |

`cart_id` is null when the cart cannot be given back: it was already placed again, or the customer already put items in another cart (use `customerCart` then). Use `cart_id` with the customer token for customer orders.

Klarna and Klarna KP start with a reservation, and Buckaroo reports its outcome only by push. For these methods the status comes from the order: `success` (190) once the reservation is accepted, `failed` (490) when the order is cancelled, and `processing` (791) with `awaiting_confirmation` true while the shopper is still at Klarna or the push has not arrived yet. `buckarooRestoreCart` gives a Klarna order's cart back only once the order is cancelled: an open order may already be accepted at Klarna.

For dynamic values, use variables instead:

```graphql
mutation checkPaymentStatus($input: BuckarooPaymentTransactionInput!) {
  buckarooPaymentTransactionStatus(input: $input) {
    payment_status
    status_code
  }
}
```

```json
{
  "input": {
    "payment_token": "<payment_token from placeOrder>"
  }
}
```

#### Shopper left the payment page without paying

When the shopper comes back from the Buckaroo payment page without paying (browser back button, closed bank page), the order is still pending and the status returns `awaiting_confirmation`. To let the shopper continue, ask for the cart back with the same `payment_token`:

```graphql
mutation {
  buckarooRestoreCart(input: { payment_token: "<payment_token from placeOrder>" }) {
    cart_id
  }
}
```

`cart_id` is the masked id of the shopper's cart, active again with its items, addresses and shipping method. This follows the Luma checkout rules:

- **Keep cart alive** (**Stores → Configuration → Buckaroo → General Information**) must be on (the default), and the payment must be one that sends the shopper to a payment page.
- The unpaid order stays open, so a late payment is still recorded. When the shopper places the next order from this cart, the plugin cancels the unpaid order, unless Buckaroo has paid it by then.
- Giftcards and vouchers already paid for the order are given back, but only once Buckaroo reports the payment as failed, cancelled or expired. While the shopper can still complete it at the bank, an order with a giftcard or voucher keeps its cart: the mutation returns `BUCKAROO_CART_NOT_RESTORABLE`, and the front end can ask again later. If a giftcard or voucher cannot be given back, the cart is already open again but the mutation returns `BUCKAROO_CART_NOT_RESTORABLE` with a message to try again; the next call gives back what is left.
- An order that is already cancelled gets its cart back too, as with `redirect_to_cart`.

A paid or processing order, or one that keeps its cart, returns `BUCKAROO_CART_NOT_RESTORABLE`. If Buckaroo cannot be reached to check the payment, it returns `BUCKAROO_UNKNOWN`; try again. An unknown token, or another customer's order, returns `BUCKAROO_NOT_FOUND`. Use the customer token for customer orders.

#### Front ends without a Magento session

The module does not need the Magento session cookie: a front end that sends a customer token, or only a masked cart id for guests, can place the order, read the status and continue with the returned `cart_id`. Only front ends on another domain that keep the Magento session cookie between requests need **Session Cookie SameSite=None** (**Stores → Configuration → Buckaroo → General Information → GraphQL Configuration**). It is off by default; in 1.x the cookie was always changed.

### Age verification (iDIN)

When iDIN is enabled in the Buckaroo account settings and the cart holds a product that needs it, `placeOrder` is refused until the shopper has verified their age, with the code `BUCKAROO_IDIN_REQUIRED` in `placeOrder.errors` and the message "Please verify your age with iDIN before placing this order." (see [Errors](#errors)). Check whether that is needed, and which banks can be used:

```graphql
query {
  getBuckarooIdin(cart_id: "<cart id>") {
    active
    verified
    issuers { code name }
  }
}
```

`active` is true while a verification is still needed for this cart. Start one with the cart, the chosen bank and the page of the front end the shopper comes back to, and send the shopper to `redirect`:

```graphql
mutation {
  verifyBuckarooIdin(input: {
    cart_id: "<cart id>"
    issuer: "<issuer code>"
    return_url: "https://shop.example.com/checkout/age-check"
  }) {
    redirect
  }
}
```

After the bank, Buckaroo returns the shopper to Magento, which stores the result and sends the shopper on to `return_url` with `buckaroo_idin=verified` or `buckaroo_idin=not_verified` added. Then ask `getBuckarooIdin` again and place the order. This needs no Magento session: it works with a customer token and for guest carts. Send the same customer token (or none, for a guest cart) as for the other cart requests.

- The result belongs to that cart, and to its customer. A verified customer is remembered for later carts as well; a guest verifies again for a new cart.
- The host of `return_url` must be the store host or one of the allowed return hosts of the Buckaroo GraphQL configuration.
- A verification is completed once, within an hour.

Without `cart_id`, the result is kept in the Magento session as in the Magento checkout, and the front end has to share the Magento session cookie.

### Errors

Every error from a Buckaroo query or mutation carries a code in `extensions.code`, next to Magento's `category`. The message can be shown to the shopper; details are only written to the Buckaroo log.

```json
{
  "errors": [{
    "message": "No voucher found for given voucher code.",
    "path": ["buckarooProcessVoucherTransaction"],
    "extensions": { "category": "graphql-input", "code": "BUCKAROO_PAYMENT_REJECTED" }
  }]
}
```

| Code | Meaning |
| --- | --- |
| `BUCKAROO_VALIDATION` | Missing or invalid input, such as a missing parameter or a return URL on a host that is not allowed. |
| `BUCKAROO_PAYMENT_REJECTED` | Buckaroo refused the payment, giftcard or voucher. The message is Buckaroo's reason for the shopper. |
| `BUCKAROO_METHOD_UNAVAILABLE` | The payment method is not active or not allowed for this cart. |
| `BUCKAROO_IDIN_REQUIRED` | `placeOrder` only: the cart needs iDIN age verification first, see [Age verification (iDIN)](#age-verification-idin). |
| `BUCKAROO_NOT_FOUND` | The cart, order or payment token does not exist, or it is not the caller's. |
| `BUCKAROO_UNAUTHORIZED` | The caller may not use this cart, for example a guest using a customer's cart. |
| `BUCKAROO_CART_NOT_RESTORABLE` | `buckarooRestoreCart` only: the order is paid or being paid, or its cart cannot be given back. |
| `BUCKAROO_TOO_MANY_REQUESTS` | Too many token requests for this cart or address. Try again later. |
| `BUCKAROO_CONFIGURATION` | The Buckaroo credentials are missing or were refused. The shop has to fix its configuration. |
| `BUCKAROO_UNKNOWN` | Anything else. Try again; the cause is in the Buckaroo log. |

`placeOrder` is Magento's own mutation: it returns failures in its `errors` field, so always request `errors { code message }`. For Buckaroo payments and the iDIN check the module puts a Buckaroo code there instead of Magento's general `UNDEFINED` (Magento 2.4.7 and 2.4.8) or `UNABLE_TO_PLACE_ORDER` (2.4.9): `BUCKAROO_PAYMENT_REJECTED`, `BUCKAROO_METHOD_UNAVAILABLE`, `BUCKAROO_IDIN_REQUIRED` or `BUCKAROO_UNKNOWN`.

```graphql
mutation {
  placeOrder(input: { cart_id: "<cart id>" }) {
    errors { code message }
    orderV2 { number buckaroo_additional { redirect payment_token } }
  }
}
```

```json
{ "data": { "placeOrder": {
  "errors": [{ "code": "BUCKAROO_PAYMENT_REJECTED", "message": "An error occurred while processing the transaction: LocalDecline: Generic decline." }],
  "orderV2": null
} } }
```

Magento 2.4.9 also returns the failure as a GraphQL error, with the same code in `extensions.code` and `extensions.error_code`. There the module gives back the message that Magento replaced by its general "A server error stopped your order from being placed"; for `BUCKAROO_UNKNOWN` Magento's general message stays.

```json
{
  "errors": [{
    "message": "An error occurred while processing the transaction: LocalDecline: Generic decline.",
    "path": ["placeOrder"],
    "extensions": { "category": "graphql-input", "error_code": "BUCKAROO_PAYMENT_REJECTED", "code": "BUCKAROO_PAYMENT_REJECTED" }
  }],
  "data": { "placeOrder": {
    "errors": [{ "code": "BUCKAROO_PAYMENT_REJECTED", "message": "An error occurred while processing the transaction: LocalDecline: Generic decline." }],
    "orderV2": null
  } }
}
```

### Push URL

Buckaroo confirms every payment with a push to Magento, which updates the order. By default the push URL is built from the store's base URL, the same as for the Magento checkout. When Buckaroo cannot reach that address (for example, Magento sits behind the headless front end on another host), turn on **Enable GraphQL Push URL Override** and set **Static Push URL** under **Stores → Configuration → Buckaroo → General Information → GraphQL Configuration**. The URL must lead to the plugin's push endpoint on Magento, with the store code, for example `https://magento.example.com/rest/default/V1/buckaroo/push` for store view `default`. Set it per store view when the store views have their own codes. It is used for every payment placed through GraphQL in that store, including later captures and refunds from the admin. Payments from the Magento checkout keep the normal push URL.

### Not supported

- The [Hyvä React Checkout module](https://github.com/buckaroo-it/Magento2_Hyva) with module 2.0.0.
- PayLink: the plugin offers it in the Magento admin only. `setPaymentMethodOnCart` refuses it.
- Module 1.1.x and plugin 1.x (see [Requirements](#requirements)).

### GraphQL Application Server

The module works with the Adobe Commerce GraphQL Application Server. Its classes keep no state between requests. A GraphQL request is recognised from the request itself (the `/graphql` endpoint) or from the order's payment, never from a flag left by an earlier request. Classes that cache values within a request reset them after the request. Plugin 2.8 does the same for the plugin classes the GraphQL checkout uses.

---

## Support

Having trouble? Work through this list before reaching out:

1. Confirm the [main plugin](https://github.com/buckaroo-it/Magento2) is installed and active, and that the method works in a standard Magento checkout.
2. Confirm you are on the [latest release](https://github.com/buckaroo-it/Magento2_GraphQL/releases) of both this module and the main plugin.
3. Check that the method fields are sent in the `PaymentMethodInput` field named after the method code, for example `buckaroo_magento2_sepadirectdebit: { ... }` for code `buckaroo_magento2_sepadirectdebit`.
4. Flush the cache after installing or upgrading.

Still stuck? Contact us and include your Magento version, main plugin version, this module's version, the query or mutation you sent and the response you received.

- **Bug reports and feature requests:** [open an issue](https://github.com/buckaroo-it/Magento2_GraphQL/issues)
- **Technical support:** [support@buckaroo.nl](mailto:support@buckaroo.nl)
- **Phone:** +31 (0)30 711 50 50
- **Gateway status:** [status.buckaroo.io](https://status.buckaroo.io/)

---

## Contribute

We really appreciate it when developers help improve the Buckaroo plugins. Please read our [Contribution Guidelines](https://github.com/buckaroo-it/Magento2_GraphQL/blob/main/CONTRIBUTING.md) before opening a pull request, and target the `main` branch.

Found a security issue? Please report it privately to [support@buckaroo.nl](mailto:support@buckaroo.nl) instead of opening a public issue.

### Running the tests

Every pull request runs the [CI workflow](.github/workflows/ci.yml). It builds a Magento shop with the plugin's `develop` branch (2.8.1 or newer) and this module, runs `setup:di:compile`, the unit tests, PHPCS, PHPMD and PHPStan, and runs the integration tests against MySQL and OpenSearch. The same scripts work locally:

```bash
# Build a shop in ../magento and compile it
bash .github/ci/build-magento.sh 2.4.9 . ../magento
# Unit tests
(cd ../magento && vendor/bin/phpunit -c vendor/buckaroo/magento2graphql/phpunit.xml.dist --testsuite buckaroo_graphql_unit)
# Integration tests: needs an empty MySQL 8 database and OpenSearch (see the script for the settings)
DB_HOST=127.0.0.1 DB_PASSWORD=root SEARCH_HOST=127.0.0.1 bash .github/ci/run-integration.sh ../magento
```

The integration tests send GraphQL requests through Magento's GraphQL controller. Nothing is sent to Buckaroo: the plugin's Buckaroo client is replaced by a fake that gives Buckaroo-shaped answers.

---

## Versioning

We follow semantic versioning (`MAJOR.MINOR.PATCH`):

- **MAJOR** — breaking changes that require additional testing and caution.
- **MINOR** — new functionality with limited impact.
- **PATCH** — bug fixes and hotfixes only.

---

## License

This module is open source software licensed under the [MIT license](https://github.com/buckaroo-it/Magento2_GraphQL/blob/main/LICENSE).

---

<p align="center">
  <sub>Made with care by <a href="https://www.buckaroo.nl">Buckaroo</a>.<br>
  This document is subject to change; typos and language errors are possible.</sub>
</p>
