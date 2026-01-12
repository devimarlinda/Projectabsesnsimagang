<?php
session_start();
require_once 'config.php';

// Check if user is logged in and has admin role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login-page.php');
    exit;
}

// Get database connection
$db = Database::getInstance()->getConnection();

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: login-page.php');
    exit;
}

// Handle user actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'add_user':
            try {
                // Check if username or email already exists
                $stmt = $db->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
                $stmt->execute([$_POST['username'], $_POST['email']]);
                if ($stmt->fetch()) {
                    $error_message = "Username atau email sudah digunakan!";
                    break;
                }
                
                // Hash password
                $hashed_password = password_hash($_POST['password'], PASSWORD_DEFAULT);
                
                // Insert new user
                $stmt = $db->prepare("INSERT INTO users (username, email, password, plainpassword, nama_lengkap, role, no_telepon, universitas, jurusan, divisi) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $_POST['username'],
                    $_POST['email'],
                    $hashed_password,
                    $_POST['password'],
                    $_POST['nama_lengkap'],
                    $_POST['role'],
                    $_POST['no_telepon'] ?? '',
                    $_POST['universitas'] ?? '',
                    $_POST['jurusan'] ?? '',
                    $_POST['divisi'] ?? 'IT Development'
                ]);
                
                $success_message = "User berhasil ditambahkan!";
            } catch (PDOException $e) {
                $error_message = "Error: " . $e->getMessage();
                error_log("Add user error: " . $e->getMessage());
            }
            break;
            
        case 'update_user':
            try {
                // Update user data
                if (!empty($_POST['password'])) {
                    // Update with new password
                    $hashed_password = password_hash($_POST['password'], PASSWORD_DEFAULT);
                    $stmt = $db->prepare("UPDATE users SET username = ?, email = ?, password = ?, plainpassword = ?, nama_lengkap = ?, role = ?, no_telepon = ?, universitas = ?, jurusan = ?, divisi = ? WHERE id = ?");
                    $stmt->execute([
                        $_POST['username'],
                        $_POST['email'],
                        $hashed_password,
                        $_POST['password'],
                        $_POST['nama_lengkap'],
                        $_POST['role'],
                        $_POST['no_telepon'] ?? '',
                        $_POST['universitas'] ?? '',
                        $_POST['jurusan'] ?? '',
                        $_POST['divisi'] ?? 'IT Development',
                        $_POST['user_id']
                    ]);
                } else {
                    // Update without changing password
                    $stmt = $db->prepare("UPDATE users SET username = ?, email = ?, nama_lengkap = ?, role = ?, no_telepon = ?, universitas = ?, jurusan = ?, divisi = ? WHERE id = ?");
                    $stmt->execute([
                        $_POST['username'],
                        $_POST['email'],
                        $_POST['nama_lengkap'],
                        $_POST['role'],
                        $_POST['no_telepon'] ?? '',
                        $_POST['universitas'] ?? '',
                        $_POST['jurusan'] ?? '',
                        $_POST['divisi'] ?? 'IT Development',
                        $_POST['user_id']
                    ]);
                }
                
                $success_message = "User berhasil diperbarui!";
            } catch (PDOException $e) {
                $error_message = "Error: " . $e->getMessage();
                error_log("Update user error: " . $e->getMessage());
            }
            break;
            
        case 'delete_user':
            try {
                // Don't allow deleting the current admin user
                if ($_POST['user_id'] == $_SESSION['user_id']) {
                    $error_message = "Tidak dapat menghapus akun Anda sendiri!";
                    break;
                }
                
                $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$_POST['user_id']]);
                
                $success_message = "User berhasil dihapus!";
            } catch (PDOException $e) {
                $error_message = "Error: " . $e->getMessage();
                error_log("Delete user error: " . $e->getMessage());
            }
            break;
    }
}

// Get filter parameters
$role_filter = $_GET['role'] ?? '';
$search = $_GET['search'] ?? '';

// Build WHERE clause
$where_conditions = [];
$params = [];

if ($role_filter) {
    $where_conditions[] = "role = ?";
    $params[] = $role_filter;
}

if ($search) {
    $where_conditions[] = "(nama_lengkap LIKE ? OR email LIKE ? OR username LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Get users data
try {
    $sql = "SELECT * FROM users $where_clause ORDER BY created_at DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll();
} catch (PDOException $e) {
    $users = [];
    error_log("Error fetching users: " . $e->getMessage());
}

// Get statistics
try {
    $stmt = $db->query("SELECT 
        COUNT(*) as total_users,
        SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admin_count,
        SUM(CASE WHEN role = 'pembimbing' THEN 1 ELSE 0 END) as pembimbing_count,
        SUM(CASE WHEN role = 'magang' THEN 1 ELSE 0 END) as magang_count
        FROM users");
    $stats = $stmt->fetch();
} catch (PDOException $e) {
    $stats = ['total_users' => 0, 'admin_count' => 0, 'pembimbing_count' => 0, 'magang_count' => 0];
    error_log("Error fetching user statistics: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Pengguna - ICONNET</title>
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
        .role-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .role-admin {
            background: #fef3c7;
            color: #d97706;
        }
        
        .role-pembimbing {
            background: #dcfce7;
            color: #16a34a;
        }
        
        .role-magang {
            background: #dbeafe;
            color: #2563eb;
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
                <a href="data-pengguna.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors bg-blue-50 text-blue-700">
                    <i data-lucide="users" class="w-5 h-5"></i>
                    <span class="text-sm">Data Pengguna</span>
                </a>
                <a href="pengaturan-lokasi.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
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
                    <a href="data-pengguna.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors bg-blue-50 text-blue-700">
                        <i data-lucide="users" class="w-5 h-5"></i>
                        <span class="text-sm">Data Pengguna</span>
                    </a>
                    <a href="pengaturan-lokasi.php" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg transition-colors text-gray-700 hover:bg-gray-50">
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
                            <h2 class="text-lg text-gray-900">Data Pengguna</h2>
                            <p class="text-sm text-gray-500">Administrator</p>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Page Content -->
            <div class="p-4 lg:p-8 content-with-fixed-header">
                <!-- Success/Error Messages -->
                <?php if (isset($success_message)): ?>
                    <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg">
                        <div class="flex items-center">
                            <i data-lucide="check-circle" class="w-5 h-5 text-green-600 mr-2"></i>
                            <span class="text-green-800">✅ <?php echo $success_message; ?></span>
                        </div>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($error_message)): ?>
                    <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
                        <div class="flex items-center">
                            <i data-lucide="alert-circle" class="w-5 h-5 text-red-600 mr-2"></i>
                            <span class="text-red-800">❌ <?php echo $error_message; ?></span>
                        </div>
                    </div>
                <?php endif; ?>
                
                <!-- Statistics -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-blue-100 p-3 rounded-lg">
                                <i data-lucide="users" class="w-6 h-6 text-blue-600"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">Total Pengguna</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $stats['total_users']; ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-orange-100 p-3 rounded-lg">
                                <i data-lucide="shield" class="w-6 h-6 text-orange-600"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">Admin</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $stats['admin_count']; ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-green-100 p-3 rounded-lg">
                                <i data-lucide="user-check" class="w-6 h-6 text-green-600"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">Pembimbing</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $stats['pembimbing_count']; ?></p>
                            </div>
                        </div>
                    </div>
                    <div class="bg-white p-6 rounded-lg border">
                        <div class="flex items-center">
                            <div class="bg-purple-100 p-3 rounded-lg">
                                <i data-lucide="graduation-cap" class="w-6 h-6 text-purple-600"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">Mahasiswa</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $stats['magang_count']; ?></p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Filters and Add Button -->
                <div class="bg-white p-6 rounded-lg border mb-6">
                    <div class="flex justify-between items-center mb-4">
                        <div>
                            <h3 class="text-lg text-gray-900">Manajemen Data Pengguna</h3>
                            <p class="text-sm text-gray-600 mt-1">Kelola data pengguna sistem</p>
                        </div>
                        <button onclick="openAddModal()" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg flex items-center gap-2">
                            <i data-lucide="plus" class="w-4 h-4"></i>
                            Tambah User
                        </button>
                    </div>
                    <form method="GET" class="flex flex-wrap gap-4 items-end">
                        <div class="flex-1 min-w-48">
                            <label for="role" class="block text-sm text-gray-700 mb-1">Role</label>
                            <select id="role" name="role" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">Semua Role</option>
                                <option value="admin" <?php echo $role_filter === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                <option value="pembimbing" <?php echo $role_filter === 'pembimbing' ? 'selected' : ''; ?>>Pembimbing</option>
                                <option value="magang" <?php echo $role_filter === 'magang' ? 'selected' : ''; ?>>Mahasiswa</option>
                            </select>
                        </div>
                        <div class="flex-1 min-w-64">
                            <label for="search" class="block text-sm text-gray-700 mb-1">Pencarian</label>
                            <input type="text" id="search" name="search" placeholder="Nama, email, atau username..." value="<?php echo htmlspecialchars($search); ?>" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg">Filter</button>
                    </form>
                </div>
                
                <!-- Users Table -->
                <div class="bg-white p-6 rounded-lg border">
                    <div class="mb-4">
                        <h3 class="text-lg text-gray-900">Daftar Pengguna</h3>
                        <p class="text-sm text-gray-600 mt-1">Total: <?php echo count($users); ?> pengguna</p>
                    </div>
                    <?php if (empty($users)): ?>
                        <div class="text-center py-8 text-gray-500">
                            <div class="flex flex-col items-center">
                                <i data-lucide="users" class="w-12 h-12 text-gray-300 mb-2"></i>
                                <p>Tidak ada data pengguna</p>
                                <p class="text-sm mt-1">Belum ada pengguna yang sesuai dengan filter yang dipilih</p>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="table-container">
                            <table class="w-full">
                                <thead>
                                    <tr class="border-b">
                                        <th class="text-left py-3 px-4 text-sm text-gray-900">ID</th>
                                        <th class="text-left py-3 px-4 text-sm text-gray-900">Username</th>
                                        <th class="text-left py-3 px-4 text-sm text-gray-900">Nama Lengkap</th>
                                        <th class="text-left py-3 px-4 text-sm text-gray-900">Email</th>
                                        <th class="text-left py-3 px-4 text-sm text-gray-900">Role</th>
                                        <th class="text-left py-3 px-4 text-sm text-gray-900">Universitas</th>
                                        <th class="text-left py-3 px-4 text-sm text-gray-900">Divisi</th>
                                        <th class="text-left py-3 px-4 text-sm text-gray-900">Tgl Bergabung</th>
                                        <th class="text-left py-3 px-4 text-sm text-gray-900">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users as $user): ?>
                                    <tr class="border-b hover:bg-gray-50">
                                        <td class="py-3 px-4 text-sm text-gray-900"><?php echo $user['id']; ?></td>
                                        <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($user['username']); ?></td>
                                        <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($user['nama_lengkap']); ?></td>
                                        <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($user['email']); ?></td>
                                        <td class="py-3 px-4">
                                            <span class="role-badge role-<?php echo $user['role']; ?>">
                                                <?php echo ucfirst($user['role']); ?>
                                            </span>
                                        </td>
                                        <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($user['universitas'] ?? '-'); ?></td>
                                        <td class="py-3 px-4 text-sm text-gray-900"><?php echo htmlspecialchars($user['divisi'] ?? '-'); ?></td>
                                        <td class="py-3 px-4 text-sm text-gray-900 font-mono"><?php echo formatTanggal($user['created_at'], 'd/m/Y'); ?></td>
                                        <td class="py-3 px-4">
                                            <div class="flex gap-2">
                                                <button onclick="openEditModal(<?php echo htmlspecialchars(json_encode($user)); ?>)" 
                                                        class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors" 
                                                        title="Edit User">
                                                    <i data-lucide="edit" class="w-4 h-4"></i>
                                                </button>
                                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                <button onclick="deleteUser(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['nama_lengkap']); ?>')" 
                                                        class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition-colors" 
                                                        title="Hapus User">
                                                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                                                </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
    
    <!-- Add User Modal -->
    <div id="addModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white rounded-lg p-6 w-full max-w-2xl max-h-90vh overflow-y-auto">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-lg text-gray-900">Tambah User Baru</h3>
                    <button class="text-gray-400 hover:text-gray-600" onclick="closeAddModal()">
                        <i data-lucide="x" class="w-6 h-6"></i>
                    </button>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="add_user">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="add_username" class="block text-sm text-gray-700 mb-1">Username</label>
                            <input type="text" id="add_username" name="username" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="add_email" class="block text-sm text-gray-700 mb-1">Email</label>
                            <input type="email" id="add_email" name="email" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="add_password" class="block text-sm text-gray-700 mb-1">Password</label>
                            <input type="password" id="add_password" name="password" required minlength="6" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="add_nama_lengkap" class="block text-sm text-gray-700 mb-1">Nama Lengkap</label>
                            <input type="text" id="add_nama_lengkap" name="nama_lengkap" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="add_role" class="block text-sm text-gray-700 mb-1">Role</label>
                            <select id="add_role" name="role" required 
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">Pilih Role</option>
                                <option value="admin">Admin</option>
                                <option value="pembimbing">Pembimbing</option>
                                <option value="magang">Mahasiswa</option>
                            </select>
                        </div>
                        <div>
                            <label for="add_no_telepon" class="block text-sm text-gray-700 mb-1">No. Telepon</label>
                            <input type="tel" id="add_no_telepon" name="no_telepon" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="add_universitas" class="block text-sm text-gray-700 mb-1">Universitas</label>
                            <input type="text" id="add_universitas" name="universitas" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="add_jurusan" class="block text-sm text-gray-700 mb-1">Jurusan</label>
                            <input type="text" id="add_jurusan" name="jurusan" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="add_divisi" class="block text-sm text-gray-700 mb-1">Divisi</label>
                            <input type="text" id="add_divisi" name="divisi" value="IT Development" 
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
                            Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Edit User Modal -->
    <div id="editModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white rounded-lg p-6 w-full max-w-2xl max-h-90vh overflow-y-auto">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-lg text-gray-900">Edit User</h3>
                    <button class="text-gray-400 hover:text-gray-600" onclick="closeEditModal()">
                        <i data-lucide="x" class="w-6 h-6"></i>
                    </button>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="update_user">
                    <input type="hidden" name="user_id" id="edit_user_id">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="edit_username" class="block text-sm text-gray-700 mb-1">Username</label>
                            <input type="text" id="edit_username" name="username" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="edit_email" class="block text-sm text-gray-700 mb-1">Email</label>
                            <input type="email" id="edit_email" name="email" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="edit_password" class="block text-sm text-gray-700 mb-1">Password Baru (kosongkan jika tidak diubah)</label>
                            <input type="password" id="edit_password" name="password" minlength="6" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="edit_nama_lengkap" class="block text-sm text-gray-700 mb-1">Nama Lengkap</label>
                            <input type="text" id="edit_nama_lengkap" name="nama_lengkap" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="edit_role" class="block text-sm text-gray-700 mb-1">Role</label>
                            <select id="edit_role" name="role" required 
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="admin">Admin</option>
                                <option value="pembimbing">Pembimbing</option>
                                <option value="magang">Mahasiswa</option>
                            </select>
                        </div>
                        <div>
                            <label for="edit_no_telepon" class="block text-sm text-gray-700 mb-1">No. Telepon</label>
                            <input type="tel" id="edit_no_telepon" name="no_telepon" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="edit_universitas" class="block text-sm text-gray-700 mb-1">Universitas</label>
                            <input type="text" id="edit_universitas" name="universitas" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="edit_jurusan" class="block text-sm text-gray-700 mb-1">Jurusan</label>
                            <input type="text" id="edit_jurusan" name="jurusan" 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label for="edit_divisi" class="block text-sm text-gray-700 mb-1">Divisi</label>
                            <input type="text" id="edit_divisi" name="divisi" 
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
    
    <!-- Delete Form -->
    <form method="POST" id="deleteForm" style="display: none;">
        <input type="hidden" name="action" value="delete_user">
        <input type="hidden" name="user_id" id="delete_user_id">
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
        
        function openAddModal() {
            document.getElementById('addModal').classList.remove('hidden');
        }
        
        function closeAddModal() {
            document.getElementById('addModal').classList.add('hidden');
        }
        
        function openEditModal(user) {
            document.getElementById('edit_user_id').value = user.id;
            document.getElementById('edit_username').value = user.username;
            document.getElementById('edit_email').value = user.email;
            document.getElementById('edit_nama_lengkap').value = user.nama_lengkap;
            document.getElementById('edit_role').value = user.role;
            document.getElementById('edit_no_telepon').value = user.no_telepon || '';
            document.getElementById('edit_universitas').value = user.universitas || '';
            document.getElementById('edit_jurusan').value = user.jurusan || '';
            document.getElementById('edit_divisi').value = user.divisi || '';
            document.getElementById('editModal').classList.remove('hidden');
        }
        
        function closeEditModal() {
            document.getElementById('editModal').classList.add('hidden');
        }
        
        function deleteUser(userId, userName) {
            if (confirm('Apakah Anda yakin ingin menghapus user "' + userName + '"? Tindakan ini tidak dapat dibatalkan.')) {
                document.getElementById('delete_user_id').value = userId;
                document.getElementById('deleteForm').submit();
            }
        }
        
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

        // Initialize lucide icons when page loads
        document.addEventListener('DOMContentLoaded', function() {
            lucide.createIcons();
        });
    </script>
</body>
</html>