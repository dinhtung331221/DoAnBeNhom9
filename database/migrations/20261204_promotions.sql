ALTER TABLE khuyen_mai
    ADD COLUMN IF NOT EXISTS gio_bat_dau TIME DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS gio_ket_thuc TIME DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS gioi_han_moi_khach INT DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS so_luong_toi_thieu INT NOT NULL DEFAULT 0;

ALTER TABLE hoa_don_khuyen_mai
    ADD COLUMN IF NOT EXISTS nguoi_su_dung INT DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS quy_tac_snapshot TEXT DEFAULT NULL,
    ADD INDEX IF NOT EXISTS idx_khuyen_mai_khach (khuyen_mai_id, nguoi_su_dung);
