USE qr_table_ordering_db;

-- Product costs and order item cost snapshots.
ALTER TABLE san_pham_size
    ADD COLUMN IF NOT EXISTS gia_von DECIMAL(12,0) DEFAULT NULL;

ALTER TABLE chi_tiet_don_hang
    ADD COLUMN IF NOT EXISTS gia_von_snapshot DECIMAL(12,0) DEFAULT NULL;

-- Cashier shifts.
CREATE TABLE IF NOT EXISTS ca_thu_ngan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nguoi_mo INT NOT NULL,
    nguoi_dong INT DEFAULT NULL,
    bat_dau DATETIME NOT NULL,
    ket_thuc DATETIME DEFAULT NULL,
    dang_mo TINYINT DEFAULT 1 UNIQUE,
    tien_dau_ca DECIMAL(12,0) NOT NULL,
    tu_giao_dich INT NOT NULL,
    tien_dem DECIMAL(12,0) DEFAULT NULL,
    tong_tien_mat DECIMAL(18,0) DEFAULT NULL,
    tong_chuyen_khoan DECIMAL(18,0) DEFAULT NULL,
    tong_phuong_thuc_khac DECIMAL(18,0) DEFAULT NULL,
    tong_hoan DECIMAL(18,0) DEFAULT NULL,
    hoan_tien_mat DECIMAL(18,0) DEFAULT NULL,
    tong_cho_thu DECIMAL(18,0) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Invoice ratings and comments.
CREATE TABLE IF NOT EXISTS danh_gia_hoa_don (
    hoa_don_id INT PRIMARY KEY,
    user_id INT NOT NULL,
    so_sao TINYINT UNSIGNED NOT NULL CHECK (so_sao BETWEEN 1 AND 5),
    ngay_tao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (hoa_don_id) REFERENCES hoa_don(id),
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE danh_gia_hoa_don
    MODIFY COLUMN user_id INT DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS nhan_xet VARCHAR(500) DEFAULT NULL AFTER so_sao;

-- Promotion eligibility and invoice rule snapshots.
ALTER TABLE khuyen_mai
    ADD COLUMN IF NOT EXISTS gio_bat_dau TIME DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS gio_ket_thuc TIME DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS gioi_han_moi_khach INT DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS so_luong_toi_thieu INT NOT NULL DEFAULT 0;

ALTER TABLE hoa_don_khuyen_mai
    ADD COLUMN IF NOT EXISTS nguoi_su_dung INT DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS quy_tac_snapshot TEXT DEFAULT NULL,
    ADD INDEX IF NOT EXISTS idx_khuyen_mai_khach (khuyen_mai_id, nguoi_su_dung);
