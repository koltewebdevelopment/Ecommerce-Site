# Ecommerce Site

Legacy PHP e-commerce application with a MySQL database.

## Requirements

- PHP with PDO MySQL enabled
- MySQL or MariaDB
- Apache (or another PHP web server)

The current database connection in `includes/conn.php` is configured for a local
MySQL database named `ecomm`. Update that connection for your local environment.

## Local setup

1. Create a MySQL database named `ecomm`.
2. Import `database/schema.sql`.
3. Configure the database connection in `includes/conn.php`.
4. Serve this directory through a PHP-enabled web server.

For registration and password-reset emails, configure `SMTP_USERNAME` and
`SMTP_PASSWORD` in the PHP process environment. `.env.example` documents the
variable names; this project does not automatically load `.env` files.

The original SQL dump and setup note are intentionally excluded from Git because
they contain personal/sample account data. The schema-only SQL file is safe to
share and contains no account records.

## Deployment status

This repository contains the application source only. Cloudflare D1 integration
and Render deployment are not configured; the application currently uses PDO
with MySQL.
