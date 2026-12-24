#!/usr/bin/env bash
# Cài máy web cho một khách (Ubuntu 24.04). Chạy lại được nhiều lần.
# Trang quản trị ghép các dòng "export TEN='giá trị'" vào trước tệp này rồi gửi qua thiết lập được mã hóa của Azure.
# Chỉ in tên bước, không in giá trị nào: đầu ra của script hiện trong Azure Portal.
set -Eeuo pipefail
step() { echo "== $1"; }
trap 'echo "LỖI ở bước: ${S:-?}" >&2' ERR
umask 027

S=swap; step $S
if [ ! -e /swapfile ]; then fallocate -l 2G /swapfile; chmod 600 /swapfile; mkswap /swapfile >/dev/null; swapon /swapfile; echo '/swapfile none swap sw 0 0' >> /etc/fstab; fi

S=goi-phan-mem; step $S
export DEBIAN_FRONTEND=noninteractive
apt-get -o DPkg::Lock::Timeout=600 update -qq
apt-get -o DPkg::Lock::Timeout=600 install -y -qq apache2 libapache2-mod-php php-cli php-mysql php-curl php-mbstring php-xml php-zip mysql-client certbot python3-certbot-apache unattended-upgrades cron >/dev/null

S=cau-hinh; step $S
install -d -m 755 /opt/songka /opt/songka/releases
install -d -m 750 -o root -g www-data /etc/songka
install -d -m 750 -o www-data -g www-data /var/lib/songka
cat > /etc/songka/app.env <<ENV
SAAS_MODE=1
TENANT_CODE=$TENANT_CODE
APP_NAME="$APP_NAME"
DB_HOST=$DB_HOST
DB_NAME=songka
DB_USER=songka_app
DB_PASS=$DB_APP_PASS
DB_SSL_CA=/etc/ssl/certs/ca-certificates.crt
DATA_DIR=/var/lib/songka
CONTROL_URL=$CONTROL_URL
CONTROL_TOKEN=$CONTROL_TOKEN
ENV
chown root:www-data /etc/songka/app.env; chmod 640 /etc/songka/app.env
printf 'PULL_ACCOUNT=%s\nPULL_CLIENT_ID=%s\n' "$PULL_ACCOUNT" "$PULL_CLIENT_ID" > /etc/songka/pull.env

S=tai-khoan-database; step $S
# Web dùng tài khoản riêng chỉ có quyền trên database songka, không dùng tài khoản quản trị máy chủ
for i in $(seq 1 30); do MYSQL_PWD="$DB_ADMIN_PASS" mysql -h "$DB_HOST" -u songkaadmin --connect-timeout=10 -e 'SELECT 1' >/dev/null 2>&1 && break; [ "$i" -lt 30 ]; sleep 10; done
MYSQL_PWD="$DB_ADMIN_PASS" mysql -h "$DB_HOST" -u songkaadmin <<SQL
CREATE USER IF NOT EXISTS 'songka_app'@'%' IDENTIFIED BY '$DB_APP_PASS' REQUIRE SSL;
ALTER USER 'songka_app'@'%' IDENTIFIED BY '$DB_APP_PASS' REQUIRE SSL;
GRANT ALL PRIVILEGES ON songka.* TO 'songka_app'@'%';
SQL

S=apache; step $S
cat > /etc/apache2/sites-available/songka.conf <<'CONF'
Listen 127.0.0.1:8080
<Directory /opt/songka/current>
  Options -Indexes +FollowSymLinks
  AllowOverride All
  Require all granted
</Directory>
<DirectoryMatch "^/opt/songka/releases/[^/]+">
  Options -Indexes
  AllowOverride All
  Require all granted
</DirectoryMatch>
# Thư mục nội bộ không bao giờ phục vụ qua web
<LocationMatch "^/+(config|includes|database|deploy|tools|VERSION)(/|$)">
  Require all denied
</LocationMatch>
<LocationMatch "/\.">
  Require all denied
</LocationMatch>
<VirtualHost 127.0.0.1:8080>
  DocumentRoot /opt/songka/current
</VirtualHost>
CONF
# Cài lại máy đã có HTTPS thì giữ nguyên cấu hình certbot đã sửa
[ -d "/etc/letsencrypt/live/$FQDN" ] || cat > /etc/apache2/sites-available/000-default.conf <<CONF
<VirtualHost *:80>
  ServerName $FQDN
  DocumentRoot /opt/songka/current
</VirtualHost>
CONF
php_ini=$(ls -d /etc/php/*/apache2/conf.d | head -1)
printf 'upload_max_filesize=64M\npost_max_size=70M\nmemory_limit=256M\nexpose_php=Off\nopcache.enable=1\n' > "$php_ini/90-songka.ini"
printf 'ServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-available/songka-an.conf
a2enconf -q songka-an >/dev/null; a2ensite -q songka >/dev/null
systemctl restart apache2

S=ma-nguon; step $S
export SONGKA_HOME=/opt/songka PULL_ACCOUNT PULL_CLIENT_ID
tmp=$(mktemp -d)
echo "$LIB_B64" | base64 -d > "$tmp/lib.sh"
. "$tmp/lib.sh"
unpack_release songka "$PHIEN_BAN"
bash "/opt/songka/releases/$PHIEN_BAN/deploy/capnhat.sh" "$PHIEN_BAN"
rm -rf "$tmp"

S=tai-khoan-quan-tri; step $S
sudo -u www-data php /opt/songka/current/database/tao_admin.php admin "$ADMIN_HASH_B64"

S=lich-chay; step $S
# Nhịp tim 5 phút một lần; chứng chỉ HTTPS thử lại mỗi giờ tới khi có, sau đó certbot tự gia hạn
cat > /usr/local/sbin/songka-https <<SH
#!/bin/sh
[ -d "/etc/letsencrypt/live/$FQDN" ] && exit 0
certbot --apache -n --agree-tos --register-unsafely-without-email --redirect -d "$FQDN" >> /var/log/songka-https.log 2>&1
SH
chmod 750 /usr/local/sbin/songka-https
cat > /etc/cron.d/songka <<'CRON'
*/5 * * * * www-data php /opt/songka/current/tools/nhiptim.php >/dev/null 2>&1
17 * * * * root /usr/local/sbin/songka-https
CRON
chmod 644 /etc/cron.d/songka

S=https; step $S
for i in 1 2 3; do /usr/local/sbin/songka-https && break; sleep 20; done || true
sudo -u www-data php /opt/songka/current/tools/nhiptim.php || true
echo "== xong"
