#!/usr/bin/env bash
# Đóng gói phát hành:  deploy/dong_goi.sh <phiên bản>
#   dist/songka-<v>.tar.gz          gói cho máy khách (không có web quản trị, hạ tầng, dữ liệu)
#   dist/songka-quantri-<v>.tar.gz  gói cho máy quản trị
set -euo pipefail
cd "$(dirname "$0")/.."
v="${1:?Thiếu phiên bản}"
[[ "$v" =~ ^[0-9A-Za-z][0-9A-Za-z.-]{0,39}$ ]] || { echo "Phiên bản không hợp lệ" >&2; exit 1; }
mkdir -p dist
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
mkdir "$tmp/khach" "$tmp/quantri"
chmod 755 "$tmp"/*

# Liệt kê rõ từng mục được đưa vào gói: tệp mới không tự lọt ra ngoài
khach=(admin giaovien hocsinh includes assets config
  index.php login.php logout.php hoso.php matkhau.php taibaigiang.php tainop.php suckhoe.php
  database/.htaccess database/migrations database/migrate.php database/tao_admin.php database/saoluu_cli.php
  tools/nhiptim.php deploy/capnhat.sh deploy/lib.sh)
quantri=(control includes assets deploy config/.htaccess)

copy() { local d="$1"; shift; for f in "$@"; do mkdir -p "$d/$(dirname "$f")"; cp -R "$f" "$d/$(dirname "$f")/"; done; echo "$v" > "$d/VERSION"; }
copy "$tmp/khach" "${khach[@]}"
copy "$tmp/quantri" "${quantri[@]}"
# Mẫu hạ tầng cho khách đã biên dịch (CI tạo bằng bicep build)
if [ -f infra/khach.json ]; then cp infra/khach.json "$tmp/quantri/control/khach.json"; fi

for x in khach quantri; do
  n="songka-$v"; [ $x = quantri ] && n="songka-quantri-$v"
  tar --owner=0 --group=0 -czf "dist/$n.tar.gz" -C "$tmp/$x" .
  (cd dist && sha256sum "$n.tar.gz" > "$n.tar.gz.sha256")
done
ls -l dist/*"$v"*
