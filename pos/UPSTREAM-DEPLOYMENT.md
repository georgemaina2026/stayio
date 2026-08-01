# Protech POS — Deployment Guide
### Target: https://pos.protechconcepts.co.ke

© Protech Concepts Limited · Version 1.0.0

---

## 1. Server requirements

| Component | Requirement |
|---|---|
| OS | Linux (Ubuntu 22.04/24.04 recommended) |
| Web server | Apache 2.4 with `mod_rewrite`, `mod_headers`, `AllowOverride All` |
| PHP | **8.1+** with extensions: `mysqli`, `gd` (QR codes), `curl` (M-Pesa), `mbstring`, `session` |
| Database | MySQL 8.x (or MariaDB 10.6+) |
| TLS | HTTPS certificate (Let's Encrypt) — **required** for the PWA and M-Pesa callback |

```bash
sudo apt install apache2 php php-mysqli php-gd php-curl php-mbstring mysql-server certbot python3-certbot-apache
```

## 2. Build the release package

On the development machine (WSL):

```bash
bash /mnt/c/apps/pos/build-dist.sh
```

This creates a **self-contained `dist/`** folder:
- App + API + mobile PWA + docs
- Bundled **minified Ext runtime** (`ext/`) — the server needs no Sencha framework
- `sql/protech_pos.sql` — full database dump (schema + current data incl. product catalog)
- `.htaccess` deny rules for `sql/`, `classes/`, `api/config/`, `api/logs/`

## 3. Upload

Upload the **contents** of `dist/` to the site's web root, e.g. `/var/www/pos`:

```bash
rsync -avz dist/ user@server:/var/www/pos/
```

## 4. Database

```bash
mysql -u root -p -e "CREATE DATABASE protech_pos CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
CREATE USER 'posapp'@'localhost' IDENTIFIED BY '<STRONG-PASSWORD>';
GRANT ALL PRIVILEGES ON protech_pos.* TO 'posapp'@'localhost'; FLUSH PRIVILEGES;"

mysql -u posapp -p protech_pos < /var/www/pos/sql/protech_pos.sql
rm -rf /var/www/pos/sql          # remove the dump from the web root after import
```

## 5. Configure the app

**`api/conn.php`** — production DB credentials:
```php
$HostName     = "localhost";
$DatabaseName = "protech_pos";
$HostUser     = "posapp";
$HostPass     = "<STRONG-PASSWORD>";
```

**`api/config/app.php`** — already points at `https://pos.protechconcepts.co.ke` (receipt QR links use this).

**`api/config/mpesa.php`** — go-live values from the Daraja portal (https://developer.safaricom.co.ke):
```php
'environment' => 'production',
'consumerKey' => '<your production key>',
'consumerSecret' => '<your production secret>',
'shortCode' => '<your paybill/till>',
'passkey' => '<your passkey>',
'callbackURL' => 'https://pos.protechconcepts.co.ke/api/mpesa_callback.php',
```
Register that callback URL for your short code in the Daraja portal.

## 6. Apache virtual host

`/etc/apache2/sites-available/pos.conf`:
```apache
<VirtualHost *:80>
    ServerName pos.protechconcepts.co.ke
    DocumentRoot /var/www/pos

    <Directory /var/www/pos>
        Options -Indexes
        AllowOverride All
        Require all granted
    </Directory>

    # never cache the entry points; hashed/?v= assets may cache freely
    <FilesMatch "\.(html|php)$">
        Header set Cache-Control "no-cache, must-revalidate"
    </FilesMatch>

    ErrorLog ${APACHE_LOG_DIR}/pos_error.log
    CustomLog ${APACHE_LOG_DIR}/pos_access.log combined
</VirtualHost>
```

```bash
sudo a2ensite pos && sudo a2enmod headers rewrite
sudo systemctl reload apache2
```

**DNS:** add an `A` record for `pos.protechconcepts.co.ke` → the server's IP.

**HTTPS:**
```bash
sudo certbot --apache -d pos.protechconcepts.co.ke
```
(Certbot adds the :443 vhost and HTTP→HTTPS redirect. The mobile PWA's service worker and installability only work over HTTPS.)

## 7. Permissions

```bash
sudo chown -R www-data:www-data /var/www/pos
sudo chmod -R 750 /var/www/pos
sudo chmod -R 770 /var/www/pos/api/logs      # M-Pesa callback log
```

## 8. Post-deployment checklist

- [ ] Open https://pos.protechconcepts.co.ke → colorful login page loads
- [ ] **Change the admin password immediately** (login `admin/admin123` → Admin → Login Users → 🔓 Reset password)
- [ ] Replace the seeded PINs (Admin → PIN Users) and remove unused imported users
- [ ] Set the business identity for receipts: table `care_ke_company` (trading name, address, phone)
- [ ] Sell a test item end-to-end: open shift → PIN session → cash sale → print receipt → **scan the receipt QR with a phone** (should open the online receipt)
- [ ] M-Pesa: run a KES 1 STK push against the production till and confirm the callback lands (check `api/logs/mpesa_callback.log` and the Orders → M-Pesa Log tab)
- [ ] Phone: open https://pos.protechconcepts.co.ke/m/ → sign in → "Add to Home screen"
- [ ] Verify `sql/`, `classes/`, `api/config/` return **403 Forbidden** in a browser
- [ ] Set up nightly DB backups, e.g. cron:
      `mysqldump -u posapp -p... protech_pos | gzip > /backups/pos_$(date +\%F).sql.gz`

## 9. Releasing updates

1. Make changes in `C:\apps\pos`
2. Bump the `?v=` version in `index.html` (cache busting) and `api/config/app.php`
3. `bash build-dist.sh` → `rsync -avz dist/ user@server:/var/www/pos/`
4. Skip `sql/` on updates unless you intend to reset data: add `--exclude sql/`

## 10. Troubleshooting

| Symptom | Fix |
|---|---|
| Blank page / "framework did not load" banner | `ext/ext-all.js` missing — re-upload `dist/ext/` |
| Old UI after update | Bump `?v=` in `index.html`; hard-refresh once |
| QR images broken | `php-gd` not installed/enabled |
| M-Pesa "Could not reach M-Pesa" | `php-curl` missing, wrong credentials, or `environment` still `sandbox` |
| STK push works but never confirms | Callback URL not HTTPS-reachable or not registered on Daraja |
| "Account temporarily locked" | 5 failed logins → wait 15 min or Admin → Reset password |
| Empty 500s from an endpoint | Check Apache error log; MySQL strict-mode issue — report it |

---
Support: **info@protechconcepts.co.ke** · +254 722 361 118 · +254 720 692 433
