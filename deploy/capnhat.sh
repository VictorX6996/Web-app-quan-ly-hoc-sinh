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

# Trả mã và dữ liệu về phiên bản $1 bằng bản sao lưu $2. Hỏng thì giữ chế độ bảo trì và thoát 2.
restore() {
  [ "$(basename "$(readlink "$SONGKA_HOME/current")")" = "$1" ] || switch_to "$1"
  if [ -n "$2" ]; then $RUN_AS "$PHP" "$SONGKA_HOME/releases/$1/database/saoluu_cli.php" phuchoi "$2" >&2 || { echo "PHỤC HỒI DỮ LIỆU LỖI: giữ chế độ bảo trì, bản sao lưu: $2" >&2; exit 2; }; fi
  healthy "$1" || { echo "Bản $1 cũng không đạt kiểm tra: giữ chế độ bảo trì" >&2; exit 2; }
  rm -f "$state"
}

# Còn tệp này nghĩa là lần cập nhật trước chết giữa chừng hoặc phục hồi chưa xong, dữ liệu hiện tại không đáng tin:
# phải về bản sao lưu tốt trước, không được sao lưu đè dữ liệu hỏng
state="$SONGKA_HOME/dang_capnhat"
if [ -f "$state" ]; then
  s_old=$(sed -n 1p "$state"); s_bk=$(sed -n 2p "$state")
  echo "Lần cập nhật trước chưa xong, khôi phục $s_old" >&2
  $RUN_AS touch "$flag"
  restore "$s_old" "$s_bk"
  rm -f "$flag"
  old="$s_old"
fi
if [ "$old" = "$v" ] && [ ! -e "$flag" ] && healthy "$v"; then echo "Đã ở phiên bản $v"; exit 0; fi

unpack_release songka "$v"          # lỗi tải thì dừng ở đây, web chưa bị đụng tới
new="$SONGKA_HOME/releases/$v"; bk=""

rollback() {
  local code=$?; trap - ERR; set +e
  echo "Cập nhật $v lỗi, quay về ${old:-trạng thái trước}" >&2
  if [ -n "$old" ] && [ "$old" != "$v" ]; then
    restore "$old" "$bk"
    rm -f "$flag"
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
  f=$(printf '%s\n' "$bk_out" | tail -n 1)
  [ -s "$f" ]                       # không có tệp sao lưu thì không được đi tiếp
  bk="$f"
  printf '%s\n%s\n' "$old" "$bk" > "$state.moi" && mv -f "$state.moi" "$state"
fi
$RUN_AS "$PHP" "$new/database/migrate.php"
switch_to "$v"
healthy "$v"
rm -f "$state"
rm -f "$flag"
trap - ERR
prune_releases || true
# Cài mới thì script cài đặt tự báo sau khi đã tạo xong tài khoản quản trị
if [ -n "$old" ]; then $RUN_AS "$PHP" "$new/tools/nhiptim.php" || true; fi
echo "Đã cập nhật ${old:-(cài mới)} -> $v"
