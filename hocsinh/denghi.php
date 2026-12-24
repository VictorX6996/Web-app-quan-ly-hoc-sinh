<?php
// Mục "Gửi đề nghị" của học sinh đã bỏ: chuyển lớp / ngừng học / bảo lưu do quản trị viên làm trực tiếp.
// Giữ để đường dẫn cũ không bị lỗi.
require dirname(__DIR__) . '/includes/bootstrap.php';
require_role('hocsinh');
// Chuyển về trang Tổng quan
redirect('hocsinh/index.php');
