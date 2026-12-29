-- Quá hạn thì tự tạm khóa; ngừng thuê thì xóa máy và database sau một thời gian (hồ sơ và hóa đơn vẫn giữ)
ALTER TABLE khach
  MODIFY trang_thai ENUM('dang_tao','hoat_dong','tam_khoa','loi','da_xoa') NOT NULL DEFAULT 'dang_tao',
  ADD ly_do_khoa ENUM('qua_han') NULL,
  ADD mo_lai_luc DATETIME NULL,
  ADD ngung_luc  DATETIME NULL;
ALTER TABLE tac_vu MODIFY loai ENUM('tao','nang_cap','tam_khoa','mo_lai','cap_nhat','ha_cap','xoa') NOT NULL;
