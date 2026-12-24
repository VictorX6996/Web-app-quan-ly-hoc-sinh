-- Cơ sở dữ liệu của web quản trị SaaS.

CREATE TABLE quan_tri (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ten_dang_nhap   VARCHAR(50)  NOT NULL UNIQUE,
  mat_khau        VARCHAR(255) NOT NULL,
  so_lan_sai      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  tam_khoa_den    DATETIME NULL,
  tao_luc         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Bảng giá: vm = máy chạy web, db = máy MySQL, luu_tru = dung lượng database
CREATE TABLE muc_gia (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  loai        ENUM('vm','db','luu_tru') NOT NULL,
  ma          VARCHAR(40)  NOT NULL,
  ten         VARCHAR(80)  NOT NULL,
  vcpu        SMALLINT UNSIGNED NULL,
  ram_gb      DECIMAL(5,1) NULL,
  gb          INT UNSIGNED NULL,
  gia_thang   INT UNSIGNED NOT NULL,
  thu_tu      SMALLINT UNSIGNED NOT NULL,
  dang_ban    TINYINT(1)   NOT NULL DEFAULT 1,
  UNIQUE KEY uq_muc (loai, ma)
) ENGINE=InnoDB;

CREATE TABLE khach (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ma           VARCHAR(20)  NOT NULL UNIQUE,
  ten          VARCHAR(100) NOT NULL,
  email        VARCHAR(120) NULL,
  khu_vuc      VARCHAR(40)  NOT NULL,
  vm_ma        VARCHAR(40)  NOT NULL,
  db_ma        VARCHAR(40)  NOT NULL,
  luu_tru_ma   VARCHAR(40)  NOT NULL,
  trang_thai   ENUM('dang_tao','hoat_dong','tam_khoa','loi') NOT NULL DEFAULT 'dang_tao',
  token_bam    CHAR(64)     NOT NULL UNIQUE,
  url          VARCHAR(255) NULL,
  phien_ban    VARCHAR(40)  NULL,
  csdl         INT UNSIGNED NULL,
  dia_dung     BIGINT UNSIGNED NULL,
  dia_tong     BIGINT UNSIGNED NULL,
  nhip_cuoi    DATETIME     NULL,
  ky_tu        DATE         NOT NULL,
  ky_den       DATE         NOT NULL,
  tao_luc      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE hoa_don (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  so             VARCHAR(20)  NULL UNIQUE,
  khach_id       INT UNSIGNED NOT NULL,
  loai           ENUM('hang_thang','nang_cap') NOT NULL,
  muc_loai       ENUM('vm','db','luu_tru') NULL,
  muc_ma         VARCHAR(40)  NULL,
  mo_ta          VARCHAR(255) NOT NULL,
  so_tien        INT UNSIGNED NOT NULL,
  ky_tu          DATE NULL,
  ky_den         DATE NULL,
  trang_thai     ENUM('cho_tt','da_tt','da_huy') NOT NULL DEFAULT 'cho_tt',
  tao_luc        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  tra_luc        DATETIME NULL,
  xac_nhan_boi   INT UNSIGNED NULL,
  UNIQUE KEY uq_hd_ky (khach_id, loai, ky_tu),
  FOREIGN KEY (khach_id) REFERENCES khach(id),
  FOREIGN KEY (xac_nhan_boi) REFERENCES quan_tri(id)
) ENGINE=InnoDB;

CREATE TABLE tac_vu (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  khach_id      INT UNSIGNED NOT NULL,
  loai          ENUM('tao','nang_cap','tam_khoa','mo_lai','cap_nhat') NOT NULL,
  du_lieu       TEXT NOT NULL,
  hoa_don_id    INT UNSIGNED NULL UNIQUE,
  trang_thai    ENUM('cho','dang_chay','xong','loi') NOT NULL DEFAULT 'cho',
  thao_tac      TEXT NULL,
  lan_thu       TINYINT UNSIGNED NOT NULL DEFAULT 0,
  thu_lai_luc   DATETIME NULL,
  loi           TEXT NULL,
  tao_luc       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  bat_dau       DATETIME NULL,
  xong_luc      DATETIME NULL,
  FOREIGN KEY (khach_id) REFERENCES khach(id),
  FOREIGN KEY (hoa_don_id) REFERENCES hoa_don(id),
  INDEX idx_tv (trang_thai, khach_id)
) ENGINE=InnoDB;

-- Số liệu sử dụng (phần trăm); NULL = chưa đo được
CREATE TABLE so_lieu (
  khach_id     INT UNSIGNED NOT NULL,
  luc          DATETIME NOT NULL,
  vm_cpu       DECIMAL(5,1) NULL,
  vm_ram       DECIMAL(5,1) NULL,
  vm_dia       DECIMAL(5,1) NULL,
  db_cpu       DECIMAL(5,1) NULL,
  db_ram       DECIMAL(5,1) NULL,
  db_luu_tru   DECIMAL(5,1) NULL,
  PRIMARY KEY (khach_id, luc),
  FOREIGN KEY (khach_id) REFERENCES khach(id)
) ENGINE=InnoDB;

CREATE TABLE phien_ban (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ma            VARCHAR(40) NOT NULL UNIQUE,
  trang_thai    ENUM('dang_phat_hanh','xong','loi') NOT NULL DEFAULT 'dang_phat_hanh',
  ghi_chu       VARCHAR(255) NULL,
  tao_luc       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  xong_luc      DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE nhat_ky (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quan_tri_id   INT UNSIGNED NULL,
  hanh_dong     VARCHAR(80)  NOT NULL,
  doi_tuong     VARCHAR(120) NULL,
  chi_tiet      VARCHAR(500) NULL,
  ip            VARCHAR(45)  NULL,
  luc           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- GIÁ MẪU (đồng/tháng): sửa ở trang Bảng giá trước khi bán thật
INSERT INTO muc_gia (loai, ma, ten, vcpu, ram_gb, gb, gia_thang, thu_tu) VALUES
 ('vm', 'Standard_B1s',      'Web nhỏ nhất',   1, 1,  NULL,  250000, 1),
 ('vm', 'Standard_B2ats_v2', 'Web cơ bản',     2, 1,  NULL,  300000, 2),
 ('vm', 'Standard_B2als_v2', 'Web tiêu chuẩn', 2, 4,  NULL,  900000, 3),
 ('vm', 'Standard_B2as_v2',  'Web nâng cao',   2, 8,  NULL, 1700000, 4),
 ('vm', 'Standard_B4as_v2',  'Web cao cấp',    4, 16, NULL, 3400000, 5),
 ('db', 'Standard_B1ms',     'Database cơ bản',     1, 2, NULL,  500000, 1),
 ('db', 'Standard_B2s',      'Database tiêu chuẩn', 2, 4, NULL, 1500000, 2),
 ('db', 'Standard_B2ms',     'Database nâng cao',   2, 8, NULL, 3000000, 3),
 ('luu_tru', 'gb20',  '20 GB',  NULL, NULL,  20,  100000, 1),
 ('luu_tru', 'gb32',  '32 GB',  NULL, NULL,  32,  150000, 2),
 ('luu_tru', 'gb64',  '64 GB',  NULL, NULL,  64,  300000, 3),
 ('luu_tru', 'gb128', '128 GB', NULL, NULL, 128,  600000, 4);
