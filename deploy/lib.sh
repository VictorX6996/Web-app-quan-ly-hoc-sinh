# shellcheck shell=bash
# Hàm dùng chung cho các script chạy trên máy ảo. Biến có thể đổi khi thử nghiệm.
SONGKA_HOME="${SONGKA_HOME:-/opt/songka}"
PHP="${PHP:-php}"
RUN_AS="${RUN_AS-sudo -u www-data}"
RELOAD="${RELOAD-systemctl reload apache2}"

# Tải một tệp từ kho phát hành riêng tư bằng danh tính của máy ảo (không có mật khẩu nào trên máy).
# PULL_FROM: thư mục cục bộ thay cho Azure khi thử nghiệm.
fetch() {
  local name="$1" out="$2" tok url
  if [ -n "${PULL_FROM:-}" ]; then cp "$PULL_FROM/$name" "$out"; return; fi
  url='http://169.254.169.254/metadata/identity/oauth2/token?api-version=2018-02-01&resource=https%3A%2F%2Fstorage.azure.com%2F'
  [ -n "${PULL_CLIENT_ID:-}" ] && url="$url&client_id=$PULL_CLIENT_ID"
  tok=$(curl -fsS --retry 5 -H Metadata:true "$url" | "$PHP" -r 'echo json_decode(stream_get_contents(STDIN), true)["access_token"];')
  printf 'header = "Authorization: Bearer %s"\n' "$tok" | curl -fsS --retry 5 --retry-all-errors -K - -H 'x-ms-version: 2021-08-06' -o "$out" "https://$PULL_ACCOUNT.blob.core.windows.net/phathanh/$name"
}

# Tải gói, kiểm tra SHA-256, giải nén vào releases/<v>. $1: tiền tố gói, $2: phiên bản
unpack_release() {
  local n="$1-$2.tar.gz" dir="$SONGKA_HOME/releases/$2" tmp
  if [ -f "$dir/VERSION" ]; then return; fi
  tmp=$(mktemp -d)
  fetch "$n" "$tmp/$n"; fetch "$n.sha256" "$tmp/$n.sha256"
  (cd "$tmp" && sha256sum -c --quiet "$n.sha256") || { rm -rf "$tmp"; echo "Gói $n sai mã kiểm tra" >&2; return 1; }
  rm -rf "$dir.moi" && mkdir -p "$dir.moi" && tar -xzf "$tmp/$n" -C "$dir.moi" --no-same-owner
  [ "$(cat "$dir.moi/VERSION")" = "$2" ] || { rm -rf "$tmp" "$dir.moi"; echo "Gói $n ghi sai phiên bản" >&2; return 1; }
  rm -rf "$dir"; mv "$dir.moi" "$dir"; rm -rf "$tmp"
}

# Đổi liên kết "current" sang phiên bản $1 trong một bước.
switch_to() { ln -sfn "$SONGKA_HOME/releases/$1" "$SONGKA_HOME/current.moi" && mv -Tf "$SONGKA_HOME/current.moi" "$SONGKA_HOME/current"; $RELOAD; }

# Xóa phiên bản cũ, giữ 3 bản mới nhất và bản đang chạy.
prune_releases() {
  local cur; cur=$(basename "$(readlink "$SONGKA_HOME/current")")
  ls -1t "$SONGKA_HOME/releases" | grep -vx "$cur" | tail -n +3 | while read -r d; do rm -rf "${SONGKA_HOME:?}/releases/$d"; done
}
