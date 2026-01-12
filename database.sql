-- =====================================================
-- COMPLETE DATABASE EXPORT - Sistem Absensi GPS ICONNET
-- =====================================================
-- This file contains complete database schema + sample data
-- Ready for production deployment

-- Create database
CREATE DATABASE IF NOT EXISTS absensi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE absensi;

-- =====================================================
-- TABLE STRUCTURES
-- =====================================================

-- Tabel users (consolidated - semua data user dalam satu tabel)
DROP TABLE IF EXISTS users;
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    plainpassword VARCHAR(100) NOT NULL,
    nama_lengkap VARCHAR(100) NOT NULL,
    role ENUM('admin', 'pembimbing', 'magang') DEFAULT 'magang',
    -- Fields untuk role magang
    universitas VARCHAR(100) DEFAULT NULL,
    jurusan VARCHAR(100) DEFAULT NULL,
    periode_mulai DATE DEFAULT NULL,
    periode_selesai DATE DEFAULT NULL,
    pembimbing_id INT DEFAULT NULL, -- Foreign key ke pembimbing
    -- Fields untuk role admin/pembimbing
    nip VARCHAR(50) DEFAULT NULL,
    divisi VARCHAR(100) DEFAULT NULL,
    jabatan VARCHAR(100) DEFAULT NULL,
    no_telepon VARCHAR(20) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (pembimbing_id) REFERENCES users(id) ON DELETE SET NULL
);

-- Tabel absensi
DROP TABLE IF EXISTS absensi;
CREATE TABLE absensi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type ENUM('masuk', 'keluar') NOT NULL,
    timestamp DATETIME NOT NULL,
    latitude DECIMAL(10, 8) NOT NULL,
    longitude DECIMAL(11, 8) NOT NULL,
    distance DECIMAL(8, 2) DEFAULT NULL,
    status ENUM('hadir', 'terlambat', 'izin', 'sakit', 'alpha') DEFAULT 'hadir',
    keterangan TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Tabel pengajuan izin
DROP TABLE IF EXISTS pengajuan_izin;
CREATE TABLE pengajuan_izin (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    jenis_izin ENUM('sakit', 'izin', 'keperluan_keluarga', 'keperluan_pribadi', 'lainnya') NOT NULL,
    tanggal_mulai DATE NOT NULL,
    tanggal_selesai DATE NOT NULL,
    alasan TEXT NOT NULL,
    status ENUM('pending', 'disetujui', 'ditolak') DEFAULT 'pending',
    approved_by INT DEFAULT NULL,
    approved_at TIMESTAMP NULL DEFAULT NULL,
    catatan_approval TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
);

-- Tabel laporan aktivitas
DROP TABLE IF EXISTS laporan_aktivitas;
CREATE TABLE laporan_aktivitas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    tanggal DATE NOT NULL,
    aktivitas TEXT NOT NULL,
    jam_mulai TIME NOT NULL,
    jam_selesai TIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Tabel lokasi kantor
DROP TABLE IF EXISTS lokasi_kantor;
CREATE TABLE lokasi_kantor (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    alamat TEXT NOT NULL,
    latitude DECIMAL(10, 8) NOT NULL,
    longitude DECIMAL(11, 8) NOT NULL,
    radius INT DEFAULT 50,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- =====================================================
-- SAMPLE DATA INSERTION
-- =====================================================

-- Insert Admin User
INSERT INTO users (username, password, plainpassword, nama_lengkap, email, role, nip, divisi, jabatan, created_at) VALUES 
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin123', 'Administrator System', 'admin@iconnet.co.id', 'admin', 'ADM001', 'IT Development', 'System Administrator', NOW());

-- Insert Pembimbing Users
INSERT INTO users (username, password, plainpassword, nama_lengkap, email, role, nip, divisi, jabatan, no_telepon, created_at) VALUES 
('pembimbing1', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pembimbing123', 'Dr. Ahmad Wijaya', 'ahmad.wijaya@iconnet.co.id', 'pembimbing', 'PB001', 'Network Operations', 'Senior Network Engineer', '081234567890', NOW()),
('pembimbing2', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pembimbing123', 'Ir. Siti Nurhaliza', 'siti.nurhaliza@iconnet.co.id', 'pembimbing', 'PB002', 'Software Development', 'Lead Developer', '081234567891', NOW()),
('pembimbing3', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'pembimbing123', 'Prof. Budi Santoso', 'budi.santoso@iconnet.co.id', 'pembimbing', 'PB003', 'Infrastructure', 'Infrastructure Manager', '081234567892', NOW());

-- Insert Mahasiswa Users (with pembimbing relationships)
INSERT INTO users (username, password, plainpassword, nama_lengkap, email, role, universitas, jurusan, periode_mulai, periode_selesai, pembimbing_id, no_telepon, created_at) VALUES 
('mahasiswa1', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa123', 'Andi Pratama', 'andi.pratama@student.ac.id', 'magang', 'Universitas Indonesia', 'Teknik Informatika', '2024-01-01', '2024-06-30', 2, '081234567893', NOW()),
('mahasiswa2', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa123', 'Sari Dewi', 'sari.dewi@student.ac.id', 'magang', 'Institut Teknologi Bandung', 'Sistem Informasi', '2024-01-15', '2024-07-15', 2, '081234567894', NOW()),
('mahasiswa3', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa123', 'Rudi Hermawan', 'rudi.hermawan@student.ac.id', 'magang', 'Universitas Gadjah Mada', 'Teknik Komputer', '2024-02-01', '2024-08-01', 3, '081234567895', NOW()),
('mahasiswa4', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa123', 'Lisa Anggraini', 'lisa.anggraini@student.ac.id', 'magang', 'Universitas Brawijaya', 'Informatika', '2024-01-10', '2024-07-10', 3, '081234567896', NOW()),
('mahasiswa5', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'mahasiswa123', 'Doni Setiawan', 'doni.setiawan@student.ac.id', 'magang', 'Institut Teknologi Sepuluh Nopember', 'Teknik Informatika', '2024-02-15', '2024-08-15', 4, '081234567897', NOW());

-- Insert Office Locations
INSERT INTO lokasi_kantor (nama, alamat, latitude, longitude, radius, is_active, created_at) VALUES 
('ICONNET Pusat Jakarta', 'Jl. Jenderal Gatot Subroto No. 52, Jakarta Selatan', -6.200000, 106.816666, 100, TRUE, NOW()),
('ICONNET Cabang Bandung', 'Jl. Asia Afrika No. 8, Bandung', -6.917464, 107.619123, 150, TRUE, NOW()),
('ICONNET Cabang Surabaya', 'Jl. Pemuda No. 31-37, Surabaya', -7.250445, 112.768845, 120, TRUE, NOW());

-- Insert Sample Attendance Data (last 7 days)
INSERT INTO absensi (user_id, type, timestamp, latitude, longitude, distance, status, keterangan) VALUES 
-- Today's attendance
(5, 'masuk', CONCAT(CURDATE(), ' 08:15:00'), -6.200100, 106.816700, 25, 'hadir', 'Absen masuk hari ini'),
(6, 'masuk', CONCAT(CURDATE(), ' 08:30:00'), -6.200200, 106.816800, 35, 'terlambat', 'Absen masuk terlambat'),
(7, 'masuk', CONCAT(CURDATE(), ' 08:10:00'), -6.200050, 106.816650, 20, 'hadir', 'Absen masuk tepat waktu'),

-- Yesterday's attendance
(5, 'masuk', CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 08:10:00'), -6.200050, 106.816650, 20, 'hadir', 'Absen masuk kemarin'),
(5, 'keluar', CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 17:05:00'), -6.200080, 106.816680, 30, 'hadir', 'Absen keluar kemarin'),
(6, 'masuk', CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 08:25:00'), -6.200150, 106.816750, 40, 'terlambat', 'Absen masuk kemarin terlambat'),
(6, 'keluar', CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 17:10:00'), -6.200180, 106.816780, 45, 'hadir', 'Absen keluar kemarin'),
(7, 'masuk', CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 08:05:00'), -6.200020, 106.816620, 15, 'hadir', 'Absen masuk kemarin pagi'),
(7, 'keluar', CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 17:00:00'), -6.200020, 106.816620, 15, 'hadir', 'Absen keluar kemarin'),

-- 2 days ago
(5, 'masuk', CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 08:20:00'), -6.200100, 106.816700, 25, 'terlambat', 'Absen masuk 2 hari lalu'),
(5, 'keluar', CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 17:15:00'), -6.200100, 106.816700, 25, 'hadir', 'Absen keluar 2 hari lalu'),
(6, 'masuk', CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 08:15:00'), -6.200200, 106.816800, 35, 'hadir', 'Absen masuk 2 hari lalu'),
(6, 'keluar', CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 17:05:00'), -6.200200, 106.816800, 35, 'hadir', 'Absen keluar 2 hari lalu'),

-- 3 days ago
(5, 'masuk', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 08:05:00'), -6.200050, 106.816650, 20, 'hadir', 'Absen masuk 3 hari lalu'),
(5, 'keluar', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 17:00:00'), -6.200050, 106.816650, 20, 'hadir', 'Absen keluar 3 hari lalu'),
(7, 'masuk', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 08:12:00'), -6.200020, 106.816620, 15, 'hadir', 'Absen masuk 3 hari lalu'),
(7, 'keluar', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 17:10:00'), -6.200020, 106.816620, 15, 'hadir', 'Absen keluar 3 hari lalu');

-- Insert Sample Activity Reports
INSERT INTO laporan_aktivitas (user_id, tanggal, aktivitas, jam_mulai, jam_selesai) VALUES 
-- Today's activities
(5, CURDATE(), 'Mempelajari framework Laravel untuk pengembangan web aplikasi internal perusahaan', '09:00', '12:00'),
(5, CURDATE(), 'Melakukan testing dan debugging pada modul user management', '13:00', '17:00'),
(6, CURDATE(), 'Menganalisis requirement untuk sistem inventory management', '08:30', '11:30'),
(6, CURDATE(), 'Membuat dokumentasi API untuk integrasi sistem', '13:30', '16:30'),
(7, CURDATE(), 'Implementasi fitur authentication dan authorization', '09:00', '12:00'),
(7, CURDATE(), 'Code review dan optimasi performance database', '13:00', '16:00'),

-- Yesterday's activities
(5, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'Implementasi fitur login dan authentication', '09:00', '12:00'),
(5, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'Code review dan optimasi database query', '13:00', '17:00'),
(6, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'Perancangan database schema untuk modul baru', '09:00', '11:00'),
(6, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'Implementasi REST API untuk mobile application', '13:00', '16:00'),
(7, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'Mempelajari teknologi React.js untuk frontend development', '09:00', '16:00'),

-- 2 days ago activities
(5, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'Setup development environment dan tools', '09:00', '11:00'),
(5, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'Analisis sistem existing dan dokumentasi', '13:00', '17:00'),
(6, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'Training penggunaan framework dan best practices', '09:00', '12:00'),
(6, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'Implementasi unit testing untuk modul core', '13:00', '16:00');

-- Insert Sample Leave Requests
INSERT INTO pengajuan_izin (user_id, jenis_izin, tanggal_mulai, tanggal_selesai, alasan, status, approved_by, approved_at, catatan_approval) VALUES 
-- Pending requests
(5, 'sakit', CURDATE(), CURDATE(), 'Demam dan flu, perlu istirahat di rumah', 'pending', NULL, NULL, NULL),
(6, 'keperluan_keluarga', DATE_ADD(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'Menghadiri acara keluarga yang penting', 'pending', NULL, NULL, NULL),

-- Approved requests
(7, 'sakit', DATE_SUB(CURDATE(), INTERVAL 1 DAY), DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'Sakit kepala dan mual', 'disetujui', 2, DATE_SUB(NOW(), INTERVAL 1 DAY), 'Disetujui, semoga cepat sembuh'),
(5, 'keperluan_pribadi', DATE_SUB(CURDATE(), INTERVAL 2 DAY), DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'Urusan administrasi kampus', 'disetujui', 2, DATE_SUB(NOW(), INTERVAL 2 DAY), 'Disetujui untuk keperluan akademik'),

-- Rejected request
(6, 'izin', DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'Ingin libur sejenak', 'ditolak', 3, DATE_SUB(NOW(), INTERVAL 3 DAY), 'Alasan kurang jelas, harap lebih spesifik');

-- =====================================================
-- INDEXES FOR PERFORMANCE
-- =====================================================

-- Index untuk optimasi query
CREATE INDEX idx_users_role ON users(role);
CREATE INDEX idx_users_pembimbing ON users(pembimbing_id);
CREATE INDEX idx_absensi_user_date ON absensi(user_id, timestamp);
CREATE INDEX idx_absensi_date ON absensi(timestamp);
CREATE INDEX idx_pengajuan_user ON pengajuan_izin(user_id);
CREATE INDEX idx_pengajuan_status ON pengajuan_izin(status);
CREATE INDEX idx_laporan_user_date ON laporan_aktivitas(user_id, tanggal);
CREATE INDEX idx_lokasi_active ON lokasi_kantor(is_active);

-- =====================================================
-- VIEWS FOR COMMON QUERIES
-- =====================================================

-- View untuk statistik kehadiran harian
CREATE OR REPLACE VIEW daily_attendance_stats AS
SELECT 
    DATE(a.timestamp) as tanggal,
    COUNT(DISTINCT CASE WHEN a.type = 'masuk' THEN a.user_id END) as total_masuk,
    COUNT(DISTINCT CASE WHEN a.type = 'keluar' THEN a.user_id END) as total_keluar,
    COUNT(CASE WHEN a.type = 'masuk' AND a.status = 'terlambat' THEN 1 END) as total_terlambat
FROM absensi a
JOIN users u ON a.user_id = u.id
WHERE u.role = 'magang'
GROUP BY DATE(a.timestamp)
ORDER BY tanggal DESC;

-- View untuk mahasiswa dengan pembimbing
CREATE OR REPLACE VIEW mahasiswa_pembimbing AS
SELECT 
    m.id as mahasiswa_id,
    m.nama_lengkap as nama_mahasiswa,
    m.universitas,
    m.jurusan,
    m.periode_mulai,
    m.periode_selesai,
    p.id as pembimbing_id,
    p.nama_lengkap as nama_pembimbing,
    p.divisi as divisi_pembimbing
FROM users m
LEFT JOIN users p ON m.pembimbing_id = p.id
WHERE m.role = 'magang';

-- =====================================================
-- SAMPLE QUERIES FOR TESTING
-- =====================================================

/*
-- Test queries untuk verifikasi data:

-- 1. Cek semua user dengan role
SELECT role, COUNT(*) as jumlah FROM users GROUP BY role;

-- 2. Cek kehadiran hari ini
SELECT u.nama_lengkap, a.type, a.timestamp, a.status 
FROM absensi a 
JOIN users u ON a.user_id = u.id 
WHERE DATE(a.timestamp) = CURDATE()
ORDER BY a.timestamp;

-- 3. Cek mahasiswa dengan pembimbing
SELECT * FROM mahasiswa_pembimbing;

-- 4. Cek pengajuan izin pending
SELECT u.nama_lengkap, pi.jenis_izin, pi.tanggal_mulai, pi.alasan 
FROM pengajuan_izin pi 
JOIN users u ON pi.user_id = u.id 
WHERE pi.status = 'pending';

-- 5. Cek statistik kehadiran
SELECT * FROM daily_attendance_stats LIMIT 7;
*/

-- =====================================================
-- COMPLETION MESSAGE
-- =====================================================

SELECT 'Database export completed successfully!' as status,
       'Schema + Sample data ready for production' as message,
       NOW() as exported_at;