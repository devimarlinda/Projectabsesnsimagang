<?php
session_start();
require_once 'config.php';

// Check if user is logged in and is pembimbing
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'pembimbing') {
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

// Get current date info
$current_month = date('Y-m');
$current_date = date('Y-m-d');
$start_of_month = $current_month . '-01';
$end_of_month = date('Y-m-t', strtotime($start_of_month));

// Get dashboard statistics for pembimbing
try {
    // Get total mahasiswa under current pembimbing supervision
    $stmt = $db->prepare("SELECT COUNT(*) as total_mahasiswa FROM users WHERE role = 'magang' AND pembimbing_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $mahasiswa_stats = $stmt->fetch();
    
    // Today's attendance statistics - only for students under current pembimbing
    $stmt = $db->prepare("SELECT 
        COUNT(DISTINCT CASE WHEN a.type = 'masuk' AND DATE(a.timestamp) = ? THEN a.user_id END) as today_checkin,
        COUNT(DISTINCT CASE WHEN a.type = 'keluar' AND DATE(a.timestamp) = ? THEN a.user_id END) as today_checkout,
        COUNT(CASE WHEN a.type = 'masuk' AND (a.status = 'terlambat' OR TIME(a.timestamp) > '08:15:00') AND DATE(a.timestamp) = ? THEN 1 END) as today_late
        FROM absensi a
        JOIN users u ON a.user_id = u.id
        WHERE u.role = 'magang' AND u.pembimbing_id = ?");
    $stmt->execute([$current_date, $current_date, $current_date, $_SESSION['user_id']]);
    $attendance_today = $stmt->fetch();
    
    // Pending leave requests that need approval - only for students under current pembimbing
    $stmt = $db->prepare("SELECT COUNT(*) as pending_leaves FROM pengajuan_izin pi 
        JOIN users u ON pi.user_id = u.id 
        WHERE pi.status = 'pending' AND u.pembimbing_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $leave_stats = $stmt->fetch();
    
    // Recent activity reports
    $stmt = $db->prepare("SELECT COUNT(*) as total_reports FROM laporan_aktivitas WHERE DATE(tanggal) >= DATE_SUB(?, INTERVAL 7 DAY)");
    $stmt->execute([$current_date]);
    $report_stats = $stmt->fetch();
    
    // Recent leave requests for approval
    $stmt = $db->prepare("SELECT 
        pi.id,
        u.nama_lengkap,
        pi.jenis_izin,
        pi.tanggal_mulai,
        pi.tanggal_selesai,
        pi.alasan,
        pi.created_at
        FROM pengajuan_izin pi
        JOIN users u ON pi.user_id = u.id
        WHERE pi.status = 'pending'
        ORDER BY pi.created_at DESC
        LIMIT 5");
    $stmt->execute();
    $pending_leaves = $stmt->fetchAll();
    
    // Recent activity reports
    $stmt = $db->prepare("SELECT 
        la.id,
        u.nama_lengkap,
        la.aktivitas,
        la.tanggal,
        la.created_at
        FROM laporan_aktivitas la
        JOIN users u ON la.user_id = u.id
        WHERE DATE(la.created_at) >= DATE_SUB(?, INTERVAL 7 DAY)
        ORDER BY la.created_at DESC
        LIMIT 5");
    $stmt->execute([$current_date]);
    $recent_reports = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Pembimbing Dashboard error: " . $e->getMessage());
    $mahasiswa_stats = ['total_mahasiswa' => 0];
    $attendance_today = ['today_checkin' => 0, 'today_checkout' => 0, 'today_late' => 0];
    $leave_stats = ['pending_leaves' => 0];
    $report_stats = ['total_reports' => 0];
    $pending_leaves = [];
    $recent_reports = [];
}

// Handle leave approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'approve_leave' && isset($_POST['leave_id'])) {
        try {
            $stmt = $db->prepare("UPDATE pengajuan_izin SET status = 'disetujui', approved_at = NOW() WHERE id = ?");
            $stmt->execute([$_POST['leave_id']]);
            $success_message = "Pengajuan izin berhasil disetujui!";
        } catch (PDOException $e) {
            $error_message = "Error: " . $e->getMessage();
        }
    } elseif ($_POST['action'] === 'reject_leave' && isset($_POST['leave_id'])) {
        try {
            $stmt = $db->prepare("UPDATE pengajuan_izin SET status = 'ditolak', approved_at = NOW() WHERE id = ?");
            $stmt->execute([$_POST['leave_id']]);
            $success_message = "Pengajuan izin berhasil ditolak!";
        } catch (PDOException $e) {
            $error_message = "Error: " . $e->getMessage();
        }
    }
    
    // Refresh data after action
    header('Location: pembimbing-dashboard.php');
    exit();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Pembimbing - ICONNET</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>
    <style>
        .sidebar-hidden { transform: translateX(-100%); }
        .sidebar-visible { transform: translateX(0); }
        
        /* Fixed header that doesn't allow content to bleed through */
        .header-no-bleed {
            position: fixed !important;
            top: 0 !important;
            left: 256px !important; /* Sidebar width on desktop */
            right: 0 !important;
            background: #ffffff !important;
            border-bottom: 1px solid #e5e7eb !important;
            z-index: 99999 !important;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1) !important;
            height: 73px !important;
        }
        
        /* Mobile header adjustment */
        @media (max-width: 1023px) {
            .header-no-bleed {
                left: 0 !important;
            }
        }
        
        /* Adjust main content to account for fixed header */
        .main-with-fixed-header {
            margin-top: 73px !important; /* Height of header + border */
        }
        
        /* Ensure sidebar stays below header */
        aside {
            z-index: 40 !important;
        }
        
        /* Table horizontal scroll only */
        .table-scroll {
            overflow-x: auto !important;
            overflow-y: visible !important;
            max-width: 100% !important;
            width: 100% !important;
            position: relative;
        }
        
        .table-scroll::-webkit-scrollbar {
            height: 8px;
        }
        
        .table-scroll::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }
        
        .table-scroll::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 4px;
        }
        
        .table-scroll::-webkit-scrollbar-thumb:hover {
            background: #a8a8a8;
        }
        
        /* Prevent horizontal scroll on main content */
        .main-content-container {
            overflow-x: hidden !important;
            width: 100%;
            max-width: 100%;
        }
        
        /* Ensure cards don't cause horizontal scroll and have fixed width */
        .stats-cards {
            width: 100%;
            max-width: 100%;
            display: grid;
            gap: 1.5rem;
            overflow: hidden;
        }
        
        .stats-card {
            min-width: 0;
            max-width: 100%;
            flex-shrink: 1;
            overflow: hidden;
        }
        
        .stats-card .card-content {
            min-width: 0;
            overflow: hidden;
        }
        
        .stats-card .card-text {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        /* Force table container to not overflow */
        .table-container {
            width: 100%;
            max-width: 100%;
            overflow: hidden;
            position: relative;
        }
        
        /* Ensure table is wider than its container to force internal scroll */
        .table-scroll table {
            min-width: 800px !important;
            width: max-content !important;
        }
        
        /* Prevent any horizontal scroll on page level */
        html, body {
            overflow-x: hidden !important;
            max-width: 100% !important;
        }
        
        /* Ensure main layout containers don't overflow */
        .min-h-screen {
            overflow-x: hidden !important;
        }
        
        main {
            overflow-x: hidden !important;
            max-width: 100% !important;
        }
        
        /* Desktop stats cards - 4 columns with equal width */
        @media (min-width: 769px) {
            .stats-cards {
                grid-template-columns: repeat(4, 1fr) !important;
                gap: 1.5rem !important;
            }
        }
        
        /* Tablet responsive styles */
        @media (max-width: 1024px) and (min-width: 769px) {
            .stats-cards {
                grid-template-columns: repeat(2, 1fr) !important;
                gap: 1.25rem !important;
            }
        }
        
        /* Mobile responsive styles */
        @media (max-width: 768px) {
            .stats-cards {
                grid-template-columns: 1fr !important;
                gap: 1rem !important;
            }
            
            .main-content-container {
                padding: 16px !important;
            }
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
                        <p class="text-sm text-gray-500">Pembimbing Lapangan</p>
                    </div>
                </div>
            </div>

            <nav class="p-4 space-y-1">
                <a href="pembimbing-dashboard.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors bg-blue-50 text-blue-700">
                    <i data-lucide="layout-dashboard" class="w-5 h-5"></i>
                    <span class="text-sm">Dashboard</span>
                </a>
                <a href="data-mahasiswa-pembimbing.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                    <i data-lucide="users" class="w-5 h-5"></i>
                    <span class="text-sm">Data Mahasiswa</span>
                </a>
                <a href="laporan-aktivitas-pembimbing.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                    <i data-lucide="file-text" class="w-5 h-5"></i>
                    <span class="text-sm">Laporan Aktivitas</span>
                </a>
                <a href="kelola-izin-pembimbing.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                    <i data-lucide="calendar-check" class="w-5 h-5"></i>
                    <span class="text-sm">Kelola Izin</span>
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
                            <p class="text-sm text-gray-500">Pembimbing Lapangan</p>
                        </div>
                    </div>
                </div>

                <nav class="p-4 space-y-1">
                    <a href="pembimbing-dashboard.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors bg-blue-50 text-blue-700">
                        <i data-lucide="layout-dashboard" class="w-5 h-5"></i>
                        <span class="text-sm">Dashboard</span>
                    </a>
                    <a href="data-mahasiswa-pembimbing.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                        <i data-lucide="users" class="w-5 h-5"></i>
                        <span class="text-sm">Data Mahasiswa</span>
                    </a>
                    <a href="laporan-aktivitas-pembimbing.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                        <i data-lucide="file-text" class="w-5 h-5"></i>
                        <span class="text-sm">Laporan Aktivitas</span>
                    </a>
                    <a href="kelola-izin-pembimbing.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                        <i data-lucide="calendar-check" class="w-5 h-5"></i>
                        <span class="text-sm">Kelola Izin</span>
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
        <main class="main-with-fixed-header flex-1 lg:ml-64">
            <!-- Top Header -->
            <header class="header-no-bleed bg-white border-b border-gray-200">
                <div class="px-4 lg:px-8 py-4 flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <button id="mobileMenuBtn" class="lg:hidden p-2 rounded-lg hover:bg-gray-100">
                            <i data-lucide="menu" class="w-6 h-6"></i>
                        </button>
                        <div>
                            <h2 class="text-lg text-gray-900">Dashboard Pembimbing</h2>
                            <p class="text-sm text-gray-500">Pembimbing Lapangan</p>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Page Content -->
            <div class="main-content-container p-4 lg:p-8">
                <!-- Welcome Section -->
                <div class="mb-6">
                    <h3 class="text-xl text-gray-900 mb-2">Selamat Datang, Pembimbing!</h3>
                    <p class="text-gray-600">Berikut adalah ringkasan aktivitas mahasiswa magang hari ini.</p>
                </div>

                <!-- Main Statistics -->
                <div class="stats-cards mb-6">
                    <div class="stats-card bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-blue-100 p-3 rounded-lg flex-shrink-0">
                                <i data-lucide="users" class="w-6 h-6 text-blue-600"></i>
                            </div>
                            <div class="ml-4 card-content">
                                <p class="text-sm text-gray-600 card-text">Total Mahasiswa</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $mahasiswa_stats['total_mahasiswa']; ?></p>
                                <p class="text-xs text-gray-500 mt-1 card-text">Mahasiswa magang</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stats-card bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-green-100 p-3 rounded-lg flex-shrink-0">
                                <i data-lucide="check-circle" class="w-6 h-6 text-green-600"></i>
                            </div>
                            <div class="ml-4 card-content">
                                <p class="text-sm text-gray-600 card-text">Hadir Hari Ini</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $attendance_today['today_checkin']; ?></p>
                                <p class="text-xs text-gray-500 mt-1 card-text">
                                    <?php echo $attendance_today['today_checkout']; ?> sudah pulang
                                </p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stats-card bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-orange-100 p-3 rounded-lg flex-shrink-0">
                                <i data-lucide="clock" class="w-6 h-6 text-orange-600"></i>
                            </div>
                            <div class="ml-4 card-content">
                                <p class="text-sm text-gray-600 card-text">Terlambat Hari Ini</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $attendance_today['today_late']; ?></p>
                                <p class="text-xs text-gray-500 mt-1 card-text">
                                    Dari <?php echo $attendance_today['today_checkin']; ?> yang hadir
                                </p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stats-card bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-purple-100 p-3 rounded-lg flex-shrink-0">
                                <i data-lucide="file-text" class="w-6 h-6 text-purple-600"></i>
                            </div>
                            <div class="ml-4 card-content">
                                <p class="text-sm text-gray-600 card-text">Izin Pending</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $leave_stats['pending_leaves']; ?></p>
                                <p class="text-xs text-gray-500 mt-1 card-text">
                                    Menunggu persetujuan
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Main Content Grid -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Pending Leave Requests -->
                    <div class="bg-white p-6 rounded-lg border">
                        <h4 class="text-lg text-gray-900 mb-4">Pengajuan Izin Pending</h4>
                        <div class="space-y-4">
                            <?php if (empty($pending_leaves)): ?>
                                <div class="text-center py-8 text-gray-500">
                                    <i data-lucide="calendar-check" class="w-8 h-8 mx-auto mb-2 text-gray-300"></i>
                                    <p class="text-sm">Tidak ada pengajuan izin pending</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($pending_leaves as $leave): ?>
                                    <div class="border border-gray-200 rounded-lg p-4">
                                        <div class="flex justify-between items-start mb-2">
                                            <div>
                                                <h5 class="font-medium text-gray-900"><?php echo htmlspecialchars($leave['nama_lengkap']); ?></h5>
                                                <p class="text-sm text-gray-600"><?php echo htmlspecialchars($leave['jenis_izin']); ?></p>
                                            </div>
                                            <span class="px-2 py-1 bg-yellow-100 text-yellow-700 text-xs rounded-full">Pending</span>
                                        </div>
                                        <p class="text-sm text-gray-600 mb-2">
                                            <?php echo date('d M Y', strtotime($leave['tanggal_mulai'])); ?> - 
                                            <?php echo date('d M Y', strtotime($leave['tanggal_selesai'])); ?>
                                        </p>
                                        <p class="text-sm text-gray-700 mb-3"><?php echo htmlspecialchars($leave['alasan']); ?></p>
                                        <div class="flex gap-2">
                                            <form method="POST" class="inline">
                                                <input type="hidden" name="action" value="approve_leave">
                                                <input type="hidden" name="leave_id" value="<?php echo $leave['id']; ?>">
                                                <button type="submit" class="px-3 py-1 bg-green-600 text-white text-xs rounded hover:bg-green-700">
                                                    Setujui
                                                </button>
                                            </form>
                                            <form method="POST" class="inline">
                                                <input type="hidden" name="action" value="reject_leave">
                                                <input type="hidden" name="leave_id" value="<?php echo $leave['id']; ?>">
                                                <button type="submit" class="px-3 py-1 bg-red-600 text-white text-xs rounded hover:bg-red-700">
                                                    Tolak
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Recent Activity Reports -->
                    <div class="bg-white p-6 rounded-lg border">
                        <h4 class="text-lg text-gray-900 mb-4">Laporan Aktivitas Terbaru</h4>
                        <div class="space-y-4">
                            <?php if (empty($recent_reports)): ?>
                                <div class="text-center py-8 text-gray-500">
                                    <i data-lucide="file-text" class="w-8 h-8 mx-auto mb-2 text-gray-300"></i>
                                    <p class="text-sm">Belum ada laporan aktivitas</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($recent_reports as $report): ?>
                                    <div class="border border-gray-200 rounded-lg p-4">
                                        <div class="flex justify-between items-start mb-2">
                                            <h5 class="font-medium text-gray-900"><?php echo htmlspecialchars($report['nama_lengkap']); ?></h5>
                                            <span class="text-xs text-gray-500"><?php echo date('d M Y', strtotime($report['tanggal'])); ?></span>
                                        </div>
                                        <p class="text-sm text-gray-700"><?php echo htmlspecialchars($report['aktivitas']); ?></p>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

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

        // Initialize lucide icons when page loads
        document.addEventListener('DOMContentLoaded', function() {
            lucide.createIcons();
        });
    </script>
</body>
</html>