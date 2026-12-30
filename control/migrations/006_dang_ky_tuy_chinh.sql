-- Đăng ký cấu hình tùy chỉnh: lưu ba mức khách chọn (đăng ký theo gói để trống).
ALTER TABLE dang_ky
  ADD vm_ma      VARCHAR(40) NULL AFTER goi,
  ADD db_ma      VARCHAR(40) NULL AFTER vm_ma,
  ADD luu_tru_ma VARCHAR(40) NULL AFTER db_ma;
