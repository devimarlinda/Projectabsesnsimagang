<?php
session_start();
require_once 'config.php';

// Check if user is logged in and has correct role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'magang') {
    header('Location: login-page.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Get database connection
$db = Database::getInstance()->getConnection();

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: login-page.php');
    exit;
}

// Pagination settings
$records_per_page = 15;
$current_page = isset($_GET['page_num']) ? (int)$_GET['page_num'] : 1;
$offset = ($current_page - 1) * $records_per_page;

// Filter settings
$filter_month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';

// Build WHERE clause for filters
$where_conditions = ["user_id = ?"];
$params = [$user_id];

if ($filter_month) {
    $where_conditions[] = "DATE_FORMAT(timestamp, '%Y-%m') = ?";
    $params[] = $filter_month;
}

if ($filter_status) {
    $where_conditions[] = "status = ?";
    $params[] = $filter_status;
}

$where_clause = "WHERE " . implode(" AND ", $where_conditions);

// Get total records for pagination
try {
    $count_sql = "SELECT COUNT(*) as total FROM absensi $where_clause";
    $stmt = $db->prepare($count_sql);
    $stmt->execute($params);
    $total_records = $stmt->fetch()['total'];
    $total_pages = ceil($total_records / $records_per_page);
} catch (PDOException $e) {
    $total_records = 0;
    $total_pages = 1;
    error_log("Error counting attendance records: " . $e->getMessage());
}

// Get attendance records with pagination
try {
    $sql = "SELECT * FROM absensi 
            $where_clause 
            ORDER BY timestamp DESC 
            LIMIT ? OFFSET ?";
    
    $stmt = $db->prepare($sql);
    $params[] = $records_per_page;
    $params[] = $offset;
    $stmt->execute($params);
    $attendance_records = $stmt->fetchAll();
} catch (PDOException $e) {
    $attendance_records = [];
    error_log("Error fetching attendance records: " . $e->getMessage());
}

// Get monthly statistics
try {
    $stats_sql = "SELECT 
                    COUNT(DISTINCT DATE(timestamp)) as total_days,
                    SUM(CASE WHEN type = 'masuk' AND status = 'hadir' THEN 1 ELSE 0 END) as hadir_count,
                    SUM(CASE WHEN type = 'masuk' AND status = 'terlambat' THEN 1 ELSE 0 END) as terlambat_count,
                    SUM(CASE WHEN type = 'masuk' THEN 1 ELSE 0 END) as total_masuk
                  FROM absensi 
                  WHERE user_id = ? AND DATE_FORMAT(timestamp, '%Y-%m') = ?";
    
    $stmt = $db->prepare($stats_sql);
    $stmt->execute([$user_id, $filter_month]);
    $monthly_stats = $stmt->fetch();
} catch (PDOException $e) {
    $monthly_stats = [
        'total_days' => 0,
        'hadir_count' => 0,
        'terlambat_count' => 0,
        'total_masuk' => 0
    ];
    error_log("Error fetching monthly stats: " . $e->getMessage());
}

// Helper functions for badges (not in config.php)
function getStatusBadge($status) {
    switch ($status) {
        case 'hadir':
            return '<span style="background: #dcfce7; color: #16a34a; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.75rem; font-weight: 500;">✅ Hadir</span>';
        case 'terlambat':
            return '<span style="background: #fed7aa; color: #ea580c; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.75rem; font-weight: 500;">⚠️ Terlambat</span>';
        default:
            return '<span style="background: #f3f4f6; color: #6b7280; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.75rem; font-weight: 500;">' . ucfirst($status) . '</span>';
    }
}

function getTypeBadge($type) {
    switch ($type) {
        case 'masuk':
            return '<span style="background: #dbeafe; color: #2563eb; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.75rem; font-weight: 500;">📥 Masuk</span>';
        case 'keluar':
            return '<span style="background: #fef3c7; color: #d97706; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.75rem; font-weight: 500;">📤 Keluar</span>';
        default:
            return '<span style="background: #f3f4f6; color: #6b7280; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.75rem; font-weight: 500;">' . ucfirst($type) . '</span>';
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Absensi - Sistem Absensi GPS ICONNET</title>
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        html, body {
            overflow-x: hidden;
            max-width: 100vw;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: #f9fafb;
            min-height: 100vh;
            display: flex;
        }
        
        /* Sidebar */
        .sidebar {
            width: 256px;
            background: white;
            border-right: 1px solid #e5e7eb;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
        }
        
        .sidebar-header {
            padding: 1.5rem;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .sidebar-logo {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .logo-icon {
            background: #2563eb;
            padding: 0.5rem;
            border-radius: 8px;
        }
        
        .logo-icon svg {
            width: 1.5rem;
            height: 1.5rem;
            color: white;
        }
        
        .logo-text h1 {
            font-size: 0.875rem;
            color: #1f2937;
        }
        
        .logo-text p {
            font-size: 0.75rem;
            color: #6b7280;
        }
        
        .sidebar-nav {
            padding: 1rem;
        }
        
        .nav-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            border-radius: 8px;
            color: #374151;
            text-decoration: none;
            margin-bottom: 0.25rem;
            transition: all 0.2s;
        }
        
        .nav-item:hover {
            background: #f3f4f6;
        }
        
        .nav-item.active {
            background: #dbeafe;
            color: #1d4ed8;
        }
        
        .nav-item svg {
            width: 1.25rem;
            height: 1.25rem;
        }
        
        .sidebar-footer {
            position: absolute;
            bottom: 0;
            width: 256px;
            padding: 1rem;
            border-top: 1px solid #e5e7eb;
            background: white;
        }
        
        .logout-btn {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid #fecaca;
            background: white;
            color: #dc2626;
            border-radius: 8px;
            text-decoration: none;
            transition: all 0.2s;
            font-size: 0.875rem;
        }
        
        .logout-btn:hover {
            background: #fef2f2;
        }
        
        .logout-btn svg {
            width: 1.25rem;
            height: 1.25rem;
        }
        
        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 256px;
            overflow-x: hidden;
            max-width: calc(100vw - 256px);
        }
        
        .header {
            background: white;
            border-bottom: 1px solid #e5e7eb;
            padding: 1rem 2rem;
            position: fixed;
            top: 0;
            left: 256px;
            right: 0;
            z-index: 10;
            overflow-x: hidden;
            max-width: calc(100vw - 256px);
        }
        
        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            overflow-x: hidden;
            max-width: 100%;
        }
        
        .header-title h2 {
            font-size: 1.125rem;
            color: #1f2937;
        }
        
        .header-title p {
            font-size: 0.875rem;
            color: #6b7280;
        }
        
        .content {
            padding: 1rem 2rem;
            overflow-x: hidden;
            padding-top: 5rem;
        }
        
        .card {
            background: white;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            margin-bottom: 1.5rem;
        }
        
        .card-header {
            padding: 1.5rem;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .card-content {
            padding: 1.5rem;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .stat-card {
            padding: 1rem;
            background: white;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        
        .stat-content {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .stat-icon {
            width: 3rem;
            height: 3rem;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .stat-icon.green {
            background: #dcfce7;
            color: #16a34a;
        }
        
        .stat-icon.orange {
            background: #fed7aa;
            color: #ea580c;
        }
        
        .stat-icon.blue {
            background: #dbeafe;
            color: #2563eb;
        }
        
        .stat-info p:first-child {
            font-size: 0.875rem;
            color: #6b7280;
        }
        
        .stat-info p:last-child {
            font-size: 1.5rem;
            font-weight: bold;
            color: #1f2937;
        }
        
        .filters {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            align-items: center;
        }
        
        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }
        
        .filter-group label {
            font-size: 0.875rem;
            font-weight: 500;
            color: #374151;
        }
        
        .filter-group select,
        .filter-group input {
            padding: 0.5rem;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            font-size: 0.875rem;
        }
        
        .filter-btn {
            padding: 0.5rem 1rem;
            background: #2563eb;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.875rem;
            margin-top: 1.25rem;
        }
        
        .filter-btn:hover {
            background: #1d4ed8;
        }
        
        .table-container {
            overflow-x: auto;
            overflow-y: visible;
            max-width: 100%;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            text-align: left;
            padding: 0.75rem;
            border-bottom: 1px solid #f3f4f6;
        }
        
        th {
            font-weight: 500;
            color: #374151;
            background: #f9fafb;
        }
        
        td {
            color: #374151;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 0.5rem;
            margin-top: 1.5rem;
        }
        
        .pagination a,
        .pagination span {
            padding: 0.5rem 0.75rem;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            text-decoration: none;
            color: #374151;
            font-size: 0.875rem;
        }
        
        .pagination a:hover {
            background: #f3f4f6;
        }
        
        .pagination .current {
            background: #2563eb;
            color: white;
            border-color: #2563eb;
        }
        
        .no-data {
            text-align: center;
            padding: 2rem;
            color: #6b7280;
        }
        
        .no-data svg {
            width: 3rem;
            height: 3rem;
            margin: 0 auto 1rem;
            color: #d1d5db;
        }
        
        .mobile-menu-btn {
            display: none;
            background: none;
            border: none;
            padding: 0.5rem;
            cursor: pointer;
            color: #374151;
        }
        
        .mobile-menu-btn svg {
            width: 1.5rem;
            height: 1.5rem;
        }
        
        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 40;
        }
        
        @media (max-width: 1024px) {
            .mobile-menu-btn {
                display: block;
            }
            
            .sidebar-overlay.active {
                display: block;
            }
            
            .sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s;
                z-index: 50;
            }
            
            .sidebar.open {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
                max-width: 100vw;
            }
            
            .header {
                padding: 1rem;
                left: 0;
                right: 0;
                max-width: 100vw;
            }
            
            .content {
                padding: 1rem;
                overflow-x: hidden;
                padding-top: 5rem;
            }
            
            .filters {
                flex-direction: column;
                align-items: stretch;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 640px) {
            .header-content {
                flex-direction: column;
                gap: 0.75rem;
                align-items: flex-start;
            }
            
            .card-header {
                flex-direction: column;
                gap: 1rem;
                align-items: flex-start;
            }
            
            .stat-content {
                flex-direction: column;
                text-align: center;
                gap: 0.5rem;
            }
            
            .stat-icon {
                width: 2.5rem;
                height: 2.5rem;
                margin: 0 auto;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar-overlay" onclick="closeSidebar()"></div>
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="sidebar-logo">
                <div class="logo-icon" style="background: transparent; border: none;">
                    <img src="foto/logoiconnet.jpeg" alt="ICONNET Logo" style="width: 5.5rem; height: 3rem; object-fit: contain;">
                </div>
                <div class="logo-text">
                    <h1>ICONNET</h1>
                    <p>Sistem Absensi</p>
                </div>
            </div>
        </div>
        
        <nav class="sidebar-nav">
            <a href="magang-dashboard.php?page=dashboard" class="nav-item">
                <svg fill="currentColor" viewBox="0 0 24 24">
                    <path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/>
                </svg>
                Dashboard
            </a>
            <a href="magang-dashboard.php?page=laporan" class="nav-item">
                <svg fill="currentColor" viewBox="0 0 24 24">
                    <path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 2 2h8c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/>
                </svg>
                Laporan Aktivitas
            </a>
            <a href="riwayat-absensi.php" class="nav-item active">
                <svg fill="currentColor" viewBox="0 0 24 24">
                    <path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/>
                    <path d="M12.5 7H11v6l5.25 3.15.75-1.23-4.5-2.67z"/>
                </svg>
                Riwayat Absensi
            </a>
            <a href="pengajuan-izin.php" class="nav-item">
                <svg fill="currentColor" viewBox="0 0 24 24">
                    <path d="M9 11H7v2h2v-2zm4 0h-2v2h2v-2zm4 0h-2v2h2v-2zm2-7h-1V2h-2v2H8V2H6v2H5c-1.1 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V9h14v11z"/>
                </svg>
                Pengajuan Izin
            </a>
            <a href="profil-mahasiswa.php" class="nav-item">
                <svg fill="currentColor" viewBox="0 0 24 24">
                    <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
                </svg>
                Profil
            </a>
        </nav>
        
        <div class="sidebar-footer">
            <a href="?logout=1" class="logout-btn">
                <svg fill="currentColor" viewBox="0 0 24 24">
                    <path d="M17 7l-1.41 1.41L18.17 11H8v2h10.17l-2.58 2.59L17 17l5-5zM4 5h8V3H4c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h8v-2H4V5z"/>
                </svg>
                Keluar
            </a>
        </div>
    </aside>
    
    <!-- Main Content -->
    <main class="main-content">
        <header class="header">
            <div class="header-content">
                <div style="display: flex; align-items: center; gap: 1rem;">
                    <button class="mobile-menu-btn" onclick="toggleSidebar()">
                        <svg fill="currentColor" viewBox="0 0 24 24">
                            <path d="M3 18h18v-2H3v2zm0-5h18v-2H3v2zm0-7v2h18V6H3z"/>
                        </svg>
                    </button>
                    <div class="header-title">
                        <h2>Riwayat Absensi</h2>
                        <p>Lihat riwayat kehadiran Anda</p>
                    </div>
                </div>
            </div>
        </header>
        
        <div class="content">
            <!-- Monthly Statistics -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-content">
                        <div class="stat-icon green">
                            <svg fill="currentColor" viewBox="0 0 24 24" style="width: 1.5rem; height: 1.5rem;">
                                <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
                            </svg>
                        </div>
                        <div class="stat-info">
                            <p>Hadir Tepat Waktu</p>
                            <p><?php echo $monthly_stats['hadir_count']; ?> Hari</p>
                        </div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-content">
                        <div class="stat-icon orange">
                            <svg fill="currentColor" viewBox="0 0 24 24" style="width: 1.5rem; height: 1.5rem;">
                                <path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/>
                                <path d="M12.5 7H11v6l5.25 3.15.75-1.23-4.5-2.67z"/>
                            </svg>
                        </div>
                        <div class="stat-info">
                            <p>Terlambat</p>
                            <p><?php echo $monthly_stats['terlambat_count']; ?> Hari</p>
                        </div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-content">
                        <div class="stat-icon blue">
                            <svg fill="currentColor" viewBox="0 0 24 24" style="width: 1.5rem; height: 1.5rem;">
                                <path d="M9 11H7v2h2v-2zm4 0h-2v2h2v-2zm4 0h-2v2h2v-2zm2-7h-1V2h-2v2H8V2H6v2H5c-1.1 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V9h14v11z"/>
                            </svg>
                        </div>
                        <div class="stat-info">
                            <p>Total Kehadiran</p>
                            <p><?php echo $monthly_stats['total_masuk']; ?> Hari</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Filters -->
            <div class="card">
                <div class="card-header">
                    <h3>Filter Riwayat</h3>
                </div>
                <div class="card-content">
                    <form method="GET" class="filters">
                        <div class="filter-group">
                            <label for="month">Bulan</label>
                            <input type="month" id="month" name="month" value="<?php echo htmlspecialchars($filter_month); ?>">
                        </div>
                        <div class="filter-group">
                            <label for="status">Status</label>
                            <select id="status" name="status">
                                <option value="">Semua Status</option>
                                <option value="hadir" <?php echo $filter_status === 'hadir' ? 'selected' : ''; ?>>Hadir</option>
                                <option value="terlambat" <?php echo $filter_status === 'terlambat' ? 'selected' : ''; ?>>Terlambat</option>
                            </select>
                        </div>
                        <button type="submit" class="filter-btn">Filter</button>
                    </form>
                </div>
            </div>
            
            <!-- Attendance Records -->
            <div class="card">
                <div class="card-header">
                    <h3>Riwayat Absensi</h3>
                    <div style="font-size: 0.875rem; color: #6b7280;">
                        Total: <?php echo $total_records; ?> record
                    </div>
                </div>
                <div class="card-content">
                    <?php if (empty($attendance_records)): ?>
                        <div class="no-data">
                            <svg fill="currentColor" viewBox="0 0 24 24">
                                <path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/>
                                <path d="M12.5 7H11v6l5.25 3.15.75-1.23-4.5-2.67z"/>
                            </svg>
                            <p>Tidak ada data absensi</p>
                            <p style="font-size: 0.875rem; margin-top: 0.5rem;">Belum ada riwayat absensi untuk filter yang dipilih</p>
                        </div>
                    <?php else: ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Waktu</th>
                                        <th>Tipe</th>
                                        <th>Status</th>
                                        <th>Jarak</th>
                                        <th>Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($attendance_records as $record): ?>
                                    <tr>
                                        <td style="font-family: monospace;">
                                            <?php echo formatTanggal($record['timestamp'], 'd/m/Y'); ?>
                                        </td>
                                        <td style="font-family: monospace;">
                                            <?php echo formatWaktu($record['timestamp'], 'H:i:s'); ?>
                                        </td>
                                        <td>
                                            <?php echo getTypeBadge($record['type']); ?>
                                        </td>
                                        <td>
                                            <?php echo getStatusBadge($record['status']); ?>
                                        </td>
                                        <td style="font-family: monospace;">
                                            <?php echo $record['distance'] ? round($record['distance']) . 'm' : '-'; ?>
                                        </td>
                                        <td style="max-width: 300px;">
                                            <div style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?php echo htmlspecialchars($record['keterangan']); ?>">
                                                <?php echo htmlspecialchars($record['keterangan']); ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Pagination -->
                        <?php if ($total_pages > 1): ?>
                        <div class="pagination">
                            <?php if ($current_page > 1): ?>
                                <a href="?<?php echo http_build_query(array_merge($_GET, ['page_num' => $current_page - 1])); ?>">‹ Sebelumnya</a>
                            <?php endif; ?>
                            
                            <?php
                            $start_page = max(1, $current_page - 2);
                            $end_page = min($total_pages, $current_page + 2);
                            
                            for ($i = $start_page; $i <= $end_page; $i++):
                            ?>
                                <?php if ($i == $current_page): ?>
                                    <span class="current"><?php echo $i; ?></span>
                                <?php else: ?>
                                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page_num' => $i])); ?>"><?php echo $i; ?></a>
                                <?php endif; ?>
                            <?php endfor; ?>
                            
                            <?php if ($current_page < $total_pages): ?>
                                <a href="?<?php echo http_build_query(array_merge($_GET, ['page_num' => $current_page + 1])); ?>">Selanjutnya ›</a>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
    
    <script>
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.querySelector('.sidebar-overlay');
            
            sidebar.classList.toggle('open');
            overlay.classList.toggle('active');
        }
        
        function closeSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.querySelector('.sidebar-overlay');
            
            sidebar.classList.remove('open');
            overlay.classList.remove('active');
        }
        
        // Close sidebar when clicking on nav links on mobile
        document.querySelectorAll('.nav-item').forEach(item => {
            item.addEventListener('click', () => {
                if (window.innerWidth <= 1024) {
                    closeSidebar();
                }
            });
        });
        
        // Close sidebar when window is resized to desktop
        window.addEventListener('resize', () => {
            if (window.innerWidth > 1024) {
                closeSidebar();
            }
        });
        
        // Initialize lucide icons
        lucide.createIcons();
    </script>
</body>
</html>