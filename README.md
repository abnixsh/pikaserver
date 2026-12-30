# EncrypKey — Stark License System

EncrypKey upgraded with the **Stark License System**: cryptographic device enrollment, challenge-response authentication, automatic `SECURITY_LOCKED` protection on unauthorized reset/device attempts, and a webhook-based Telegram admin bot built for Laravel 10 + MySQL on Hostinger shared hosting.

## Core Stark Security Features

- **Cryptographic Device Enrollment**: Replaces weak HWID-only checks with an app-generated `installation_uuid`, asymmetric public/private key pair (`ECDSA_P256`, `RSA_SHA256`, or `ED25519` via Android Keystore, with VPhoneOS/virtual environment compatibility), server-assigned `enrollment_id` (`ENR-...`), and supplementary diagnostics (`android_id`, `device_model`, `android_version`). No MAC address or IMEI dependency.
- **Challenge-Response & Network-Error Resilience**: Clients fetch a short-lived single-use `nonce`, sign the canonical payload with their private key, and verify via atomic row-locked transactions (`lockForUpdate()`). Signed `offline_grace_until` + `response_signature` (HMAC-SHA256 with `application.secret`) prevent transient network errors from invalidating active installations.
- **One-Time Reset Tokens & Automatic `SECURITY_LOCKED`**:
  - Admin-approved resets snapshot the previous device, revoke old enrollment, increment `reset_count`, issue a one-time `reset_token`, and move the license to `RESET_PENDING`.
  - Only the authorized device presenting that valid `reset_token` completes activation (consuming the token and transitioning to `ACTIVE`).
  - Any unauthorized activation/login attempt triggers `SECURITY_LOCKED` with the exact client message:
    ```text
    NEW DEVICE FOUND!
    Your key is banned due to suspicious device activity.
    Please contact admin: @ImSergioMoreio
    ```
- **Telegram Reset Bot (Shared-Hosting Webhook)**: Uses `POST /api/telegram/webhook` (no background daemon) with inline admin approve/reject buttons and admin-only slash commands (`/pending`, `/key`, `/unlock`, `/ban`, `/unban`), plus user commands (`/start`, `/help`, `/status`, `/reset`).
- **Admin Dashboard Controls**: Reset limits per app/license, transfer history, security logs, device enrollment management, and unlock/ban controls under **Reset Requests**, **Security & Logs**, **License Details**, and **Telegram Bot**.

---

## Hostinger Shared Hosting Deployment (Laravel + MySQL)

1. Upload project files to Hostinger (point the domain/subdomain document root to the `public/` directory, or map `public_html` cleanly to `public/`).
2. Copy `.env.example` to `.env` and configure:
   - `APP_URL=https://your-domain.com`
   - `DB_HOST`, `DB_PORT=3306`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (Hostinger MySQL credentials)
   - `MAIL_*` SMTP credentials and `AUTH_REQUIRE_EMAIL_VERIFICATION` (`true` or `false`)
   - Optional `STARK_*` defaults (`STARK_DEFAULT_MAX_RESETS`, `STARK_RESET_TOKEN_TTL_HOURS`, `STARK_CHALLENGE_TTL_SECONDS`, `STARK_OFFLINE_GRACE_HOURS`, `STARK_LOCK_ON_DEVICE_MISMATCH`)
   - Optional `TELEGRAM_BOT_TOKEN`, `TELEGRAM_WEBHOOK_SECRET`, `TELEGRAM_ADMIN_IDS`, `TELEGRAM_SUPPORT_HANDLE` (can also be saved encrypted in **Telegram Bot** UI)
3. Install PHP dependencies and run migrations via Hostinger SSH:
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan key:generate
   php artisan migrate --force
   php artisan storage:link
   php artisan config:cache
   php artisan route:cache
   ```
4. Configure Telegram Webhook (either in **Telegram Bot** dashboard page or via Telegram Bot API `setWebhook`):
   - Webhook URL: `https://your-domain.com/api/telegram/webhook`
   - Secret header token: `TELEGRAM_WEBHOOK_SECRET` (sent by Telegram as `X-Telegram-Bot-Api-Secret-Token`).

---

# API Reference

## Base URL

`https://your-domain.com/api` (local dev: `http://127.0.0.1:8000/api`)

---

## Stark License System v1 API (`/api/v1/license/*`)

All `POST /api/v1/license/*` endpoints require `owner_id`, `secret`, and `name` identifying the application.

### 1. Request Challenge

`POST /api/v1/license/challenge`

Parameters: `owner_id`, `secret`, `name`, optional `license_key`, `installation_uuid`, `ip_address`.

Returns `challenge_id`, `nonce`, `expires_at`, `ttl_seconds`, and `signing_format`.

### 2. Activate / Verify / Authenticate Signed Device

- `POST /api/v1/license/activate`
- `POST /api/v1/license/verify`
- `POST /api/v1/license/auth`

Required parameters:
- `owner_id`, `secret`, `name`, `license_key`
- `challenge_id`, `installation_uuid`, `signature`

Enrollment / optional parameters:
- `public_key` (PEM or raw Base64 X.509 SPKI DER — required on initial enrollment or reset enrollment)
- `key_algorithm` (`ECDSA_P256` [default], `RSA_SHA256`, or `ED25519`)
- `enrollment_id` (server-issued `ENR-...` ID)
- `reset_token` (required when license is in `RESET_PENDING`)
- `timestamp` (optional string included in canonical payload when sent)
- `is_hardware_backed`, `is_virtual_env`, `android_id`, `device_model`, `android_version`, `app_version`, `ip_address`, `country`, `isp`

**Canonical Signing Payload**:
- With non-empty `timestamp`: `"{nonce}|{license_key}|{installation_uuid}|{timestamp}"`
- Without `timestamp`: `"{nonce}|{license_key}|{installation_uuid}"`

### 3. Read-Only License Status

`POST /api/v1/license/status` — `owner_id`, `secret`, `name`, `license_key`, optional `installation_uuid`.

### 4. Client Reset Request

`POST /api/v1/license/reset-request` — `owner_id`, `secret`, `name`, `license_key`, optional `reason`, optional `target_installation_uuid`.

### 5. Telegram Webhook

`POST /api/telegram/webhook` — Receives Telegram updates authenticated via `X-Telegram-Bot-Api-Secret-Token`.

---

## Legacy API: License Check or Activation

Endpoint: `/check-license`

Method: `POST`

### Parameters

- `owner_id` (required): The ID of the owner.
- `secret` (required): The secret key for authentication.
- `name` (required): The name of the application.
- `license_key` (required): The license key to be checked or activated.
- `hwid` (nullable): The hardware ID of the device.
- `ip_address` (nullable): The IP address of the device.
- `mac_address` (nullable): The MAC address of the device.
- `country` (nullable): The country.
- `isp` (nullable): The ISP (Internet Service Provider).

### Responses

- If the owner ID is invalid:
    - Status: 404
    - Body:
        ```json
        {
            "status": "error",
            "message": "Owner not found"
        }
        ```

- If the secret and name of the application are invalid:
    - Status: 404
    - Body:
        ```json
        {
            "status": "error",
            "message": "Application not found"
        }
        ```

- If the owner does not have permission for this application:
    - Status: 404
    - Body:
        ```json
        {
            "status": "error",
            "message": "Owner does not have this application"
        }
        ```

- If the license key does not exist in the provided application:
    - Status: 404
    - Body:
        ```json
        {
            "status": "error",
            "message": "License not found"
        }
        ```

- If the license is banned:
    - Status: 404
    - Body:
        ```json
        {
            "status": "error",
            "message": "License is banned"
        }
        ```

- If the license is expired:
    - Status: 404
    - Body:
        ```json
        {
            "status": "error",
            "message": "License is expired"
        }
        ```

- If the license is already used on another device:
    - Status: 404
    - Body:
        ```json
        {
            "status": "error",
            "message": "License is already used on another device"
        }
        ```

- If the license is not used:
    - Status: 200
    - Body:
        ```json
        {
            "status": "success",
            "message": "License activated successfully on this device"
        }
        ```

- If the license is already used and the hardware ID matches:
    - Status: 200
    - Body:
        ```json
        {
            "status": "success",
            "message": "License is valid"
        }
        ```

## License Ban

Endpoint: `/ban-license`

Method: `POST`

### Parameters

- `owner_id` (required): The ID of the owner.
- `secret` (required): The secret key for authentication.
- `name` (required): The name of the application.
- `license_key` (required): The license key to be checked or activated.

## Clients
[C# Example](https://github.com/mabdusshakur/EncrypKey-CS-Example/)
