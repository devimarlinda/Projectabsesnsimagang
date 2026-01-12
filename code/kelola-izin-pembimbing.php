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

// Handle leave approval/rejection actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'approve_leave' && isset($_POST['leave_id'])) {
        try {
            $stmt = $db->prepare("UPDATE pengajuan_izin SET status = 'disetujui', approved_at = NOW(), approved_by = ? WHERE id = ?");
            $stmt->execute([$_SESSION['user_id'], $_POST['leave_id']]);
            $success_message = "Pengajuan izin berhasil disetujui!";
        } catch (PDOException $e) {
            $error_message = "Error: " . $e->getMessage();
        }
    } elseif ($_POST['action'] === 'reject_leave' && isset($_POST['leave_id'])) {
        try {
            $stmt = $db->prepare("UPDATE pengajuan_izin SET status = 'ditolak', approved_at = NOW(), approved_by = ? WHERE id = ?");
            $stmt->execute([$_SESSION['user_id'], $_POST['leave_id']]);
            $success_message = "Pengajuan izin berhasil ditolak!";
        } catch (PDOException $e) {
            $error_message = "Error: " . $e->getMessage();
        }
    }
    
    // Refresh page after action
    header('Location: kelola-izin-pembimbing.php');
    exit();
}

// Get filter parameters
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$valid_statuses = ['all', 'pending', 'disetujui', 'ditolak'];
if (!in_array($status_filter, $valid_statuses)) {
    $status_filter = 'all';
}

// Fetch leave requests data
try {
    $query = "SELECT 
        pi.id,
        u.nama_lengkap,
        u.universitas,
        pi.jenis_izin,
        pi.tanggal_mulai,
        pi.tanggal_selesai,
        pi.alasan,
        pi.status,
        pi.created_at,
        pi.approved_at,
        approver.nama_lengkap as approved_by_name
        FROM pengajuan_izin pi
        JOIN users u ON pi.user_id = u.id
        LEFT JOIN users approver ON pi.approved_by = approver.id
        WHERE u.role = 'magang'";
    
    if ($status_filter !== 'all') {
        $query .= " AND pi.status = ?";
        $stmt = $db->prepare($query . " ORDER BY pi.created_at DESC");
        $stmt->execute([$status_filter]);
    } else {
        $stmt = $db->prepare($query . " ORDER BY pi.created_at DESC");
        $stmt->execute();
    }
    
    $leave_requests = $stmt->fetchAll();
    
    // Get statistics
    $stats_query = "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'ditolak' THEN 1 ELSE 0 END) as rejected
        FROM pengajuan_izin pi
        JOIN users u ON pi.user_id = u.id
        WHERE u.role = 'magang'";
    $stats_stmt = $db->prepare($stats_query);
    $stats_stmt->execute();
    $stats = $stats_stmt->fetch();
    
} catch (PDOException $e) {
    error_log("Kelola Izin error: " . $e->getMessage());
    $leave_requests = [];
    $stats = ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
}

// Menu items for sidebar
$menuItems = [
    ['id' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'url' => 'pembimbing-dashboard.php'],
    ['id' => 'mahasiswa', 'label' => 'Data Mahasiswa', 'icon' => 'users', 'url' => 'data-mahasiswa-pembimbing.php'],
    ['id' => 'laporan', 'label' => 'Laporan Aktivitas', 'icon' => 'file-text', 'url' => 'laporan-aktivitas-pembimbing.php'],
    ['id' => 'izin', 'label' => 'Kelola Izin', 'icon' => 'calendar-check', 'url' => 'kelola-izin-pembimbing.php'],
];

$currentPage = 'izin';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Izin - ICONNET</title>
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
            min-width: 1200px !important;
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
                            <h2 class="text-lg text-gray-900">Kelola Izin</h2>
                            <p class="text-sm text-gray-500">Pembimbing Lapangan</p>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Page Content -->
            <div class="main-content-container p-4 lg:p-8">
                <!-- Success/Error Messages -->
                <?php if (isset($success_message)): ?>
                    <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg">
                        <div class="flex items-center gap-2">
                            <i data-lucide="check-circle" class="w-5 h-5 text-green-600"></i>
                            <span class="text-green-800"><?php echo $success_message; ?></span>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (isset($error_message)): ?>
                    <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
                        <div class="flex items-center gap-2">
                            <i data-lucide="alert-circle" class="w-5 h-5 text-red-600"></i>
                            <span class="text-red-800"><?php echo $error_message; ?></span>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Statistics Cards -->
                <div class="stats-cards mb-6">
                    <div class="stats-card bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-blue-100 p-3 rounded-lg flex-shrink-0">
                                <i data-lucide="file-text" class="w-6 h-6 text-blue-600"></i>
                            </div>
                            <div class="ml-4 card-content">
                                <p class="text-sm text-gray-600 card-text">Total Pengajuan</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $stats['total']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stats-card bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-yellow-100 p-3 rounded-lg flex-shrink-0">
                                <i data-lucide="clock" class="w-6 h-6 text-yellow-600"></i>
                            </div>
                            <div class="ml-4 card-content">
                                <p class="text-sm text-gray-600 card-text">Pending</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $stats['pending']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stats-card bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-green-100 p-3 rounded-lg flex-shrink-0">
                                <i data-lucide="check-circle" class="w-6 h-6 text-green-600"></i>
                            </div>
                            <div class="ml-4 card-content">
                                <p class="text-sm text-gray-600 card-text">Disetujui</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $stats['approved']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stats-card bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-red-100 p-3 rounded-lg flex-shrink-0">
                                <i data-lucide="x-circle" class="w-6 h-6 text-red-600"></i>
                            </div>
                            <div class="ml-4 card-content">
                                <p class="text-sm text-gray-600 card-text">Ditolak</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $stats['rejected']; ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filter and Table -->
                <div class="bg-white rounded-lg border table-container">
                    <!-- Header with Filter -->
                    <div class="p-6 border-b border-gray-200">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                            <h3 class="text-lg text-gray-900">Kelola Pengajuan Izin Mahasiswa Bimbingan</h3>
                            <div class="flex gap-3">
                                <select onchange="filterByStatus(this.value)" class="px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>Semua Status</option>
                                    <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="disetujui" <?php echo $status_filter === 'disetujui' ? 'selected' : ''; ?>>Disetujui</option>
                                    <option value="ditolak" <?php echo $status_filter === 'ditolak' ? 'selected' : ''; ?>>Ditolak</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Table -->
                    <div class="table-scroll">
                        <table class="w-full">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 200px;">Nama</th>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 180px;">Universitas</th>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 120px;">Jenis Izin</th>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 160px;">Periode</th>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 250px;">Alasan</th>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 100px;">Status</th>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 120px;">Diajukan</th>
                                    <th class="text-left py-3 px-6 text-sm font-medium text-gray-900 whitespace-nowrap" style="min-width: 150px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php if (empty($leave_requests)): ?>
                                    <tr>
                                        <td colspan="8" class="py-12 px-6 text-center text-gray-500">
                                            <i data-lucide="calendar-x" class="w-12 h-12 mx-auto mb-4 text-gray-300"></i>
                                            <p class="text-lg mb-2">Belum ada pengajuan izin</p>
                                            <p class="text-sm">Pengajuan izin dari mahasiswa akan muncul di sini</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($leave_requests as $request): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="py-4 px-6" style="min-width: 200px;">
                                            <div class="font-medium text-gray-900"><?php echo htmlspecialchars($request['nama_lengkap']); ?></div>
                                        </td>
                                        <td class="py-4 px-6 text-sm text-gray-600" style="min-width: 180px;">
                                            <?php echo htmlspecialchars($request['universitas'] ?? 'Universitas'); ?>
                                        </td>
                                        <td class="py-4 px-6" style="min-width: 120px;">
                                            <span class="px-2 py-1 bg-blue-100 text-blue-700 text-xs rounded-full">
                                                <?php echo ucfirst(htmlspecialchars($request['jenis_izin'])); ?>
                                            </span>
                                        </td>
                                        <td class="py-4 px-6 text-sm text-gray-600" style="min-width: 160px;">
                                            <?php echo date('d/m/Y', strtotime($request['tanggal_mulai'])); ?> - 
                                            <?php echo date('d/m/Y', strtotime($request['tanggal_selesai'])); ?>
                                        </td>
                                        <td class="py-4 px-6 text-sm text-gray-600" style="min-width: 250px;">
                                            <div class="truncate" title="<?php echo htmlspecialchars($request['alasan']); ?>">
                                                <?php echo htmlspecialchars($request['alasan']); ?>
                                            </div>
                                        </td>
                                        <td class="py-4 px-6" style="min-width: 100px;">
                                            <?php
                                            $statusColors = [
                                                'pending' => 'bg-yellow-100 text-yellow-700',
                                                'disetujui' => 'bg-green-100 text-green-700',
                                                'ditolak' => 'bg-red-100 text-red-700'
                                            ];
                                            $statusLabels = [
                                                'pending' => 'Pending',
                                                'disetujui' => 'Disetujui',
                                                'ditolak' => 'Ditolak'
                                            ];
                                            ?>
                                            <span class="px-2 py-1 text-xs rounded-full <?php echo $statusColors[$request['status']]; ?>">
                                                <?php echo $statusLabels[$request['status']]; ?>
                                            </span>
                                        </td>
                                        <td class="py-4 px-6 text-sm text-gray-600" style="min-width: 120px;">
                                            <?php echo date('d/m/Y', strtotime($request['created_at'])); ?>
                                        </td>
                                        <td class="py-4 px-6" style="min-width: 150px;">
                                            <?php if ($request['status'] === 'pending'): ?>
                                                <div class="flex gap-2">
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="action" value="approve_leave">
                                                        <input type="hidden" name="leave_id" value="<?php echo $request['id']; ?>">
                                                        <button type="submit" 
                                                                class="px-3 py-1 bg-green-600 text-white text-xs rounded hover:bg-green-700 transition-colors"
                                                                onclick="return confirm('Setujui pengajuan izin ini?')">
                                                            Setujui
                                                        </button>
                                                    </form>
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="action" value="reject_leave">
                                                        <input type="hidden" name="leave_id" value="<?php echo $request['id']; ?>">
                                                        <button type="submit" 
                                                                class="px-3 py-1 bg-red-600 text-white text-xs rounded hover:bg-red-700 transition-colors"
                                                                onclick="return confirm('Tolak pengajuan izin ini?')">
                                                            Tolak
                                                        </button>
                                                    </form>
                                                </div>
                                            <?php else: ?>
                                                <div class="text-xs text-gray-500">
                                                    <?php if ($request['approved_by_name']): ?>
                                                        Oleh: <?php echo htmlspecialchars($request['approved_by_name']); ?>
                                                    <?php endif; ?>
                                                    <?php if ($request['approved_at']): ?>
                                                        <br><?php echo date('d/m/Y H:i', strtotime($request['approved_at'])); ?>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Filter functionality
        function filterByStatus(status) {
            window.location.href = 'kelola-izin-pembimbing.php?status=' + status;
        }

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