#!/usr/bin/env bash
set -e

PORT="${PORT:-8080}"

# Configure Apache to listen on Render's injected PORT
sed -i "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -i "s/:80>/:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Ensure images upload directory remains writable
mkdir -p /var/www/html/images
chown -R www-data:www-data /var/www/html/images

# Idempotently initialize Cloudflare D1 schema/seed if D1 env vars are configured
if [ -n "${CLOUDFLARE_ACCOUNT_ID}" ] && [ -n "${CLOUDFLARE_API_TOKEN}" ] && [ -n "${D1_DATABASE_ID}" ]; then
    php /var/www/html/database/init_d1.php || echo "[WARN] D1 init script returned non-zero; continuing startup."
elif [ -n "${D1_API_URL}" ] && [ -n "${D1_API_SECRET}" ]; then
    php /var/www/html/database/init_d1.php || echo "[WARN] D1 init script returned non-zero; continuing startup."
fi

exec apache2-foreground
