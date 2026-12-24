# Triển khai Song Ka SaaS lên Azure

## Hệ thống gồm những gì

```
GitHub ── push main ──> GitHub Actions ──> kho gói riêng tư (Blob)
                              │
                              v
                    rg-songka-quantri: vm-quantri (web quản trị, worker, database quản trị)
                              │  tạo, nâng cấp, tắt, cập nhật
                              v
                    rg-songka-khach
                      khách 1: vm-<mã> + MySQL songka-<mã>-… (mạng riêng)
                      khách 2: vm-<mã> + MySQL songka-<mã>-… (mạng riêng)
```

Mỗi khách có máy ảo, database, mạng và địa chỉ web riêng. Nâng cấp hay hỏng ở khách này không đụng tới khách kia.

## Trước khi bắt đầu

- Azure CLI, đã `az login`. Lần đầu triển khai tệp `.bicep`, Azure CLI tự tải công cụ Bicep của Microsoft.
- Quyền Owner trên subscription (Azure for Students có sẵn) và quyền vào phần Settings của kho GitHub.
- Tiền: máy ảo và MySQL tính tiền theo giờ **ngay khi được tạo**. Xem giá ở <https://azure.microsoft.com/pricing/calculator/>, và đặt cảnh báo ở Azure Portal → Cost Management → Budgets.

Xem khu vực và mức máy dùng được (chỉ đọc):

```powershell
powershell -ExecutionPolicy Bypass -File infra\kiemtra.ps1
```

## Bước 1. Tạo nền tảng

Bật các dịch vụ Azure cần dùng (miễn phí, làm một lần cho mỗi subscription):

```powershell
'Compute','Network','Storage','DBforMySQL','ManagedIdentity','Insights' | ForEach-Object { az provider register -n "Microsoft.$_" }
```

Tạo khóa SSH. Azure bắt buộc có, nhưng cổng SSH không mở:

```powershell
ssh-keygen -t rsa -b 3072 -f "$env:USERPROFILE\.ssh\songka" -N '""'
```

Xem trước những gì sẽ được tạo. Azure CLI hỏi `matKhauQuanTri` (ít nhất 12 ký tự, là mật khẩu đăng nhập web quản trị), gõ không hiện chữ:

```powershell
az deployment sub what-if -l malaysiawest -f infra/nentang.bicep --parameters khoGithub=TamPhamNang/WEB-SONGKAEDU khoaSsh=@$env:USERPROFILE\.ssh\songka.pub nganHangBin=<BIN 6 số> nganHangStk=<số tài khoản> nganHangTen="<TÊN CHỦ TÀI KHOẢN>"
```

Đúng ý thì chạy lại, đổi `what-if` thành `create -n songka-nentang`. Mất khoảng 10 phút. Xem kết quả:

```powershell
az deployment sub show -n songka-nentang --query properties.outputs
```

Muốn đặt máy quản trị ở khu vực khác, thêm `khuVuc=<khu vực>`.

## Bước 2. Nối GitHub

Trong kho GitHub:

1. **Settings → Environments → New environment**, đặt tên `production`. Ở *Deployment branches*, chỉ cho `main`. Nên thêm *Required reviewers* nếu muốn duyệt tay trước mỗi lần phát hành.
2. **Settings → Secrets and variables → Actions → Variables**, thêm 4 biến lấy từ kết quả bước 1: `AZURE_CLIENT_ID`, `AZURE_TENANT_ID`, `AZURE_SUBSCRIPTION_ID`, `AZURE_KHO`. Đây không phải mật khẩu: GitHub đăng nhập Azure bằng danh tính OIDC, không lưu mật khẩu ở đâu cả.
3. Đưa mã lên nhánh `main`. Actions chạy test trên MySQL 8.4 và MariaDB, đóng gói, cập nhật máy quản trị rồi lần lượt từng khách.

Lần chạy đầu xong thì mở địa chỉ `diaChiQuanTri`, đăng nhập bằng tài khoản `quantri`. Vào **Bảng giá** sửa giá mẫu trước khi bán.

Nếu bước `azure/login` báo `No matching federated identity record`, so dòng `subject` in trong lỗi với tham số `githubSubject`, rồi chạy lại bước 1 kèm `githubSubject=<dòng đó>`.

## Bước 3. Tạo khách

Web quản trị → **Khách hàng → Tạo khách mới**. Ghi lại mật khẩu tạm (chỉ hiện một lần). Khoảng 15–20 phút sau trạng thái chuyển sang **Hoạt động**.

Đưa dữ liệu Song Ka đang có vào khách đầu tiên:

1. Trên máy đang chạy XAMPP: trang **Sao lưu** → tạo bản sao lưu → tải tệp `.sql`.
2. Trên web của khách: đăng nhập `admin`, đổi mật khẩu, trang **Sao lưu** → phục hồi từ tệp vừa tải. Tài khoản sau đó là các tài khoản trong bản sao lưu.

## Dùng hằng ngày

| Việc | Cách làm |
|---|---|
| Khách nâng RAM/CPU/dung lượng | Khách vào **Gói dịch vụ** → chọn mức → quét QR. Bạn thấy tiền về thì vào **Hóa đơn** → **Đã nhận tiền**; hệ thống tự nâng cấp |
| Ra phiên bản mới | Đưa mã lên `main`. Mỗi khách được sao lưu, cập nhật, kiểm tra; lỗi thì tự quay lại bản cũ và dừng, khách sau không bị đụng tới |
| Đổi cấu trúc database | Thêm tệp `database/migrations/002_ten.sql` (số tăng dần), không sửa tệp cũ |
| Khách không trả tiền | **Khách hàng → Tạm khóa**. Dữ liệu còn nguyên, bấm **Mở lại** khi cần |

Tăng dung lượng database không giảm lại được (giới hạn của Azure). Nâng CPU/RAM làm web hoặc database của khách đó gián đoạn vài phút.

## Tắt để đỡ tốn tiền

- Từng khách: **Tạm khóa** trong web quản trị (tắt máy ảo và MySQL).
- Máy quản trị: `az vm deallocate -g rg-songka-quantri -n vm-quantri`, bật lại bằng `az vm start -g rg-songka-quantri -n vm-quantri`.
- Khi đã tắt vẫn tính tiền ổ đĩa, dung lượng database và địa chỉ IP tĩnh. MySQL bị Azure **tự bật lại sau 30 ngày**.
- Bỏ hẳn: xóa nhóm `rg-songka-khach` và `rg-songka-quantri` trên Azure Portal. **Mất toàn bộ dữ liệu của mọi khách, không lấy lại được.** Tải bản sao lưu trước.

## Khi có lỗi

- Khách kẹt ở **Đang tạo**/**Lỗi**: xem mục Tác vụ của khách; nhật ký cài đặt trên máy ở `/var/lib/waagent/custom-script/download/`. Sửa xong bấm **Tạo lại**.
- Chưa có HTTPS: máy tự thử xin chứng chỉ lại mỗi giờ, nhật ký `/var/log/songka-https.log`.
- Chạy lệnh trên máy khách: Azure Portal → máy ảo → **Run command**.
- Báo hết vCPU: Azure for Students giới hạn theo từng khu vực; tạo khách mới ở khu vực khác.
