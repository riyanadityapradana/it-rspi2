-- IR-44: instalasi pertama pada 192.168.1.108 / it-rspi.
-- Jalankan melalui install_indikator_mutu.php --apply agar semua nama tabel
-- diperiksa sebelum DDL pertama. DDL melakukan implicit commit.
-- Kolom mengikuti spesifikasi IR-44; InnoDB ditetapkan eksplisit.
-- CHECK mengikuti nilai ENUM agar nilai kosong hasil konversi ENUM tidak valid
-- tetap ditolak ketika koneksi tidak menggunakan STRICT_TRANS_TABLES.
USE `it-rspi`;

CREATE TABLE master_petugas (
    id_petugas INT AUTO_INCREMENT PRIMARY KEY,
    nip VARCHAR(50) NOT NULL,
    nama_lengkap VARCHAR(150) NOT NULL,
    jabatan ENUM('PIC Data', 'Pengumpul Data', 'Kepala Unit IT') NOT NULL,
    CONSTRAINT chk_master_petugas_jabatan CHECK (jabatan IN ('PIC Data', 'Pengumpul Data', 'Kepala Unit IT'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE master_indikator (
    id_indikator INT AUTO_INCREMENT PRIMARY KEY,
    nama_indikator VARCHAR(255) NOT NULL,
    unit_id VARCHAR(50) NOT NULL,
    deskripsi_num TEXT,
    deskripsi_denum TEXT,
    target_operator ENUM('<', '<=', '=', '>=', '>') NOT NULL,
    target_nilai DECIMAL(5,2) NOT NULL,
    status_aktif BOOLEAN DEFAULT TRUE,
    CONSTRAINT chk_master_indikator_operator CHECK (target_operator IN ('<', '<=', '=', '>=', '>'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE rekap_mutu_harian (
    id_rekap INT AUTO_INCREMENT PRIMARY KEY,
    id_indikator INT NOT NULL,
    tanggal DATE NOT NULL,
    num INT DEFAULT 0,
    denum INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_harian (id_indikator, tanggal),
    FOREIGN KEY (id_indikator) REFERENCES master_indikator(id_indikator)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE rekap_mutu_bulanan (
    id_rekap_bulanan INT AUTO_INCREMENT PRIMARY KEY,
    id_indikator INT NOT NULL,
    periode_bulan INT(2) NOT NULL,
    periode_tahun INT(4) NOT NULL,
    total_num INT NOT NULL,
    total_denum INT NOT NULL,
    capaian_persen DECIMAL(5,2) NOT NULL,
    status_tercapai ENUM('Tercapai', 'Tidak Tercapai') NOT NULL,
    analisis_masalah TEXT,
    tindak_lanjut TEXT,
    tanggal_laporan DATE,
    id_pengumpul_data INT,
    id_pic INT,
    id_kepala_unit INT,
    FOREIGN KEY (id_indikator) REFERENCES master_indikator(id_indikator),
    FOREIGN KEY (id_pengumpul_data) REFERENCES master_petugas(id_petugas),
    FOREIGN KEY (id_pic) REFERENCES master_petugas(id_petugas),
    FOREIGN KEY (id_kepala_unit) REFERENCES master_petugas(id_petugas),
    UNIQUE KEY unique_bulanan (id_indikator, periode_bulan, periode_tahun),
    CONSTRAINT chk_rekap_mutu_bulanan_status CHECK (status_tercapai IN ('Tercapai', 'Tidak Tercapai'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
