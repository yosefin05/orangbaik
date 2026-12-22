# Production Deployment & Readiness Checklist — orangbaik.id

## 1. Persyaratan Lingkungan (Environment Requirements)

- **PHP**: 8.2 atau 8.3
- **Extensions**: `pdo_mysql`, `curl`, `mbstring`, `openssl`, `fileinfo`, `gd` / `imagick`
- **PHP upload limits**: untuk bukti transfer hingga 10MB, konfigurasi PHP-FPM aktif minimal `upload_max_filesize=12M` dan `post_max_size=16M` (nilai CLI saja tidak membuktikan konfigurasi PHP-FPM).
- **Database**: MySQL 8.0+ atau MariaDB 10.5+
- **Web Server**: Nginx atau Apache dengan mod_rewrite aktif
- **SSL/TLS**: Wajib HTTPS aktif untuk callback Webhook (Midtrans & Flip menolak HTTP pada production)

---

## 2. Environment Variables Checklist (.env)

Pastikan variabel berikut terpasang di server production:

### Aplikasi & Database
```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://orangbaik.id

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=orangbaik_prod
DB_USERNAME=orangbaik_user
DB_PASSWORD=YOUR_STRONG_PASSWORD
```

### Payment Gateways (Midtrans & Flip)
```env
# MIDTRANS PRODUCTION
MIDTRANS_SERVER_KEY=Mid-server-xxxxxxxxxxxxxxxxx
MIDTRANS_CLIENT_KEY=Mid-client-xxxxxxxxxxxxxxxxx
MIDTRANS_IS_PRODUCTION=true
MIDTRANS_IS_SANITIZED=true
MIDTRANS_IS_3DS=true

# FLIP PRODUCTION
FLIP_API_KEY=YOUR_PRODUCTION_FLIP_API_KEY
FLIP_IS_PRODUCTION=true
FLIP_WEBHOOK_TOKEN=YOUR_STRONG_RANDOM_WEBHOOK_TOKEN
```

---

## 3. Media and Private File Protection

- The `public` disk is served at `/storage/...`; the application also provides `/media/...` and `/storage/...` fallbacks when the public symlink is unavailable.
- Keep `storage/app/private` outside the web root and never include it in `storage:link`.
- Newly uploaded payment proofs use the private disk. Legacy files under `storage/app/public/bukti-transfer` are blocked by the application routes and Apache's `public/.htaccess` while remaining intact on disk.
- Nginx does not read `.htaccess`. Add this rule before any general `/storage` static-file mapping:

```nginx
location ^~ /storage/bukti-transfer/ {
    deny all;
}
```

---

## 4. Langkah Deployment Aman

Back up the database and both media locations before updating the application. Use a protected backup directory, keep credentials out of command-line arguments, and verify restoration in an isolated database before relying on the backup:
Set `BACKUP_DIR`, `DB_USER`, and `DB_NAME` from the deployment environment or secret manager; do not put database passwords in shell history.

```bash
mkdir -p "$BACKUP_DIR" storage/app/public storage/app/private
chmod 700 "$BACKUP_DIR"
mysqldump --single-transaction --routines --triggers --events --user="$DB_USER" --password "$DB_NAME" \
  > "$BACKUP_DIR/database-$(date +%F-%H%M%S).sql"
tar -czf "$BACKUP_DIR/storage-$(date +%F-%H%M%S).tar.gz" storage/app/public storage/app/private
```

Inspect `php artisan migrate:status` and review any pending migration before running it. The package-beneficiary feature adds an additive migration: it creates `campaign.enable_nama_pekurban` with a disabled default and the `donasi_pekurban` table. It does not backfill or modify existing donations. Test the migration against a production-like backup in staging before applying it to production.

```bash
# 1. Update source code without overwriting local work
git fetch origin
git checkout main
git pull --ff-only origin main

# 2. Install dependencies (tanpa dev tools)
composer install --no-dev --optimize-autoloader

# 3. Review pending migration SQL before applying any migration
php artisan migrate:status
# If a reviewed, additive migration is pending:
# php artisan migrate --pretend --force
# php artisan migrate --force

# 4. Link storage publik (only if the link is missing)
php artisan storage:link

# 5. Rebuild safe caches
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 6. Restart queue worker jika menggunakan background queue
php artisan queue:restart

# 7. Verify the Laravel health endpoint and the deployed release
curl --fail --silent --show-error https://orangbaik.id/up
```

If frontend assets are not built in CI, run `npm ci && npm run build` in the deployment build stage and publish `public/build` with the same release. Do not edit `.env` during this procedure. For rollback, restore the previous application release; restore the database backup only when an approved recovery plan requires it, rather than blindly running `migrate:rollback`.

---

## 5. Webhook URL Configuration di Dashboard Gateway

1. **Midtrans Dashboard**:
   - Notification URL: `https://orangbaik.id/payment/midtrans/webhook`
2. **Flip Dashboard**:
   - URL Webhook: `https://orangbaik.id/payment/flip/webhook`
   - Verification Token: Samakan dengan `FLIP_WEBHOOK_TOKEN` di file `.env`.
