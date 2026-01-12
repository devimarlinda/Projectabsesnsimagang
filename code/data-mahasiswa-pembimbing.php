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

// Get current date info
$current_date = date('Y-m-d');

// Fetch mahasiswa data with attendance info - only students under current pembimbing
try {
    $stmt = $db->prepare("SELECT 
        u.id,
        u.username,
        u.nama_lengkap,
        u.email,
        u.universitas,
        u.jurusan,
        u.periode_mulai,
        u.periode_selesai,
        u.created_at,
        (SELECT COUNT(*) FROM absensi WHERE user_id = u.id AND type = 'masuk' AND DATE(timestamp) = ?) as today_checkin,
        (SELECT COUNT(*) FROM pengajuan_izin WHERE user_id = u.id AND status = 'pending') as pending_leaves
        FROM users u
        WHERE u.role = 'magang' AND u.pembimbing_id = ?
        ORDER BY u.nama_lengkap ASC");
    $stmt->execute([$current_date, $_SESSION['user_id']]);
    $mahasiswa_list = $stmt->fetchAll();
    
    // Get statistics
    $total_mahasiswa = count($mahasiswa_list);
    $active_today = array_sum(array_column($mahasiswa_list, 'today_checkin'));
    $pending_leaves_total = array_sum(array_column($mahasiswa_list, 'pending_leaves'));
    
} catch (PDOException $e) {
    error_log("Data Mahasiswa error: " . $e->getMessage());
    $mahasiswa_list = [];
    $total_mahasiswa = 0;
    $active_today = 0;
    $pending_leaves_total = 0;
}

// Menu items for sidebar
$menuItems = [
    ['id' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'url' => 'pembimbing-dashboard.php'],
    ['id' => 'mahasiswa', 'label' => 'Data Mahasiswa', 'icon' => 'users', 'url' => 'data-mahasiswa-pembimbing.php'],
    ['id' => 'laporan', 'label' => 'Laporan Aktivitas', 'icon' => 'file-text', 'url' => 'laporan-aktivitas-pembimbing.php'],
    ['id' => 'izin', 'label' => 'Kelola Izin', 'icon' => 'calendar-check', 'url' => 'kelola-izin-pembimbing.php'],
];

$currentPage = 'mahasiswa';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Mahasiswa - ICONNET</title>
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
            overflow-x: auto;
            overflow-y: visible;
            max-width: 100%;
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
        
        /* Table horizontal scroll ONLY within this container */
        .table-scroll {
            overflow-x: auto !important;
            overflow-y: visible !important;
            max-width: 100% !important;
            width: 100% !important;
            position: relative;
        }
        
        /* Ensure table is wider than its container to force internal scroll */
        .table-scroll table {
            min-width: 1000px !important;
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
        
        /* Mobile responsive styles */
        @media (max-width: 768px) {
            /* Hide table on mobile */
            .desktop-table {
                display: none;
            }
            
            /* Show mobile cards */
            .mobile-cards {
                display: block;
            }
            
            /* Mobile header adjustments */
            .header-no-bleed {
                left: 0 !important;
                padding: 12px 16px !important;
            }
            
            /* Mobile stats cards - single column with fixed width */
            .stats-cards {
                grid-template-columns: 1fr !important;
                gap: 1rem !important;
                max-width: 100% !important;
            }
            
            .stats-card {
                max-width: 100% !important;
            }
            
            /* Mobile main content padding */
            .main-content-container {
                padding: 16px !important;
            }
        }
        
        @media (min-width: 769px) {
            /* Show table on desktop */
            .desktop-table {
                display: block;
            }
            
            /* Hide mobile cards */
            .mobile-cards {
                display: none;
            }
            
            /* Desktop stats cards - 3 columns with equal width */
            .stats-cards {
                grid-template-columns: repeat(3, 1fr) !important;
                gap: 1.5rem !important;
            }
        }
        
        /* Tablet responsive styles */
        @media (max-width: 1024px) and (min-width: 769px) {
            .stats-cards {
                grid-template-columns: repeat(2, 1fr) !important;
                gap: 1.25rem !important;
            }
            
            .main-content-container {
                padding: 20px !important;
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
            <header class="header-no-bleed">
                <div class="px-4 lg:px-8 py-4 flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <button id="mobileMenuBtn" class="lg:hidden p-2 rounded-lg hover:bg-gray-100">
                            <i data-lucide="menu" class="w-6 h-6"></i>
                        </button>
                        <div>
                            <h2 class="text-lg text-gray-900">Data Mahasiswa</h2>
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
                                <i data-lucide="users" class="w-6 h-6 text-blue-600"></i>
                            </div>
                            <div class="ml-4 card-content">
                                <p class="text-sm text-gray-600 card-text">Total Mahasiswa</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $total_mahasiswa; ?></p>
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
                                <p class="text-2xl font-bold text-gray-900"><?php echo $active_today; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stats-card bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-yellow-100 p-3 rounded-lg flex-shrink-0">
                                <i data-lucide="calendar-x" class="w-6 h-6 text-yellow-600"></i>
                            </div>
                            <div class="ml-4 card-content">
                                <p class="text-sm text-gray-600 card-text">Izin Pending</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $pending_leaves_total; ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Mahasiswa Table - Desktop -->
                <div class="bg-white rounded-lg border table-container desktop-table">
                    <div class="p-6 border-b border-gray-200">
                        <h3 class="text-lg text-gray-900">Daftar Mahasiswa Bimbingan</h3>
                        <p class="text-sm text-gray-600 mt-1">Mahasiswa magang yang berada di bawah bimbingan Anda</p>
                    </div>

                    <div class="table-scroll">
                        <table class="w-full">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 200px;">Nama</th>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 150px;">Username</th>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 200px;">Email</th>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 180px;">Universitas</th>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 150px;">Jurusan</th>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 160px;">Periode</th>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 140px;">Status Hari Ini</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php if (empty($mahasiswa_list)): ?>
                                    <tr>
                                        <td colspan="7" class="py-12 px-6 text-center text-gray-500">
                                            <i data-lucide="users" class="w-12 h-12 mx-auto mb-4 text-gray-300"></i>
                                            <p class="text-lg mb-2">Belum ada mahasiswa</p>
                                            <p class="text-sm">Mahasiswa bimbingan akan muncul di sini</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($mahasiswa_list as $mahasiswa): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="py-4 px-6" style="min-width: 200px;">
                                            <div class="font-medium text-gray-900"><?php echo htmlspecialchars($mahasiswa['nama_lengkap']); ?></div>
                                        </td>
                                        <td class="py-4 px-6 text-sm text-gray-600" style="min-width: 150px;">
                                            <?php echo htmlspecialchars($mahasiswa['username']); ?>
                                        </td>
                                        <td class="py-4 px-6 text-sm text-gray-600" style="min-width: 200px;">
                                            <?php echo htmlspecialchars($mahasiswa['email']); ?>
                                        </td>
                                        <td class="py-4 px-6 text-sm text-gray-600" style="min-width: 180px;">
                                            <?php echo htmlspecialchars($mahasiswa['universitas'] ?? 'Universitas Indonesia'); ?>
                                        </td>
                                        <td class="py-4 px-6 text-sm text-gray-600" style="min-width: 150px;">
                                            <?php echo htmlspecialchars($mahasiswa['jurusan'] ?? 'Teknik Informatika'); ?>
                                        </td>
                                        <td class="py-4 px-6 text-sm text-gray-600" style="min-width: 160px;">
                                            <?php if ($mahasiswa['periode_mulai'] && $mahasiswa['periode_selesai']): ?>
                                                <?php echo date('d/m/Y', strtotime($mahasiswa['periode_mulai'])); ?> - 
                                                <?php echo date('d/m/Y', strtotime($mahasiswa['periode_selesai'])); ?>
                                            <?php else: ?>
                                                <span class="text-gray-400">Belum diset</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-4 px-6" style="min-width: 140px;">
                                            <?php if ($mahasiswa['today_checkin'] > 0): ?>
                                                <span class="px-2 py-1 bg-blue-100 text-blue-700 text-xs rounded-full">
                                                    Sedang Aktif
                                                </span>
                                            <?php else: ?>
                                                <span class="px-2 py-1 bg-gray-100 text-gray-700 text-xs rounded-full">
                                                    Belum Hadir
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Mobile Cards Layout -->
                <div class="mobile-cards">
                    <div class="bg-white rounded-lg border">
                        <div class="p-4 border-b border-gray-200">
                            <h3 class="text-lg text-gray-900">Daftar Mahasiswa Bimbingan</h3>
                            <p class="text-sm text-gray-600 mt-1">Mahasiswa magang yang berada di bawah bimbingan Anda</p>
                        </div>
                        
                        <div class="p-4">
                            <?php if (empty($mahasiswa_list)): ?>
                                <div class="text-center py-8 text-gray-500">
                                    <i data-lucide="users" class="w-12 h-12 mx-auto mb-4 text-gray-300"></i>
                                    <p class="text-lg mb-2">Belum ada mahasiswa</p>
                                    <p class="text-sm">Mahasiswa bimbingan akan muncul di sini</p>
                                </div>
                            <?php else: ?>
                                <div class="space-y-4">
                                    <?php foreach ($mahasiswa_list as $mahasiswa): ?>
                                    <div class="bg-gray-50 rounded-lg p-4 border">
                                        <div class="flex items-start justify-between mb-3">
                                            <div>
                                                <h4 class="font-medium text-gray-900 text-lg"><?php echo htmlspecialchars($mahasiswa['nama_lengkap']); ?></h4>
                                                <p class="text-sm text-gray-600">@<?php echo htmlspecialchars($mahasiswa['username']); ?></p>
                                            </div>
                                            <div class="text-right">
                                                <?php if ($mahasiswa['today_checkin'] > 0): ?>
                                                    <span class="px-2 py-1 bg-blue-100 text-blue-700 text-xs rounded-full">
                                                        Aktif
                                                    </span>
                                                <?php else: ?>
                                                    <span class="px-2 py-1 bg-gray-100 text-gray-700 text-xs rounded-full">
                                                        Belum Hadir
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        
                                        <div class="grid grid-cols-1 gap-3 text-sm">
                                            <div class="flex justify-between">
                                                <span class="text-gray-600">Email:</span>
                                                <span class="text-gray-900 font-medium"><?php echo htmlspecialchars($mahasiswa['email']); ?></span>
                                            </div>
                                            
                                            <div class="flex justify-between">
                                                <span class="text-gray-600">Universitas:</span>
                                                <span class="text-gray-900 font-medium"><?php echo htmlspecialchars($mahasiswa['universitas'] ?? 'Universitas Indonesia'); ?></span>
                                            </div>
                                            
                                            <div class="flex justify-between">
                                                <span class="text-gray-600">Jurusan:</span>
                                                <span class="text-gray-900 font-medium"><?php echo htmlspecialchars($mahasiswa['jurusan'] ?? 'Teknik Informatika'); ?></span>
                                            </div>
                                            
                                            <div class="flex justify-between">
                                                <span class="text-gray-600">Periode:</span>
                                                <span class="text-gray-900 font-medium">
                                                    <?php if ($mahasiswa['periode_mulai'] && $mahasiswa['periode_selesai']): ?>
                                                        <?php echo date('d/m/Y', strtotime($mahasiswa['periode_mulai'])); ?> - 
                                                        <?php echo date('d/m/Y', strtotime($mahasiswa['periode_selesai'])); ?>
                                                    <?php else: ?>
                                                        <span class="text-gray-400">Belum diset</span>
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                            
                                            <?php if ($mahasiswa['pending_leaves'] > 0): ?>
                                            <div class="flex justify-between items-center">
                                                <span class="text-gray-600">Izin Pending:</span>
                                                <span class="px-2 py-1 bg-yellow-100 text-yellow-700 text-xs rounded-full">
                                                    <?php echo $mahasiswa['pending_leaves']; ?> izin pending
                                                </span>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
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