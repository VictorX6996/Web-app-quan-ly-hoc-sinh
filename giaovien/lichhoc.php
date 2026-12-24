<?php
// Trang "Đổi lịch & học bù" đã gộp vào Lịch dạy (xếp buổi bù ở bảng Lớp của tôi). Giữ để đường dẫn cũ không bị lỗi.
require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('giaovien');
// Chuyển về trang Lịch dạy, mở sẵn phần xếp buổi bù nếu có lớp
$lop = get_int('lop');
redirect('giaovien/index.php' . ($lop ? '?bu=' . $lop . '#bu' : ''));
