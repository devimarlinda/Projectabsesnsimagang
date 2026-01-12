<?php
session_start();
require_once 'config.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login-page.php');
    exit();
}

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: login-page.php');
    exit;
}

// Get database connection
$db = Database::getInstance()->getConnection();

// Get filter parameters
$month_filter = $_GET['month'] ?? date('Y-m');
$user_filter = $_GET['user'] ?? '';
$user_search = $_GET['user_search'] ?? '';
$report_type = $_GET['type'] ?? 'attendance';
$export = $_GET['export'] ?? '';

// Get date range for the selected month
$start_date = $month_filter . '-01';
$end_date = date('Y-m-t', strtotime($start_date));

// Build WHERE clause for filters
$where_conditions = [];
$params = [];

if ($user_filter) {
    $where_conditions[] = "u.id = ?";
    $params[] = $user_filter;
}

$where_clause = !empty($where_conditions) ? "AND " . implode(" AND ", $where_conditions) : "";

// Handle CSV export
if ($export === 'csv') {
    // Set headers for CSV download
    $filename = 'rekap-laporan-' . $report_type . '-' . $month_filter . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    // Create output stream
    $output = fopen('php://output', 'w');
    
    // Add BOM for UTF-8
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    if ($report_type === 'attendance') {
        // Export attendance data
        fputcsv($output, ['Nama', 'Role', 'Universitas', 'Total Masuk', 'Total Keluar', 'Total Terlambat', 'Persentase Kehadiran']);
        
        try {
            $sql = "SELECT 
                u.id,
                u.nama_lengkap,
                u.role,
                u.universitas,
                COUNT(CASE WHEN a.type = 'masuk' AND DATE(a.timestamp) >= ? AND DATE(a.timestamp) <= ? THEN 1 END) as total_masuk,
                COUNT(CASE WHEN a.type = 'keluar' AND DATE(a.timestamp) >= ? AND DATE(a.timestamp) <= ? THEN 1 END) as total_keluar,
                COUNT(CASE WHEN a.type = 'masuk' AND a.status = 'terlambat' AND DATE(a.timestamp) >= ? AND DATE(a.timestamp) <= ? THEN 1 END) as total_terlambat
                FROM users u
                LEFT JOIN absensi a ON u.id = a.user_id
                WHERE u.role = 'magang' $where_clause
                GROUP BY u.id, u.nama_lengkap, u.role, u.universitas
                ORDER BY u.nama_lengkap";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([$start_date, $end_date, $start_date, $end_date, $start_date, $end_date, ...$params]);
            $data = $stmt->fetchAll();
            
            foreach ($data as $row) {
                $working_days = 22;
                $attendance_percentage = $working_days > 0 ? round(($row['total_masuk'] / $working_days) * 100, 1) : 0;
                
                fputcsv($output, [
                    $row['nama_lengkap'],
                    ucfirst($row['role']),
                    $row['universitas'] ?? '-',
                    $row['total_masuk'],
                    $row['total_keluar'],
                    $row['total_terlambat'],
                    $attendance_percentage . '%'
                ]);
            }
        } catch (PDOException $e) {
            fputcsv($output, ['Error: ' . $e->getMessage()]);
        }
        
    } elseif ($report_type === 'leave') {
        // Export leave data
        fputcsv($output, ['Nama', 'Pending', 'Disetujui', 'Ditolak', 'Total']);
        
        try {
            $sql = "SELECT 
                u.id,
                u.nama_lengkap,
                COUNT(CASE WHEN p.status = 'pending' AND DATE(p.tanggal_mulai) >= ? AND DATE(p.tanggal_mulai) <= ? THEN 1 END) as izin_pending,
                COUNT(CASE WHEN p.status = 'disetujui' AND DATE(p.tanggal_mulai) >= ? AND DATE(p.tanggal_mulai) <= ? THEN 1 END) as izin_approved,
                COUNT(CASE WHEN p.status = 'ditolak' AND DATE(p.tanggal_mulai) >= ? AND DATE(p.tanggal_mulai) <= ? THEN 1 END) as izin_rejected
                FROM users u
                LEFT JOIN pengajuan_izin p ON u.id = p.user_id
                WHERE u.role = 'magang' $where_clause
                GROUP BY u.id, u.nama_lengkap
                ORDER BY u.nama_lengkap";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([$start_date, $end_date, $start_date, $end_date, $start_date, $end_date, ...$params]);
            $data = $stmt->fetchAll();
            
            foreach ($data as $row) {
                $total = $row['izin_pending'] + $row['izin_approved'] + $row['izin_rejected'];
                
                fputcsv($output, [
                    $row['nama_lengkap'],
                    $row['izin_pending'],
                    $row['izin_approved'],
                    $row['izin_rejected'],
                    $total
                ]);
            }
        } catch (PDOException $e) {
            fputcsv($output, ['Error: ' . $e->getMessage()]);
        }
        
    } else {
        // Export activity data
        fputcsv($output, ['Nama', 'Total Laporan', 'Rata-rata per Hari', 'Status']);
        
        try {
            $sql = "SELECT 
                u.id,
                u.nama_lengkap,
                COUNT(la.id) as total_laporan
                FROM users u
                LEFT JOIN laporan_aktivitas la ON u.id = la.user_id AND DATE(la.tanggal) >= ? AND DATE(la.tanggal) <= ?
                WHERE u.role = 'magang' $where_clause
                GROUP BY u.id, u.nama_lengkap
                ORDER BY u.nama_lengkap";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([$start_date, $end_date, ...$params]);
            $data = $stmt->fetchAll();
            
            foreach ($data as $row) {
                $working_days = 22;
                $avg_per_day = $working_days > 0 ? round($row['total_laporan'] / $working_days, 1) : 0;
                
                $status = 'Perlu Ditingkatkan';
                if ($row['total_laporan'] >= 20) $status = 'Sangat Baik';
                elseif ($row['total_laporan'] >= 10) $status = 'Baik';
                
                fputcsv($output, [
                    $row['nama_lengkap'],
                    $row['total_laporan'],
                    $avg_per_day,
                    $status
                ]);
            }
        } catch (PDOException $e) {
            fputcsv($output, ['Error: ' . $e->getMessage()]);
        }
    }
    
    fclose($output);
    exit;
}

$where_clause = !empty($where_conditions) ? "AND " . implode(" AND ", $where_conditions) : "";

// Get attendance statistics
try {
    $sql = "SELECT 
        u.id,
        u.nama_lengkap,
        u.role,
        u.universitas,
        COUNT(CASE WHEN a.type = 'masuk' AND DATE(a.timestamp) >= ? AND DATE(a.timestamp) <= ? THEN 1 END) as total_masuk,
        COUNT(CASE WHEN a.type = 'keluar' AND DATE(a.timestamp) >= ? AND DATE(a.timestamp) <= ? THEN 1 END) as total_keluar,
        COUNT(CASE WHEN a.type = 'masuk' AND a.status = 'terlambat' AND DATE(a.timestamp) >= ? AND DATE(a.timestamp) <= ? THEN 1 END) as total_terlambat
        FROM users u
        LEFT JOIN absensi a ON u.id = a.user_id
        WHERE u.role = 'magang' $where_clause
        GROUP BY u.id, u.nama_lengkap, u.role, u.universitas
        ORDER BY u.nama_lengkap";
    
    $stmt = $db->prepare($sql);
    $stmt->execute([$start_date, $end_date, $start_date, $end_date, $start_date, $end_date, ...$params]);
    $attendance_data = $stmt->fetchAll();
    
    // Debug: Log the query and results
    error_log("Attendance Query: " . $sql);
    error_log("Date range: $start_date to $end_date");
    error_log("Attendance data count: " . count($attendance_data));
    if (!empty($attendance_data)) {
        error_log("First attendance record: " . print_r($attendance_data[0], true));
    }
} catch (PDOException $e) {
    $attendance_data = [];
    error_log("Error fetching attendance data: " . $e->getMessage());
}

// Get leave requests statistics
try {
    $sql = "SELECT 
        u.id,
        u.nama_lengkap,
        COUNT(CASE WHEN p.status = 'pending' AND DATE(p.tanggal_mulai) BETWEEN ? AND ? THEN 1 END) as izin_pending,
        COUNT(CASE WHEN p.status = 'disetujui' AND DATE(p.tanggal_mulai) BETWEEN ? AND ? THEN 1 END) as izin_approved,
        COUNT(CASE WHEN p.status = 'ditolak' AND DATE(p.tanggal_mulai) BETWEEN ? AND ? THEN 1 END) as izin_rejected
        FROM users u
        LEFT JOIN pengajuan_izin p ON u.id = p.user_id
        WHERE u.role = 'magang' $where_clause
        GROUP BY u.id, u.nama_lengkap
        ORDER BY u.nama_lengkap";
    
    $stmt = $db->prepare($sql);
    $stmt->execute([$start_date, $end_date, $start_date, $end_date, $start_date, $end_date, ...$params]);
    $leave_data = $stmt->fetchAll();
} catch (PDOException $e) {
    $leave_data = [];
    error_log("Error fetching leave data: " . $e->getMessage());
}

// Get activity reports statistics
try {
    $sql = "SELECT 
        u.id,
        u.nama_lengkap,
        COUNT(la.id) as total_laporan
        FROM users u
        LEFT JOIN laporan_aktivitas la ON u.id = la.user_id AND DATE(la.tanggal) BETWEEN ? AND ?
        WHERE u.role = 'magang' $where_clause
        GROUP BY u.id, u.nama_lengkap
        ORDER BY u.nama_lengkap";
    
    $stmt = $db->prepare($sql);
    $stmt->execute([$start_date, $end_date, ...$params]);
    $activity_data = $stmt->fetchAll();
} catch (PDOException $e) {
    $activity_data = [];
    error_log("Error fetching activity data: " . $e->getMessage());
}

// Get users for filter dropdown (only mahasiswa)
try {
    $stmt = $db->query("SELECT id, nama_lengkap FROM users WHERE role = 'magang' ORDER BY nama_lengkap");
    $users = $stmt->fetchAll();
} catch (PDOException $e) {
    $users = [];
    error_log("Error fetching users: " . $e->getMessage());
}

// Calculate overall statistics
$total_users = count($attendance_data);
$total_present = array_sum(array_column($attendance_data, 'total_masuk'));
$total_late = array_sum(array_column($attendance_data, 'total_terlambat'));
$total_leave_requests = array_sum(array_column($leave_data, 'izin_pending')) + 
                       array_sum(array_column($leave_data, 'izin_approved')) + 
                       array_sum(array_column($leave_data, 'izin_rejected'));
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Laporan - ICONNET</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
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
                <a href="admin-dashboard.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                    <i data-lucide="layout-dashboard" class="w-5 h-5"></i>
                    <span class="text-sm">Dashboard</span>
                </a>
                <a href="data-pengguna.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                    <i data-lucide="users" class="w-5 h-5"></i>
                    <span class="text-sm">Data Pengguna</span>
                </a>
                <a href="pengaturan-lokasi.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                    <i data-lucide="map-pin" class="w-5 h-5"></i>
                    <span class="text-sm">Pengaturan Lokasi</span>
                </a>
                <a href="rekap-laporan.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors bg-blue-50 text-blue-700">
                    <i data-lucide="file-text" class="w-5 h-5"></i>
                    <span class="text-sm">Rekap Laporan</span>
                </a>
            </nav>

            <div class="absolute bottom-0 w-64 p-4 border-t border-gray-200 bg-white">
                <a href="?logout=1" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 transition-colors">
                    <i data-lucide="log-out" class="w-5 h-5"></i>
                    <span class="text-sm">Keluar</span>
                </a>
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
                    <a href="admin-dashboard.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                        <i data-lucide="layout-dashboard" class="w-5 h-5"></i>
                        <span class="text-sm">Dashboard</span>
                    </a>
                    <a href="data-pengguna.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                        <i data-lucide="users" class="w-5 h-5"></i>
                        <span class="text-sm">Data Pengguna</span>
                    </a>
                    <a href="pengaturan-lokasi.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                        <i data-lucide="map-pin" class="w-5 h-5"></i>
                        <span class="text-sm">Pengaturan Lokasi</span>
                    </a>
                    <a href="rekap-laporan.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors bg-blue-50 text-blue-700">
                        <i data-lucide="file-text" class="w-5 h-5"></i>
                        <span class="text-sm">Rekap Laporan</span>
                    </a>
                </nav>

                <div class="absolute bottom-0 w-64 p-4 border-t border-gray-200 bg-white">
                    <a href="?logout=1" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 transition-colors">
                        <i data-lucide="log-out" class="w-5 h-5"></i>
                        <span class="text-sm">Keluar</span>
                    </a>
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
                            <h2 class="text-lg text-gray-900">Rekap Laporan</h2>
                            <p class="text-sm text-gray-500">Administrator</p>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Page Content -->
            <div class="p-4 lg:p-8 content-with-fixed-header">
                <!-- Statistics -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-blue-100 p-3 rounded-lg">
                                <i data-lucide="users" class="w-6 h-6 text-blue-600"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">Total Pengguna</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $total_users; ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-green-100 p-3 rounded-lg">
                                <i data-lucide="check-circle" class="w-6 h-6 text-green-600"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">Total Kehadiran</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $total_present; ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-orange-100 p-3 rounded-lg">
                                <i data-lucide="clock" class="w-6 h-6 text-orange-600"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">Total Terlambat</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $total_late; ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-purple-100 p-3 rounded-lg">
                                <i data-lucide="file-text" class="w-6 h-6 text-purple-600"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">Pengajuan Izin</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $total_leave_requests; ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="bg-white p-6 rounded-lg border mb-6">
                    <div class="mb-4">
                        <h3 class="text-lg text-gray-900">Filter Laporan</h3>
                        <p class="text-sm text-gray-600 mt-1">Pilih periode dan pengguna untuk melihat laporan</p>
                    </div>
                    <form method="GET" class="flex flex-wrap gap-4 items-end">
                        <div class="flex-1 min-w-48">
                            <label for="month" class="block text-sm text-gray-700 mb-1">Bulan</label>
                            <input type="month" id="month" name="month" value="<?php echo $month_filter; ?>" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div class="flex-1 min-w-48">
                            <label for="user_search" class="block text-sm text-gray-700 mb-1">Mahasiswa</label>
                            <div class="relative">
                                <input type="text" 
                                       id="user_search" 
                                       name="user_search" 
                                       placeholder="Ketik nama mahasiswa..." 
                                       value="<?php 
                                           if ($user_filter) {
                                               foreach ($users as $user) {
                                                   if ($user['id'] == $user_filter) {
                                                       echo htmlspecialchars($user['nama_lengkap']);
                                                       break;
                                                   }
                                               }
                                           }
                                       ?>"
                                       class="w-full px-3 py-2 pr-8 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                                       autocomplete="off"
                                       onkeyup="filterUsers(this.value)"
                                       onfocus="showDropdown()"
                                       onblur="hideDropdown()">
                                <button type="button" 
                                        onclick="clearUserSelection()" 
                                        class="absolute right-2 top-1/2 transform -translate-y-1/2 text-gray-400 hover:text-gray-600"
                                        style="display: <?php echo $user_filter ? 'block' : 'none'; ?>;"
                                        id="clear_user_btn">
                                    <i data-lucide="x" class="w-4 h-4"></i>
                                </button>
                                <input type="hidden" id="user" name="user" value="<?php echo $user_filter; ?>">
                                <div id="user_dropdown" class="absolute z-10 w-full bg-white border border-gray-300 rounded-lg shadow-lg mt-1 max-h-60 overflow-y-auto hidden">
                                    <div class="p-2 text-gray-500 text-sm" id="no_results" style="display: none;">Tidak ada mahasiswa ditemukan</div>
                                    <div class="p-2 border-b border-gray-100">
                                        <button type="button" 
                                                onclick="selectUser('', 'Semua Mahasiswa')" 
                                                class="w-full text-left px-2 py-1 hover:bg-blue-50 rounded text-sm text-blue-600">
                                            Semua Mahasiswa
                                        </button>
                                    </div>
                                    <?php foreach ($users as $user): ?>
                                        <div class="user-option px-3 py-2 hover:bg-blue-50 cursor-pointer border-b border-gray-100 last:border-b-0" 
                                             data-id="<?php echo $user['id']; ?>" 
                                             data-name="<?php echo htmlspecialchars($user['nama_lengkap']); ?>"
                                             onclick="selectUser(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['nama_lengkap']); ?>')">
                                            <?php echo htmlspecialchars($user['nama_lengkap']); ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <div class="flex-1 min-w-48">
                            <label for="type" class="block text-sm text-gray-700 mb-1">Jenis Laporan</label>
                            <select id="type" name="type" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="attendance" <?php echo $report_type === 'attendance' ? 'selected' : ''; ?>>Absensi</option>
                                <option value="leave" <?php echo $report_type === 'leave' ? 'selected' : ''; ?>>Pengajuan Izin</option>
                                <option value="activity" <?php echo $report_type === 'activity' ? 'selected' : ''; ?>>Laporan Aktivitas</option>
                            </select>
                        </div>
                        <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg">Filter</button>
                        <button type="button" onclick="exportReport()" class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg flex items-center gap-2">
                            <i data-lucide="download" class="w-4 h-4"></i>
                            Export
                        </button>
                    </form>
                </div>

                <!-- Report Content -->
                <?php if ($report_type === 'attendance'): ?>
                    <!-- Attendance Report -->
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="mb-4">
                            <h3 class="text-lg text-gray-900">Laporan Absensi</h3>
                            <p class="text-sm text-gray-600 mt-1">Periode: <?php echo date('F Y', strtotime($start_date)); ?></p>
                        </div>
                        <?php if (empty($attendance_data)): ?>
                            <div class="text-center py-8 text-gray-500">
                                <div class="flex flex-col items-center">
                                    <i data-lucide="calendar-x" class="w-12 h-12 text-gray-300 mb-2"></i>
                                    <p>Tidak ada data absensi</p>
                                    <p class="text-sm mt-1">Belum ada data absensi untuk periode yang dipilih</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="table-container">
                                <table class="w-full">
                                    <thead>
                                        <tr class="border-b">
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Nama</th>
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Role</th>
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Universitas</th>
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Masuk</th>
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Keluar</th>
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Terlambat</th>
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Persentase</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($attendance_data as $data): ?>
                                        <?php 
                                            $working_days = 22; // Approximate working days per month
                                            $attendance_percentage = $working_days > 0 ? round(($data['total_masuk'] / $working_days) * 100, 1) : 0;
                                        ?>
                                        <tr class="border-b hover:bg-gray-50">
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($data['nama_lengkap']); ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo ucfirst($data['role']); ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($data['universitas'] ?? '-'); ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo $data['total_masuk']; ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo $data['total_keluar']; ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo $data['total_terlambat']; ?></td>
                                            <td class="py-3 px-4 text-sm">
                                                <span class="px-2 py-1 rounded-full text-xs <?php 
                                                    if ($attendance_percentage >= 90) echo 'bg-green-100 text-green-700';
                                                    elseif ($attendance_percentage >= 75) echo 'bg-yellow-100 text-yellow-700';
                                                    else echo 'bg-red-100 text-red-700';
                                                ?>">
                                                    <?php echo $attendance_percentage; ?>%
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                <?php elseif ($report_type === 'leave'): ?>
                    <!-- Leave Report -->
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="mb-4">
                            <h3 class="text-lg text-gray-900">Laporan Pengajuan Izin</h3>
                            <p class="text-sm text-gray-600 mt-1">Periode: <?php echo date('F Y', strtotime($start_date)); ?></p>
                        </div>
                        <?php if (empty($leave_data)): ?>
                            <div class="text-center py-8 text-gray-500">
                                <div class="flex flex-col items-center">
                                    <i data-lucide="file-x" class="w-12 h-12 text-gray-300 mb-2"></i>
                                    <p>Tidak ada data pengajuan izin</p>
                                    <p class="text-sm mt-1">Belum ada pengajuan izin untuk periode yang dipilih</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="table-container">
                                <table class="w-full">
                                    <thead>
                                        <tr class="border-b">
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Nama</th>
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Pending</th>
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Disetujui</th>
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Ditolak</th>
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($leave_data as $data): ?>
                                        <?php $total = $data['izin_pending'] + $data['izin_approved'] + $data['izin_rejected']; ?>
                                        <tr class="border-b hover:bg-gray-50">
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($data['nama_lengkap']); ?></td>
                                            <td class="py-3 px-4 text-sm">
                                                <span class="px-2 py-1 bg-yellow-100 text-yellow-700 rounded-full text-xs">
                                                    <?php echo $data['izin_pending']; ?>
                                                </span>
                                            </td>
                                            <td class="py-3 px-4 text-sm">
                                                <span class="px-2 py-1 bg-green-100 text-green-700 rounded-full text-xs">
                                                    <?php echo $data['izin_approved']; ?>
                                                </span>
                                            </td>
                                            <td class="py-3 px-4 text-sm">
                                                <span class="px-2 py-1 bg-red-100 text-red-700 rounded-full text-xs">
                                                    <?php echo $data['izin_rejected']; ?>
                                                </span>
                                            </td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo $total; ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                <?php else: ?>
                    <!-- Activity Report -->
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="mb-4">
                            <h3 class="text-lg text-gray-900">Laporan Aktivitas</h3>
                            <p class="text-sm text-gray-600 mt-1">Periode: <?php echo date('F Y', strtotime($start_date)); ?></p>
                        </div>
                        <?php if (empty($activity_data)): ?>
                            <div class="text-center py-8 text-gray-500">
                                <div class="flex flex-col items-center">
                                    <i data-lucide="clipboard-x" class="w-12 h-12 text-gray-300 mb-2"></i>
                                    <p>Tidak ada data laporan aktivitas</p>
                                    <p class="text-sm mt-1">Belum ada laporan aktivitas untuk periode yang dipilih</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="table-container">
                                <table class="w-full">
                                    <thead>
                                        <tr class="border-b">
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Nama</th>
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Total Laporan</th>
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Rata-rata per Hari</th>
                                            <th class="text-left py-3 px-4 text-sm text-gray-900">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($activity_data as $data): ?>
                                        <?php 
                                            $working_days = 22; // Approximate working days per month
                                            $avg_per_day = $working_days > 0 ? round($data['total_laporan'] / $working_days, 1) : 0;
                                        ?>
                                        <tr class="border-b hover:bg-gray-50">
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($data['nama_lengkap']); ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo $data['total_laporan']; ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo $avg_per_day; ?></td>
                                            <td class="py-3 px-4 text-sm">
                                                <span class="px-2 py-1 rounded-full text-xs <?php 
                                                    if ($data['total_laporan'] >= 20) echo 'bg-green-100 text-green-700';
                                                    elseif ($data['total_laporan'] >= 10) echo 'bg-yellow-100 text-yellow-700';
                                                    else echo 'bg-red-100 text-red-700';
                                                ?>">
                                                    <?php 
                                                        if ($data['total_laporan'] >= 20) echo 'Sangat Baik';
                                                        elseif ($data['total_laporan'] >= 10) echo 'Baik';
                                                        else echo 'Perlu Ditingkatkan';
                                                    ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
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

        if (mobileMenuBtn) {
            mobileMenuBtn.addEventListener('click', () => {
                mobileMenuOverlay.classList.remove('hidden');
                setTimeout(() => {
                    mobileSidebar.classList.remove('sidebar-hidden');
                    mobileSidebar.classList.add('sidebar-visible');
                }, 10);
            });
        }

        if (mobileMenuOverlay) {
            mobileMenuOverlay.addEventListener('click', (e) => {
                if (e.target === mobileMenuOverlay) {
                    mobileSidebar.classList.remove('sidebar-visible');
                    mobileSidebar.classList.add('sidebar-hidden');
                    setTimeout(() => {
                        mobileMenuOverlay.classList.add('hidden');
                    }, 300);
                }
            });
        }

        // Autocomplete functionality for user search
        function filterUsers(searchTerm) {
            const dropdown = document.getElementById('user_dropdown');
            const options = dropdown.querySelectorAll('.user-option');
            const noResults = document.getElementById('no_results');
            let hasVisibleOptions = false;

            searchTerm = searchTerm.toLowerCase();

            options.forEach(option => {
                const name = option.getAttribute('data-name').toLowerCase();
                if (name.includes(searchTerm)) {
                    option.style.display = 'block';
                    hasVisibleOptions = true;
                } else {
                    option.style.display = 'none';
                }
            });

            // Show/hide no results message
            if (hasVisibleOptions) {
                noResults.style.display = 'none';
            } else {
                noResults.style.display = 'block';
            }

            // Show dropdown if there's a search term
            if (searchTerm.length > 0) {
                dropdown.classList.remove('hidden');
            } else {
                dropdown.classList.add('hidden');
            }
        }

        function showDropdown() {
            const searchInput = document.getElementById('user_search');
            if (searchInput.value.length > 0) {
                document.getElementById('user_dropdown').classList.remove('hidden');
            }
        }

        function hideDropdown() {
            // Delay hiding to allow click events on dropdown items
            setTimeout(() => {
                document.getElementById('user_dropdown').classList.add('hidden');
            }, 200);
        }

        function selectUser(userId, userName) {
            document.getElementById('user_search').value = userName;
            document.getElementById('user').value = userId;
            document.getElementById('user_dropdown').classList.add('hidden');
            
            // Show/hide clear button
            const clearBtn = document.getElementById('clear_user_btn');
            if (userId && userName !== 'Semua Mahasiswa') {
                clearBtn.style.display = 'block';
            } else {
                clearBtn.style.display = 'none';
            }
        }

        function clearUserSelection() {
            document.getElementById('user_search').value = '';
            document.getElementById('user').value = '';
            document.getElementById('user_dropdown').classList.add('hidden');
            document.getElementById('clear_user_btn').style.display = 'none';
        }

        // Close dropdown when clicking outside
        document.addEventListener('click', function(event) {
            const searchInput = document.getElementById('user_search');
            const dropdown = document.getElementById('user_dropdown');
            
            if (!searchInput.contains(event.target) && !dropdown.contains(event.target)) {
                dropdown.classList.add('hidden');
            }
        });

        // Export functionality
        function exportReport() {
            // Get current form values
            const month = document.getElementById('month').value;
            const user = document.getElementById('user').value;
            const type = document.getElementById('type').value;
            
            // Build export URL with current filters
            const params = new URLSearchParams();
            params.set('export', 'csv');
            if (month) params.set('month', month);
            if (user) params.set('user', user);
            if (type) params.set('type', type);
            
            // Create download link
            const exportUrl = window.location.pathname + '?' + params.toString();
            
            // Open in new window to trigger download
            window.open(exportUrl, '_blank');
        }

        // Initialize lucide icons when page loads
        document.addEventListener('DOMContentLoaded', function() {
            lucide.createIcons();
        });
    </script>
</body>
</html>