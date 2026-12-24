#!/usr/bin/env bash
# Cập nhật máy quản trị rồi phát hành cùng phiên bản cho mọi khách (GitHub Actions gọi qua Azure Run Command).
set -Eeuo pipefail
export SONGKA_HOME=/opt/songka
. /opt/songka/bin/lib.sh
. /etc/songka/pull.env
v="${1:?Thiếu phiên bản}"
[[ "$v" =~ ^[0-9A-Za-z][0-9A-Za-z.-]{0,39}$ ]] || { echo "Phiên bản không hợp lệ" >&2; exit 1; }
exec 9>/opt/songka/capnhat.lock; flock -w 600 9
old=$(readlink /opt/songka/current || true)
unpack_release songka-quantri "$v"
new="/opt/songka/releases/$v"
mkdir -p /var/backups/songka; chmod 700 /var/backups/songka
bk="/var/backups/songka/truoc-$v.sql"
mariadb-dump --single-transaction --add-drop-table songka_control > "$bk"
back() {
  trap - ERR; set +e
  echo "Cập nhật máy quản trị lỗi, quay về bản cũ" >&2
  systemctl stop songka-worker; mariadb songka_control < "$bk"
  ln -sfn "$old" /opt/songka/current; systemctl reload apache2
  [ -f /opt/songka/current/VERSION ] && systemctl start songka-worker
  exit 1
}
trap back ERR
systemctl stop songka-worker || true
sudo -u www-data php "$new/control/bin/migrate.php"
switch_to "$v"
if [ -f /etc/songka/quantri.dau ]; then
  php -r 'define("APP_ROOT", $argv[1]); require APP_ROOT . "/control/config.php"; require APP_ROOT . "/includes/db.php"; if (!q_val("SELECT 1 FROM quan_tri LIMIT 1")) q("INSERT INTO quan_tri (ten_dang_nhap, mat_khau) VALUES (?, ?)", ["quantri", base64_decode(trim(file_get_contents("/etc/songka/quantri.dau")))]);' "$new"
  rm -f /etc/songka/quantri.dau
fi
code=$(curl -sk -o /dev/null -w '%{http_code}' -L -m 20 --resolve "$(sed -n 's#^CONTROL_URL=https://##p' /etc/songka/control.env):443:127.0.0.1" --resolve "$(sed -n 's#^CONTROL_URL=https://##p' /etc/songka/control.env):80:127.0.0.1" "http://$(sed -n 's#^CONTROL_URL=https://##p' /etc/songka/control.env)/login.php")
[ "$code" = 200 ]
trap - ERR
install -m 750 "$new/deploy/lib.sh" "$new/deploy/capnhat_quantri.sh" /opt/songka/bin/
systemctl enable -q --now songka-worker
prune_releases || true
ls -1t /var/backups/songka/truoc-*.sql | tail -n +6 | xargs -r rm
echo "Máy quản trị đã ở phiên bản $v"
sudo -u www-data php "$new/control/bin/phat_hanh.php" "$v" --cho=2400
