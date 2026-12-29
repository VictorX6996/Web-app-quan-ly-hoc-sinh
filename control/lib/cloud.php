<?php
// Lớp gọi hạ tầng. Mỗi thao tác trả về mã thao tác để hỏi tiến độ bằng poll(), hoặc null khi đã xong ngay.

/** Lỗi tạm thời (quá tải, tài nguyên đang bận): tác vụ được tự thử lại. */
final class CloudRetry extends RuntimeException {}

interface Cloud
{
    /** Địa chỉ web của khách (biết trước khi tạo). */
    public function url(array $khach): string;
    /** $secrets: token, db_admin_pass, db_app_pass, admin_hash – không được lưu hay ghi nhật ký. */
    public function create(array $khach, array $secrets): ?string;
    public function resizeVm(array $khach, string $ma): ?string;
    public function resizeDb(array $khach, string $ma): ?string;
    public function growStorage(array $khach, int $gb): ?string;
    public function suspend(array $khach): ?string;
    public function resume(array $khach): ?string;
    /** Xóa hẳn máy, database và mạng của khách: không lấy lại được. */
    public function destroy(array $khach): ?string;
    public function deploy(array $khach, string $phienBan): ?string;
    /** true: xong; false: đang chạy; ném ngoại lệ: hỏng. */
    public function poll(string $op): bool;
    /** vm_cpu, vm_ram, db_cpu, db_ram, db_luu_tru: phần trăm, null khi chưa đo được. */
    public function metrics(array $khach): array;
    /** Lý do không nâng được lên mức này (hết hạn mức, mức không có ở khu vực), hoặc null. */
    public function capacity(array $khach, string $loai, string $ma): ?string;
}

/** Đám mây theo cấu hình. */
function cloud(): Cloud
{
    static $c = null;
    if ($c) return $c;
    if (CLOUD === 'azure') { require_once __DIR__ . '/cloud_azure.php'; return $c = AzureCloud::fromEnv(); }
    if (CLOUD === 'local') { require_once __DIR__ . '/cloud_local.php'; return $c = new LocalCloud(); }
    throw new RuntimeException('CLOUD phải là azure hoặc local.');
}
