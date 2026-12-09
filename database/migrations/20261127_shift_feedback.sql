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

CREATE TABLE IF NOT EXISTS danh_gia_hoa_don (
    hoa_don_id INT PRIMARY KEY,
    user_id INT NOT NULL,
    so_sao TINYINT UNSIGNED NOT NULL CHECK (so_sao BETWEEN 1 AND 5),
    ngay_tao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (hoa_don_id) REFERENCES hoa_don(id),
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

