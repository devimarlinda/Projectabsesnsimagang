<?php
// Konfigurasi session harus dilakukan sebelum session_start()
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_secure', 0); // Set ke 1 jika menggunakan HTTPS

session_start();
require_once 'config.php';

// Debug: Check if we're on the right page
error_log("Admin Dashboard - Current page: " . ($_GET['page'] ?? 'dashboard'));

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login-page.php');
    exit();
}

// Handle logout
if (isset($_POST['logout'])) {
    session_destroy();
    header('Location: login-page.php');
    exit();
}

// Get database connection
$db = Database::getInstance()->getConnection();

// Get current page from URL parameter
$currentPage = isset($_GET['page']) ? $_GET['page'] : 'dashboard';
error_log("Admin Dashboard - Current page: '$currentPage'");
$validPages = ['dashboard', 'peserta', 'lokasi', 'laporan'];
if (!in_array($currentPage, $validPages)) {
    error_log("Admin Dashboard - Invalid page '$currentPage', defaulting to dashboard");
    $currentPage = 'dashboard';
}

// Get role filter for participants page
$roleFilter = isset($_GET['role']) ? $_GET['role'] : 'magang';
$validRoles = ['all', 'admin', 'pembimbing', 'magang'];
if (!in_array($roleFilter, $validRoles)) {
    $roleFilter = 'magang';
}

// Handle participant actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $currentPage === 'peserta') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_participant':
                try {
                    $db->beginTransaction();
                    
                    $hashedPassword = password_hash($_POST['password'], PASSWORD_DEFAULT);
                    
                    // Insert user with profile data based on role
                    if ($_POST['role'] === 'magang') {
                        $stmt = $db->prepare("INSERT INTO users (username, email, password, plainpassword, nama_lengkap, role, universitas, jurusan, periode_mulai, periode_selesai) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([
                            $_POST['username'],
                            $_POST['email'],
                            $hashedPassword,
                            $_POST['password'], // Store plain password
                            $_POST['nama_lengkap'],
                            $_POST['role'],
                            $_POST['universitas'] ?? 'Universitas Indonesia',
                            $_POST['jurusan'] ?? 'Teknik Informatika',
                            $_POST['periode_mulai'] ?? null,
                            $_POST['periode_selesai'] ?? null
                        ]);
                    } else {
                        $user_id = 0; // Temporary for NIP generation
                        $nip = $_POST['role'] === 'admin' ? 'ADM' . str_pad($user_id + 1, 3, '0', STR_PAD_LEFT) : 'PB' . str_pad($user_id + 1, 3, '0', STR_PAD_LEFT);
                        $jabatan = $_POST['role'] === 'admin' ? 'Administrator' : 'Pembimbing Lapangan';
                        $stmt = $db->prepare("INSERT INTO users (username, email, password, plainpassword, nama_lengkap, role, nip, divisi, jabatan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([
                            $_POST['username'],
                            $_POST['email'],
                            $hashedPassword,
                            $_POST['password'], // Store plain password
                            $_POST['nama_lengkap'],
                            $_POST['role'],
                            $nip,
                            $_POST['divisi'] ?? 'IT Development',
                            $jabatan
                        ]);
                    }
                    
                    $db->commit();
                    $success_message = "User dan profile berhasil ditambahkan!";
                } catch (PDOException $e) {
                    $db->rollBack();
                    $error_message = "Error: " . $e->getMessage();
                }
                break;
                
            case 'update_participant':
                try {
                    $stmt = $db->prepare("UPDATE users SET username = ?, email = ?, nama_lengkap = ? WHERE id = ?");
                    $stmt->execute([
                        $_POST['username'],
                        $_POST['email'],
                        $_POST['nama_lengkap'],
                        $_POST['user_id']
                    ]);
                    $success_message = "Data user berhasil diperbarui!";
                } catch (PDOException $e) {
                    $error_message = "Error: " . $e->getMessage();
                }
                break;
                
            case 'delete_participant':
                try {
                    // Prevent deleting current admin user
                    if ($_POST['user_id'] == $_SESSION['user_id']) {
                        $error_message = "Tidak dapat menghapus akun yang sedang digunakan!";
                    } else {
                        $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
                        $stmt->execute([$_POST['user_id']]);
                        $success_message = "User berhasil dihapus!";
                    }
                } catch (PDOException $e) {
                    $error_message = "Error: " . $e->getMessage();
                }
                break;
        }
    }
}

// Handle location actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $currentPage === 'lokasi') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_location':
                try {
                    $stmt = $db->prepare("INSERT INTO lokasi_kantor (nama, alamat, latitude, longitude, radius, is_active) VALUES (?, ?, ?, ?, ?, 1)");
                    $stmt->execute([
                        $_POST['nama'],
                        $_POST['alamat'],
                        $_POST['latitude'],
                        $_POST['longitude'],
                        $_POST['radius']
                    ]);
                    $success_message = "Lokasi berhasil ditambahkan!";
                } catch (PDOException $e) {
                    $error_message = "Error: " . $e->getMessage();
                }
                break;
                
            case 'update_location':
                try {
                    $stmt = $db->prepare("UPDATE lokasi_kantor SET nama = ?, alamat = ?, latitude = ?, longitude = ?, radius = ? WHERE id = ?");
                    $stmt->execute([
                        $_POST['nama'],
                        $_POST['alamat'],
                        $_POST['latitude'],
                        $_POST['longitude'],
                        $_POST['radius'],
                        $_POST['location_id']
                    ]);
                    $success_message = "Data lokasi berhasil diperbarui!";
                } catch (PDOException $e) {
                    $error_message = "Error: " . $e->getMessage();
                }
                break;
                
            case 'toggle_location':
                try {
                    $stmt = $db->prepare("UPDATE lokasi_kantor SET is_active = NOT is_active WHERE id = ?");
                    $stmt->execute([$_POST['location_id']]);
                    $success_message = "Status lokasi berhasil diubah!";
                } catch (PDOException $e) {
                    $error_message = "Error: " . $e->getMessage();
                }
                break;
                
            case 'delete_location':
                try {
                    $stmt = $db->prepare("DELETE FROM lokasi_kantor WHERE id = ?");
                    $stmt->execute([$_POST['location_id']]);
                    $success_message = "Lokasi berhasil dihapus!";
                } catch (PDOException $e) {
                    $error_message = "Error: " . $e->getMessage();
                }
                break;
        }
    }
}

// Fetch real data from database
try {
    // Get current date info
    $current_month = date('Y-m');
    $current_date = date('Y-m-d');
    $start_of_month = $current_month . '-01';
    $end_of_month = date('Y-m-t', strtotime($start_of_month));
    
    // Get total participants by role
    $stmt = $db->query("SELECT 
        COUNT(*) as total_users,
        SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admin_count,
        SUM(CASE WHEN role = 'pembimbing' THEN 1 ELSE 0 END) as pembimbing_count,
        SUM(CASE WHEN role = 'magang' THEN 1 ELSE 0 END) as magang_count
        FROM users");
    $user_stats = $stmt->fetch();
    $totalParticipants = $user_stats['magang_count'];
    
    // Today's attendance statistics - fix status field
    $stmt = $db->prepare("SELECT 
        COUNT(DISTINCT CASE WHEN a.type = 'masuk' AND DATE(a.timestamp) = ? THEN a.user_id END) as today_checkin,
        COUNT(DISTINCT CASE WHEN a.type = 'keluar' AND DATE(a.timestamp) = ? THEN a.user_id END) as today_checkout,
        COUNT(CASE WHEN a.type = 'masuk' AND (a.status = 'terlambat' OR TIME(a.timestamp) > '08:15:00') AND DATE(a.timestamp) = ? THEN 1 END) as today_late
        FROM absensi a
        JOIN users u ON a.user_id = u.id
        WHERE u.role = 'magang'");
    $stmt->execute([$current_date, $current_date, $current_date]);
    $attendance_today = $stmt->fetch();
    
    // This month's statistics - fix status field
    $stmt = $db->prepare("SELECT 
        COUNT(DISTINCT CASE WHEN a.type = 'masuk' AND DATE(a.timestamp) BETWEEN ? AND ? THEN a.user_id END) as month_active_users,
        COUNT(CASE WHEN a.type = 'masuk' AND DATE(a.timestamp) BETWEEN ? AND ? THEN 1 END) as month_total_checkins,
        COUNT(CASE WHEN a.type = 'masuk' AND (a.status = 'terlambat' OR TIME(a.timestamp) > '08:15:00') AND DATE(a.timestamp) BETWEEN ? AND ? THEN 1 END) as month_late_count
        FROM absensi a
        JOIN users u ON a.user_id = u.id
        WHERE u.role = 'magang'");
    $stmt->execute([$start_of_month, $end_of_month, $start_of_month, $end_of_month, $start_of_month, $end_of_month]);
    $month_stats = $stmt->fetch();
    
    // Pending leave requests
    $stmt = $db->query("SELECT COUNT(*) as pending_leaves FROM pengajuan_izin WHERE status = 'pending'");
    $leave_stats = $stmt->fetch();
    
    // Get attendance rate (example calculation)
    $stmt = $db->prepare("
        SELECT 
            COUNT(DISTINCT DATE(timestamp)) as days_present,
            COUNT(DISTINCT user_id) as active_users
        FROM absensi 
        WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    $stmt->execute();
    $attendanceStats = $stmt->fetch();
    $attendanceRate = $attendanceStats['days_present'] > 0 ? 
        round(($attendanceStats['days_present'] / ($attendanceStats['active_users'] * 22)) * 100) : 0; // 22 working days per month
    
    // Get total reports
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM laporan_aktivitas");
    $stmt->execute();
    $totalReports = $stmt->fetch()['total'];
    
    // Get total locations
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM lokasi_kantor WHERE is_active = 1");
    $stmt->execute();
    $totalLocations = $stmt->fetch()['total'];
    
    // Top performers this month (by attendance) - fix query
    $stmt = $db->prepare("SELECT 
        u.nama_lengkap,
        u.universitas,
        COUNT(CASE WHEN a.type = 'masuk' AND DATE(a.timestamp) BETWEEN ? AND ? THEN 1 END) as checkin_count,
        COUNT(CASE WHEN a.type = 'masuk' AND (a.status = 'terlambat' OR TIME(a.timestamp) > '08:15:00') AND DATE(a.timestamp) BETWEEN ? AND ? THEN 1 END) as late_count
        FROM users u
        LEFT JOIN absensi a ON u.id = a.user_id
        WHERE u.role = 'magang'
        GROUP BY u.id, u.nama_lengkap, u.universitas
        HAVING checkin_count > 0
        ORDER BY checkin_count DESC, late_count ASC
        LIMIT 5");
    $stmt->execute([$start_of_month, $end_of_month, $start_of_month, $end_of_month]);
    $top_performers = $stmt->fetchAll();
    
    // Recent activity (last 7 days) - Show all data but display height for 5 rows
    $stmt = $db->prepare("SELECT 
        u.nama_lengkap,
        a.type,
        a.timestamp,
        a.status
        FROM absensi a
        JOIN users u ON a.user_id = u.id
        WHERE u.role = 'magang' AND DATE(a.timestamp) >= DATE_SUB(?, INTERVAL 7 DAY)
        ORDER BY a.timestamp DESC");
    $stmt->execute([$current_date]);
    $recent_activity = $stmt->fetchAll();
    
    // Get participants data with role filter and profile data
    $participantsQuery = "
        SELECT 
            u.id,
            u.username,
            u.email,
            u.plainpassword,
            u.nama_lengkap,
            u.role,
            u.created_at,
            u.universitas,
            u.jurusan,
            u.periode_mulai,
            u.periode_selesai,
            u.divisi,
            u.no_telepon,
            (SELECT COUNT(*) FROM absensi WHERE user_id = u.id AND DATE(timestamp) = CURDATE()) as today_attendance
        FROM users u
    ";
    
    if ($roleFilter === 'all') {
        $participantsQuery .= " ORDER BY u.created_at DESC";
        $stmt = $db->prepare($participantsQuery);
        $stmt->execute();
    } else {
        $participantsQuery .= " WHERE u.role = ? ORDER BY u.created_at DESC";
        $stmt = $db->prepare($participantsQuery);
        $stmt->execute([$roleFilter]);
    }
    
    $participants = $stmt->fetchAll();
    
    // Get recent participants (last 7 days)
    $stmt = $db->prepare("
        SELECT nama_lengkap as nama, universitas as divisi, DATE_FORMAT(created_at, '%d %b %Y') as tanggal
        FROM users 
        WHERE role = 'magang' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        ORDER BY created_at DESC 
        LIMIT 3
    ");
    $stmt->execute();
    $recentParticipants = $stmt->fetchAll();
    
    // Get approved leaves today
    $stmt = $db->prepare("
        SELECT 
            u.nama_lengkap as nama,
            pi.jenis_izin as jenis,
            DATE_FORMAT(pi.approved_at, '%d %b %Y') as tanggal
        FROM pengajuan_izin pi
        JOIN users u ON pi.user_id = u.id
        WHERE pi.status = 'disetujui' AND DATE(pi.approved_at) = CURDATE()
        ORDER BY pi.approved_at DESC
        LIMIT 3
    ");
    $stmt->execute();
    $approvedLeaves = $stmt->fetchAll();
    
    // Get locations data
    $stmt = $db->prepare("SELECT * FROM lokasi_kantor ORDER BY created_at DESC");
    $stmt->execute();
    $locations = $stmt->fetchAll();
    
} catch (PDOException $e) {
    writeLog("Database error in admin dashboard: " . $e->getMessage(), 'ERROR');
    error_log("Admin Dashboard Database Error: " . $e->getMessage());
    $totalParticipants = 0;
    $user_stats = ['total_users' => 0, 'admin_count' => 0, 'pembimbing_count' => 0, 'magang_count' => 0];
    $attendance_today = ['today_checkin' => 0, 'today_checkout' => 0, 'today_late' => 0];
    $month_stats = ['month_active_users' => 0, 'month_total_checkins' => 0, 'month_late_count' => 0];
    $leave_stats = ['pending_leaves' => 0];
    $attendanceRate = 0;
    $totalReports = 0;
    $totalLocations = 0;
    $recent_activity = [];
    $participants = [];
    $recentParticipants = [];
    $approvedLeaves = [];
    $locations = [];
}

$menuItems = [
    ['id' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'url' => '?page=dashboard'],
    ['id' => 'peserta', 'label' => 'Data Pengguna', 'icon' => 'users', 'url' => 'data-pengguna.php'],
    ['id' => 'lokasi', 'label' => 'Pengaturan Lokasi', 'icon' => 'map-pin', 'url' => 'pengaturan-lokasi.php'],
    ['id' => 'laporan', 'label' => 'Rekap Laporan', 'icon' => 'file-text', 'url' => '?page=laporan'],
];

// Sample data for charts (you can also fetch this from database)
$attendanceData = [
    ['bulan' => 'Minggu 1', 'hadir' => 45, 'izin' => 3, 'alpha' => 2],
    ['bulan' => 'Minggu 2', 'hadir' => 42, 'izin' => 5, 'alpha' => 3],
    ['bulan' => 'Minggu 3', 'hadir' => 48, 'izin' => 2, 'alpha' => 0],
    ['bulan' => 'Minggu 4', 'hadir' => 40, 'izin' => 4, 'alpha' => 6],
    ['bulan' => 'Minggu 5', 'hadir' => 35, 'izin' => 2, 'alpha' => 3],
];

$dailyAttendanceData = [
    ['hari' => 'Sen', 'peserta' => 8],
    ['hari' => 'Sel', 'peserta' => 7],
    ['hari' => 'Rab', 'peserta' => 8],
    ['hari' => 'Kam', 'peserta' => 6],
    ['hari' => 'Jum', 'peserta' => 8],
];

// Try to get real chart data from database
try {
    // Chart data for weekly attendance (weeks in current month) - for left chart
    $weeklyAttendanceData = [];
    $currentMonth = date('Y-m');
    $startOfMonth = $currentMonth . '-01';
    $endOfMonth = date('Y-m-t', strtotime($startOfMonth));
    
    // Calculate weeks in current month
    $currentDate = new DateTime($startOfMonth);
    $endDate = new DateTime($endOfMonth);
    $weekNumber = 1;
    
    while ($currentDate <= $endDate) {
        // Get start and end of current week (Monday to Friday)
        $weekStart = clone $currentDate;
        $weekEnd = clone $currentDate;
        $weekEnd->modify('+6 days');
        
        // Don't go beyond end of month
        if ($weekEnd > $endDate) {
            $weekEnd = $endDate;
        }
        
        // Count attendance (hadir)
        $stmt = $db->prepare("SELECT COUNT(*) as hadir FROM absensi a 
            JOIN users u ON a.user_id = u.id 
            WHERE u.role = 'magang' AND a.type = 'masuk' 
            AND DATE(a.timestamp) BETWEEN ? AND ?
            AND DAYOFWEEK(DATE(a.timestamp)) BETWEEN 2 AND 6");
        $stmt->execute([$weekStart->format('Y-m-d'), $weekEnd->format('Y-m-d')]);
        $hadir = $stmt->fetch()['hadir'];
        
        // Count approved leaves (izin)
        $stmt = $db->prepare("SELECT COUNT(*) as izin FROM pengajuan_izin pi 
            JOIN users u ON pi.user_id = u.id 
            WHERE u.role = 'magang' AND pi.status = 'disetujui' 
            AND DATE(pi.tanggal_mulai) BETWEEN ? AND ?");
        $stmt->execute([$weekStart->format('Y-m-d'), $weekEnd->format('Y-m-d')]);
        $izin = $stmt->fetch()['izin'];
        
        // Alpha calculation for week
        $workingDays = 5; // 5 working days per week
        $totalStudents = max(1, $user_stats['magang_count']);
        $expectedAttendance = $workingDays * $totalStudents;
        $alpha = max(0, min($expectedAttendance - $hadir - $izin, $hadir * 0.1));
        
        $weeklyAttendanceData[] = [
            'bulan' => 'Minggu ' . $weekNumber,
            'hadir' => $hadir,
            'izin' => $izin,
            'alpha' => $alpha
        ];
        
        // Move to next week
        $currentDate->modify('+7 days');
        $weekNumber++;
        
        // Limit to 5 weeks maximum
        if ($weekNumber > 5) break;
    }
    
    $attendanceData = $weeklyAttendanceData;
    
    // Chart data for daily attendance (this week) - back to original weekdays
    $weeklyAttendanceData = [];
    $daysOfWeek = [
        2 => 'Sen',
        3 => 'Sel', 
        4 => 'Rab',
        5 => 'Kam',
        6 => 'Jum'
    ];
    
    // Get current week's Monday
    $currentDayOfWeek = date('N'); // 1 (Monday) to 7 (Sunday)
    $daysFromMonday = $currentDayOfWeek - 1;
    $monday = date('Y-m-d', strtotime("-$daysFromMonday days"));
    
    // Get attendance for each weekday
    foreach ($daysOfWeek as $dayNum => $dayName) {
        $targetDate = date('Y-m-d', strtotime($monday . " +" . ($dayNum - 2) . " days"));
        
        // Only count if date is not in the future
        if (strtotime($targetDate) <= strtotime(date('Y-m-d'))) {
            $stmt = $db->prepare("SELECT COUNT(DISTINCT a.user_id) as peserta 
                FROM absensi a 
                JOIN users u ON a.user_id = u.id 
                WHERE u.role = 'magang' 
                AND a.type = 'masuk' 
                AND DATE(a.timestamp) = ?");
            $stmt->execute([$targetDate]);
            $count = $stmt->fetch()['peserta'];
        } else {
            $count = 0;
        }
        
        $weeklyAttendanceData[] = [
            'hari' => $dayName,
            'peserta' => $count
        ];
    }
    
    $dailyAttendanceData = $weeklyAttendanceData;
} catch (PDOException $e) {
    error_log("Chart data error: " . $e->getMessage());
    // Keep default sample data
}

// Sample data for export history
$exportHistory = [
    ['tanggal' => '16 Jan 2025, 10:30', 'jenis' => 'Laporan Absensi', 'periode' => 'Des 2024', 'dibuat_oleh' => 'Administrator'],
    ['tanggal' => '10 Jan 2025, 14:20', 'jenis' => 'Laporan Aktivitas', 'periode' => 'Des 2024', 'dibuat_oleh' => 'Administrator'],
];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - ICONNET</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Leaflet CSS and JS for interactive maps -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <style>
        /* Overflow control for horizontal scroll fix */
        html, body {
            overflow-x: hidden !important;
            max-width: 100vw !important;
        }
        
        .main-content-container {
            overflow-x: hidden !important;
            max-width: calc(100vw - 256px) !important;
        }
        
        @media (max-width: 1024px) {
            .main-content-container {
                max-width: 100vw !important;
            }
        }
        
        .table-container {
            overflow-x: auto !important;
            overflow-y: visible !important;
            max-width: 100% !important;
        }
        
        .header-fixed {
            position: fixed !important;
            top: 0 !important;
            left: 256px !important;
            right: 0 !important;
            overflow-x: hidden !important;
            max-width: calc(100vw - 256px) !important;
            z-index: 30 !important;
        }
        
        .header-content-fixed {
            overflow-x: hidden !important;
            max-width: 100% !important;
        }
        
        .content-with-fixed-header {
            padding-top: 5rem !important;
        }
        
        @media (max-width: 1024px) {
            .header-fixed {
                left: 0 !important;
                right: 0 !important;
                max-width: 100vw !important;
            }
        }
        
        .sidebar-hidden { transform: translateX(-100%); }
        .sidebar-visible { transform: translateX(0); }
        
        /* Map transition animations */
        .map-fade-in {
            animation: fadeIn 0.5s ease-in-out;
        }
        
        .map-fade-out {
            animation: fadeOut 0.5s ease-in-out;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: scale(0.98); }
            to { opacity: 1; transform: scale(1); }
        }
        
        @keyframes fadeOut {
            from { opacity: 1; transform: scale(1); }
            to { opacity: 0; transform: scale(0.98); }
        }
        
        .map-transition {
            transition: all 0.5s ease-in-out;
        }
        
        /* Info box stability and fade out animation */
        .map-info-box {
            position: absolute !important;
            top: 8px !important;
            left: 8px !important;
            z-index: 1000 !important;
            pointer-events: none !important;
            background: white !important;
            border: 1px solid #e5e7eb !important;
            border-radius: 8px !important;
            padding: 12px !important;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1) !important;
            font-size: 14px !important;
            max-width: 200px !important;
            transition: opacity 0.5s ease-out !important;
        }
        
        .info-box-fade-out {
            opacity: 0 !important;
        }
    </style>
</head>
<body class="bg-gray-50">
    <div class="min-h-screen flex">
        <!-- Sidebar - Desktop -->
        <aside class="hidden lg:block w-64 bg-white border-r border-gray-200 fixed h-full">
            <div class="p-6 border-b border-gray-200">
                <div class="flex items-center gap-3">
                    <div class="flex-shrink-0">
                        <img src="foto/logoiconnet.jpeg" alt="ICONNET Logo" class="w-22 h-12 object-contain">
                    </div>
                    <div>
                        <h1 class="text-lg font-semibold text-gray-900">ICONNET</h1>
                        <p class="text-sm text-gray-500">Admin Sistem</p>
                    </div>
                </div>
            </div>

            <nav class="p-4 space-y-1">
                <?php foreach ($menuItems as $item): ?>
                <a href="<?php echo $item['url'] ?? '?page=' . $item['id']; ?>" 
                   class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors <?php echo $currentPage === $item['id'] ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50'; ?>">
                    <i data-lucide="<?php echo $item['icon']; ?>" class="w-5 h-5"></i>
                    <span class="text-sm"><?php echo $item['label']; ?></span>
                </a>
                <?php endforeach; ?>
            </nav>

            <div class="absolute bottom-0 w-64 p-4 border-t border-gray-200 bg-white">
                <form method="POST" class="w-full">
                    <button type="submit" name="logout" 
                            class="w-full flex items-center gap-3 px-4 py-3 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 transition-colors">
                        <i data-lucide="log-out" class="w-5 h-5"></i>
                        Keluar
                    </button>
                </form>
            </div>
        </aside>

        <!-- Mobile Menu Overlay -->
        <div id="mobileMenuOverlay" class="lg:hidden fixed inset-0 bg-black bg-opacity-50 z-40 hidden">
            <aside class="w-64 bg-white h-full sidebar-hidden transition-transform duration-300" id="mobileSidebar">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex items-center gap-3">
                        <div class="flex-shrink-0">
                            <img src="foto/logoiconnet.jpeg" alt="ICONNET Logo" class="w-22 h-12 object-contain">
                        </div>
                        <div>
                            <h1 class="text-lg font-semibold text-gray-900">ICONNET</h1>
                            <p class="text-sm text-gray-500">Admin Sistem</p>
                        </div>
                    </div>
                </div>

                <nav class="p-4 space-y-1">
                    <?php foreach ($menuItems as $item): ?>
                    <a href="<?php echo $item['url'] ?? '?page=' . $item['id']; ?>" 
                       class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors <?php echo $currentPage === $item['id'] ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50'; ?>">
                        <i data-lucide="<?php echo $item['icon']; ?>" class="w-5 h-5"></i>
                        <span class="text-sm"><?php echo $item['label']; ?></span>
                    </a>
                    <?php endforeach; ?>
                </nav>

                <div class="absolute bottom-0 w-64 p-4 border-t border-gray-200 bg-white">
                    <form method="POST" class="w-full">
                        <button type="submit" name="logout" 
                                class="w-full flex items-center gap-3 px-4 py-3 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 transition-colors">
                            <i data-lucide="log-out" class="w-5 h-5"></i>
                            Keluar
                        </button>
                    </form>
                </div>
            </aside>
        </div>

        <!-- Main Content -->
        <main class="flex-1 lg:ml-64 main-content-container">
            <!-- Top Header -->
            <header class="bg-white border-b border-gray-200 sticky top-0 z-30 header-fixed">
                <div class="px-4 lg:px-8 py-4 flex items-center justify-between header-content-fixed">
                    <div class="flex items-center gap-4">
                        <button id="mobileMenuBtn" class="lg:hidden p-2 rounded-lg hover:bg-gray-100">
                            <i data-lucide="menu" class="w-6 h-6"></i>
                        </button>
                        <div>
                            <h2 class="text-lg text-gray-900">
                                <?php 
                                $currentMenuItem = array_filter($menuItems, function($item) use ($currentPage) {
                                    return $item['id'] === $currentPage;
                                });
                                echo reset($currentMenuItem)['label'];
                                ?>
                            </h2>
                            <p class="text-sm text-gray-500">Administrator</p>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Page Content -->
            <div class="p-4 lg:p-8 content-with-fixed-header">
                <?php if ($currentPage === 'dashboard'): ?>
                <!-- Dashboard Content -->
                <div class="space-y-6">
                    <!-- Welcome Section -->
                    <div class="mb-6">
                        <h3 class="text-xl text-gray-900 mb-2">Selamat Datang, Administrator!</h3>
                        <p class="text-gray-600">Berikut adalah ringkasan sistem absensi GPS ICONNET hari ini.</p>
                    </div>

                    <!-- Main Statistics -->
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                        <div class="bg-white p-6 rounded-lg border">
                            <div class="flex items-center">
                                <div class="bg-blue-100 p-3 rounded-lg">
                                    <i data-lucide="users" class="w-6 h-6 text-blue-600"></i>
                                </div>
                                <div class="ml-4">
                                    <p class="text-sm text-gray-600">Total Pengguna</p>
                                    <p class="text-2xl font-bold text-gray-900"><?php echo $user_stats['total_users']; ?></p>
                                    <p class="text-xs text-gray-500 mt-1">
                                        <?php echo $user_stats['magang_count']; ?> Mahasiswa, <?php echo $user_stats['pembimbing_count']; ?> Pembimbing
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="bg-white p-6 rounded-lg border">
                            <div class="flex items-center">
                                <div class="bg-green-100 p-3 rounded-lg">
                                    <i data-lucide="check-circle" class="w-6 h-6 text-green-600"></i>
                                </div>
                                <div class="ml-4">
                                    <p class="text-sm text-gray-600">Hadir Hari Ini</p>
                                    <p class="text-2xl font-bold text-gray-900"><?php echo $attendance_today['today_checkin']; ?></p>
                                    <p class="text-xs text-gray-500 mt-1">
                                        <?php echo $attendance_today['today_checkout']; ?> sudah pulang
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="bg-white p-6 rounded-lg border">
                            <div class="flex items-center">
                                <div class="bg-orange-100 p-3 rounded-lg">
                                    <i data-lucide="clock" class="w-6 h-6 text-orange-600"></i>
                                </div>
                                <div class="ml-4">
                                    <p class="text-sm text-gray-600">Terlambat Hari Ini</p>
                                    <p class="text-2xl font-bold text-gray-900"><?php echo $attendance_today['today_late']; ?></p>
                                    <p class="text-xs text-gray-500 mt-1">
                                        Dari <?php echo $attendance_today['today_checkin']; ?> yang hadir
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="bg-white p-6 rounded-lg border">
                            <div class="flex items-center">
                                <div class="bg-purple-100 p-3 rounded-lg">
                                    <i data-lucide="file-text" class="w-6 h-6 text-purple-600"></i>
                                </div>
                                <div class="ml-4">
                                    <p class="text-sm text-gray-600">Izin Pending</p>
                                    <p class="text-2xl font-bold text-gray-900"><?php echo $leave_stats['pending_leaves']; ?></p>
                                    <p class="text-xs text-gray-500 mt-1">
                                        Menunggu persetujuan
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Monthly Overview -->
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                        <div class="bg-white p-6 rounded-lg border">
                            <h4 class="text-lg text-gray-900 mb-4">Statistik Bulan Ini</h4>
                            <div class="space-y-4">
                                <div class="flex justify-between items-center">
                                    <span class="text-sm text-gray-600">Pengguna Aktif</span>
                                    <span class="text-sm font-bold text-gray-900"><?php echo $month_stats['month_active_users']; ?></span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-sm text-gray-600">Total Absensi</span>
                                    <span class="text-sm font-bold text-gray-900"><?php echo $month_stats['month_total_checkins']; ?></span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-sm text-gray-600">Total Terlambat</span>
                                    <span class="text-sm font-bold text-gray-900"><?php echo $month_stats['month_late_count']; ?></span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-sm text-gray-600">Lokasi Aktif</span>
                                    <span class="text-sm font-bold text-gray-900"><?php echo $totalLocations; ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="bg-white p-6 rounded-lg border">
                            <h4 class="text-lg text-gray-900 mb-4">Aktivitas Terkini</h4>
                            <?php if (empty($recent_activity)): ?>
                                <div class="text-center py-8 text-gray-500">
                                    <i data-lucide="activity" class="w-12 h-12 mx-auto mb-2 text-gray-300"></i>
                                    <p class="text-sm">Belum ada aktivitas</p>
                                </div>
                            <?php else: ?>
                                <div class="table-container" style="height: 280px; overflow-y: auto; border: 1px solid #e5e7eb; border-radius: 8px;">
                                    <table class="w-full">
                                        <thead class="bg-gray-50 sticky top-0 z-10">
                                            <tr>
                                                <th class="text-left py-3 px-4 text-sm font-medium text-gray-900 border-b border-gray-200">Status</th>
                                                <th class="text-left py-3 px-4 text-sm font-medium text-gray-900 border-b border-gray-200">Nama</th>
                                                <th class="text-left py-3 px-4 text-sm font-medium text-gray-900 border-b border-gray-200">Aktivitas</th>
                                                <th class="text-left py-3 px-4 text-sm font-medium text-gray-900 border-b border-gray-200">Waktu</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($recent_activity as $activity): ?>
                                                <tr class="border-b border-gray-100 hover:bg-gray-50" style="height: 52px;">
                                                    <td class="py-3 px-4">
                                                        <div class="w-3 h-3 rounded-full <?php echo $activity['type'] === 'masuk' ? 'bg-green-500' : 'bg-red-500'; ?>"></div>
                                                    </td>
                                                    <td class="py-3 px-4 text-sm text-gray-900">
                                                        <?php echo htmlspecialchars($activity['nama_lengkap']); ?>
                                                    </td>
                                                    <td class="py-3 px-4 text-sm">
                                                        <span class="<?php echo $activity['type'] === 'masuk' ? 'text-green-600' : 'text-red-600'; ?>">
                                                            <?php echo ucfirst($activity['type']); ?>
                                                        </span>
                                                        <?php if ($activity['status'] === 'terlambat'): ?>
                                                            <span class="ml-2 px-2 py-1 text-xs bg-orange-100 text-orange-600 rounded-full">Terlambat</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="py-3 px-4 text-sm text-gray-500">
                                                        <?php echo date('H:i', strtotime($activity['timestamp'])); ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                
                            <?php endif; ?>
                        </div>

                        <div class="bg-white p-6 rounded-lg border">
                            <h4 class="text-lg text-gray-900 mb-4">Top Performer Bulan Ini</h4>
                            <div class="space-y-3">
                                <?php if (empty($top_performers)): ?>
                                    <div class="text-center py-4 text-gray-500">
                                        <i data-lucide="trophy" class="w-8 h-8 mx-auto mb-2 text-gray-300"></i>
                                        <p class="text-sm">Belum ada data kehadiran</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($top_performers as $index => $performer): ?>
                                        <div class="flex items-center gap-3 p-3 hover:bg-gray-50 rounded-lg border border-gray-100">
                                            <div class="w-10 h-10 rounded-full <?php echo $index === 0 ? 'bg-yellow-100' : ($index === 1 ? 'bg-gray-100' : 'bg-orange-100'); ?> flex items-center justify-center">
                                                <?php if ($index === 0): ?>
                                                    <i data-lucide="trophy" class="w-5 h-5 text-yellow-600"></i>
                                                <?php else: ?>
                                                    <span class="text-sm font-bold <?php echo $index === 1 ? 'text-gray-600' : 'text-orange-600'; ?>"><?php echo $index + 1; ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="flex-1">
                                                <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($performer['nama_lengkap']); ?></p>
                                                <p class="text-xs text-gray-500"><?php echo htmlspecialchars($performer['universitas'] ?? 'Universitas'); ?></p>
                                                <div class="flex items-center gap-4 mt-1">
                                                    <span class="text-xs text-green-600 font-medium">
                                                        <?php echo $performer['checkin_count']; ?> hari hadir
                                                    </span>
                                                    <?php if ($performer['late_count'] > 0): ?>
                                                        <span class="text-xs text-orange-600">
                                                            <?php echo $performer['late_count']; ?> terlambat
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-xs text-green-600">
                                                            Tidak pernah terlambat
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Charts Section -->
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                        <!-- Monthly Attendance Chart -->
                        <div class="bg-white p-6 rounded-lg border">
                            <div class="mb-6">
                                <h4 class="text-lg text-gray-900">Statistik Kehadiran Per Minggu</h4>
                            </div>
                            <div class="h-80">
                                <canvas id="attendanceChart"></canvas>
                            </div>
                        </div>

                        <!-- Daily Attendance Chart -->
                        <div class="bg-white p-6 rounded-lg border">
                            <h4 class="text-lg text-gray-900 mb-6">Kehadiran Minggu Ini</h4>
                            <div class="h-80">
                                <canvas id="dailyChart"></canvas>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="bg-white p-6 rounded-lg border">
                        <h4 class="text-lg text-gray-900 mb-4">Aksi Cepat</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                            <a href="data-pengguna.php" class="flex items-center gap-3 p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors">
                                <div class="bg-blue-100 p-2 rounded">
                                    <i data-lucide="users" class="w-5 h-5 text-blue-600"></i>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-900">Kelola Pengguna</p>
                                    <p class="text-xs text-gray-500">Tambah, edit, hapus user</p>
                                </div>
                            </a>
                            
                            <a href="pengaturan-lokasi.php" class="flex items-center gap-3 p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors">
                                <div class="bg-green-100 p-2 rounded">
                                    <i data-lucide="map-pin" class="w-5 h-5 text-green-600"></i>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-900">Atur Lokasi</p>
                                    <p class="text-xs text-gray-500">Kelola lokasi kantor</p>
                                </div>
                            </a>
                            
                            <a href="rekap-laporan.php" class="flex items-center gap-3 p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors">
                                <div class="bg-purple-100 p-2 rounded">
                                    <i data-lucide="file-text" class="w-5 h-5 text-purple-600"></i>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-900">Lihat Laporan</p>
                                    <p class="text-xs text-gray-500">Rekap dan export data</p>
                                </div>
                            </a>
                            
                            <a href="rekap-laporan.php?type=leave" class="flex items-center gap-3 p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors">
                                <div class="bg-orange-100 p-2 rounded">
                                    <i data-lucide="calendar-x" class="w-5 h-5 text-orange-600"></i>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-900">Kelola Izin</p>
                                    <p class="text-xs text-gray-500">Review pengajuan izin</p>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                <?php if ($currentPage === 'peserta'): ?>
                <!-- Participants Management -->
                <div class="space-y-6">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                        <div>
                            <h3 class="text-lg text-gray-900">Manajemen Data Pengguna</h3>
                            <p class="text-sm text-gray-600">Kelola data pengguna</p>
                        </div>
                        <div class="flex gap-3">
                            <select onchange="filterByRole(this.value)" class="px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="magang" <?php echo $roleFilter === 'magang' ? 'selected' : ''; ?>>Mahasiswa</option>
                                <option value="all" <?php echo $roleFilter === 'all' ? 'selected' : ''; ?>>Semua User</option>
                                <option value="admin" <?php echo $roleFilter === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                <option value="pembimbing" <?php echo $roleFilter === 'pembimbing' ? 'selected' : ''; ?>>Pembimbing</option>
                            </select>
                            <button onclick="openAddModal()" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg flex items-center gap-2">
                                <i data-lucide="user-plus" class="w-4 h-4"></i>
                                Tambah User
                            </button>
                        </div>
                    </div>

                    <div class="bg-white p-6 rounded-lg border">
                        <div class="table-container">
                            <table class="w-full">
                                <thead>
                                    <tr class="border-b">
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">ID_User</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Username</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Nama Lengkap</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Email</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Password</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Role</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Detail</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Tgl Bergabung</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Status Hari Ini</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($participants)): ?>
                                        <tr>
                                            <td colspan="10" class="py-8 px-4 text-center text-gray-500">
                                                Belum ada data user
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($participants as $index => $participant): ?>
                                        <?php
                                        // Generate role-based ID
                                        $rolePrefix = [
                                            'magang' => 'ms',
                                            'pembimbing' => 'pb', 
                                            'admin' => 'as'
                                        ];
                                        $displayId = $rolePrefix[$participant['role']] . str_pad($participant['id'], 3, '0', STR_PAD_LEFT);
                                        ?>
                                        <tr class="border-b">
                                            <td class="py-3 px-4 text-sm text-gray-900 font-mono"><?php echo $displayId; ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($participant['username']); ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($participant['nama_lengkap']); ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($participant['email']); ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900">
                                                <span class="font-mono bg-gray-100 px-2 py-1 rounded text-xs">
                                                    <?php echo htmlspecialchars($participant['plainpassword'] ?? 'password'); ?>
                                                </span>
                                            </td>
                                            <td class="py-3 px-4">
                                                <?php
                                                $roleColors = [
                                                    'admin' => 'bg-red-100 text-red-700',
                                                    'pembimbing' => 'bg-blue-100 text-blue-700',
                                                    'magang' => 'bg-green-100 text-green-700'
                                                ];
                                                $roleLabels = [
                                                    'admin' => 'Admin',
                                                    'pembimbing' => 'Pembimbing',
                                                    'magang' => 'Mahasiswa'
                                                ];
                                                ?>
                                                <span class="px-2 py-1 <?php echo $roleColors[$participant['role']]; ?> text-xs rounded-full">
                                                    <?php echo $roleLabels[$participant['role']]; ?>
                                                </span>
                                            </td>
                                            <td class="py-3 px-4 text-sm text-gray-900">
                                                <?php if ($participant['role'] === 'magang'): ?>
                                                    <div class="text-xs">
                                                        <div><strong>Univ:</strong> <?php echo htmlspecialchars($participant['universitas'] ?? '-'); ?></div>
                                                        <div><strong>Jurusan:</strong> <?php echo htmlspecialchars($participant['jurusan'] ?? '-'); ?></div>
                                                        <div><strong>Periode:</strong> <?php echo $participant['periode_mulai'] ? formatTanggal($participant['periode_mulai'], 'd/m/Y') . ' - ' . formatTanggal($participant['periode_selesai'], 'd/m/Y') : '-'; ?></div>
                                                        <?php if ($participant['pembimbing']): ?>
                                                            <div><strong>Pembimbing:</strong> <?php echo htmlspecialchars($participant['pembimbing']); ?></div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="text-xs">
                                                        <div><strong>NIP:</strong> <?php echo htmlspecialchars($participant['nip'] ?? '-'); ?></div>
                                                        <div><strong>Divisi:</strong> <?php echo htmlspecialchars($participant['divisi'] ?? '-'); ?></div>
                                                        <div><strong>Jabatan:</strong> <?php echo htmlspecialchars($participant['jabatan'] ?? '-'); ?></div>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo formatTanggal($participant['created_at']); ?></td>
                                            <td class="py-3 px-4">
                                                <?php if ($participant['role'] === 'magang'): ?>
                                                    <?php if ($participant['today_attendance'] > 0): ?>
                                                        <span class="px-2 py-1 bg-green-100 text-green-700 text-xs rounded-full">Hadir</span>
                                                    <?php else: ?>
                                                        <span class="px-2 py-1 bg-gray-100 text-gray-700 text-xs rounded-full">Belum Absen</span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="px-2 py-1 bg-gray-100 text-gray-500 text-xs rounded-full">N/A</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-3 px-4">
                                                <div class="flex gap-2">
                                                    <button onclick="openEditModal(<?php echo htmlspecialchars(json_encode($participant)); ?>)" 
                                                            class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors" 
                                                            title="Edit User">
                                                        <i data-lucide="edit" class="w-4 h-4"></i>
                                                    </button>
                                                    <?php if ($participant['role'] !== 'admin' || $participant['id'] != $_SESSION['user_id']): ?>
                                                    <button onclick="deleteParticipant(<?php echo $participant['id']; ?>, '<?php echo htmlspecialchars($participant['nama_lengkap']); ?>')" 
                                                            class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition-colors" 
                                                            title="Hapus User">
                                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                
                <!-- Add Participant Modal -->
                <div id="addModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
                    <div class="flex items-center justify-center min-h-screen p-4">
                        <div class="bg-white rounded-lg p-6 w-full max-w-md">
                            <h3 class="text-lg font-medium text-gray-900 mb-4">Tambah User Baru</h3>
                            <form method="POST">
                                <input type="hidden" name="action" value="add_participant">
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Username</label>
                                        <input type="text" name="username" required 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap</label>
                                        <input type="text" name="nama_lengkap" required 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                                        <input type="email" name="email" required 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Role</label>
                                        <select name="role" required 
                                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                            <option value="magang">Mahasiswa</option>
                                            <option value="pembimbing">Pembimbing</option>
                                            <option value="admin">Admin</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                                        <input type="password" name="password" required 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                </div>
                                <div class="flex justify-end gap-3 mt-6">
                                    <button type="button" onclick="closeAddModal()" 
                                            class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                                        Batal
                                    </button>
                                    <button type="submit" 
                                            class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg">
                                        Tambah
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Edit Participant Modal -->
                <div id="editModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
                    <div class="flex items-center justify-center min-h-screen p-4">
                        <div class="bg-white rounded-lg p-6 w-full max-w-md">
                            <h3 class="text-lg font-medium text-gray-900 mb-4">Edit User</h3>
                            <form method="POST" id="editForm">
                                <input type="hidden" name="action" value="update_participant">
                                <input type="hidden" name="user_id" id="edit_user_id">
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Username</label>
                                        <input type="text" name="username" id="edit_username" required 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap</label>
                                        <input type="text" name="nama_lengkap" id="edit_nama_lengkap" required 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                                        <input type="email" name="email" id="edit_email" required 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                </div>
                                <div class="flex justify-end gap-3 mt-6">
                                    <button type="button" onclick="closeEditModal()" 
                                            class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                                        Batal
                                    </button>
                                    <button type="submit" 
                                            class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg">
                                        Simpan
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Delete Confirmation Form -->
                <form method="POST" id="deleteForm" style="display: none;">
                    <input type="hidden" name="action" value="delete_participant">
                    <input type="hidden" name="user_id" id="delete_user_id">
                </form>
                
                <!-- Notification Modal -->
                <div id="notificationModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
                    <div class="flex items-center justify-center min-h-screen p-4">
                        <div class="bg-white rounded-lg p-6 w-full max-w-md">
                            <div class="flex items-center justify-center mb-4">
                                <div id="notificationIcon" class="w-16 h-16 rounded-full flex items-center justify-center">
                                    <!-- Icon will be inserted here -->
                                </div>
                            </div>
                            <div class="text-center">
                                <h3 id="notificationTitle" class="text-lg font-medium text-gray-900 mb-2"></h3>
                                <p id="notificationMessage" class="text-sm text-gray-600 mb-6"></p>
                                <button onclick="closeNotificationModal()" 
                                        class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg">
                                    OK
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($currentPage === 'lokasi'): ?>
                <!-- Location Settings -->
                <?php 
                // Debug: Check locations variable in template
                error_log("Template - Locations variable type: " . gettype($locations));
                error_log("Template - Locations count: " . (is_array($locations) ? count($locations) : 'NOT ARRAY'));
                if (is_array($locations) && !empty($locations)) {
                    error_log("Template - First location in template: " . json_encode($locations[0]));
                }
                ?>
                <div class="space-y-6">
                    <div class="flex justify-between items-center">
                        <div>
                            <h3 class="text-lg text-gray-900">Pengaturan Lokasi Absensi GPS</h3>
                            <p class="text-sm text-gray-600">Kelola lokasi yang diizinkan untuk absensi</p>
                        </div>
                        <div class="flex gap-2">
                            <a href="check_locations.php" target="_blank" class="px-3 py-2 bg-gray-600 hover:bg-gray-700 text-white rounded-lg text-sm">
                                🔍 Debug Data
                            </a>
                            <button onclick="openAddLocationModal()" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg flex items-center gap-2">
                                <i data-lucide="map-pin" class="w-4 h-4"></i>
                                Tambah Lokasi
                            </button>
                        </div>
                    </div>

                    <div class="bg-white p-6 rounded-lg border">
                        <h4 class="text-gray-900 mb-4">Preview Peta Lokasi</h4>
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <div>
                                <h5 class="text-sm font-medium text-gray-700 mb-3">Koordinat Aktif</h5>
                                <div class="space-y-2">
                                    <?php 
                                    // Debug: Show locations data
                                    error_log("Locations in view: " . count($locations));
                                    
                                    $hasActiveLocation = false;
                                    if (!empty($locations)): 
                                        foreach ($locations as $location): 
                                            if ($location['is_active']): 
                                                $hasActiveLocation = true;
                                    ?>
                                            <div class="flex items-center justify-between p-3 bg-green-50 rounded-lg border border-green-200">
                                                <div>
                                                    <p class="text-sm font-medium text-green-900"><?php echo htmlspecialchars($location['nama']); ?></p>
                                                    <p class="text-xs text-green-700"><?php echo $location['latitude']; ?>, <?php echo $location['longitude']; ?></p>
                                                    <p class="text-xs text-green-600">Radius: <?php echo $location['radius']; ?>m</p>
                                                </div>
                                                <button onclick="showLocationOnMap(<?php echo $location['latitude']; ?>, <?php echo $location['longitude']; ?>, <?php echo $location['radius']; ?>, <?php echo $location['id']; ?>)" 
                                                        class="px-3 py-1 bg-green-600 text-white text-xs rounded hover:bg-green-700">
                                                    Lihat
                                                </button>
                                            </div>
                                    <?php 
                                            endif; 
                                        endforeach; 
                                    endif; 
                                    
                                    if (!$hasActiveLocation): 
                                    ?>
                                        <div class="text-center py-8 text-gray-500">
                                            <i data-lucide="map-pin" class="w-8 h-8 mx-auto mb-2 text-gray-400"></i>
                                            <p class="text-sm">Belum ada lokasi aktif</p>
                                            <?php if (!empty($locations)): ?>
                                                <p class="text-xs text-gray-400 mt-1">Ada <?php echo count($locations); ?> lokasi terdaftar, tapi belum ada yang aktif</p>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div>
                                <div id="mapContainer" class="w-full h-64 bg-gray-100 rounded-lg border relative overflow-hidden">
                                    <div id="mapPlaceholder" class="absolute inset-0 flex items-center justify-center z-10">
                                        <div class="text-center">
                                            <i data-lucide="map" class="w-12 h-12 text-gray-400 mx-auto mb-2"></i>
                                            <p class="text-sm text-gray-600">Preview Peta</p>
                                            <p class="text-xs text-gray-500">Klik "Lihat" untuk menampilkan lokasi</p>
                                        </div>
                                    </div>
                                    <div id="leafletMap" class="absolute inset-0 w-full h-full rounded-lg z-20" style="display: none;"></div>
                                </div>
                                <div class="mt-2 text-xs text-gray-500 text-center">
                                </div>
                                <div class="mt-2 text-center">
                                    <button onclick="resetMapView()" 
                                            class="px-3 py-1 text-xs text-gray-600 hover:text-gray-800 hover:bg-gray-100 rounded">
                                        Reset Tampilan
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white p-6 rounded-lg border">
                        <h4 class="text-gray-900 mb-4">Lokasi Terdaftar</h4>
                        <div class="table-container">
                            <table class="w-full">
                                <thead>
                                    <tr class="border-b">
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Nama Lokasi</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Alamat</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Koordinat</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Radius</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Status</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    // Debug: Show locations count in table
                                    error_log("Table locations count: " . count($locations));
                                    if (empty($locations)): 
                                    ?>
                                        <tr>
                                            <td colspan="6" class="py-8 px-4 text-center text-gray-500">
                                                Belum ada lokasi terdaftar
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($locations as $location): ?>
                                        <tr class="border-b">
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($location['nama']); ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($location['alamat']); ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900 font-mono"><?php echo $location['latitude']; ?>, <?php echo $location['longitude']; ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo $location['radius']; ?> meter</td>
                                            <td class="py-3 px-4">
                                                <?php if ($location['is_active']): ?>
                                                    <span class="px-2 py-1 bg-green-100 text-green-700 text-xs rounded-full">Aktif</span>
                                                <?php else: ?>
                                                    <span class="px-2 py-1 bg-gray-100 text-gray-700 text-xs rounded-full">Nonaktif</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-3 px-4">
                                                <div class="flex gap-2">
                                                    <button onclick="openEditLocationModal(<?php echo htmlspecialchars(json_encode($location)); ?>)" 
                                                            class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors" 
                                                            title="Edit Lokasi">
                                                        <i data-lucide="edit" class="w-4 h-4"></i>
                                                    </button>
                                                    <button onclick="toggleLocationStatus(<?php echo $location['id']; ?>, '<?php echo htmlspecialchars($location['nama']); ?>', <?php echo $location['is_active'] ? 'true' : 'false'; ?>)" 
                                                            class="p-2 text-orange-600 hover:bg-orange-50 rounded-lg transition-colors" 
                                                            title="<?php echo $location['is_active'] ? 'Nonaktifkan' : 'Aktifkan'; ?>">
                                                        <i data-lucide="<?php echo $location['is_active'] ? 'eye-off' : 'eye'; ?>" class="w-4 h-4"></i>
                                                    </button>
                                                    <button onclick="deleteLocation(<?php echo $location['id']; ?>, '<?php echo htmlspecialchars($location['nama']); ?>')" 
                                                            class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition-colors" 
                                                            title="Hapus Lokasi">
                                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                
                <!-- Add Location Modal -->
                <div id="addLocationModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
                    <div class="flex items-center justify-center min-h-screen p-4">
                        <div class="bg-white rounded-lg p-6 w-full max-w-lg">
                            <h3 class="text-lg font-medium text-gray-900 mb-4">Tambah Lokasi Baru</h3>
                            <form method="POST">
                                <input type="hidden" name="action" value="add_location">
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lokasi</label>
                                        <input type="text" name="nama" required 
                                               placeholder="Kantor ICONNET Jakarta"
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Alamat</label>
                                        <textarea name="alamat" required rows="2"
                                                  placeholder="Jl. Contoh No. 123, Jakarta Pusat"
                                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                                    </div>
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Latitude</label>
                                            <input type="number" name="latitude" step="any" required 
                                                   placeholder="-6.2088"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Longitude</label>
                                            <input type="number" name="longitude" step="any" required 
                                                   placeholder="106.8456"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Radius Validasi (meter)</label>
                                        <input type="number" name="radius" required min="10" max="1000" value="50"
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                </div>
                                <div class="flex justify-end gap-3 mt-6">
                                    <button type="button" onclick="closeAddLocationModal()" 
                                            class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                                        Batal
                                    </button>
                                    <button type="submit" 
                                            class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg">
                                        Tambah
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Edit Location Modal -->
                <div id="editLocationModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
                    <div class="flex items-center justify-center min-h-screen p-4">
                        <div class="bg-white rounded-lg p-6 w-full max-w-lg">
                            <h3 class="text-lg font-medium text-gray-900 mb-4">Edit Lokasi</h3>
                            <form method="POST" id="editLocationForm">
                                <input type="hidden" name="action" value="update_location">
                                <input type="hidden" name="location_id" id="edit_location_id">
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lokasi</label>
                                        <input type="text" name="nama" id="edit_location_nama" required 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Alamat</label>
                                        <textarea name="alamat" id="edit_location_alamat" required rows="2"
                                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                                    </div>
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Latitude</label>
                                            <input type="number" name="latitude" id="edit_location_latitude" step="any" required 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Longitude</label>
                                            <input type="number" name="longitude" id="edit_location_longitude" step="any" required 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Radius Validasi (meter)</label>
                                        <input type="number" name="radius" id="edit_location_radius" required min="10" max="1000"
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                </div>
                                <div class="flex justify-end gap-3 mt-6">
                                    <button type="button" onclick="closeEditLocationModal()" 
                                            class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                                        Batal
                                    </button>
                                    <button type="submit" 
                                            class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg">
                                        Simpan
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Location Action Forms -->
                <form method="POST" id="toggleLocationForm" style="display: none;">
                    <input type="hidden" name="action" value="toggle_location">
                    <input type="hidden" name="location_id" id="toggle_location_id">
                </form>
                
                <form method="POST" id="deleteLocationForm" style="display: none;">
                    <input type="hidden" name="action" value="delete_location">
                    <input type="hidden" name="location_id" id="delete_location_id">
                </form>
                <?php endif; ?>

                <?php if ($currentPage === 'laporan'): ?>
                <!-- Reports -->
                <div class="space-y-6">
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
                            <h3 class="text-lg text-gray-900">Rekap & Cetak Laporan</h3>
                            <button class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg flex items-center gap-2">
                                <i data-lucide="download" class="w-4 h-4"></i>
                                Export PDF
                            </button>
                        </div>

                        <form class="space-y-4">
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                                <div class="space-y-2">
                                    <label class="text-sm font-medium text-gray-700">Periode Dari</label>
                                    <input type="date" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                </div>
                                <div class="space-y-2">
                                    <label class="text-sm font-medium text-gray-700">Periode Sampai</label>
                                    <input type="date" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                </div>
                                <div class="space-y-2">
                                    <label class="text-sm font-medium text-gray-700">Jenis Laporan</label>
                                    <select class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option>Semua Laporan</option>
                                        <option>Laporan Absensi</option>
                                        <option>Laporan Aktivitas</option>
                                        <option>Laporan Izin</option>
                                    </select>
                                </div>
                            </div>

                            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg mb-6">Tampilkan Laporan</button>
                        </form>

                        <div class="border-t pt-6">
                            <h4 class="text-gray-900 mb-4">Ringkasan Laporan</h4>
                            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                                <div class="p-4 bg-blue-50 rounded-lg">
                                    <p class="text-2xl text-blue-600 mb-1">1,245</p>
                                    <p class="text-xs text-gray-600">Total Absensi</p>
                                </div>
                                <div class="p-4 bg-green-50 rounded-lg">
                                    <p class="text-2xl text-green-600 mb-1">342</p>
                                    <p class="text-xs text-gray-600">Laporan Aktivitas</p>
                                </div>
                                <div class="p-4 bg-orange-50 rounded-lg">
                                    <p class="text-2xl text-orange-600 mb-1">28</p>
                                    <p class="text-xs text-gray-600">Pengajuan Izin</p>
                                </div>
                                <div class="p-4 bg-purple-50 rounded-lg">
                                    <p class="text-2xl text-purple-600 mb-1">24</p>
                                    <p class="text-xs text-gray-600">Pengguna Aktif</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white p-6 rounded-lg border">
                        <h4 class="text-gray-900 mb-4">Riwayat Export Laporan</h4>
                        <div class="table-container">
                            <table class="w-full">
                                <thead>
                                    <tr class="border-b">
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Tanggal Export</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Jenis Laporan</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Periode</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Dibuat Oleh</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($exportHistory as $export): ?>
                                    <tr class="border-b">
                                        <td class="py-3 px-4 text-sm text-gray-900"><?php echo $export['tanggal']; ?></td>
                                        <td class="py-3 px-4 text-sm text-gray-900"><?php echo $export['jenis']; ?></td>
                                        <td class="py-3 px-4 text-sm text-gray-900"><?php echo $export['periode']; ?></td>
                                        <td class="py-3 px-4 text-sm text-gray-900"><?php echo $export['dibuat_oleh']; ?></td>
                                        <td class="py-3 px-4">
                                            <button class="px-3 py-1 text-sm text-gray-600 hover:bg-gray-100 rounded flex items-center gap-2">
                                                <i data-lucide="download" class="w-4 h-4"></i>
                                                Download
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script>
        // Initialize Lucide icons
        lucide.createIcons();

        // Mobile menu functionality
        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        const mobileMenuOverlay = document.getElementById('mobileMenuOverlay');
        const mobileSidebar = document.getElementById('mobileSidebar');

        mobileMenuBtn.addEventListener('click', () => {
            mobileMenuOverlay.classList.remove('hidden');
            setTimeout(() => {
                mobileSidebar.classList.remove('sidebar-hidden');
                mobileSidebar.classList.add('sidebar-visible');
            }, 10);
        });

        mobileMenuOverlay.addEventListener('click', (e) => {
            if (e.target === mobileMenuOverlay) {
                mobileSidebar.classList.remove('sidebar-visible');
                mobileSidebar.classList.add('sidebar-hidden');
                setTimeout(() => {
                    mobileMenuOverlay.classList.add('hidden');
                }, 300);
            }
        });

        // Initialize charts if on dashboard
        <?php if ($currentPage === 'dashboard'): ?>
        document.addEventListener('DOMContentLoaded', function() {
            // Monthly Attendance Chart
            const attendanceCtx = document.getElementById('attendanceChart');
            if (attendanceCtx) {
                new Chart(attendanceCtx.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: <?php echo json_encode(array_column($attendanceData, 'bulan')); ?>,
                        datasets: [
                            {
                                label: 'Hadir',
                                data: <?php echo json_encode(array_column($attendanceData, 'hadir')); ?>,
                                backgroundColor: '#22c55e'
                            },
                            {
                                label: 'Izin',
                                data: <?php echo json_encode(array_column($attendanceData, 'izin')); ?>,
                                backgroundColor: '#f59e0b'
                            },
                            {
                                label: 'Alpha',
                                data: <?php echo json_encode(array_column($attendanceData, 'alpha')); ?>,
                                backgroundColor: '#ef4444'
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true
                            }
                        }
                    }
                });
            }

            // Weekly Attendance Chart
            const dailyCtx = document.getElementById('dailyChart');
            if (dailyCtx) {
                new Chart(dailyCtx.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: <?php echo json_encode(array_column($dailyAttendanceData, 'hari')); ?>,
                        datasets: [{
                            label: 'Jumlah Mahasiswa',
                            data: <?php echo json_encode(array_column($dailyAttendanceData, 'peserta')); ?>,
                            borderColor: '#2563eb',
                            backgroundColor: 'rgba(37, 99, 235, 0.1)',
                            borderWidth: 2,
                            fill: true,
                            tension: 0.4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    stepSize: 1
                                }
                            }
                        }
                    }
                });
            }
        });
        <?php endif; ?>
        
        // Show notification if there's a message from PHP
        <?php if (isset($success_message)): ?>
        document.addEventListener('DOMContentLoaded', function() {
            showNotification('success', 'Berhasil!', '<?php echo addslashes($success_message); ?>');
        });
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
        document.addEventListener('DOMContentLoaded', function() {
            showNotification('error', 'Error!', '<?php echo addslashes($error_message); ?>');
        });
        <?php endif; ?>
        
        // Modal functions for participant management
        function openAddModal() {
            document.getElementById('addModal').classList.remove('hidden');
        }
        
        function closeAddModal() {
            document.getElementById('addModal').classList.add('hidden');
        }
        
        function openEditModal(participant) {
            document.getElementById('edit_user_id').value = participant.id;
            document.getElementById('edit_username').value = participant.username;
            document.getElementById('edit_nama_lengkap').value = participant.nama_lengkap;
            document.getElementById('edit_email').value = participant.email;
            document.getElementById('editModal').classList.remove('hidden');
        }
        
        function closeEditModal() {
            document.getElementById('editModal').classList.add('hidden');
        }
        
        function deleteParticipant(userId, nama) {
            if (confirm('Apakah Anda yakin ingin menghapus user "' + nama + '"? Tindakan ini tidak dapat dibatalkan.')) {
                document.getElementById('delete_user_id').value = userId;
                document.getElementById('deleteForm').submit();
            }
        }
        
        function filterByRole(role) {
            const currentUrl = new URL(window.location);
            currentUrl.searchParams.set('role', role);
            window.location.href = currentUrl.toString();
        }
        
        // Notification Modal Functions
        function showNotification(type, title, message) {
            const modal = document.getElementById('notificationModal');
            const icon = document.getElementById('notificationIcon');
            const titleEl = document.getElementById('notificationTitle');
            const messageEl = document.getElementById('notificationMessage');
            
            // Clear previous classes
            icon.className = 'w-16 h-16 rounded-full flex items-center justify-center';
            
            if (type === 'success') {
                icon.classList.add('bg-green-100');
                icon.innerHTML = '<i data-lucide="check" class="w-8 h-8 text-green-600"></i>';
                titleEl.className = 'text-lg font-medium text-green-900 mb-2';
            } else if (type === 'error') {
                icon.classList.add('bg-red-100');
                icon.innerHTML = '<i data-lucide="x" class="w-8 h-8 text-red-600"></i>';
                titleEl.className = 'text-lg font-medium text-red-900 mb-2';
            }
            
            titleEl.textContent = title;
            messageEl.textContent = message;
            modal.classList.remove('hidden');
            
            // Reinitialize lucide icons
            lucide.createIcons();
        }
        
        function closeNotificationModal() {
            document.getElementById('notificationModal').classList.add('hidden');
        }
        
        // Close notification modal when clicking outside
        document.getElementById('notificationModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeNotificationModal();
            }
        });
        
        // Location Management Functions
        function openAddLocationModal() {
            document.getElementById('addLocationModal').classList.remove('hidden');
        }
        
        function closeAddLocationModal() {
            document.getElementById('addLocationModal').classList.add('hidden');
        }
        
        function openEditLocationModal(location) {
            document.getElementById('edit_location_id').value = location.id;
            document.getElementById('edit_location_nama').value = location.nama;
            document.getElementById('edit_location_alamat').value = location.alamat;
            document.getElementById('edit_location_latitude').value = location.latitude;
            document.getElementById('edit_location_longitude').value = location.longitude;
            document.getElementById('edit_location_radius').value = location.radius;
            document.getElementById('editLocationModal').classList.remove('hidden');
        }
        
        function closeEditLocationModal() {
            document.getElementById('editLocationModal').classList.add('hidden');
        }
        
        function toggleLocationStatus(locationId, nama, isActive) {
            const action = isActive ? 'menonaktifkan' : 'mengaktifkan';
            if (confirm('Apakah Anda yakin ingin ' + action + ' lokasi "' + nama + '"?')) {
                document.getElementById('toggle_location_id').value = locationId;
                document.getElementById('toggleLocationForm').submit();
            }
        }
        
        function deleteLocation(locationId, nama) {
            if (confirm('Apakah Anda yakin ingin menghapus lokasi "' + nama + '"? Tindakan ini tidak dapat dibatalkan.')) {
                document.getElementById('delete_location_id').value = locationId;
                document.getElementById('deleteLocationForm').submit();
            }
        }
        
        // Close location modals when clicking outside
        document.getElementById('addLocationModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeAddLocationModal();
            }
        });
        
        document.getElementById('editLocationModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeEditLocationModal();
            }
        });
        
        // Map Functions - Stable with quick transitions
        function showLocationOnMap(lat, lng, radius, locationId) {
            console.log('Showing location:', lat, lng, radius, locationId);
            
            const mapPlaceholder = document.getElementById('mapPlaceholder');
            const leafletMap = document.getElementById('leafletMap');
            
            if (mapPlaceholder && leafletMap) {
                // Quick fade out placeholder
                mapPlaceholder.classList.add('map-fade-out');
                
                // After 0.5 seconds, hide placeholder and show map
                setTimeout(() => {
                    mapPlaceholder.style.display = 'none';
                    mapPlaceholder.classList.remove('map-fade-out');
                    
                    // Show map immediately
                    leafletMap.style.display = 'block';
                    leafletMap.classList.add('map-fade-in');
                    
                    // Clear and load map content
                    leafletMap.innerHTML = '';
                    
                    const mapUrl = `https://www.openstreetmap.org/export/embed.html?bbox=${lng-0.005},${lat-0.005},${lng+0.005},${lat+0.005}&layer=mapnik&marker=${lat},${lng}`;
                    
                    leafletMap.innerHTML = `
                        <div class="relative w-full h-full">
                            <iframe 
                                src="${mapUrl}" 
                                class="w-full h-full rounded-lg"
                                title="Peta Lokasi"
                                style="border: none; min-height: 256px;"
                                frameborder="0"
                                scrolling="no">
                            </iframe>
                        </div>
                    `;
                    
                    // Add info box separately to prevent it from being affected by iframe
                    setTimeout(() => {
                        const infoBox = document.createElement('div');
                        infoBox.className = 'map-info-box';
                        infoBox.innerHTML = `
                            <div style="font-weight: 600; color: #111827; margin-bottom: 4px;">Lokasi ${locationId}</div>
                            <div style="color: #4b5563; font-size: 12px; margin-bottom: 2px;">Koordinat: ${lat}, ${lng}</div>
                            <div style="color: #4b5563; font-size: 12px;">Radius: ${radius}m</div>
                        `;
                        leafletMap.appendChild(infoBox);
                        
                        // Make sure info box stays visible initially
                        infoBox.style.display = 'block';
                        infoBox.style.visibility = 'visible';
                        infoBox.style.opacity = '1';
                        
                        // Hide info box after 1 second with fade out animation
                        setTimeout(() => {
                            infoBox.classList.add('info-box-fade-out');
                            
                            // Remove info box completely after fade out animation
                            setTimeout(() => {
                                if (infoBox.parentNode) {
                                    infoBox.parentNode.removeChild(infoBox);
                                }
                            }, 500); // Wait for fade out animation to complete
                        }, 1000); // Show for 1 second
                    }, 200);
                    
                    console.log('Map displayed successfully');
                    
                    // Remove animation class after animation completes
                    setTimeout(() => {
                        leafletMap.classList.remove('map-fade-in');
                    }, 500);
                    
                }, 500);
            } else {
                console.error('Map containers not found');
            }
        }
        
        function resetMapView() {
            console.log('Resetting map view');
            
            const mapPlaceholder = document.getElementById('mapPlaceholder');
            const leafletMap = document.getElementById('leafletMap');
            
            if (mapPlaceholder && leafletMap) {
                // Quick fade out map
                leafletMap.classList.add('map-fade-out');
                
                // After 0.5 seconds, hide map and show placeholder
                setTimeout(() => {
                    leafletMap.style.display = 'none';
                    leafletMap.innerHTML = '';
                    leafletMap.classList.remove('map-fade-out');
                    
                    mapPlaceholder.style.display = 'flex';
                    mapPlaceholder.classList.add('map-fade-in');
                    
                    // Reinitialize lucide icons
                    lucide.createIcons();
                    
                    console.log('Map reset successfully');
                    
                    // Remove animation class after animation completes
                    setTimeout(() => {
                        mapPlaceholder.classList.remove('map-fade-in');
                    }, 500);
                    
                }, 500);
            } else {
                console.error('Map containers not found for reset');
            }
        }
        
        // Initialize lucide icons when page loads
        document.addEventListener('DOMContentLoaded', function() {
            lucide.createIcons();
        });
        
        // Close modals when clicking outside
        document.getElementById('addModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeAddModal();
            }
        });
        
        document.getElementById('editModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeEditModal();
            }
        });
    </script>
</body>
</html>