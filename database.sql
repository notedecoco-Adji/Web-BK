-- ==========================================================
-- DATABASE SISTEM INFORMASI BIMBINGAN KONSELING (SIBK)
-- ==========================================================
CREATE DATABASE IF NOT EXISTS db_bimbingan_konseling CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_bimbingan_konseling;

-- 1. Tabel Users
CREATE TABLE IF NOT EXISTS users (
    id_user INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    nama_lengkap VARCHAR(100) NOT NULL,
    role ENUM('super_admin', 'admin', 'wali_kelas', 'siswa') NOT NULL,
    status ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Tabel Kelas
CREATE TABLE IF NOT EXISTS kelas (
    id_kelas INT AUTO_INCREMENT PRIMARY KEY,
    nama_kelas VARCHAR(30) NOT NULL,
    tahun_ajaran VARCHAR(9) NOT NULL,
    id_wali_kelas INT DEFAULT NULL,
    FOREIGN KEY (id_wali_kelas) REFERENCES users(id_user) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 3. Tabel Siswa
CREATE TABLE IF NOT EXISTS siswa (
    id_siswa INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT UNIQUE DEFAULT NULL,
    id_kelas INT NOT NULL,
    nis VARCHAR(20) NOT NULL UNIQUE,
    nama_siswa VARCHAR(100) NOT NULL,
    jenis_kelamin ENUM('L', 'P') NOT NULL DEFAULT 'L',
    nama_orang_tua VARCHAR(100) NOT NULL DEFAULT '-',
    no_hp_orang_tua VARCHAR(15) NOT NULL DEFAULT '-',
    alamat TEXT,
    total_poin INT NOT NULL DEFAULT 100,
    FOREIGN KEY (id_user) REFERENCES users(id_user) ON DELETE SET NULL,
    FOREIGN KEY (id_kelas) REFERENCES kelas(id_kelas) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. Tabel Jenis Poin
CREATE TABLE IF NOT EXISTS jenis_poin (
    id_jenis_poin INT AUTO_INCREMENT PRIMARY KEY,
    jenis ENUM('pelanggaran', 'prestasi') NOT NULL,
    keterangan TEXT NOT NULL,
    poin INT NOT NULL
) ENGINE=InnoDB;

-- 5. Tabel Catatan Poin
CREATE TABLE IF NOT EXISTS catatan_poin (
    id_catatan INT AUTO_INCREMENT PRIMARY KEY,
    id_siswa INT NOT NULL,
    id_jenis_poin INT NOT NULL,
    id_user INT NOT NULL,
    tanggal DATE NOT NULL,
    keterangan TEXT NOT NULL,
    poin INT NOT NULL,
    jenis_sanksi VARCHAR(100) DEFAULT NULL,
    status_sanksi ENUM('berjalan', 'selesai') DEFAULT NULL,
    FOREIGN KEY (id_siswa) REFERENCES siswa(id_siswa) ON DELETE CASCADE,
    FOREIGN KEY (id_jenis_poin) REFERENCES jenis_poin(id_jenis_poin) ON DELETE CASCADE,
    FOREIGN KEY (id_user) REFERENCES users(id_user) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 6. Tabel Konseling
CREATE TABLE IF NOT EXISTS konseling (
    id_konseling INT AUTO_INCREMENT PRIMARY KEY,
    id_siswa INT NOT NULL,
    id_user INT DEFAULT NULL,
    topik VARCHAR(150) NOT NULL,
    tanggal_pengajuan DATE NOT NULL,
    tanggal_jadwal DATE DEFAULT NULL,
    jam_jadwal TIME DEFAULT NULL,
    status ENUM('menunggu', 'disetujui', 'ditolak', 'selesai') NOT NULL DEFAULT 'menunggu',
    catatan_bk TEXT,
    FOREIGN KEY (id_siswa) REFERENCES siswa(id_siswa) ON DELETE CASCADE,
    FOREIGN KEY (id_user) REFERENCES users(id_user) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ==========================================================
-- SEED DATA AWAL (Semua akun contoh menggunakan password: password)
-- ==========================================================
INSERT IGNORE INTO users (id_user, username, password, nama_lengkap, role, status) VALUES
(1, 'superadmin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Super Administrator', 'super_admin', 'aktif'),
(2, 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Ibu Ratna, S.Pd.', 'admin', 'aktif'),
(3, 'wali', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Bpk. Hendra, M.Pd.', 'wali_kelas', 'aktif'),
(4, 'siswa', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Bunga Lestari', 'siswa', 'aktif'),
(5, 'cahyo', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Cahyo Pratama', 'siswa', 'aktif');

INSERT IGNORE INTO kelas (id_kelas, nama_kelas, tahun_ajaran, id_wali_kelas) VALUES
(1, 'X IPA 1', '2026/2027', 3),
(2, 'X IPS 2', '2026/2027', NULL),
(3, 'XI PPLG 1', '2026/2027', NULL);

INSERT IGNORE INTO siswa (id_siswa, id_user, id_kelas, nis, nama_siswa, jenis_kelamin, nama_orang_tua, no_hp_orang_tua, alamat, total_poin) VALUES
(1, NULL, 1, '2024001', 'Ahmad Fauzi', 'L', 'Bpk. Sulaiman', '081234567801', 'Jl. Merdeka No. 10, Depok', 100),
(2, 4, 1, '2024002', 'Bunga Lestari', 'P', 'Ibu Sari Indah', '081234567802', 'Jl. Melati No. 4, Depok', 110),
(3, 5, 1, '2024003', 'Cahyo Pratama', 'L', 'Bpk. Darmanto', '081234567803', 'Jl. Kenanga No. 12, Depok', 45),
(4, NULL, 1, '2024004', 'Dewi Anggraini', 'P', 'Bpk. Rahmat', '081234567804', 'Jl. Mawar No. 8, Depok', 85),
(5, NULL, 2, '2024005', 'Eko Saputra', 'L', 'Ibu Yanti', '081234567805', 'Jl. Anggrek No. 3, Depok', 35);

INSERT IGNORE INTO jenis_poin (id_jenis_poin, jenis, keterangan, poin) VALUES
(1, 'pelanggaran', 'Terlambat masuk kelas', 5),
(2, 'pelanggaran', 'Tidak memakai seragam lengkap', 5),
(3, 'pelanggaran', 'Tidak mengerjakan tugas piket kelas', 5),
(4, 'pelanggaran', 'Terlambat 3x berturut-turut', 15),
(5, 'pelanggaran', 'Membolos jam pelajaran', 25),
(6, 'pelanggaran', 'Merokok / membawa barang terlarang di sekolah', 40),
(7, 'prestasi', 'Ketua panitia kegiatan sekolah', 5),
(8, 'prestasi', 'Juara 2 Lomba Cerdas Cermat Tingkat Kota', 15),
(9, 'prestasi', 'Juara 1 Lomba Kompetensi Siswa (LKS)', 25);

INSERT IGNORE INTO catatan_poin (id_catatan, id_siswa, id_jenis_poin, id_user, tanggal, keterangan, poin, jenis_sanksi, status_sanksi) VALUES
(1, 2, 8, 2, '2026-10-10', 'Juara 2 Lomba Cerdas Cermat', 15, NULL, NULL),
(2, 2, 1, 2, '2026-10-03', 'Terlambat masuk jam pertama 15 menit', -5, 'Teguran Lisan', 'selesai'),
(3, 3, 5, 2, '2026-10-12', 'Membolos saat jam pelajaran produktif', -25, 'Surat Peringatan 1 (SP 1)', 'berjalan'),
(4, 3, 4, 2, '2026-10-05', 'Terlambat 3x dalam satu minggu', -15, 'Panggilan Orang Tua', 'berjalan'),
(5, 3, 2, 2, '2026-09-28', 'Tidak memakai atribut dasi dan topi upacara', -5, 'Membersihkan Halaman', 'selesai'),
(6, 4, 4, 2, '2026-10-08', 'Terlambat masuk kelas', -15, 'Teguran Tertulis', 'selesai'),
(7, 5, 6, 2, '2026-10-11', 'Pelanggaran tata tertib berat', -40, 'Surat Peringatan 2 (SP 2)', 'berjalan'),
(8, 5, 5, 2, '2026-10-01', 'Tidak mengikuti pelajaran tanpa keterangan', -25, 'Surat Peringatan 1 (SP 1)', 'berjalan');

INSERT IGNORE INTO konseling (id_konseling, id_siswa, id_user, topik, tanggal_pengajuan, tanggal_jadwal, jam_jadwal, status, catatan_bk) VALUES
(1, 2, 2, 'Belajar - Konsultasi persiapan lomba dan manajemen waktu', '2026-10-12', '2026-10-15', '10:00:00', 'selesai', 'Siswa sudah diberikan jadwal belajar terstruktur.'),
(2, 3, NULL, 'Pribadi - Pembinaan kedisiplinan dan kendala kehadiran', '2026-10-16', NULL, NULL, 'menunggu', NULL),
(3, 4, 2, 'Karir - Konsultasi pemilihan jurusan kuliah / kerja', '2026-10-14', '2026-10-20', '13:30:00', 'disetujui', 'Silakan hadir di ruang BK sesuai jadwal.');
