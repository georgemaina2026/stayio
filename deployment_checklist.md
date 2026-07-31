# ============================================================
# HOSPITALITY MANAGEMENT SYSTEM — DEPLOYMENT CHECKLIST
# Production-Ready Server Configuration
# ============================================================

# ============================================================
# 1. SERVER REQUIREMENTS
# ============================================================

## Hardware (Minimum for 50-room property)
# ----------------------------------------
# CPU:     4 cores (Intel Xeon / AMD EPYC or equivalent)
# RAM:     16 GB
# Storage: 200 GB SSD (NVMe preferred)
# Network: 1 Gbps dedicated
# UPS:     1500VA minimum (for database + router)

## Software Stack
# ----------------------------------------
# OS:          Ubuntu Server 22.04 LTS or 24.04 LTS
# Web Server:  Nginx 1.24+ (mainline)
# PHP:         8.2 FPM with OPcache
# Database:    MySQL 8.0+ (Percona Server recommended)
# Node.js:     20 LTS (for Sencha Cmd build)
# Java:        OpenJDK 17 (for Sencha Cmd)
# Redis:       7.x (sessions, cache, rate limiting)
# Queue:       Systemd-managed PHP workers
# Backup:      Restic + rclone (offsite)

# ============================================================
# 2. SYSTEM PACKAGES INSTALLATION
# ============================================================

sudo apt update && sudo apt upgrade -y

# Core packages
sudo apt install -y     nginx     mysql-server-8.0     php8.2-fpm php8.2-cli php8.2-mysql php8.2-gd php8.2-curl     php8.2-mbstring php8.2-xml php8.2-zip php8.2-bcmath php8.2-intl     php8.2-redis php8.2-opcache     redis-server     git curl wget unzip     supervisor     certbot python3-certbot-nginx     fail2ban     ufw     htop iotop ncdu     restic rclone

# Node.js 20 LTS
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt install -y nodejs

# Composer
php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
sudo php composer-setup.php --install-dir=/usr/local/bin --filename=composer
php -r "unlink('composer-setup.php');"

# Sencha Cmd (download from Sencha website)
# wget https://cdn.sencha.com/cmd/7.7.0.36/no-jre/SenchaCmd-7.7.0.36-linux-amd64.sh.zip
# unzip SenchaCmd-7.7.0.36-linux-amd64.sh.zip
# ./SenchaCmd-7.7.0.36-linux-amd64.sh

# ============================================================
# 3. MYSQL CONFIGURATION (/etc/mysql/mysql.conf.d/mysqld.cnf)
# ============================================================

[mysqld]
# Basic Settings
user                    = mysql
pid-file                = /var/run/mysqld/mysqld.pid
socket                  = /var/run/mysqld/mysqld.sock
port                    = 3306
basedir                 = /usr
datadir                 = /var/lib/mysql
tmpdir                  = /tmp

# InnoDB Optimization (for hospitality workload)
default_storage_engine  = InnoDB
innodb_buffer_pool_size = 8G          # 50-70% of RAM
innodb_log_file_size    = 1G
innodb_flush_log_at_trx_commit = 2    # Performance over durability (use 1 for max safety)
innodb_flush_method     = O_DIRECT
innodb_file_per_table   = 1
innodb_read_io_threads  = 8
innodb_write_io_threads = 8
innodb_io_capacity      = 2000        # SSD tuning
innodb_io_capacity_max  = 4000

# Connection Pooling
max_connections         = 200
max_connect_errors      = 100000
wait_timeout            = 600
interactive_timeout     = 600

# Query Cache (disabled in MySQL 8.0, use ProxySQL instead)
# query_cache_type = 0
# query_cache_size = 0

# Logging
slow_query_log          = 1
slow_query_log_file     = /var/log/mysql/slow.log
long_query_time         = 2
log_error               = /var/log/mysql/error.log

# Binary Logging (for point-in-time recovery)
server-id               = 1
log_bin                 = /var/log/mysql/mysql-bin
binlog_format           = ROW
expire_logs_days        = 7
max_binlog_size         = 500M

# Character Set
character-set-server    = utf8mb4
collation-server        = utf8mb4_unicode_ci

# Security
local_infile            = 0
skip-symbolic-links

[mysql]
default-character-set   = utf8mb4

[client]
default-character-set   = utf8mb4
port                    = 3306
socket                  = /var/run/mysqld/mysqld.sock

# ============================================================
# 4. PHP-FPM CONFIGURATION (/etc/php/8.2/fpm/pool.d/www.conf)
# ============================================================

[hospitality]
user = www-data
group = www-data

listen = /run/php/php8.2-fpm-hospitality.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660

pm = dynamic
pm.max_children = 50
pm.start_servers = 10
pm.min_spare_servers = 5
pm.max_spare_servers = 15
pm.max_requests = 500

; Environment variables for .env
env[JWT_SECRET] = $JWT_SECRET
env[DB_HOST] = $DB_HOST
env[DB_NAME] = $DB_NAME
env[DB_USER] = $DB_USER
env[DB_PASS] = $DB_PASS
env[REDIS_HOST] = $REDIS_HOST

; OPcache
php_admin_value[opcache.enable] = 1
php_admin_value[opcache.memory_consumption] = 256
php_admin_value[opcache.max_accelerated_files] = 20000
php_admin_value[opcache.validate_timestamps] = 0  ; Set to 1 in development
php_admin_value[opcache.revalidate_freq] = 0

; Upload limits
php_admin_value[upload_max_filesize] = 20M
php_admin_value[post_max_size] = 20M
php_admin_value[max_execution_time] = 300
php_admin_value[max_input_time] = 300
php_admin_value[memory_limit] = 512M

; Error logging
php_admin_value[error_log] = /var/log/php/hospitality-error.log
php_admin_flag[log_errors] = on

; Session handling via Redis
php_admin_value[session.save_handler] = redis
php_admin_value[session.save_path] = "tcp://127.0.0.1:6379?prefix=hms_sess_"
php_admin_value[session.gc_maxlifetime] = 7200

# ============================================================
# 5. NGINX CONFIGURATION (/etc/nginx/sites-available/hospitality)
# ============================================================

# Upstream for PHP-FPM
upstream php_hospitality {
    server unix:/run/php/php8.2-fpm-hospitality.sock;
    keepalive 32;
}

# Rate limiting zones
limit_req_zone $binary_remote_addr zone=api_limit:10m rate=10r/s;
limit_req_zone $binary_remote_addr zone=login_limit:10m rate=5r/m;

# Main server block
server {
    listen 80;
    listen [::]:80;
    server_name hotel.yourdomain.com;

    # Redirect to HTTPS
    return 301 https://$server_name$request_uri;
}

server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name hotel.yourdomain.com;

    root /var/www/hospitality/public;
    index index.php;

    # SSL Certificates (Certbot)
    ssl_certificate /etc/letsencrypt/live/hotel.yourdomain.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/hotel.yourdomain.com/privkey.pem;
    ssl_trusted_certificate /etc/letsencrypt/live/hotel.yourdomain.com/chain.pem;

    # SSL Security
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers ECDHE-ECDSA-AES128-GCM-SHA256:ECDHE-RSA-AES128-GCM-SHA256:ECDHE-ECDSA-AES256-GCM-SHA384:ECDHE-RSA-AES256-GCM-SHA384;
    ssl_prefer_server_ciphers off;
    ssl_session_cache shared:SSL:50m;
    ssl_session_timeout 1d;
    ssl_session_tickets off;

    # Security Headers
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-XSS-Protection "1; mode=block" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self' wss:;" always;
    add_header Permissions-Policy "geolocation=(), microphone=(), camera=()" always;

    # Gzip Compression
    gzip on;
    gzip_vary on;
    gzip_proxied any;
    gzip_comp_level 6;
    gzip_types text/plain text/css text/xml application/json application/javascript application/xml+rss application/rss+xml text/javascript image/svg+xml;

    # ExtJS Build Assets (long cache)
    location ~* \.(js|css|png|jpg|jpeg|gif|ico|svg|woff|woff2|ttf|eot)$ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        add_header X-Frame-Options "SAMEORIGIN" always;
        access_log off;
    }

    # API endpoints
    location /api/ {
        # Stricter rate limit for auth endpoints
        location /api/auth/login {
            limit_req zone=login_limit burst=3 nodelay;
            try_files $uri /index.php$is_args$args;
        }

        limit_req zone=api_limit burst=20 nodelay;

        try_files $uri /index.php$is_args$args;
    }

    # SSE Endpoint (KDS stream) — special handling
    location /api/kds/stream {
        proxy_pass http://php_hospitality;
        proxy_http_version 1.1;
        proxy_set_header Connection '';
        proxy_buffering off;
        proxy_cache off;
        proxy_read_timeout 3600s;

        # Disable gzip for SSE
        gzip off;

        add_header X-Accel-Buffering no;
        add_header Cache-Control no-cache;
    }

    # PHP handling
    location ~ \.php$ {
        try_files $uri =404;
        fastcgi_pass php_hospitality;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;

        # Timeouts for long-running operations
        fastcgi_read_timeout 300s;
        fastcgi_send_timeout 300s;

        # Buffer settings
        fastcgi_buffer_size 128k;
        fastcgi_buffers 4 256k;
        fastcgi_busy_buffers_size 256k;
    }

    # Deny access to sensitive files
    location ~ /\.(env|git|svn|htaccess|htpasswd) {
        deny all;
        return 404;
    }

    # Deny access to upload directories (serve through PHP proxy only)
    location /uploads/ {
        internal;
    }

    # Logs
    access_log /var/log/nginx/hospitality-access.log;
    error_log /var/log/nginx/hospitality-error.log;
}

# ============================================================
# 6. SSL CERTIFICATE SETUP (Let's Encrypt)
# ============================================================

sudo certbot --nginx -d hotel.yourdomain.com --agree-tos --no-eff-email -m admin@yourdomain.com

# Auto-renewal test
sudo certbot renew --dry-run

# Add to crontab for auto-renewal
# 0 3 * * * /usr/bin/certbot renew --quiet --deploy-hook "systemctl reload nginx"

# ============================================================
# 7. REDIS CONFIGURATION (/etc/redis/redis.conf)
# ============================================================

# Bind to localhost only (use stunnel or VPN for remote)
bind 127.0.0.1

# Memory limit (adjust based on server)
maxmemory 1gb
maxmemory-policy allkeys-lru

# Persistence
save 900 1
save 300 10
save 60 10000

# Security
requirepass YourStrongRedisPassword123!

# Disable dangerous commands
rename-command FLUSHDB ""
rename-command FLUSHALL ""
rename-command CONFIG "CONFIG_9f8a2b1c"

# ============================================================
# 8. FILESYSTEM PERMISSIONS
# ============================================================

sudo mkdir -p /var/www/hospitality
sudo chown -R www-data:www-data /var/www/hospitality
sudo chmod -R 755 /var/www/hospitality

# Writable directories
sudo mkdir -p /var/www/hospitality/storage/logs
sudo mkdir -p /var/www/hospitality/storage/cache
sudo mkdir -p /var/www/hospitality/storage/uploads
sudo mkdir -p /var/www/hospitality/storage/reports
sudo chown -R www-data:www-data /var/www/hospitality/storage
sudo chmod -R 775 /var/www/hospitality/storage

# Log directories
sudo mkdir -p /var/log/hms
sudo mkdir -p /var/log/php
sudo chown -R www-data:www-data /var/log/hms
sudo chown -R www-data:www-data /var/log/php

# ============================================================
# 9. FIREWALL (UFW)
# ============================================================

sudo ufw default deny incoming
sudo ufw default allow outgoing

# Allow SSH (change port if non-standard)
sudo ufw allow 22/tcp

# Allow HTTP/HTTPS
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp

# Allow MySQL only from app server (if separate)
# sudo ufw allow from 10.0.0.5 to any port 3306

# Enable firewall
sudo ufw enable

# ============================================================
# 10. FAIL2BAN CONFIGURATION (/etc/fail2ban/jail.local)
# ============================================================

[DEFAULT]
bantime = 3600
findtime = 600
maxretry = 5
backend = systemd

[sshd]
enabled = true
port = ssh
filter = sshd
logpath = /var/log/auth.log
maxretry = 3

[nginx-http-auth]
enabled = true
filter = nginx-http-auth
port = http,https
logpath = /var/log/nginx/hospitality-error.log
maxretry = 5

[nginx-badbots]
enabled = true
port = http,https
filter = nginx-badbots
logpath = /var/log/nginx/hospitality-access.log
maxretry = 2

[php-url-fopen]
enabled = true
port = http,https
filter = php-url-fopen
logpath = /var/log/nginx/hospitality-access.log

# Custom jail for API brute force
[hms-api]
enabled = true
port = http,https
filter = hms-api
logpath = /var/log/nginx/hospitality-access.log
maxretry = 10
findtime = 60
bantime = 7200

# Create filter: /etc/fail2ban/filter.d/hms-api.conf
# [Definition]
# failregex = ^<HOST> .* "POST /api/auth/login.*" 401
# ignoreregex =

# ============================================================
# 11. SYSTEMD WORKER SERVICES
# ============================================================

# /etc/systemd/system/hms-worker@.service
[Unit]
Description=HMS Queue Worker %i
After=mysql.service redis.service
Wants=mysql.service redis.service

[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=/var/www/hospitality
ExecStart=/usr/bin/php /var/www/hospitality/cron.php --queue=%i --worker=%i-1 --timeout=0
Restart=always
RestartSec=5
StartLimitInterval=60s
StartLimitBurst=3

# Resource limits
LimitNOFILE=65535
MemoryMax=512M
CPUQuota=50%

[Install]
WantedBy=multi-user.target

# Enable workers
sudo systemctl daemon-reload
sudo systemctl enable hms-worker@default
sudo systemctl enable hms-worker@ota
sudo systemctl enable hms-worker@itims
sudo systemctl enable hms-worker@reports
sudo systemctl enable hms-worker@kds-print
sudo systemctl enable hms-worker@events

sudo systemctl start hms-worker@default
sudo systemctl start hms-worker@ota

# ============================================================
# 12. BACKUP STRATEGY
# ============================================================

## A. MySQL Backups (restic + mysqldump)
# ----------------------------------------

# /var/www/hospitality/scripts/backup-mysql.sh
#!/bin/bash
set -e

BACKUP_DIR="/backup/mysql"
DATE=$(date +%Y%m%d_%H%M%S)
DB_NAME="hospitality_db"
DB_USER="backup_user"
DB_PASS="$(cat /etc/mysql/backup-password.txt)"
RETENTION_DAYS=30

mkdir -p $BACKUP_DIR

# Full dump
mysqldump --single-transaction --routines --triggers     -u$DB_USER -p$DB_PASS $DB_NAME | gzip > $BACKUP_DIR/${DB_NAME}_${DATE}.sql.gz

# Binary log position for point-in-time recovery
mysql -u$DB_USER -p$DB_PASS -e "SHOW MASTER STATUS\G" > $BACKUP_DIR/${DB_NAME}_${DATE}_binlog.txt

# Clean old backups
find $BACKUP_DIR -name "*.sql.gz" -mtime +$RETENTION_DAYS -delete

# Upload to S3 / Backblaze B2
restic -r s3:s3.amazonaws.com/your-bucket/mysql backup $BACKUP_DIR

## B. Application Code & Assets
# ----------------------------------------

# /var/www/hospitality/scripts/backup-app.sh
#!/bin/bash
set -e

APP_DIR="/var/www/hospitality"
BACKUP_DIR="/backup/app"
DATE=$(date +%Y%m%d_%H%M%S)

mkdir -p $BACKUP_DIR

# Tar with exclusions
tar czf $BACKUP_DIR/app_${DATE}.tar.gz     --exclude='node_modules'     --exclude='.git'     --exclude='storage/logs/*'     --exclude='storage/cache/*'     -C /var/www hospitality

# Upload
restic -r s3:s3.amazonaws.com/your-bucket/app backup $BACKUP_DIR

## C. Uploads & Generated Reports
# ----------------------------------------

# /var/www/hospitality/scripts/backup-uploads.sh
#!/bin/bash

UPLOADS_DIR="/var/www/hospitality/storage"
restic -r s3:s3.amazonaws.com/your-bucket/uploads backup $UPLOADS_DIR

## D. Crontab Schedule
# ----------------------------------------
# 0 2 * * * /var/www/hospitality/scripts/backup-mysql.sh >> /var/log/hms/backup-mysql.log 2>&1
# 0 3 * * 0 /var/www/hospitality/scripts/backup-app.sh >> /var/log/hms/backup-app.log 2>&1
# 0 4 * * * /var/www/hospitality/scripts/backup-uploads.sh >> /var/log/hms/backup-uploads.log 2>&1
# 0 5 * * * restic -r s3:s3.amazonaws.com/your-bucket forget --keep-daily 7 --keep-weekly 4 --keep-monthly 12 --prune

## E. Disaster Recovery Test (Monthly)
# ----------------------------------------
# 1. Spin up test VM
# 2. Restore database from latest backup
# 3. Restore application code
# 4. Verify login, reservation creation, folio posting
# 5. Document recovery time (RTO target: < 2 hours)

# ============================================================
# 13. MONITORING & ALERTING
# ============================================================

## Install Netdata (lightweight monitoring)
bash <(curl -Ss https://my-netdata.io/kickstart.sh)

## Key Metrics to Monitor
# - MySQL: slow queries, connections, replication lag
# - PHP-FPM: pool usage, slow requests
# - Nginx: 5xx errors, response time
# - Disk: usage > 80% alert
# - Memory: usage > 90% alert
# - Queue: failed jobs count
# - Backup: last successful backup timestamp

## Alert Channels
# - Email: admin@yourdomain.com
# - SMS: Twilio integration for critical alerts
# - Slack: #ops-alerts webhook

# ============================================================
# 14. ENVIRONMENT FILE (.env)
# ============================================================

# /var/www/hospitality/.env (chmod 600, owned by root)
APP_ENV=production
APP_DEBUG=false
APP_URL=https://hotel.yourdomain.com

# Database
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=hospitality_db
DB_USER=hms_app
DB_PASS=YourStrongDBPasswordHere!

# JWT
JWT_SECRET=$(openssl rand -hex 32)
JWT_ISSUER=https://hotel.yourdomain.com

# Redis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASS=YourStrongRedisPassword123!

# OTA
BOOKINGCOM_USERNAME=your_booking_username
BOOKINGCOM_PASSWORD=your_booking_password
BOOKINGCOM_HOTEL_ID=123456

EXPEDIA_USERNAME=your_expedia_username
EXPEDIA_PASSWORD=your_expedia_password
EXPEDIA_HOTEL_ID=789012

# ITIMS
ITIMS_ENDPOINT=https://itims.gov.example/api/v1
ITIMS_API_KEY=your_itims_key

# Email / SMS
SMTP_HOST=smtp.sendgrid.net
SMTP_PORT=587
SMTP_USER=apikey
SMTP_PASS=your_sendgrid_key

TWILIO_SID=your_twilio_sid
TWILIO_TOKEN=your_twilio_token
TWILIO_FROM=+1234567890

# Storage
BACKUP_S3_BUCKET=your-backup-bucket
BACKUP_S3_KEY=your-aws-key
BACKUP_S3_SECRET=your-aws-secret

# ============================================================
# 15. DEPLOYMENT CHECKLIST (Tick Before Go-Live)
# ============================================================

[ ] Server provisioned with Ubuntu 22.04 LTS
[ ] All system packages installed (nginx, mysql, php, redis)
[ ] MySQL configured with InnoDB tuning
[ ] Database schema imported and tested
[ ] PHP-FPM pool configured and running
[ ] Nginx configured with SSL (Let's Encrypt)
[ ] .env file created with production secrets
[ ] File permissions set (www-data ownership)
[ ] Redis secured with password
[ ] Firewall enabled (UFW) — only 22, 80, 443 open
[ ] Fail2ban configured and running
[ ] Queue workers enabled via systemd
[ ] Cron jobs scheduled (OTA, ITIMS, backups)
[ ] Backup scripts tested (full restore verified)
[ ] Monitoring installed (Netdata or similar)
[ ] Alerting configured (email + SMS)
[ ] ExtJS app built for production (sencha app build production)
[ ] API endpoints tested with Postman/curl
[ ] JWT authentication verified
[ ] Rate limiting tested
[ ] KDS SSE stream tested on kitchen display
[ ] POS touch interface tested on tablet
[ ] Night audit procedure tested in staging
[ ] Disaster recovery drill completed
[ ] SSL certificate auto-renewal verified
[ ] Documentation handed over to hotel IT staff
[ ] Training completed for all departments

# ============================================================
# 16. PERFORMANCE BASELINE
# ============================================================

# Target Metrics (50-room property, 100 concurrent users)
# --------------------------------------------------------
# API Response Time (p95):     < 200ms
# Page Load (ExtJS):           < 3s
# POS Order Submission:        < 500ms
# KDS Ticket Display:          < 2s from POS send
# Night Audit Completion:      < 5 minutes
# Report Generation (PDF):     < 30s
# Database Query (p95):        < 50ms
# Backup Duration:             < 15 minutes

# Load Testing Command
# ab -n 10000 -c 100 -H "Authorization: Bearer TOKEN" https://hotel.yourdomain.com/api/rooms
# wrk -t12 -c400 -d30s -H "Authorization: Bearer TOKEN" https://hotel.yourdomain.com/api/rooms
