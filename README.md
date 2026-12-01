# Midtrans Fee Payment Plugin for OJS 3.3

A native **Midtrans Snap** payment method (`paymethod`) plugin for **Open Journal Systems (OJS) 3.3.x** with zero external Composer dependencies.

## Features

- **Midtrans Snap Hosted Checkout**: Redirects payers to the secure Midtrans Snap payment page supporting Virtual Accounts (BCA, BNI, BRI, Mandiri, Permata, CIMB), QRIS, GoPay, ShopeePay, Credit/Debit Cards (3DS enabled), Convenience Stores (Alfamart, Indomaret), and Akulaku/Kredivo.
- **Zero External Dependencies**: Uses OJS 3.3's built-in HTTP client (`Application::get()->getHttpClient()`).
- **Multi-Journal Ready**: Automatically sends the journal-specific webhook URL via the Midtrans `X-Override-Notification` header while also displaying a copyable Payment Notification URL in settings.
- **Strict Security & Validation**:
  - Verifies Midtrans HTTP notifications using `SHA512(order_id + status_code + gross_amount + ServerKey)` with constant-time comparison (`hash_equals()`).
  - Enforces Midtrans `transaction_status` + `fraud_status` rules (`settlement`, or `capture` with `accept`; treats `pending` and `capture/challenge` as pending).
  - Validates journal context, currency (`IDR`), and payment amount on both server-to-server callbacks and browser return redirects.
  - Verifies authoritative payment status directly against `GET /v2/{order_id}/status` on browser return instead of trusting URL query parameters.
  - Supports idempotent fulfillment and safely handles unauthenticated webhook sessions in OJS 3.3.
- **High-Value IDR Support**: Includes an install migration (`MidtransPaymentSchemaMigration`) that widens `completed_payments.amount` to `DECIMAL(15, 2)` / `NUMERIC(15, 2)`.
- **Localized**: Includes English (`en_US`) and Indonesian (`id_ID`) locales (`.po` and `.xml`).

## Requirements

- Open Journal Systems (OJS) **3.3.x** (tested against OJS 3.3.0-24)
- PHP **7.3 – 8.2**
- An active Midtrans merchant account (Sandbox or Production)
- Journal currency configured as **IDR**

## Installation

1. Copy the `midtrans` directory to `plugins/paymethod/midtrans` in your OJS 3.3 installation (or upload the `.tar.gz` package via **Settings → Website → Plugins → Upload A New Plugin**).
2. Run the plugin upgrade/install migration if installed manually:
   ```bash
   php lib/pkp/tools/installPluginVersion.php plugins/paymethod/midtrans/version.xml
   ```
3. Enable **Midtrans Fee Payment** under **Settings → Website → Plugins → Paymethod Plugins**.

## Configuration

### 1. Midtrans Dashboard
1. Log in to your [Midtrans Dashboard](https://dashboard.midtrans.com/) and switch to **Sandbox** (for testing) or **Production** (for live payments).
2. Go to **Settings → Access Keys** and copy your **Server Key**.
3. Go to **Settings → Configuration** and set **Payment Notification URL** to the URL displayed in your OJS payment settings:
   `https://your-journal.example/index.php/{journalPath}/payment/plugin/MidtransPayment/callback`

### 2. OJS Settings
1. Navigate to **Settings → Distribution → Payments**.
2. Check **Enable payments**, set **Currency** to **Rupiah (`IDR`)**, and select **Midtrans Fee Payment**.
3. Configure:
   - **Sandbox Mode**: Enable for Sandbox testing; disable for Production.
   - **Server Key**: Paste your Midtrans Server Key matching the active mode.
   - **Transaction Expiry Duration (Minutes)**: Default `1440` (24 hours; range `1–43200`).
4. Click **Save**.

## License

Copyright (c) 2026 Indaka Barody. Distributed under the GNU GPL v3. See `LICENSE` for full terms.
