<?php
// Entry point utama untuk sistem absensi GPS
require_once 'src/app/components/config.php';

session_start();

// Redirect ke dashboard yang sesuai jika sudah login
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    switch ($_SESSION['role']) {
        case 'magang':
            header('Location: src/app/components/magang-dashboard.php');
            break;
        case 'pembimbing':
            header('Location: src/app/components/pembimbing-dashboard.php');
            break;
        case 'admin':
            header('Location: src/app/components/admin-dashboard.php');
            break;
        default:
            // Role tidak valid, hapus session
            session_destroy();
            header('Location: src/app/components/login-page.php');
    }
    exit;
}

// Jika belum login, redirect ke halaman login
header('Location: src/app/components/login-page.php');
exit;
?>