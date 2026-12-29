-- Yêu cầu đăng ký gửi từ trang giới thiệu. Người vận hành xem rồi mới tạo máy.
CREATE TABLE dang_ky (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ten         VARCHAR(100) NOT NULL,
  dien_thoai  VARCHAR(20)  NOT NULL,
  email       VARCHAR(120) NULL,
  khu_vuc     VARCHAR(40)  NOT NULL,
  goi         VARCHAR(20)  NOT NULL,
  trang_thai  ENUM('moi','da_tao','bo') NOT NULL DEFAULT 'moi',
  ip          VARCHAR(45)  NULL,
  tao_luc     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_dk (trang_thai, tao_luc)
) ENGINE=InnoDB;
