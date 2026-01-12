# Sistem Absensi GPS ICONNET

Sistem absensi berbasis GPS untuk PT PLN ICON Plus dengan fitur multi-role (Admin, Pembimbing, Mahasiswa Magang).

## 🚀 Fitur Utama

### 👨‍💼 **Admin Dashboard**
- ✅ Manajemen pengguna (CRUD)
- ✅ Pengaturan lokasi GPS multi-point
- ✅ Statistik dan laporan real-time
- ✅ Charts kehadiran mingguan/harian
- ✅ Export laporan

### 👨‍🏫 **Pembimbing Dashboard**
- ✅ Monitoring aktivitas mahasiswa
- ✅ Approval pengajuan izin
- ✅ Statistik kehadiran
- ✅ Review laporan aktivitas

### 👨‍🎓 **Mahasiswa Dashboard**
- ✅ Absensi GPS (masuk/keluar)
- ✅ Validasi lokasi multi-point
- ✅ Laporan aktivitas harian
- ✅ Pengajuan izin
- ✅ Riwayat absensi
- ✅ Profil mahasiswa

## 🛠️ Teknologi

- **Backend**: PHP 8.x
- **Database**: MySQL
- **Frontend**: HTML5, CSS3, JavaScript
- **UI Framework**: Tailwind CSS
- **Icons**: Lucide Icons
- **Charts**: Chart.js
- **Maps**: OpenStreetMap/Leaflet

## 📋 Persyaratan

- PHP 8.0+
- MySQL 5.7+
- Web server (Apache/Nginx)
- Browser dengan GPS support

## 🚀 Instalasi

### 1. Clone Repository
```bash
git clone https://github.com/username/sistem-absensi-gps.git
cd sistem-absensi-gps
```

### 2. Setup Database
```bash
# Import database
mysql -u root -p < database.sql
```

### 3. Konfigurasi
Edit file `src/app/components/config.php`:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'absensi');
define('DB_USER', 'root');
define('DB_PASS', '');
```

### 4. Jalankan Aplikasi
```bash
# Menggunakan PHP built-in server
php -S localhost:8000

# Atau akses via web server
http://localhost/sistem-absensi-gps
```

## 🔐 Login Credentials

| Role | Email | Password |
|------|-------|----------|
| **Admin** | admin@iconnet.co.id | password |
| **Pembimbing** | pembimbing1@iconnet.co.id | password |
| **Mahasiswa** | magang1@iconnet.co.id | password |

## 📱 Fitur GPS

- ✅ **Multi-location support**: Validasi terhadap beberapa lokasi kantor
- ✅ **Radius validation**: Configurable radius per lokasi
- ✅ **Distance calculation**: Haversine formula untuk akurasi
- ✅ **Time-based restrictions**: Jam masuk (08:00) dan keluar (17:00)
- ✅ **Late detection**: Otomatis detect terlambat setelah 08:15

## 🗂️ Struktur Project

```
sistem-absensi-gps/
├── index.php                          # Entry point
├── database.sql                       # Database schema
├── README.md                          # Dokumentasi
└── src/
    └── app/
        └── components/
            ├── config.php             # Konfigurasi
            ├── login-page.php         # Authentication
            ├── admin-dashboard.php    # Admin interface
            ├── pembimbing-dashboard.php # Supervisor interface
            ├── magang-dashboard.php   # Student interface
            ├── data-pengguna.php      # User management
            ├── pengaturan-lokasi.php  # Location settings
            ├── rekap-laporan.php      # Reports
            ├── riwayat-absensi.php    # Attendance history
            ├── profil-mahasiswa.php   # Student profiles
            ├── pengajuan-izin.php     # Leave requests
            └── logs/
                └── app.log            # Application logs
```

## 🌐 Hosting

### Hosting Gratis
- **InfinityFree**: https://infinityfree.net
- **000webhost**: https://www.000webhost.com

### Hosting Berbayar
- **Hostinger**: https://hostinger.co.id
- **Niagahoster**: https://niagahoster.co.id

### Langkah Deploy
1. Upload semua file ke `public_html/`
2. Import `database.sql` via phpMyAdmin
3. Update `config.php` dengan kredensial hosting
4. Test aplikasi

## 🔧 Konfigurasi Hosting

Update `src/app/components/config.php` untuk hosting:
```php
define('DB_HOST', 'localhost'); // sesuai hosting
define('DB_NAME', 'cpanel_username_absensi');
define('DB_USER', 'cpanel_username_dbuser');
define('DB_PASS', 'database_password');
```

## 📊 Database Schema

- **users**: Data pengguna dengan role-based fields
- **absensi**: Record absensi GPS
- **pengajuan_izin**: Pengajuan dan approval izin
- **laporan_aktivitas**: Laporan aktivitas harian
- **lokasi_kantor**: Konfigurasi lokasi GPS

## 🛡️ Security Features

- ✅ Password hashing (bcrypt)
- ✅ SQL injection protection (PDO)
- ✅ XSS protection
- ✅ Session management
- ✅ Role-based access control
- ✅ Input validation & sanitization

## 📱 Mobile Support

- ✅ Responsive design
- ✅ Touch-friendly interface
- ✅ GPS API support
- ✅ Mobile-optimized forms

## 🤝 Contributing

1. Fork repository
2. Create feature branch
3. Commit changes
4. Push to branch
5. Create Pull Request

## 📄 License

MIT License - lihat file LICENSE untuk detail.

## 📞 Support

Untuk pertanyaan atau dukungan, silakan buat issue di GitHub repository ini.

---

**Developed with ❤️ for PT PLN ICON Plus**