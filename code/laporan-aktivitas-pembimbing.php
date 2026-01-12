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
    exit();
}

// Get database connection
$db = Database::getInstance()->getConnection();

// Get filter parameters
$date_filter = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
$mahasiswa_filter = isset($_GET['mahasiswa']) ? $_GET['mahasiswa'] : 'all';

// Fetch laporan aktivitas data
try {
    // Base query
    $query = "SELECT 
        la.id,
        u.nama_lengkap,
        u.universitas,
        la.aktivitas,
        la.tanggal,
        la.created_at
        FROM laporan_aktivitas la
        JOIN users u ON la.user_id = u.id
        WHERE u.role = 'magang'";
    
    $params = [];
    
    // Add date filter
    if ($date_filter) {
        $query .= " AND DATE(la.tanggal) = ?";
        $params[] = $date_filter;
    }
    
    // Add mahasiswa filter
    if ($mahasiswa_filter !== 'all') {
        $query .= " AND la.user_id = ?";
        $params[] = $mahasiswa_filter;
    }
    
    $query .= " ORDER BY la.tanggal DESC, la.created_at DESC";
    
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $laporan_list = $stmt->fetchAll();
    
    // Get mahasiswa list for filter dropdown
    $mahasiswa_stmt = $db->prepare("SELECT id, nama_lengkap FROM users WHERE role = 'magang' ORDER BY nama_lengkap");
    $mahasiswa_stmt->execute();
    $mahasiswa_options = $mahasiswa_stmt->fetchAll();
    
    // Get statistics
    $stats_query = "SELECT 
        COUNT(*) as total_reports,
        COUNT(DISTINCT user_id) as active_students,
        COUNT(CASE WHEN DATE(tanggal) = CURDATE() THEN 1 END) as today_reports,
        COUNT(CASE WHEN DATE(tanggal) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 END) as week_reports
        FROM laporan_aktivitas la
        JOIN users u ON la.user_id = u.id
        WHERE u.role = 'magang'";
    
    $stats_stmt = $db->prepare($stats_query);
    $stats_stmt->execute();
    $stats = $stats_stmt->fetch();
    
} catch (PDOException $e) {
    error_log("Laporan Aktivitas error: " . $e->getMessage());
    $laporan_list = [];
    $mahasiswa_options = [];
    $stats = ['total_reports' => 0, 'active_students' => 0, 'today_reports' => 0, 'week_reports' => 0];
}

// Menu items for sidebar
$menuItems = [
    ['id' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'url' => 'pembimbing-dashboard.php'],
    ['id' => 'mahasiswa', 'label' => 'Data Mahasiswa', 'icon' => 'users', 'url' => 'data-mahasiswa-pembimbing.php'],
    ['id' => 'laporan', 'label' => 'Laporan Aktivitas', 'icon' => 'file-text', 'url' => 'laporan-aktivitas-pembimbing.php'],
    ['id' => 'izin', 'label' => 'Kelola Izin', 'icon' => 'calendar-check', 'url' => 'kelola-izin-pembimbing.php'],
];

$currentPage = 'laporan';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Aktivitas - ICONNET</title>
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
                <?php foreach ($menuItems as $item): ?>
                <a href="<?php echo $item['url']; ?>" 
                   class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors <?php echo $currentPage === $item['id'] ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50'; ?>">
                    <i data-lucide="<?php echo $item['icon']; ?>" class="w-5 h-5"></i>
                    <span class="text-sm"><?php echo $item['label']; ?></span>
                </a>
                <?php endforeach; ?>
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
                    <?php foreach ($menuItems as $item): ?>
                    <a href="<?php echo $item['url']; ?>" 
                       class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors <?php echo $currentPage === $item['id'] ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50'; ?>">
                        <i data-lucide="<?php echo $item['icon']; ?>" class="w-5 h-5"></i>
                        <span class="text-sm"><?php echo $item['label']; ?></span>
                    </a>
                    <?php endforeach; ?>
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
                            <h2 class="text-lg text-gray-900">Laporan Aktivitas</h2>
                            <p class="text-sm text-gray-500">Pembimbing Lapangan</p>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Page Content -->
            <div class="main-content-container p-4 lg:p-8">
                <!-- Statistics Cards -->
                <div class="stats-cards mb-6">
                    <div class="stats-card bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-blue-100 p-3 rounded-lg flex-shrink-0">
                                <i data-lucide="file-text" class="w-6 h-6 text-blue-600"></i>
                            </div>
                            <div class="ml-4 card-content">
                                <p class="text-sm text-gray-600 card-text">Total Laporan</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $stats['total_reports']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stats-card bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-green-100 p-3 rounded-lg flex-shrink-0">
                                <i data-lucide="users" class="w-6 h-6 text-green-600"></i>
                            </div>
                            <div class="ml-4 card-content">
                                <p class="text-sm text-gray-600 card-text">Mahasiswa Aktif</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $stats['active_students']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stats-card bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-purple-100 p-3 rounded-lg flex-shrink-0">
                                <i data-lucide="calendar" class="w-6 h-6 text-purple-600"></i>
                            </div>
                            <div class="ml-4 card-content">
                                <p class="text-sm text-gray-600 card-text">Laporan Hari Ini</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $stats['today_reports']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stats-card bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-orange-100 p-3 rounded-lg flex-shrink-0">
                                <i data-lucide="trending-up" class="w-6 h-6 text-orange-600"></i>
                            </div>
                            <div class="ml-4 card-content">
                                <p class="text-sm text-gray-600 card-text">Minggu Ini</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $stats['week_reports']; ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filter and Table -->
                <div class="bg-white rounded-lg border table-container">
                    <!-- Header with Filter -->
                    <div class="p-6 border-b border-gray-200">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                            <h3 class="text-lg text-gray-900">Laporan Aktivitas Mahasiswa</h3>
                            <div class="flex gap-3">
                                <input type="date" 
                                       value="<?php echo $date_filter; ?>" 
                                       onchange="filterByDate(this.value)"
                                       class="px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <select onchange="filterByMahasiswa(this.value)" class="px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    <option value="all" <?php echo $mahasiswa_filter === 'all' ? 'selected' : ''; ?>>Semua Mahasiswa</option>
                                    <?php foreach ($mahasiswa_options as $mahasiswa): ?>
                                        <option value="<?php echo $mahasiswa['id']; ?>" <?php echo $mahasiswa_filter == $mahasiswa['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($mahasiswa['nama_lengkap']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Reports List -->
                    <div class="p-6">
                        <?php if (empty($laporan_list)): ?>
                            <div class="text-center py-12 text-gray-500">
                                <i data-lucide="file-text" class="w-16 h-16 mx-auto mb-4 text-gray-300"></i>
                                <p class="text-lg mb-2">Belum ada laporan aktivitas</p>
                                <p class="text-sm">Laporan aktivitas dari mahasiswa akan muncul di sini</p>
                            </div>
                        <?php else: ?>
                            <div class="space-y-4">
                                <?php 
                                $current_date = '';
                                foreach ($laporan_list as $laporan): 
                                    $laporan_date = date('Y-m-d', strtotime($laporan['tanggal']));
                                    if ($current_date !== $laporan_date):
                                        $current_date = $laporan_date;
                                ?>
                                    <div class="border-l-4 border-blue-500 pl-4 mb-6">
                                        <h4 class="text-lg font-medium text-gray-900 mb-2">
                                            <?php echo date('d F Y', strtotime($laporan['tanggal'])); ?>
                                        </h4>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="bg-gray-50 rounded-lg p-4 ml-4">
                                    <div class="flex justify-between items-start mb-2">
                                        <div>
                                            <h5 class="font-medium text-gray-900"><?php echo htmlspecialchars($laporan['nama_lengkap']); ?></h5>
                                            <p class="text-sm text-gray-600"><?php echo htmlspecialchars($laporan['universitas'] ?? 'Universitas'); ?></p>
                                        </div>
                                        <span class="text-xs text-gray-500">
                                            <?php echo date('H:i', strtotime($laporan['created_at'])); ?>
                                        </span>
                                    </div>
                                    <div class="bg-white rounded p-3 border">
                                        <p class="text-gray-700"><?php echo nl2br(htmlspecialchars($laporan['aktivitas'])); ?></p>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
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

        // Filter functionality
        function filterByDate(date) {
            const url = new URL(window.location);
            if (date) {
                url.searchParams.set('date', date);
            } else {
                url.searchParams.delete('date');
            }
            window.location.href = url.toString();
        }

        function filterByMahasiswa(mahasiswaId) {
            const url = new URL(window.location);
            if (mahasiswaId && mahasiswaId !== 'all') {
                url.searchParams.set('mahasiswa', mahasiswaId);
            } else {
                url.searchParams.delete('mahasiswa');
            }
            window.location.href = url.toString();
        }

        // Initialize lucide icons when page loads
        document.addEventListener('DOMContentLoaded', function() {
            lucide.createIcons();
        });
    </script>
</body>
</html>