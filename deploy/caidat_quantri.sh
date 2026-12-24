#!/usr/bin/env bash
# Cài máy quản trị (Ubuntu 24.04), chạy một lần khi tạo nền tảng. Mã nguồn tới sau, do GitHub Actions gọi capnhat_quantri.sh.
set -Eeuo pipefail
step() { echo "== $1"; }
trap 'echo "LỖI ở bước: ${S:-?}" >&2' ERR
umask 027

S=swap; step $S
if [ ! -e /swapfile ]; then fallocate -l 2G /swapfile; chmod 600 /swapfile; mkswap /swapfile >/dev/null; swapon /swapfile; echo '/swapfile none swap sw 0 0' >> /etc/fstab; fi

S=goi-phan-mem; step $S
export DEBIAN_FRONTEND=noninteractive
apt-get -o DPkg::Lock::Timeout=600 update -qq
apt-get -o DPkg::Lock::Timeout=600 install -y -qq apache2 libapache2-mod-php php-cli php-mysql php-curl php-mbstring php-xml mariadb-server certbot python3-certbot-apache unattended-upgrades cron >/dev/null

S=cau-hinh; step $S
install -d -m 755 /opt/songka /opt/songka/releases /opt/songka/bin
install -d -m 750 -o root -g www-data /etc/songka
install -d -m 750 -o www-data -g www-data /var/lib/songka
# Mật khẩu database sinh ngay trên máy, giữ nguyên khi chạy lại
db_pass=$(sed -n 's/^DB_PASS=//p' /etc/songka/control.env 2>/dev/null || true)
[ -n "$db_pass" ] || db_pass=$(openssl rand -hex 24)
mariadb <<SQL
CREATE DATABASE IF NOT EXISTS songka_control CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'songka_control'@'localhost' IDENTIFIED BY '$db_pass';
ALTER USER 'songka_control'@'localhost' IDENTIFIED BY '$db_pass';
GRANT ALL PRIVILEGES ON songka_control.* TO 'songka_control'@'localhost';
SQL
cat > /etc/songka/control.env <<ENV
CLOUD=azure
DB_HOST=localhost
DB_NAME=songka_control
DB_USER=songka_control
DB_PASS=$db_pass
DATA_DIR=/var/lib/songka
CONTROL_URL=https://$FQDN
KHU_VUC=$KHU_VUC
AZ_SUB=$AZ_SUB
AZ_RG=$AZ_RG
AZ_HAU_TO=$AZ_HAU_TO
AZ_KHO=$PULL_ACCOUNT
AZ_DANH_TINH_ID=$AZ_DANH_TINH_ID
AZ_DANH_TINH_CLIENT=$AZ_DANH_TINH_CLIENT
AZ_SSH_KEY="$AZ_SSH_KEY"
NGAN_HANG_BIN=$NGAN_HANG_BIN
NGAN_HANG_STK=$NGAN_HANG_STK
NGAN_HANG_TEN="$NGAN_HANG_TEN"
ENV
chown root:www-data /etc/songka/control.env; chmod 640 /etc/songka/control.env
# Máy quản trị tải gói bằng danh tính hệ thống của chính nó
printf 'PULL_ACCOUNT=%s\n' "$PULL_ACCOUNT" > /etc/songka/pull.env
# Mật khẩu người vận hành: chỉ giữ bản băm, dùng một lần khi cài phiên bản đầu tiên
printf '%s' "$MAT_KHAU_QUAN_TRI" | php -r 'echo base64_encode(password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT));' > /etc/songka/quantri.dau
chmod 600 /etc/songka/quantri.dau

S=script; step $S
echo "$LIB_B64" | base64 -d > /opt/songka/bin/lib.sh
echo "$CAPNHAT_B64" | base64 -d > /opt/songka/bin/capnhat_quantri.sh
chmod 750 /opt/songka/bin/*.sh

S=apache; step $S
install -d -m 755 /opt/songka/cho/control
echo 'Máy quản trị đã sẵn sàng, đang chờ phiên bản đầu tiên từ GitHub Actions.' > /opt/songka/cho/control/index.html
chmod 644 /opt/songka/cho/control/index.html
[ -e /opt/songka/current ] || ln -s /opt/songka/cho /opt/songka/current
cat > /etc/apache2/conf-available/songka.conf <<'CONF'
ServerTokens Prod
ServerSignature Off
<DirectoryMatch "^/opt/songka/(releases/[^/]+|current|cho)/(control|assets)">
  Options -Indexes +FollowSymLinks
  AllowOverride None
  Require all granted
  # Cho PHP đọc token của máy khách
  CGIPassAuth On
</DirectoryMatch>
<LocationMatch "^/+(lib|bin|migrations|config\.php|khach\.json|control\.env)(/|$)">
  Require all denied
</LocationMatch>
<LocationMatch "/(\.|_)">
  Require all denied
</LocationMatch>
CONF
cat > /etc/apache2/sites-available/000-default.conf <<CONF
<VirtualHost *:80>
  ServerName $FQDN
  DocumentRoot /opt/songka/current/control
  Alias /assets /opt/songka/current/assets
</VirtualHost>
CONF
a2enconf -q songka >/dev/null
systemctl restart apache2

S=worker; step $S
cat > /etc/systemd/system/songka-worker.service <<'UNIT'
[Unit]
Description=Song Ka SaaS worker
After=network-online.target mariadb.service
[Service]
User=www-data
ExecStart=/usr/bin/php /opt/songka/current/control/bin/worker.php
Restart=always
RestartSec=10
[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload

S=https; step $S
cat > /usr/local/sbin/songka-https <<SH
#!/bin/sh
[ -d "/etc/letsencrypt/live/$FQDN" ] && exit 0
certbot --apache -n --agree-tos --register-unsafely-without-email --redirect -d "$FQDN" >> /var/log/songka-https.log 2>&1
SH
chmod 750 /usr/local/sbin/songka-https
# Sao lưu database quản trị mỗi đêm, giữ 14 bản
cat > /etc/cron.d/songka <<'CRON'
17 * * * * root /usr/local/sbin/songka-https
30 2 * * * root umask 077; mkdir -p /var/backups/songka; mariadb-dump --single-transaction songka_control | gzip > /var/backups/songka/$(date +\%F).sql.gz; ls -1t /var/backups/songka/*.sql.gz | tail -n +15 | xargs -r rm
CRON
chmod 644 /etc/cron.d/songka
for i in 1 2 3; do /usr/local/sbin/songka-https && break; sleep 20; done || true
echo "== xong"
