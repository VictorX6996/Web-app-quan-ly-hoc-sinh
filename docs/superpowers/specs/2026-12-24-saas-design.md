# Thiết kế: chuyển Song Ka Edu thành phần mềm SaaS trên Azure

Trạng thái: cách A và thanh toán QR đã được duyệt ngày 24/12/2026.

## Mục đích
Nhiều trung tâm cùng thuê phần mềm. Mỗi khách có máy chủ ảo và database độc lập: mở rộng khách 1 không ảnh hưởng khách 2.
Bên vận hành nhìn thấy CPU, RAM, dung lượng của từng khách; khách muốn tăng thì phải trả tiền.
Phần cứng thuê của Azure; phần mềm, database, giao diện do mình tự nâng cấp và bảo trì.

## Mục tiêu
- Tạo khách từ trang quản trị: Azure tự dựng VM + MySQL trống; demo với 2 khách, khách 1 là Song Ka.
- Khách tự xem mức dùng và đặt mua mức cao hơn; chỉ nâng cấp sau khi hóa đơn được xác nhận đã trả.
- Push `main` → kiểm thử → cập nhật lần lượt từng khách; lỗi thì quay lui khách đó và dừng.

## Không làm
Cổng VNPay/MoMo, tự đăng ký công khai, tên miền riêng cho khách, khách tự hạ gói, tự động khóa khi quá hạn (người vận hành quyết định).
Dung lượng ổ đĩa VM (tệp tải lên) chỉ hiển thị, chưa bán thêm; phần "store" bán thêm là dung lượng database.

## Cách đã cân nhắc
| Cách | Đánh đổi |
|---|---|
| **A. Mỗi khách 1 VM + 1 MySQL Flexible Server (đã chọn)** | Đúng yêu cầu độc lập, tăng riêng được từng phần; tốn nhất |
| B. Chung web, riêng MySQL | Rẻ hơn nhưng không có VM độc lập |
| C. Web + MySQL chung 1 VM | Rẻ nhưng không nâng riêng database |

## Kiến trúc
```
GitHub main ─► Actions: test (MySQL 8.4) ─► gói phát hành ─► Blob riêng tư
                                                             │
Người vận hành ─► VM quản trị (control/ + MariaDB) ── ARM API ┤
                     ▲ mức dùng, hóa đơn (HTTPS + token)      ▼
                 ┌── VM khách 1 ─ mạng riêng ─ MySQL khách 1
                 └── VM khách 2 ─ mạng riêng ─ MySQL khách 2
```
- **Web khách** = mã hiện tại, thêm trang Gói dịch vụ. Cấu hình lấy từ tệp môi trường ngoài mã nguồn; tệp tải lên, sao lưu, xuất Excel nằm ngoài thư mục phiên bản.
- **Web quản trị** nằm ở `control/`, database riêng, không bao giờ có trong gói phát hành cho khách.
- **Trạng thái gói và hóa đơn chỉ lưu ở web quản trị**, vì khách phục hồi được database của mình nên có thể sửa bản lưu tại chỗ.
- VM quản trị gọi Azure bằng managed identity, chỉ có quyền trong một resource group chứa khách. Không lưu khóa Azure.
- MySQL không mở ra Internet: mỗi khách một mạng ảo riêng.
- Không mở SSH. Lệnh trên VM chạy qua Azure Run Command.
- Thay đổi database là các tệp migration đánh số, chạy đúng một lần trên mỗi khách.

## Tiền
- Gói = tổng giá tháng của mức VM + mức database + dung lượng database. Bảng giá sửa được; giá nạp sẵn là **giá mẫu**.
- Nâng cấp giữa kỳ: (giá mới − giá cũ) × số ngày còn lại / 30, làm tròn lên 1.000đ.
- Hóa đơn có mã VietQR (tạo tại chỗ, không gửi dữ liệu cho bên thứ ba). Người vận hành bấm "Đã nhận tiền" → vào hàng đợi nâng cấp.
- Bấm hai lần không nâng cấp hai lần. Azure lỗi thì hóa đơn vẫn là đã trả và tác vụ chạy lại được.

## An toàn dữ liệu
- Khách mới có database trống; không bao giờ tự nạp dữ liệu Song Ka.
- Bỏ "tải cả dự án .zip" và "đóng gói dữ liệu" trong môi trường SaaS.
- Không đưa lên GitHub: dữ liệu đóng gói, tệp nộp bài, tài khoản thử, tài liệu trong `.a/`.
- Mật khẩu database do trang quản trị sinh, truyền dạng tham số bảo mật, không lưu lại. Mật khẩu quản trị đầu tiên của khách hiện đúng một lần.

## Giới hạn đã biết
Đổi mức CPU/RAM làm gián đoạn ngắn. Dung lượng MySQL chỉ tăng. Máy phát triển không có Docker/Azure CLI nên tương thích MySQL 8.4 được chứng minh ở GitHub Actions, còn triển khai Azure chỉ kiểm chứng được khi chạy thật.
