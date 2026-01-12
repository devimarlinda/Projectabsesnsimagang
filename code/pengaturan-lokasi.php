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

// Handle location actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
                    header('Location: pengaturan-lokasi.php?success=add');
                    exit;
                } catch (PDOException $e) {
                    header('Location: pengaturan-lokasi.php?error=' . urlencode($e->getMessage()));
                    exit;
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
                    header('Location: pengaturan-lokasi.php?success=update');
                    exit;
                } catch (PDOException $e) {
                    header('Location: pengaturan-lokasi.php?error=' . urlencode($e->getMessage()));
                    exit;
                }
                break;
                
            case 'toggle_location':
                try {
                    $stmt = $db->prepare("UPDATE lokasi_kantor SET is_active = NOT is_active WHERE id = ?");
                    $stmt->execute([$_POST['location_id']]);
                    header('Location: pengaturan-lokasi.php?success=toggle');
                    exit;
                } catch (PDOException $e) {
                    header('Location: pengaturan-lokasi.php?error=' . urlencode($e->getMessage()));
                    exit;
                }
                break;
                
            case 'delete_location':
                try {
                    $stmt = $db->prepare("DELETE FROM lokasi_kantor WHERE id = ?");
                    $stmt->execute([$_POST['location_id']]);
                    header('Location: pengaturan-lokasi.php?success=delete');
                    exit;
                } catch (PDOException $e) {
                    header('Location: pengaturan-lokasi.php?error=' . urlencode($e->getMessage()));
                    exit;
                }
                break;
        }
    }
}

// Get locations data
try {
    $stmt = $db->prepare("SELECT * FROM lokasi_kantor ORDER BY created_at DESC");
    $stmt->execute();
    $locations = $stmt->fetchAll();
    
    // Calculate statistics
    $total_locations = count($locations);
    $active_locations = 0;
    $inactive_locations = 0;
    
    foreach ($locations as $location) {
        if ($location['is_active']) {
            $active_locations++;
        } else {
            $inactive_locations++;
        }
    }
} catch (PDOException $e) {
    $locations = [];
    $total_locations = 0;
    $active_locations = 0;
    $inactive_locations = 0;
    $error_message = "Error mengambil data lokasi: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Lokasi - ICONNET</title>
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
                <a href="admin-dashboard.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                    <i data-lucide="layout-dashboard" class="w-5 h-5"></i>
                    <span class="text-sm">Dashboard</span>
                </a>
                <a href="data-pengguna.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                    <i data-lucide="users" class="w-5 h-5"></i>
                    <span class="text-sm">Data Pengguna</span>
                </a>
                <a href="pengaturan-lokasi.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors bg-blue-50 text-blue-700">
                    <i data-lucide="map-pin" class="w-5 h-5"></i>
                    <span class="text-sm">Pengaturan Lokasi</span>
                </a>
                <a href="rekap-laporan.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                    <i data-lucide="file-text" class="w-5 h-5"></i>
                    <span class="text-sm">Rekap Laporan</span>
                </a>
            </nav>

            <div class="absolute bottom-0 w-64 p-4 border-t border-gray-200 bg-white">
                <a href="?logout=1" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 transition-colors">
                    <i data-lucide="log-out" class="w-5 h-5"></i>
                    Keluar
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
                    <a href="pengaturan-lokasi.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors bg-blue-50 text-blue-700">
                        <i data-lucide="map-pin" class="w-5 h-5"></i>
                        <span class="text-sm">Pengaturan Lokasi</span>
                    </a>
                    <a href="rekap-laporan.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
                        <i data-lucide="file-text" class="w-5 h-5"></i>
                        <span class="text-sm">Rekap Laporan</span>
                    </a>
                </nav>

                <div class="absolute bottom-0 w-64 p-4 border-t border-gray-200 bg-white">
                    <a href="?logout=1" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 transition-colors">
                        <i data-lucide="log-out" class="w-5 h-5"></i>
                        Keluar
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
                            <h2 class="text-lg text-gray-900">Pengaturan Lokasi</h2>
                            <p class="text-sm text-gray-500">Administrator</p>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Page Content -->
            <div class="p-4 lg:p-8 content-with-fixed-header">
                <!-- Success/Error Messages -->
                <?php if (isset($_GET['success'])): ?>
                    <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg">
                        <div class="flex items-center">
                            <i data-lucide="check-circle" class="w-5 h-5 text-green-600 mr-2"></i>
                            <span class="text-green-800">
                                <?php
                                switch ($_GET['success']) {
                                    case 'add': echo 'Lokasi berhasil ditambahkan!'; break;
                                    case 'update': echo 'Data lokasi berhasil diperbarui!'; break;
                                    case 'toggle': echo 'Status lokasi berhasil diubah!'; break;
                                    case 'delete': echo 'Lokasi berhasil dihapus!'; break;
                                    default: echo 'Operasi berhasil!';
                                }
                                ?>
                            </span>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (isset($_GET['error'])): ?>
                    <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
                        <div class="flex items-center">
                            <i data-lucide="alert-circle" class="w-5 h-5 text-red-600 mr-2"></i>
                            <span class="text-red-800">Error: <?php echo htmlspecialchars($_GET['error']); ?></span>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Statistics -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-blue-100 p-3 rounded-lg">
                                <i data-lucide="map-pin" class="w-6 h-6 text-blue-600"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">Total Lokasi</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $total_locations; ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-green-100 p-3 rounded-lg">
                                <i data-lucide="check-circle" class="w-6 h-6 text-green-600"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">Lokasi Aktif</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $active_locations; ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-gray-100 p-3 rounded-lg">
                                <i data-lucide="x-circle" class="w-6 h-6 text-gray-600"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">Lokasi Nonaktif</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $inactive_locations; ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Location Settings -->
                <div class="space-y-6">
                    <div class="flex justify-between items-center">
                        <div>
                            <h3 class="text-lg text-gray-900">Pengaturan Lokasi Absensi GPS</h3>
                            <p class="text-sm text-gray-600">Kelola lokasi yang diizinkan untuk absensi</p>
                        </div>
                        <button onclick="openAddLocationModal()" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg flex items-center gap-2">
                            <i data-lucide="map-pin" class="w-4 h-4"></i>
                            Tambah Lokasi
                        </button>
                    </div>

                    <div class="bg-white p-6 rounded-lg border">
                        <h4 class="text-gray-900 mb-4">Preview Peta Lokasi</h4>
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <div>
                                <h5 class="text-sm font-medium text-gray-700 mb-3">Koordinat Aktif</h5>
                                <div class="space-y-2">
                                    <?php 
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
                        <h4 class="text-gray-900 mb-4">Lokasi Terdaftar (<?php echo count($locations); ?>)</h4>
                        <div class="table-container">
                            <table class="w-full">
                                <thead>
                                    <tr class="border-b">
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Nama Lokasi</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Alamat</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Koordinat</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Radius</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Status</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Tgl Dibuat</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-gray-900">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($locations)): ?>
                                        <tr>
                                            <td colspan="7" class="py-8 px-4 text-center text-gray-500">
                                                <div class="flex flex-col items-center">
                                                    <i data-lucide="map-pin" class="w-12 h-12 text-gray-300 mb-2"></i>
                                                    <p>Belum ada lokasi terdaftar</p>
                                                    <p class="text-xs mt-1">Klik "Tambah Lokasi" untuk menambah lokasi baru</p>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($locations as $location): ?>
                                        <tr class="border-b hover:bg-gray-50">
                                            <td class="py-3 px-4 text-sm text-gray-900 font-medium"><?php echo htmlspecialchars($location['nama']); ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($location['alamat']); ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900 font-mono"><?php echo $location['latitude']; ?>, <?php echo $location['longitude']; ?></td>
                                            <td class="py-3 px-4 text-sm text-gray-900"><?php echo $location['radius']; ?> meter</td>
                                            <td class="py-3 px-4">
                                                <?php if ($location['is_active']): ?>
                                                    <span class="px-2 py-1 bg-green-100 text-green-700 text-xs rounded-full font-medium">Aktif</span>
                                                <?php else: ?>
                                                    <span class="px-2 py-1 bg-gray-100 text-gray-700 text-xs rounded-full font-medium">Nonaktif</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-3 px-4 text-sm text-gray-900 font-mono"><?php echo formatTanggal($location['created_at'], 'd/m/Y'); ?></td>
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
            </div>
        </main>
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

        // Close modals when clicking outside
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

        // Map Functions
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
    </script>
</body>
</html>