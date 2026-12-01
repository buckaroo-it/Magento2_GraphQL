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

It is also a prerequisite for the [Hyvä React Checkout module](https://github.com/buckaroo-it/Magento2_Hyva), which relies on these GraphQL endpoints.

[Full module documentation on docs.buckaroo.io](https://docs.buckaroo.io/docs/magento-2-new-additional-modules-graphql-module)

---

## Requirements

| Requirement | Supported versions |
|---|---|
| [Buckaroo Magento 2 plugin](https://github.com/buckaroo-it/Magento2) | 2.8 or higher (use module 1.1.x with plugin 1.x) |

Magento, PHP and Composer requirements come from the [main plugin](https://github.com/buckaroo-it/Magento2). You also need a Buckaroo account — don't have one yet? [Request an account](https://www.buckaroo.nl/start).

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

> [!TIP]
> Always test an upgrade on a staging environment first.

---

## Usage

Payment methods are enabled and configured in the main plugin, under **Stores → Configuration → Sales → Buckaroo** in the Magento admin. This module only exposes them; it has no settings of its own.

### Listing the available payment methods

Each Buckaroo method comes back with its checkout configuration under `buckaroo_additional` (the same values the Magento checkout uses: title, logo, test mode, and per method for example the card list, giftcards or the Apple Pay button settings). Lists of options such as cards come back in `values`:

```graphql
query {
    cart(cart_id: "{ CART_ID }") {
        available_payment_methods {
            code
            title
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

### Placing an order

> [!IMPORTANT]
> **Upgrading from 1.1.x:** `buckarooPaymentTransactionStatus` now takes the `payment_token` from `placeOrder` instead of the transaction id; method fields moved from `payment_method.buckaroo_additional.<method code>` to `payment_method.<method code>`, fields that plugin 2.x does not use were removed, and the retired methods Emandate, iDEAL Processing, Klarna (klarnain), Knaken and Payconiq are gone.

Placing an order takes two steps, which can be combined into one request:

1. Set the payment method on the cart with the standard `setPaymentMethodOnCart`. Methods that need extra fields take them in the `PaymentMethodInput` field named after the method code, for example `buckaroo_magento2_sepadirectdebit: { ... }`. Methods without extra fields (iDEAL | Wero, PayPal, Bancontact, Klarna, …) only need the `code`.
2. Call the standard `placeOrder` with `buckaroo_return_url`: where the customer is sent after the payment completes, is cancelled or fails. It returns the redirect URL and a `payment_token`.

Buckaroo first returns the customer to Magento, which checks the Buckaroo signature and updates the order; Magento then sends the customer on to your return URL with a normal GET. The URL can use two placeholders: `{{order_number}}` and `{{payment_token}}`, for example `https://shop.example.com/checkout/result?order={{order_number}}&token={{payment_token}}`. On that page, call `buckarooPaymentTransactionStatus` with the token to show the result.

Return URLs must be http(s) on the store's own host or on a host listed under **Stores → Configuration → Sales → Buckaroo → GraphQL Configuration → Allowed Return Hosts**. A default URL can be set there too (**Headless Return URL**); it is used when `placeOrder` does not send one. `setBuckarooReturnUrl` still works but is deprecated.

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

A refused payment comes back in `placeOrder.errors`. Store the returned `payment_token` with the order in your front end (it is returned only by `placeOrder`), then redirect the customer to the `redirect` URL to complete the payment.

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

### Retrieving the payment status

Once the customer is redirected back, query the status with the stored `payment_token`. For a customer order, send the request with that customer's token as well.

```graphql
mutation {
  buckarooPaymentTransactionStatus(input: { payment_token: "<payment_token from placeOrder>" }) {
    payment_status
    status_code
  }
}
```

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
