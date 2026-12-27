# OxPay Crypto Payment Gateway for Clientexec 6.x

Accept global cryptocurrency payments — **USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, ERC-20), USDC, TON, SOL, BTC**, and more — natively in **Clientexec 6.x** via **OxPay by OxWallet / OxLabs**.

- **Website:** https://oxwallet.app/oxpay
- **Repository:** https://github.com/Oxchanger/oxpay-clientexec
- **License:** MIT

## Features

- Native Clientexec 6.x Gateway Plugin (`PluginOxpay extends GatewayPlugin` + `PluginOxpayCallback extends PluginCallback`)
- Creates hosted OxPay checkout invoices via `POST /v1/pay/invoices`
- Supports invoice lookup via `GET /v1/pay/invoices/{invoiceCode}`
- Supports Non-Custodial (Direct to Merchant Wallet) and Custodial (OxPay Merchant Vault) settlement modes
- Strict HMAC-SHA256 webhook verification (`X-OxPay-Timestamp` + `.` + raw body, checked via `hash_equals`)
- Idempotent invoice settlement using Clientexec's `cPlugin` (`IsPaid()`, `PaymentAccepted()`, `PaymentPending()`, `PaymentRejected()`)
- Supports `webhook.test`, `PAID`, `OVERPAID`, `PARTIALLY_PAID`, `EXPIRED`, and `FAILED` statuses

## Requirements

- Clientexec 6.x
- PHP 7.4+ / 8.x with `curl` and `json` extensions
- An OxPay merchant account at [oxwallet.app/oxpay](https://oxwallet.app/oxpay)

## Installation

1. Upload the `plugins/gateways/oxpay/` directory into your Clientexec installation root:
   ```
   plugins/gateways/oxpay/
   ├── PluginOxpay.php
   └── PluginOxpayCallback.php
   ```
2. Log into the Clientexec Admin Area and navigate to **Settings -> Billing -> Payment Processors**.
3. Select **OxPay Crypto** from the processor dropdown and configure:
   - **API Base URL:** `https://oxwallet.app`
   - **API Key:** Your `oxp_live_...` or `oxp_test_...` API key
   - **Webhook Secret:** Your OxPay HMAC-SHA256 webhook secret
   - **Custody Mode:** Store Default, Non-Custodial, or Custodial
   - **In Signup:** Yes
4. In your OxPay Merchant Dashboard, set the Webhook URL to:
   ```
   https://your-clientexec-domain.com/plugins/gateways/oxpay/callback.php
   ```
   (or your Clientexec gateway callback router URL `index.php?fuse=billing&action=gatewaycallback&plugin=oxpay`).
5. Trigger a test webhook from OxPay to confirm `{"ok": true, "message": "OxPay Clientexec webhook verified"}`.

<!-- oxpay-seo-links-v1 -->
## Merchant Resources & Comparisons

- **Simple Flat Pricing (0% Direct Non-Custodial, 0.5% flat Vault):** [OxPay Merchant Hub](https://oxwallet.app/oxpay?utm_source=github&utm_campaign=plugin_clientexec)
- **Migrating from Custodial Gateways:** [OxPay vs Cryptomus & NOWPayments (No-KYC Comparison)](https://oxwallet.app/cryptomus-alternative?utm_source=github&utm_campaign=plugin_clientexec)
- **No-Code Invoices & Telegram Billing:** [Hosted Crypto Payment Links (`/paylink`)](https://oxwallet.app/crypto-payment-links?utm_source=github&utm_campaign=plugin_clientexec)
- **Instant Multi-Chain Swaps (USDT, BTC, XMR, TON, SOL):** [No-KYC Crypto Swap](https://oxwallet.app/no-kyc-crypto-swap?utm_source=github&utm_campaign=plugin_clientexec)
- **All 25 Official MIT Plugins:** [Oxchanger/oxpay-plugins](https://github.com/Oxchanger/oxpay-plugins)

## License

Released under the [MIT License](LICENSE). Copyright (c) 2026 OxWallet / OxLabs.
