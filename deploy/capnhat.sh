#!/usr/bin/env bash
# Cập nhật máy khách lên một phiên bản:  capnhat.sh <phiên bản>
# Tải gói -> bảo trì -> sao lưu -> đổi cấu trúc CSDL -> đổi mã -> kiểm tra -> hết bảo trì.
# Lỗi ở bước nào cũng quay về mã cũ và dữ liệu cũ, rồi thoát khác 0 để đợt phát hành dừng lại.
set -Eeuo pipefail
here="$(cd "$(dirname "$(readlink -f "$0")")" && pwd)"
. "$here/lib.sh"
[ -r "${PULL_ENV:-/etc/songka/pull.env}" ] && . "${PULL_ENV:-/etc/songka/pull.env}"
v="${1:?Thiếu phiên bản}"
[[ "$v" =~ ^[0-9A-Za-z][0-9A-Za-z.-]{0,39}$ ]] || { echo "Phiên bản không hợp lệ" >&2; exit 1; }
DATA_DIR="${DATA_DIR:-/var/lib/songka}"
HEALTH="${HEALTH:-http://127.0.0.1:8080}"
flag="$DATA_DIR/bao_tri"

exec 9>"$SONGKA_HOME/capnhat.lock"
flock -w 600 9 || { echo "Đang có lần cập nhật khác" >&2; exit 1; }

old=""; [ -L "$SONGKA_HOME/current" ] && old=$(basename "$(readlink "$SONGKA_HOME/current")")
healthy() { local i r; for i in 1 2 3 4 5 6 7 8 9 10; do r=$(curl -s -m 10 "$HEALTH/suckhoe.php" || true); case "$r" in *'"ok":true'*"\"phien_ban\":\"$1\""*) return 0;; esac; sleep "${HEALTH_WAIT:-2}"; done; echo "Kiểm tra sức khỏe không đạt: $r" >&2; return 1; }
if [ "$old" = "$v" ] && [ ! -e "$flag" ] && healthy "$v"; then echo "Đã ở phiên bản $v"; exit 0; fi

unpack_release songka "$v"          # lỗi tải thì dừng ở đây, web chưa bị đụng tới
new="$SONGKA_HOME/releases/$v"; bk=""; switched=0

rollback() {
  local code=$?; trap - ERR; set +e
  echo "Cập nhật $v lỗi, quay về ${old:-trạng thái trước}" >&2
  if [ -n "$old" ] && [ "$old" != "$v" ]; then
    [ $switched = 1 ] && switch_to "$old"
    if [ -n "$bk" ]; then $RUN_AS "$PHP" "$SONGKA_HOME/releases/$old/database/saoluu_cli.php" phuchoi "$bk" >&2 || { echo "PHỤC HỒI DỮ LIỆU LỖI: giữ chế độ bảo trì, bản sao lưu: $bk" >&2; exit 2; }; fi
    if healthy "$old"; then rm -f "$flag"; else echo "Bản cũ cũng không đạt kiểm tra: giữ chế độ bảo trì" >&2; exit 2; fi
  fi
  [ $code -ne 0 ] || code=1
  exit $code
}
trap rollback ERR

$RUN_AS touch "$flag"
sleep "${DRAIN:-3}"                 # chờ các yêu cầu đang chạy kết thúc
if [ -n "$old" ]; then
  # Gán tách riêng để lỗi của lệnh sao lưu không bị bỏ qua
  bk_out=$($RUN_AS "$PHP" "$SONGKA_HOME/releases/$old/database/saoluu_cli.php" tao)
  bk=$(printf '%s\n' "$bk_out" | tail -n 1)
fi
$RUN_AS "$PHP" "$new/database/migrate.php"
switched=1
switch_to "$v"
healthy "$v"
rm -f "$flag"
trap - ERR
prune_releases || true
$RUN_AS "$PHP" "$new/tools/nhiptim.php" || true
echo "Đã cập nhật ${old:-(cài mới)} -> $v"
