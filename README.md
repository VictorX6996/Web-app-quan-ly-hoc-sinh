# Song Ka Edu – Quản lý học sinh và giáo viên

PHP thuần + MySQL (MariaDB của XAMPP). Giao diện theo bản mẫu `.a/Song Ka Edu – Quản lý học sinh và giáo viên.html`.

## Bản SaaS (nhiều trung tâm thuê)

Cùng mã nguồn này chạy được theo hai cách: một trung tâm trên XAMPP (phần dưới, không đổi), hoặc dịch vụ cho nhiều trung tâm trên Azure,
mỗi trung tâm một máy ảo và một database riêng.

- `control/`: web quản trị (khách, bảng giá, hóa đơn QR, nâng cấp, phiên bản). Không có trong gói cài cho khách.
- `infra/`, `deploy/`, `.github/workflows/`: hạ tầng Azure, script cài đặt và cập nhật, phát hành tự động.
- Đưa lên Azure: [docs/TRIEN_KHAI_AZURE.md](docs/TRIEN_KHAI_AZURE.md)
- Xem thử trên máy: `powershell -ExecutionPolicy Bypass -File tools\xemthu.ps1`
- Chạy test: `C:\xampp\php\php.exe tests\run.php` (dùng MariaDB tạm ở cổng 3399, không đụng dữ liệu XAMPP)

## Chạy trên XAMPP

1. Bật **Apache** và **MySQL** trong XAMPP Control Panel.
2. Không cần tạo CSDL bằng tay: lần đăng nhập đầu tiên hệ thống tự tạo CSDL `songka_edu` và nạp `database/du_lieu.sql`
   (dữ liệu hiện tại của trung tâm, xem mục "Mang sang máy khác"). **Không** import `seed.sql`: đó là bộ dữ liệu mô phỏng cũ,
   tài khoản và đường dẫn bài giảng trong đó là giả.

   **Bộ dữ liệu "chạy thật" (thay cho seed.sql):** `C:\xampp\php\php.exe database\du_lieu_thuc.php`
   - Tạo lại CSDL từ `schema.sql` (xóa dữ liệu cũ và tệp bài nộp trong `uploads/`), dựng lịch sử từ 06/2026 tới ngày chạy:
     4 khóa (IELTS Foundation, Intermediate, Advanced, Giao tiếp), 4 phòng, 8 giáo viên (1 người chưa phân lớp), ~42 học sinh,
     8 lớp (1 đã kết thúc, 6 đang học, 1 chờ khai giảng), buổi học theo lịch cố định bỏ ngày lễ, điểm danh đã chốt,
     bài giảng gắn tài liệu thật (IELTS Liz, British Council LearnEnglish, đề luyện takeielts.britishcouncil.org),
     bài tập + bài nộp PDF + điểm, các đợt kiểm tra, chuyển lớp / bảo lưu / ngừng học, đề nghị, nhật ký.
   - Họ tên, số điện thoại, email là hư cấu. Mật khẩu mọi tài khoản thử là `1234`, danh sách tài khoản trong `database/tai_khoan_thu.txt`
     (chỉ dùng trên máy phát triển, không đưa lên git / máy chủ).
3. Mở `http://localhost/WEB%20SONGKAEDU/` (Apache máy này đang trỏ DocumentRoot về `D:/WEB`).
   Nếu đặt thư mục ở chỗ khác, sửa `BASE_URL` trong `config/config.php`, hoặc để trống cho tự nhận.

## Mang sang máy khác (nén .zip)

Hướng dẫn từng bước cho người cài (kèm lỗi thường gặp): `HUONG_DAN_CAI_DAT.txt` ở thư mục dự án.

Dữ liệu nằm trong MySQL chứ không nằm trong thư mục dự án, nên dự án kèm sẵn bản dữ liệu đóng gói `database/du_lieu.sql`
(toàn bộ CSDL + tệp bài nộp/bài giảng, định dạng giống tệp sao lưu).

- **Máy gửi:** chạy `C:\xampp\php\php.exe database\dong_goi.php` để cập nhật `du_lieu.sql` theo dữ liệu hiện tại,
  rồi nén thư mục dự án (bỏ `.git` và các bản sao lưu cũ trong `backups/`).
- **Máy nhận:** giải nén vào `C:\xampp\htdocs\` (tên thư mục tùy ý), bật Apache + MySQL, mở `http://localhost/<tên thư mục>/` và đăng nhập.
  Lần truy cập CSDL đầu tiên, hệ thống tự tạo CSDL `songka_edu` (nếu chưa có hoặc còn trống) và nạp `database/du_lieu.sql`;
  tệp bài nộp thiếu trong `uploads/` cũng được ghi lại. Không cần import tay trong phpMyAdmin.
- Nếu máy nhận **đã có** CSDL `songka_edu` (vd dữ liệu mẫu cũ từ `seed.sql`), hệ thống không tự ghi đè. Khi đó bật MySQL rồi
  bấm đúp **`CAI_DAT.bat`** ở thư mục dự án: tệp này kiểm tra PHP / MySQL, báo CSDL đang có, hỏi xác nhận (gõ `CO`) rồi xóa CSDL cũ
  và nạp lại `database/du_lieu.sql` (lệnh tương đương: `C:\xampp\php\php.exe database\cai_dat.php`).
  Cũng có thể dùng `CAI_DAT.bat` thay cho bước tự cài ở trên để thấy rõ lỗi nếu MySQL chưa bật hoặc sai cấu hình.
- Yêu cầu: XAMPP có PHP 8.1 trở lên. MySQL dùng tài khoản `root` không mật khẩu như XAMPP mặc định (khác thì sửa `config/config.php`).
  Đường dẫn web tự nhận theo thư mục (`BASE_URL` để trống). Không cần bật `extension=zip`: nếu PHP tắt tiện ích này, xuất / nhập Excel
  dùng bộ nén viết sẵn trong `includes/zip.php`.
- Dữ liệu là bản chụp tại thời điểm đóng gói: các buổi học diễn ra sau thời điểm đó chưa có điểm danh, nên sẽ hiện "Quá hạn điểm danh".

## Tài khoản thử (mật khẩu chung `1234`)

| Tên đăng nhập | Vai trò |
|---|---|
| admin | Quản trị viên |
| gv_bao, gv_chau, gv_han, gv_huy, gv_linh, gv_nam, gv_trang, gv_tung | Giáo viên |
| hs0301 … hs0343 | Học sinh |

Danh sách đầy đủ (kèm lớp) trong `database/tai_khoan_thu.txt`. Chỉ dùng trên máy thử, khi chạy thật phải đổi mật khẩu.

## Cấu trúc

```
config/config.php      thông số CSDL, BASE_URL, giới hạn đăng nhập
includes/bootstrap.php nạp ở đầu mọi trang (phiên, header bảo mật)
includes/db.php        PDO + hàm q(), q_all(), q_one(), q_val()
includes/auth.php      đăng nhập, khóa tạm, kiểm tra quyền mỗi yêu cầu, require_role()
includes/helpers.php   e(), url(), CSRF, flash, nhật ký, nhãn trạng thái, lưới lịch tuần
includes/layout.php    thanh bên + thanh trên, menu theo vai trò, panel/table/stats
includes/form.php      ô nhập, kiểm tra dữ liệu, thanh lọc, phân trang
includes/lop.php       nghiệp vụ lớp: đăng ký, chuyển lớp, kiểm tra trùng phòng/giáo viên/học sinh
includes/xlsx.php      đọc / ghi .xlsx thuần PHP
includes/zip.php       đọc / ghi .zip (dùng ZipArchive nếu có, không thì bộ nén PHP thuần)
includes/backup.php    sao lưu / phục hồi CSDL thuần PHP
admin/ giaovien/ hocsinh/   trang theo vai trò
hoso.php               hồ sơ của tôi (mọi vai trò, bấm tên / ảnh đại diện ở thanh trên): xem, sửa thông tin liên lạc, nút đổi mật khẩu
matkhau.php            đổi mật khẩu (mọi vai trò)
tainop.php             tải tệp bài nộp (chỉ học sinh nộp và giáo viên phụ trách)
database/schema.sql, seed.sql
uploads/ backups/ exports/   tệp nộp bài, bản sao lưu, tệp Excel (chặn truy cập trực tiếp)
```

Mục menu nào chưa có tệp `.php` tương ứng sẽ hiện mờ; tạo tệp là mục tự bật.

## Chức năng theo vai trò

| Vai trò | Trang |
|---|---|
| Quản trị viên | Tổng quan · Khóa học & 4 phòng cố định · Lớp học (mở lớp kèm lịch cố định phòng + ca + thứ, tự sinh đủ buổi, chặn trùng phòng/giáo viên; danh sách học sinh, phân công, bảo lưu, mở lại điểm đã công bố, hủy, kết thúc) · Xếp lớp & báo nghỉ (thêm lẻ, chuyển lớp, duyệt báo nghỉ của giáo viên; chuyển lớp / ngừng học / bảo lưu của học sinh do quản trị viên làm trực tiếp, học sinh không gửi đề nghị trên web) · Ngày nghỉ lễ · Tài khoản (tạo tài khoản kèm đầy đủ thông tin cá nhân, nhập hàng loạt tài khoản học sinh từ Excel theo tệp mẫu – xem trước, kiểm tra lỗi / nghi trùng, in phiếu hàng loạt, xem & sửa thông tin, đối chiếu nghi trùng, khóa, đặt lại mật khẩu) · Nhật ký · Xuất thông tin (tệp Excel) · Sao lưu & phục hồi |
| Giáo viên | Lịch dạy + báo nghỉ + xếp buổi bù (nút “Xếp buổi bù” ở lớp đang thiếu buổi; theo ca cố định, kiểm tra trùng) · Điểm danh (nháp/chốt trước 23:00 cùng ngày) · Điểm 4 kỹ năng (nháp/công bố; nhấn tên học sinh để xem quá trình học: chuyên cần từng buổi theo tuần, bài tập, điểm kiểm tra – `giaovien/hocsinh.php`) · Bài giảng, bài tập, chấm bài · Xuất thông tin lớp mình phụ trách (danh sách lớp, chuyên cần, điểm kiểm tra, điểm bài tập; không kèm thông tin liên lạc; ghi nhật ký, admin thấy trong Lịch sử xuất – truy vấn dùng chung `includes/export.php`) |
| Học sinh | Tổng quan · Lịch học · Điểm danh & điểm (bảng điểm gộp điểm kiểm tra đã công bố – ghi giáo viên công bố, `dot_kiem_tra.cong_bo_boi` – và điểm bài tập đã chấm) · Bài giảng · Bài tập (mỗi bài tập có trang chi tiết kiểu Classroom: đề bài, hạn, tài liệu buổi học, nộp / nộp lại / hủy nộp, điểm và nhận xét) |

## Sao lưu

- Tệp `.sql` do trang Sao lưu tạo có dòng nhận dạng đầu tệp (`-- SONGKA-EDU-BACKUP v2`); trang Phục hồi chỉ nhận đúng định dạng này. Bản v1 cũ bị từ chối kèm thông báo (cấu trúc dữ liệu đã đổi).
- Trước mỗi lần phục hồi, hệ thống tự sao lưu dữ liệu hiện tại (`..._truoc_phuc_hoi.sql`); nếu phục hồi lỗi giữa chừng sẽ tự quay về bản này.
- Tệp bài nộp trong `uploads/` được kèm trong tệp sao lưu (mỗi tệp một dòng `-- TEP <tên> <base64>`) và được ghi lại khi phục hồi.

## Quy tắc bảo mật đã áp dụng

- Mật khẩu `password_hash`; sai 5 lần liên tiếp → tạm khóa 15 phút.
- Đổi ID phiên khi đăng nhập; cookie HttpOnly + SameSite; hết phiên sau 60 phút không thao tác.
- Mỗi yêu cầu đọc lại tài khoản: bị khóa hoặc đặt lại mật khẩu (`phien_ban_quyen` tăng) → đăng xuất ngay.
- Tạo tài khoản / đặt lại mật khẩu: hệ thống sinh **mật khẩu tạm** ngẫu nhiên (10 ký tự, bỏ ký tự dễ nhầm), hiện **một lần** trên phiếu bàn giao in được (tên đăng nhập, mật khẩu tạm, địa chỉ đăng nhập, hướng dẫn); quản trị viên in hoặc chụp gửi cho người dùng. Tải lại trang không xem lại được; cần thì đặt lại để có phiếu mới.
- `tai_khoan.phai_doi_mk = 1` khi đang dùng mật khẩu tạm: đăng nhập xong bị đưa tới trang Đổi mật khẩu, mọi trang khác chuyển hướng về đó cho tới khi đổi xong. Danh sách tài khoản gắn nhãn "Chưa đổi mật khẩu tạm". Quản trị viên không tự đặt lại mật khẩu của mình (dùng Đổi mật khẩu).
- Mọi vai trò có trang **Hồ sơ của tôi** (bấm vào tên hoặc ảnh đại diện ở góc trên bên phải): xem tài khoản và hồ sơ, tự sửa thông tin liên lạc (điện thoại, email; học sinh thêm người liên hệ, SĐT liên hệ; giáo viên thêm chuyên môn; quản trị viên sửa tên hiển thị), đổi mật khẩu. Mã, họ tên, ngày sinh, trạng thái chỉ quản trị viên sửa. Mỗi lần sửa ghi nhật ký các trường đã đổi.
- Giáo viên "Nghỉ việc", học sinh "Ngừng học" không đăng nhập được (phiên đang mở cũng bị đăng xuất); giáo viên tạm nghỉ, học sinh bảo lưu vẫn vào được.
- Mọi form POST có CSRF; truy cập sai vai trò → 403 và ghi nhật ký.
- Mọi truy vấn dùng prepared statement; mọi dữ liệu in ra qua `e()`.

## Ghi chú thiết kế CSDL

- Lịch học theo **ca cố định** 1,5 giờ, các ca cách nhau 30 phút, nghỉ trưa 11:30–14:00: Ca 1 08:00–09:30, Ca 2 10:00–11:30, Ca 3 14:00–15:30, Ca 4 16:00–17:30, Ca 5 18:00–19:30, Ca 6 20:00–21:30 (sửa ở `CA_HOC` trong `includes/helpers.php`). Mọi buổi học phải đúng một ca.
- `lop_hoc.phong_hoc_id`, `ca_hoc`, `thu_hoc` lưu lịch cố định của lớp; `buoi_hoc` là từng buổi cụ thể được sinh ra khi mở lớp.
- `dang_ky` giữ lịch sử theo ngày hiệu lực; chuyển lớp = kết thúc đăng ký cũ + tạo đăng ký mới.
- Học sinh **phải làm một bài tập** khi có trong lớp vào ngày hạn nộp (`homework_due_sql()`), hoặc đã nộp bài: vào lớp sau hạn hoặc rời lớp trước hạn thì không bị tính thiếu và không thấy bài đó. Trang học sinh, trang quá trình học của giáo viên và tệp Excel dùng chung quy tắc này. `dang_ky.ngay_ket_thuc` là ngày đầu tiên không còn học (so sánh `>`).
  Mỗi học sinh chỉ học **một** khóa (một lớp) tại một thời điểm: tối đa một đăng ký `hieu_luc` (khóa duy nhất `uq_dk_hieu_luc` trên cột sinh); đổi lớp thì dùng Chuyển lớp.
- 4 phòng cố định, sức chứa cố định; sĩ số tối đa của lớp = sức chứa phòng của lớp. Không có lớp phụ đạo.
- Quản trị viên đổi lịch cố định của lớp / dời khai giảng ở trang Lớp học (bỏ buổi chưa học, tạo lại đủ số buổi) – **chỉ khi lớp chưa khai giảng** (`class_started()`: đang học và đã tới ngày khai giảng). Lớp đã khai giảng không đổi lịch được; buổi giáo viên nghỉ thì duyệt báo nghỉ (hủy buổi) rồi xếp buổi bù. Lớp đang học có thể kết thúc sớm (hủy các buổi chưa diễn ra).
- Lớp "Chờ khai giảng" đã qua ngày khai giảng không tự chuyển sang "Đang học": phải dời khai giảng hoặc hủy lớp.
- Không có dạy thay: `buoi_hoc.giao_vien_id` luôn là giáo viên phụ trách lớp. Báo nghỉ (chỉ buổi chưa tới giờ vào ca) được duyệt thì buổi bị hủy, giáo viên xếp buổi bù.
- Giáo viên không tự hủy / đổi buổi (không còn đề nghị đổi buổi; loại `doi_buoi` chỉ giữ cho dữ liệu cũ). Muốn nghỉ thì báo nghỉ; lớp chưa khai giảng cần đổi lịch thì quản trị viên đổi. Buổi bù xếp ở trang Lịch dạy, chỉ để bù buổi đã hủy: tổng số buổi không vượt `khoa_hoc.so_buoi`; số buổi còn thiếu hiện ở trang lớp, tổng quan và lịch dạy.
- Không xếp buổi vào ca đã bắt đầu hôm nay và ngày nghỉ lễ (`ngay_nghi`). Thêm ngày nghỉ thì các buổi đã lên lịch trong ngày bị hủy (thành buổi thiếu để bù).
- Số buổi của khóa học bị khóa khi khóa đã có lớp chờ khai giảng hoặc đang học (lịch của lớp đã sinh theo số buổi cũ).
- Hủy lớp: buổi đã qua còn điểm danh nháp chưa chốt được giữ lại; giáo viên vẫn vào chốt được (theo quy tắc hạn điểm danh bên dưới).
- Vào / rời lớp trong ngày: nếu buổi hôm nay của lớp đã bắt đầu, thay đổi tính từ ngày mai (học sinh vẫn có trong buổi đã học). Học sinh mới không vào lớp đã học quá nửa khóa; chuyển lớp cùng khóa không giới hạn, sang khóa khác chỉ vào lớp chưa bắt đầu học.
- Bảo lưu: đăng ký kết thúc ở trạng thái `bao_luu` (ghi số buổi còn lại), hồ sơ học sinh "Bảo lưu"; xếp lại vào lớp thì hồ sơ về "Đang học".
- Hạn điểm danh: 23:00 ngày học. Quá hạn thì không sửa / thêm điểm danh, nhưng giáo viên luôn tự chốt được bản nháp hiện có – quản trị viên không còn chức năng cho phép chốt bù. Học sinh chưa được điểm danh trong bản nháp được ghi là **Vắng không phép** khi chốt (ghi chú "Không được điểm danh trước hạn"); trang lớp và Tổng quan của admin chỉ liệt kê buổi quá hạn chưa chốt để theo dõi.
- Đợt kiểm tra bắt buộc có ngày trong thời gian học của lớp; chỉ công bố khi đã tới ngày; quản trị viên mở lại được (ghi lý do vào nhật ký).
- Bài giảng: giáo viên tải tệp lên (PDF, Word, PowerPoint, tối đa 20 MB; kiểm tra nội dung thật của tệp), lưu trong `uploads/` tên ngẫu nhiên, chỉ mở qua `taibaigiang.php` (quản trị viên, giáo viên gửi / phụ trách lớp, học sinh có đăng ký lớp vào ngày của buổi học). PDF mở trên trình duyệt, tệp Office tải về. Xóa bài giảng xóa luôn tệp. Bài giảng cũ dạng link (`duong_dan`) vẫn hiển thị.
- Bài tập: hạn nộp không sau ngày kết thúc lớp; bài đã chấm không nộp lại được; .docx phải là tài liệu Word thật. Học sinh xem lại bài giảng, bài tập của lớp cũ; chỉ nộp cho lớp đang học.
- Đề nghị (`de_nghi`) giờ chỉ còn báo nghỉ của giáo viên; đề nghị chuyển lớp / ngừng học / đổi buổi cũ chỉ giữ để xem lịch sử.
- `ket_qua.trung_binh` là cột tính tự động, NULL khi còn thiếu kỹ năng; CHECK điểm 1.0–9.0 (giao diện nhận bước 0.5).
- Điểm danh lấy danh sách theo đăng ký có hiệu lực tại ngày học (`ngay_hieu_luc <= ngày < ngay_ket_thuc`).
- "Chưa đủ sĩ số" không lưu mà tính từ số đăng ký hiệu lực so với `si_so_toi_thieu`.
