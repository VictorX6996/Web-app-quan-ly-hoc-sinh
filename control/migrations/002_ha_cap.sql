-- Thêm loại tác vụ hạ cấp tài nguyên
ALTER TABLE tac_vu MODIFY loai ENUM('tao','nang_cap','tam_khoa','mo_lai','cap_nhat','ha_cap') NOT NULL;
