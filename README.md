# Ecommerce Site (PHP + Cloudflare D1 + Render)

Full-featured PHP e-commerce web application with customer storefront, shopping cart, PayPal Sandbox checkout, order history, and an AdminLTE-based Admin Dashboard, backed by **Cloudflare D1** (SQLite) and containerized with **Docker** for deployment on **Render**.

## Technology Stack

- **Backend:** PHP 8.2 (Apache)
- **Database:** Cloudflare D1 (SQLite-compatible serverless SQL database via REST API or optional Cloudflare Worker proxy)
- **Frontend:** Bootstrap 3, AdminLTE, jQuery, DataTables, Chart.js, CKEditor, Magnify
- **PDF & Email:** TCPDF (sales reports), PHPMailer (SMTP activation & password reset)
- **Deployment:** Docker (`php:8.2-apache`) on Render

## Project Structure

```text
├── admin/                  # Admin dashboard, product/category/user/cart/sales management
├── cloudflare-worker/      # Optional Cloudflare Worker D1 HTTP proxy (worker.js + wrangler.toml)
├── database/
│   ├── d1_schema.sql       # SQLite/D1 schema + indexes
│   ├── d1_seed.sql         # Idempotent initial category & product catalog seed
│   ├── init_d1.php         # Idempotent CLI D1 initializer (schema, seed, admin user)
│   └── schema.sql          # Legacy MySQL schema reference
├── images/                 # Product, banner, and profile images
├── includes/
│   ├── conn.php            # Cloudflare D1 PDO-compatible adapter + .env loader
│   ├── session.php         # User session & auth guard
│   └── ...                 # Shared header, navbar, sidebar, footer, scripts
├── tcpdf/                  # PDF report generator
├── vendor/                 # PHPMailer dependencies
├── Dockerfile              # Production PHP 8.2 Apache image for Render
├── docker-entrypoint.sh    # Binds Apache to $PORT and runs idempotent D1 init
├── health.php              # Health check endpoint (/health.php)
└── render.yaml             # Render Blueprint configuration
```

## Cloudflare D1 Setup

1. Create a D1 database in your Cloudflare Dashboard (or with Wrangler: `npx wrangler d1 create ecommercesite`).
2. Note your:
   - `CLOUDFLARE_ACCOUNT_ID`
   - `D1_DATABASE_ID`
   - `CLOUDFLARE_API_TOKEN` (API Token with **D1:Edit** permission)
3. **Database Initialization:**
   - Automatically runs on container startup via `docker-entrypoint.sh` -> `php database/init_d1.php`, OR run manually:
     ```bash
     php database/init_d1.php
     ```
   - `database/init_d1.php` is idempotent: re-running it will **not** create duplicate categories, products, or admin users.
4. *(Optional) Cloudflare Worker D1 Proxy:*
   If you prefer routing queries through a Worker binding instead of the Cloudflare D1 REST API, configure `database_id` in `cloudflare-worker/wrangler.toml`, set a secret (`npx wrangler secret put D1_API_SECRET`), deploy (`npx wrangler deploy`), and set `D1_API_URL` and `D1_API_SECRET`.

## Required Environment Variables

See `.env.example` for the full template:

| Variable | Required | Description |
|---|---|---|
| `CLOUDFLARE_ACCOUNT_ID` | Yes (REST mode) | Cloudflare Account ID |
| `CLOUDFLARE_API_TOKEN` | Yes (REST mode) | Cloudflare API Token with D1 Edit access |
| `D1_DATABASE_ID` | Yes (REST mode) | Cloudflare D1 Database UUID |
| `D1_API_URL` | Optional | Cloudflare Worker proxy `/query` URL (overrides REST mode if set with `D1_API_SECRET`) |
| `D1_API_SECRET` | Optional | Bearer secret for the Cloudflare Worker proxy |
| `BASE_URL` | Recommended | Public app URL without trailing slash (e.g. `https://your-app.onrender.com`) |
| `ADMIN_EMAIL` | Recommended | Initial admin account email created idempotently by `init_d1.php` |
| `ADMIN_PASSWORD` | Recommended | Initial admin password (stored using `password_hash()`) |
| `SMTP_USERNAME` | Optional | Gmail SMTP username for signup activation & password reset emails |
| `SMTP_PASSWORD` | Optional | Gmail SMTP app password |

> **Security:** Never commit `.env` or API tokens to Git. All secrets must be set in your local `.env` (gitignored) or Render Environment Variables.

## Local Development Instructions

1. Clone the repository and copy `.env.example` to `.env`:
   ```bash
   cp .env.example .env
   ```
2. Fill in `CLOUDFLARE_ACCOUNT_ID`, `CLOUDFLARE_API_TOKEN`, `D1_DATABASE_ID`, `ADMIN_EMAIL`, and `ADMIN_PASSWORD` in `.env`.
3. Run with PHP 8.2+ (with `curl`, `gd`, `mbstring`, `pdo` extensions enabled):
   ```bash
   php database/init_d1.php
   php -S localhost:8080
   ```
   Or build & run using Docker:
   ```bash
   docker build -t ecommerce-site-php .
   docker run --rm -p 8080:8080 --env-file .env ecommerce-site-php
   ```
4. Open `http://localhost:8080` and verify `/health.php`.

## Render Deployment Instructions

Render does not provide a native PHP runtime, so this repository includes a `Dockerfile` and `render.yaml`.

1. Push this repository to GitHub.
2. In the **Render Dashboard**, click **New + -> Web Service** (or **Blueprint** to auto-detect `render.yaml`).
3. Connect your GitHub repository (`main` branch).
4. Select **Docker** as the Runtime (`Dockerfile` at repository root).
5. Set the **Health Check Path** to `/health.php`.
6. Add the **Environment Variables** in Render (`CLOUDFLARE_ACCOUNT_ID`, `CLOUDFLARE_API_TOKEN`, `D1_DATABASE_ID`, `BASE_URL`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`, and optional `SMTP_USERNAME` / `SMTP_PASSWORD`).
7. Deploy the service and verify:
   - `GET /health.php` returns `{"status":"ok","d1_connected":true,...}`
   - Homepage loads categories and products from Cloudflare D1
   - Admin login works at `/login.php` -> `/admin/home.php`
