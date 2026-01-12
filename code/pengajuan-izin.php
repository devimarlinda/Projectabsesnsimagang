<?php
session_start();
require_once 'config.php';

// Check if user is logged in and has correct role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'magang') {
    header('Location: login-page.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$current_page = 'izin'; // Set current page for navigation
$db = Database::getInstance()->getConnection();

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: login-page.php');
    exit;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'add_izin':
            try {
                $stmt = $db->prepare("INSERT INTO pengajuan_izin (user_id, tanggal_mulai, tanggal_selesai, jenis_izin, alasan) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([
                    $user_id,
                    $_POST['tanggal_mulai'],
                    $_POST['tanggal_selesai'],
                    $_POST['jenis_izin'],
                    $_POST['alasan']
                ]);
                // Redirect to prevent form resubmission
                header('Location: pengajuan-izin.php?success=add');
                exit;
            } catch (PDOException $e) {
                // Redirect with error message
                header('Location: pengajuan-izin.php?error=' . urlencode($e->getMessage()));
                exit;
            }
            break;
            
        case 'delete_izin':
            try {
                $stmt = $db->prepare("DELETE FROM pengajuan_izin WHERE id = ? AND user_id = ? AND status = 'pending'");
                $result = $stmt->execute([$_POST['izin_id'], $user_id]);
                
                if ($result && $stmt->rowCount() > 0) {
                    // Redirect with success message
                    header('Location: pengajuan-izin.php?success=delete');
                    exit;
                } else {
                    // Redirect with error message
                    header('Location: pengajuan-izin.php?error=' . urlencode('Tidak dapat menghapus pengajuan yang sudah diproses!'));
                    exit;
                }
            } catch (PDOException $e) {
                // Redirect with error message
                header('Location: pengajuan-izin.php?error=' . urlencode($e->getMessage()));
                exit;
            }
            break;
    }
}

// Handle success and error messages from URL parameters
if (isset($_GET['success'])) {
    switch ($_GET['success']) {
        case 'add':
            $success_message = "Pengajuan izin berhasil disubmit!";
            break;
        case 'delete':
            $success_message = "Pengajuan izin berhasil dihapus!";
            break;
    }
}

if (isset($_GET['error'])) {
    $error_message = "Error: " . htmlspecialchars($_GET['error']);
}

// Get pengajuan izin data
try {
    $stmt = $db->prepare("
        SELECT pi.*, u.nama_lengkap as approved_by_name 
        FROM pengajuan_izin pi 
        LEFT JOIN users u ON pi.approved_by = u.id 
        WHERE pi.user_id = ? 
        ORDER BY pi.created_at DESC
    ");
    $stmt->execute([$user_id]);
    $izin_list = $stmt->fetchAll();
} catch (PDOException $e) {
    $izin_list = [];
    $error_message = "Error mengambil data pengajuan izin: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengajuan Izin - ICONNET</title>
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
        
        .table-container {
            overflow-x: auto;
            overflow-y: visible;
            max-width: 100%;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            font-weight: 500;
        }
        
        .btn-primary {
            background: #2563eb;
            color: white;
        }
        
        .btn-danger {
            background: #dc2626;
            color: white;
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .table th,
        .table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .table th {
            background: #f9fafb;
            font-weight: 600;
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
        
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
        }
        
        .modal-content {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 1rem;
        }
        
        .modal-dialog {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            width: 100%;
            max-width: 500px;
        }
        
        .form-group {
            margin-bottom: 1rem;
        }
        
        .form-label {
            display: block;
            font-weight: 500;
            margin-bottom: 0.5rem;
        }
        
        .form-input,
        .form-select,
        .form-textarea {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #d1d5db;
            border-radius: 8px;
        }
        
        .form-textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 1rem;
            margin-top: 2rem;
        }
        
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .status-pending {
            background: #fef3c7;
            color: #d97706;
        }
        
        .status-disetujui {
            background: #dcfce7;
            color: #16a34a;
        }
        
        .status-ditolak {
            background: #fecaca;
            color: #dc2626;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #6b7280;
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
            <a href="pengajuan-izin.php" class="nav-item active">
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
                        <h2>Pengajuan Izin</h2>
                        <p>Kelola pengajuan izin Anda dengan mudah</p>
                    </div>
                </div>
            </div>
        </header>
        
        <div class="content">
            <?php if (isset($success_message)): ?>
                <div style="background: #dcfce7; border: 1px solid #bbf7d0; color: #166534; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem;">
                    ✅ <?php echo $success_message; ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($error_message)): ?>
                <div style="background: #fef2f2; border: 1px solid #fecaca; color: #dc2626; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem;">
                    ❌ <?php echo $error_message; ?>
                </div>
            <?php endif; ?>
            
            <div class="card">
                <div class="card-header">
                    <h3>Daftar Pengajuan Izin</h3>
                    <button onclick="openAddModal()" class="btn btn-primary">
                        <i data-lucide="plus"></i>
                        Ajukan Izin
                    </button>
                </div>
                <div class="card-content">
                    <?php if (empty($izin_list)): ?>
                        <div class="empty-state">
                            <i data-lucide="calendar-x"></i>
                            <h3>Belum ada pengajuan izin</h3>
                            <p>Klik "Ajukan Izin" untuk membuat pengajuan baru</p>
                        </div>
                    <?php else: ?>
                        <div class="table-container">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Tanggal Pengajuan</th>
                                        <th>Jenis</th>
                                        <th>Periode</th>
                                        <th>Alasan</th>
                                        <th>Status</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($izin_list as $izin): ?>
                                    <tr>
                                        <td><?php echo formatTanggal($izin['created_at'], 'd/m/Y H:i'); ?></td>
                                        <td><?php echo ucfirst($izin['jenis_izin']); ?></td>
                                        <td>
                                            <?php echo formatTanggal($izin['tanggal_mulai'], 'd/m/Y'); ?>
                                            <?php if ($izin['tanggal_mulai'] !== $izin['tanggal_selesai']): ?>
                                                - <?php echo formatTanggal($izin['tanggal_selesai'], 'd/m/Y'); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?php echo htmlspecialchars($izin['alasan']); ?>">
                                                <?php echo htmlspecialchars($izin['alasan']); ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?php echo $izin['status']; ?>">
                                                <?php echo ucfirst($izin['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($izin['status'] === 'pending'): ?>
                                                <button onclick="deleteIzin(<?php echo $izin['id']; ?>)" class="btn btn-danger" style="padding: 0.5rem;">
                                                    <i data-lucide="trash-2" style="width: 1rem; height: 1rem;"></i>
                                                </button>
                                            <?php else: ?>
                                                <span style="color: #6b7280; font-size: 0.75rem;">Tidak dapat diedit</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
    
    <!-- Add Modal -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <div class="modal-dialog">
                <h3>Ajukan Izin Baru</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="add_izin">
                    <div class="form-group">
                        <label class="form-label">Jenis Izin</label>
                        <select name="jenis_izin" class="form-select" required>
                            <option value="">Pilih jenis izin</option>
                            <option value="sakit">Sakit</option>
                            <option value="izin">Izin</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Tanggal Mulai</label>
                        <input type="date" name="tanggal_mulai" class="form-input" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Tanggal Selesai</label>
                        <input type="date" name="tanggal_selesai" class="form-input" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Alasan</label>
                        <textarea name="alasan" class="form-textarea" placeholder="Jelaskan alasan pengajuan izin..." required></textarea>
                    </div>
                    <div class="form-actions">
                        <button type="button" onclick="closeAddModal()" class="btn" style="background: #6b7280; color: white;">Batal</button>
                        <button type="submit" class="btn btn-primary">Ajukan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Delete Form -->
    <form method="POST" id="deleteForm" style="display: none;">
        <input type="hidden" name="action" value="delete_izin">
        <input type="hidden" name="izin_id" id="delete_izin_id">
    </form>
    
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
        
        function openAddModal() {
            document.getElementById('addModal').style.display = 'block';
        }
        
        function closeAddModal() {
            document.getElementById('addModal').style.display = 'none';
        }
        
        function deleteIzin(izinId) {
            if (confirm('Apakah Anda yakin ingin menghapus pengajuan izin ini?')) {
                document.getElementById('delete_izin_id').value = izinId;
                document.getElementById('deleteForm').submit();
            }
        }
        
        // Close modal when clicking outside
        document.getElementById('addModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeAddModal();
            }
        });
        
        // Date validation
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date().toISOString().split('T')[0];
            const tanggalMulai = document.querySelector('input[name="tanggal_mulai"]');
            const tanggalSelesai = document.querySelector('input[name="tanggal_selesai"]');
            
            if (tanggalMulai) {
                tanggalMulai.min = today;
                tanggalMulai.addEventListener('change', function() {
                    tanggalSelesai.min = this.value;
                    if (tanggalSelesai.value && tanggalSelesai.value < this.value) {
                        tanggalSelesai.value = this.value;
                    }
                });
            }
        });
        
        // Initialize Lucide icons
        lucide.createIcons();
    </script>
</body>
</html>