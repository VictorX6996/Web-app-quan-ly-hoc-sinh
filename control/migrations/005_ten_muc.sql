-- Tên mức cấu hình trùng với tên 3 gói: Cơ bản, Tiêu chuẩn, Cao cấp.
-- Hai mức máy web không thuộc gói nào thì ngừng bán (khách đang dùng vẫn tính giá như cũ; bật lại ở Bảng giá).
UPDATE muc_gia SET ten = 'Cơ bản'     WHERE ma IN ('Standard_B2ats_v2', 'Standard_B1ms');
UPDATE muc_gia SET ten = 'Tiêu chuẩn' WHERE ma IN ('Standard_B2als_v2', 'Standard_B2s');
UPDATE muc_gia SET ten = 'Cao cấp'    WHERE ma IN ('Standard_B4as_v2', 'Standard_B2ms');
UPDATE muc_gia SET dang_ban = 0 WHERE ma IN ('Standard_B1s', 'Standard_B2as_v2');
