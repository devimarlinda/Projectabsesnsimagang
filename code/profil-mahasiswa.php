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

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'update_profile') {
        try {
            // Update users table with all profile information
            $stmt = $db->prepare("UPDATE users SET nama_lengkap = ?, email = ?, no_telepon = ?, universitas = ?, jurusan = ?, periode_mulai = ?, periode_selesai = ? WHERE id = ?");
            $stmt->execute([
                $_POST['nama_lengkap'],
                $_POST['email'],
                $_POST['no_telepon'],
                $_POST['universitas'],
                $_POST['jurusan'],
                $_POST['periode_mulai'],
                $_POST['periode_selesai'],
                $user_id
            ]);
            
            // Update session data
            $_SESSION['nama_lengkap'] = $_POST['nama_lengkap'];
            
            $success_message = "Profil berhasil diperbarui!";
        } catch (PDOException $e) {
            $error_message = "Error: " . $e->getMessage();
            error_log("Profile update error: " . $e->getMessage());
        }
    } elseif ($_POST['action'] === 'change_password') {
        try {
            // Verify current password
            $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($_POST['current_password'], $user['password'])) {
                // Check if new passwords match
                if ($_POST['new_password'] === $_POST['confirm_password']) {
                    // Update password
                    $hashed_password = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
                    $stmt = $db->prepare("UPDATE users SET password = ?, plainpassword = ? WHERE id = ?");
                    $stmt->execute([$hashed_password, $_POST['new_password'], $user_id]);
                    
                    $success_message = "Password berhasil diubah!";
                } else {
                    $error_message = "Password baru dan konfirmasi password tidak cocok.";
                }
            } else {
                $error_message = "Password saat ini tidak benar.";
            }
        } catch (PDOException $e) {
            $error_message = "Error: " . $e->getMessage();
            error_log("Password change error: " . $e->getMessage());
        }
    }
}

// Get user profile data
try {
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user_profile = $stmt->fetch();
    
    if (!$user_profile) {
        error_log("User not found in users table: " . $user_id);
        header('Location: login-page.php');
        exit;
    }
    
    // Add default values for fields that might not exist
    $user_profile['universitas'] = $user_profile['universitas'] ?? '';
    $user_profile['jurusan'] = $user_profile['jurusan'] ?? '';
    $user_profile['periode_mulai'] = $user_profile['periode_mulai'] ?? '';
    $user_profile['periode_selesai'] = $user_profile['periode_selesai'] ?? '';
    $user_profile['divisi'] = $user_profile['divisi'] ?? 'IT Development';
    $user_profile['pembimbing_lapangan'] = $user_profile['pembimbing_lapangan'] ?? '';
    
} catch (Exception $e) {
    error_log("Error fetching user profile: " . $e->getMessage());
    header('Location: login-page.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Mahasiswa - Sistem Absensi GPS ICONNET</title>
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
        
        .profile-header {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: white;
            padding: 2rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
        }
        
        .profile-header-content {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }
        
        .profile-avatar {
            width: 5rem;
            height: 5rem;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        
        .profile-avatar svg {
            width: 2.5rem;
            height: 2.5rem;
        }
        
        .profile-info h1 {
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
        }
        
        .profile-info p {
            font-size: 0.875rem;
            opacity: 0.9;
            margin-bottom: 0.25rem;
        }
        
        .status-badge {
            background: #10b981;
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
            margin-top: 0.5rem;
            display: inline-block;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1rem;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }
        
        .form-group label {
            font-size: 0.875rem;
            font-weight: 500;
            color: #374151;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            padding: 0.5rem;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            font-size: 0.875rem;
        }
        
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }
        
        .btn {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.875rem;
            font-weight: 500;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .btn-primary {
            background: #2563eb;
            color: white;
        }
        
        .btn-primary:hover {
            background: #1d4ed8;
        }
        
        .btn-secondary {
            background: #6b7280;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #4b5563;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
        }
        
        .alert-success {
            background: #dcfce7;
            border: 1px solid #bbf7d0;
            color: #166534;
        }
        
        .alert-error {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #dc2626;
        }
        
        .tabs {
            display: flex;
            border-bottom: 1px solid #e5e7eb;
            margin-bottom: 1.5rem;
        }
        
        .tab {
            padding: 0.75rem 1rem;
            border: none;
            background: none;
            cursor: pointer;
            font-size: 0.875rem;
            color: #6b7280;
            border-bottom: 2px solid transparent;
            transition: all 0.2s;
        }
        
        .tab.active {
            color: #2563eb;
            border-bottom-color: #2563eb;
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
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
            
            .form-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 640px) {
            .header-content {
                flex-direction: column;
                gap: 0.75rem;
                align-items: flex-start;
            }
            
            .profile-header-content {
                flex-direction: column;
                text-align: center;
                gap: 1rem;
            }
            
            .profile-info h1 {
                font-size: 1.25rem;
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
            
            .tabs {
                overflow-x: auto;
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
            <a href="riwayat-absensi.php" class="nav-item">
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
            <a href="profil-mahasiswa.php" class="nav-item active">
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
                        <h2>Profil Mahasiswa</h2>
                        <p>Kelola informasi profil Anda</p>
                    </div>
                </div>
            </div>
        </header>
        
        <div class="content">
            <!-- Success/Error Messages -->
            <?php if (isset($success_message)): ?>
                <div class="alert alert-success">
                    ✅ <?php echo $success_message; ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($error_message)): ?>
                <div class="alert alert-error">
                    ❌ <?php echo $error_message; ?>
                </div>
            <?php endif; ?>
            
            <!-- Profile Header -->
            <div class="profile-header">
                <div class="profile-header-content">
                    <div class="profile-avatar">
                        <svg fill="currentColor" viewBox="0 0 24 24">
                            <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
                        </svg>
                    </div>
                    <div class="profile-info">
                        <h1><?php echo htmlspecialchars($user_profile['nama_lengkap']); ?></h1>
                        <p><?php echo htmlspecialchars($user_profile['email']); ?></p>
                        <p><?php echo htmlspecialchars($user_profile['universitas'] ?? 'Universitas belum diatur'); ?> - <?php echo htmlspecialchars($user_profile['jurusan'] ?? 'Jurusan belum diatur'); ?></p>
                        <p>Divisi: <?php echo htmlspecialchars($user_profile['divisi'] ?? 'IT Development'); ?></p>
                        <span class="status-badge">Status: Aktif</span>
                    </div>
                </div>
            </div>
            
            <!-- Profile Management -->
            <div class="card">
                <div class="card-header">
                    <h3>Pengaturan Profil</h3>
                </div>
                <div class="card-content">
                    <div class="tabs">
                        <button class="tab active" onclick="switchTab('profile')">Informasi Profil</button>
                        <button class="tab" onclick="switchTab('password')">Ubah Password</button>
                    </div>
                    
                    <!-- Profile Information Tab -->
                    <div id="profile-tab" class="tab-content active">
                        <form method="POST">
                            <input type="hidden" name="action" value="update_profile">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="nama_lengkap">Nama Lengkap</label>
                                    <input type="text" id="nama_lengkap" name="nama_lengkap" value="<?php echo htmlspecialchars($user_profile['nama_lengkap']); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label for="email">Email</label>
                                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($user_profile['email']); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label for="no_telepon">No. Telepon</label>
                                    <input type="tel" id="no_telepon" name="no_telepon" value="<?php echo htmlspecialchars($user_profile['no_telepon'] ?? ''); ?>">
                                </div>
                                <div class="form-group">
                                    <label for="universitas">Universitas</label>
                                    <input type="text" id="universitas" name="universitas" value="<?php echo htmlspecialchars($user_profile['universitas'] ?? ''); ?>">
                                </div>
                                <div class="form-group">
                                    <label for="jurusan">Jurusan</label>
                                    <input type="text" id="jurusan" name="jurusan" value="<?php echo htmlspecialchars($user_profile['jurusan'] ?? ''); ?>">
                                </div>
                                <div class="form-group">
                                    <label for="periode_mulai">Periode Mulai</label>
                                    <input type="date" id="periode_mulai" name="periode_mulai" value="<?php echo $user_profile['periode_mulai'] ?? ''; ?>">
                                </div>
                                <div class="form-group">
                                    <label for="periode_selesai">Periode Selesai</label>
                                    <input type="date" id="periode_selesai" name="periode_selesai" value="<?php echo $user_profile['periode_selesai'] ?? ''; ?>">
                                </div>
                            </div>
                            <div style="margin-top: 1.5rem;">
                                <button type="submit" class="btn btn-primary">
                                    <svg fill="currentColor" viewBox="0 0 24 24" style="width: 1rem; height: 1rem;">
                                        <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
                                    </svg>
                                    Simpan Perubahan
                                </button>
                            </div>
                        </form>
                    </div>
                    
                    <!-- Change Password Tab -->
                    <div id="password-tab" class="tab-content">
                        <form method="POST">
                            <input type="hidden" name="action" value="change_password">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="current_password">Password Saat Ini</label>
                                    <input type="password" id="current_password" name="current_password" required>
                                </div>
                                <div class="form-group">
                                    <label for="new_password">Password Baru</label>
                                    <input type="password" id="new_password" name="new_password" required minlength="6">
                                </div>
                                <div class="form-group">
                                    <label for="confirm_password">Konfirmasi Password Baru</label>
                                    <input type="password" id="confirm_password" name="confirm_password" required minlength="6">
                                </div>
                            </div>
                            <div style="margin-top: 1.5rem;">
                                <button type="submit" class="btn btn-primary">
                                    <svg fill="currentColor" viewBox="0 0 24 24" style="width: 1rem; height: 1rem;">
                                        <path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/>
                                    </svg>
                                    Ubah Password
                                </button>
                            </div>
                        </form>
                    </div>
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
        
        function switchTab(tabName) {
            // Remove active class from all tabs and tab contents
            document.querySelectorAll('.tab').forEach(tab => tab.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
            
            // Add active class to clicked tab and corresponding content
            event.target.classList.add('active');
            document.getElementById(tabName + '-tab').classList.add('active');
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
        
        // Password confirmation validation
        document.getElementById('confirm_password').addEventListener('input', function() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = this.value;
            
            if (newPassword !== confirmPassword) {
                this.setCustomValidity('Password tidak cocok');
            } else {
                this.setCustomValidity('');
            }
        });
        
        // Initialize lucide icons
        lucide.createIcons();
    </script>
</body>
</html>