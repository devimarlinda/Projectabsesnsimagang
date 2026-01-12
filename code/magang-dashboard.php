<?php
session_start();
require_once 'config.php';

// Check if user is logged in and has correct role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'magang') {
    header('Location: login-page.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$current_page = $_GET['page'] ?? 'dashboard';

// Get database connection
$db = Database::getInstance()->getConnection();

// Get current user data from database
try {
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $current_user = $stmt->fetch();
    
    if (!$current_user) {
        // User not found in database, logout
        session_destroy();
        header('Location: login-page.php');
        exit;
    }
} catch (PDOException $e) {
    error_log("Error getting user data: " . $e->getMessage());
    $current_user = null;
}

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: login-page.php');
    exit;
}

// Handle laporan aktivitas actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $current_page === 'laporan') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_laporan':
                try {
                    // Debug: Log the data being inserted
                    error_log("Inserting laporan: user_id=" . $user_id . ", tanggal=" . $_POST['tanggal'] . ", aktivitas=" . $_POST['aktivitas']);
                    
                    $stmt = $db->prepare("INSERT INTO laporan_aktivitas (user_id, tanggal, aktivitas, jam_mulai, jam_selesai) VALUES (?, ?, ?, ?, ?)");
                    $result = $stmt->execute([
                        $user_id,
                        $_POST['tanggal'],
                        $_POST['aktivitas'],
                        $_POST['jam_mulai'],
                        $_POST['jam_selesai']
                    ]);
                    
                    if ($result) {
                        $inserted_id = $db->lastInsertId();
                        error_log("Successfully inserted laporan with ID: " . $inserted_id);
                        $success_message = "Laporan aktivitas berhasil ditambahkan!";
                    } else {
                        error_log("Failed to insert laporan");
                        $error_message = "Gagal menambahkan laporan aktivitas.";
                    }
                } catch (PDOException $e) {
                    error_log("Insert error: " . $e->getMessage());
                    $error_message = "Error: " . $e->getMessage();
                }
                break;
                
            case 'update_laporan':
                try {
                    $stmt = $db->prepare("UPDATE laporan_aktivitas SET tanggal = ?, aktivitas = ?, jam_mulai = ?, jam_selesai = ? WHERE id = ? AND user_id = ?");
                    $stmt->execute([
                        $_POST['tanggal'],
                        $_POST['aktivitas'],
                        $_POST['jam_mulai'],
                        $_POST['jam_selesai'],
                        $_POST['laporan_id'],
                        $user_id
                    ]);
                    $success_message = "Laporan aktivitas berhasil diperbarui!";
                } catch (PDOException $e) {
                    $error_message = "Error: " . $e->getMessage();
                }
                break;
                
            case 'delete_laporan':
                try {
                    $stmt = $db->prepare("DELETE FROM laporan_aktivitas WHERE id = ? AND user_id = ?");
                    $stmt->execute([$_POST['laporan_id'], $user_id]);
                    $success_message = "Laporan aktivitas berhasil dihapus!";
                } catch (PDOException $e) {
                    $error_message = "Error: " . $e->getMessage();
                }
                break;
        }
    }
}

// Get laporan aktivitas data
try {
    // Debug: Show current user_id
    error_log("Current user_id: " . $user_id);
    
    $stmt = $db->prepare("SELECT * FROM laporan_aktivitas WHERE user_id = ? ORDER BY tanggal DESC, created_at DESC");
    $stmt->execute([$user_id]);
    $laporan_list = $stmt->fetchAll();
    
    // Debug: Show how many records found
    error_log("Found " . count($laporan_list) . " laporan records for user " . $user_id);
    
    // Get laporan for last 7 days
    $stmt = $db->prepare("
        SELECT * FROM laporan_aktivitas 
        WHERE user_id = ? AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) 
        ORDER BY tanggal DESC
    ");
    $stmt->execute([$user_id]);
    $laporan_minggu_ini = $stmt->fetchAll();
    
    // Debug: Show how many records found for last 7 days
    error_log("Found " . count($laporan_minggu_ini) . " laporan records for last 7 days for user " . $user_id);
    
} catch (PDOException $e) {
    $laporan_list = [];
    $laporan_minggu_ini = [];
    $error_message = "Error mengambil data laporan: " . $e->getMessage();
    error_log("Database error: " . $e->getMessage());
}

// Get statistics for current user
try {
    // Get attendance count for current month
    $stmt = $db->prepare("
        SELECT COUNT(DISTINCT DATE(timestamp)) as hadir_bulan_ini 
        FROM absensi 
        WHERE user_id = ? 
        AND MONTH(timestamp) = MONTH(CURDATE()) 
        AND YEAR(timestamp) = YEAR(CURDATE())
        AND type = 'masuk'
    ");
    $stmt->execute([$user_id]);
    $hadir_bulan_ini = $stmt->fetch()['hadir_bulan_ini'];
    
    // Get total leave requests for current user
    $stmt = $db->prepare("
        SELECT COUNT(*) as total_izin 
        FROM pengajuan_izin 
        WHERE user_id = ?
    ");
    $stmt->execute([$user_id]);
    $total_izin = $stmt->fetch()['total_izin'];
    
} catch (PDOException $e) {
    $hadir_bulan_ini = 0;
    $total_izin = 0;
    error_log("Error getting user statistics: " . $e->getMessage());
}

// Get today's attendance status from database
$today = date('Y-m-d');
$sudah_masuk = false;
$sudah_keluar = false;
$waktu_masuk = null;
$waktu_keluar = null;

try {
    // Check today's attendance from database
    $stmt = $db->prepare("SELECT type, timestamp FROM absensi WHERE user_id = ? AND DATE(timestamp) = ? ORDER BY timestamp ASC");
    $stmt->execute([$user_id, $today]);
    $attendance_today = $stmt->fetchAll();
    
    foreach ($attendance_today as $attendance) {
        if ($attendance['type'] === 'masuk') {
            $sudah_masuk = true;
            $waktu_masuk = date('H:i:s', strtotime($attendance['timestamp']));
        } elseif ($attendance['type'] === 'keluar') {
            $sudah_keluar = true;
            $waktu_keluar = date('H:i:s', strtotime($attendance['timestamp']));
        }
    }
} catch (PDOException $e) {
    error_log("Error checking attendance: " . $e->getMessage());
}

// Get active office location for GPS validation
$office_location = null;
// Get all active office locations
$office_locations = [];
$office_location = null; // For backward compatibility
try {
    $stmt = $db->prepare("SELECT * FROM lokasi_kantor WHERE is_active = 1 ORDER BY created_at DESC");
    $stmt->execute();
    $office_locations = $stmt->fetchAll();
    
    // Set first location for backward compatibility
    if (!empty($office_locations)) {
        $office_location = $office_locations[0];
    }
} catch (PDOException $e) {
    error_log("Error getting office locations: " . $e->getMessage());
}

// Check if development mode is enabled
$dev_mode_enabled = false;
$dev_coordinates = ['latitude' => -6.200000, 'longitude' => 106.816666];
try {
    $stmt = $db->prepare("SELECT setting_value FROM dev_settings WHERE setting_name = 'dev_mode'");
    $stmt->execute();
    $dev_mode = $stmt->fetch();
    
    if ($dev_mode && $dev_mode['setting_value'] === 'enabled') {
        $dev_mode_enabled = true;
        
        // Get dev coordinates
        $stmt = $db->prepare("SELECT setting_name, setting_value FROM dev_settings WHERE setting_name IN ('dev_latitude', 'dev_longitude')");
        $stmt->execute();
        $dev_settings = $stmt->fetchAll();
        
        foreach ($dev_settings as $setting) {
            if ($setting['setting_name'] === 'dev_latitude') {
                $dev_coordinates['latitude'] = floatval($setting['setting_value']);
            } elseif ($setting['setting_name'] === 'dev_longitude') {
                $dev_coordinates['longitude'] = floatval($setting['setting_value']);
            }
        }
    }
} catch (PDOException $e) {
    // Table might not exist yet, ignore error
    $dev_mode_enabled = false;
}

// Handle attendance actions with GPS validation
if (isset($_POST['action']) && isset($_POST['latitude']) && isset($_POST['longitude'])) {
    $user_lat = floatval($_POST['latitude']);
    $user_lng = floatval($_POST['longitude']);
    
    // Validate GPS coordinates
    if ($user_lat == 0 || $user_lng == 0) {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'GPS tidak valid. Pastikan lokasi aktif dan coba lagi.']);
            exit;
        } else {
            header('Location: ?page=dashboard&error=gps_invalid');
            exit;
        }
    }
    
    // Time-based validation
    $current_time = date('H:i');
    $current_hour = (int)date('H');
    $current_minute = (int)date('i');
    
    if ($_POST['action'] === 'masuk') {
        // Check if it's before 8:00 AM
        if ($current_hour < 8) {
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Absensi masuk hanya dapat dilakukan mulai pukul 08:00.']);
                exit;
            } else {
                header('Location: ?page=dashboard&error=too_early');
                exit;
            }
        }
    } elseif ($_POST['action'] === 'keluar') {
        // Check if it's before 5:00 PM (17:00)
        if ($current_hour < 17) {
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Absensi keluar hanya dapat dilakukan mulai pukul 17:00.']);
                exit;
            } else {
                header('Location: ?page=dashboard&error=too_early_keluar');
                exit;
            }
        }
    }
    
    // Check if any office location is set
    if (empty($office_locations)) {
        header('Location: ?page=dashboard&error=no_office_location');
        exit;
    }
    
    // Calculate distance using Haversine formula
    function calculateDistance($lat1, $lng1, $lat2, $lng2) {
        $earth_radius = 6371000; // Earth radius in meters
        
        $lat1_rad = deg2rad($lat1);
        $lng1_rad = deg2rad($lng1);
        $lat2_rad = deg2rad($lat2);
        $lng2_rad = deg2rad($lng2);
        
        $delta_lat = $lat2_rad - $lat1_rad;
        $delta_lng = $lng2_rad - $lng1_rad;
        
        $a = sin($delta_lat / 2) * sin($delta_lat / 2) +
             cos($lat1_rad) * cos($lat2_rad) *
             sin($delta_lng / 2) * sin($delta_lng / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        
        return $earth_radius * $c;
    }
    
    // Check distance to ALL active office locations
    $nearest_office = null;
    $nearest_distance = PHP_FLOAT_MAX;
    $within_radius = false;
    
    foreach ($office_locations as $office) {
        $distance = calculateDistance(
            $user_lat, $user_lng,
            $office['latitude'], $office['longitude']
        );
        
        // Track nearest office
        if ($distance < $nearest_distance) {
            $nearest_distance = $distance;
            $nearest_office = $office;
        }
        
        // Check if within radius of ANY office
        if ($distance <= $office['radius']) {
            $within_radius = true;
            $nearest_office = $office;
            $nearest_distance = $distance;
            break; // Found valid location, no need to check others
        }
    }
    
    // If not within radius of any office, reject
    if (!$within_radius) {
        header('Location: ?page=dashboard&error=outside_radius&distance=' . round($nearest_distance) . '&office=' . urlencode($nearest_office['nama']));
        exit;
    }
    
    // Determine status based on distance and time
    $status = 'hadir';
    $keterangan = "Absen dari " . $nearest_office['nama'] . " (jarak: " . round($nearest_distance) . "m)";
    
    // Check if late for masuk (after 8:15 AM)
    if ($_POST['action'] === 'masuk') {
        $current_hour = (int)date('H');
        $current_minute = (int)date('i');
        
        if ($current_hour > 8 || ($current_hour == 8 && $current_minute > 15)) {
            $status = 'terlambat';
            $keterangan = "Absen terlambat dari " . $nearest_office['nama'] . " (jarak: " . round($nearest_distance) . "m) - Masuk pukul " . date('H:i');
        }
    }
    
    if ($nearest_distance > ($nearest_office['radius'] * 0.8)) {
        // Still valid but at edge of radius - keep existing status
    }
    
    if ($_POST['action'] === 'masuk' && !$sudah_masuk) {
        try {
            // Insert attendance record with real GPS data
            $stmt = $db->prepare("INSERT INTO absensi (user_id, type, timestamp, latitude, longitude, distance, status, keterangan) VALUES (?, 'masuk', NOW(), ?, ?, ?, ?, ?)");
            $stmt->execute([
                $user_id,
                $user_lat,
                $user_lng,
                round($nearest_distance, 2),
                $status,
                $keterangan
            ]);
            
            // Check if this is an AJAX request
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                // Return JSON response for AJAX
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'type' => 'masuk', 'time' => date('H:i:s')]);
                exit;
            } else {
                // Regular redirect for non-AJAX requests
                header('Location: ?page=dashboard&success=masuk');
                exit;
            }
        } catch (PDOException $e) {
            error_log("Error inserting masuk attendance: " . $e->getMessage());
            
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Database error']);
                exit;
            } else {
                header('Location: ?page=dashboard&error=masuk');
                exit;
            }
        }
    } elseif ($_POST['action'] === 'keluar' && $sudah_masuk && !$sudah_keluar) {
        try {
            // Insert attendance record with real GPS data
            $stmt = $db->prepare("INSERT INTO absensi (user_id, type, timestamp, latitude, longitude, distance, status, keterangan) VALUES (?, 'keluar', NOW(), ?, ?, ?, ?, ?)");
            $stmt->execute([
                $user_id,
                $user_lat,
                $user_lng,
                round($nearest_distance, 2),
                $status,
                "Absen keluar dari " . $nearest_office['nama'] . " (jarak: " . round($nearest_distance) . "m)"
            ]);
            
            // Check if this is an AJAX request
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                // Return JSON response for AJAX
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'type' => 'keluar', 'time' => date('H:i:s')]);
                exit;
            } else {
                // Regular redirect for non-AJAX requests
                header('Location: ?page=dashboard&success=keluar');
                exit;
            }
        } catch (PDOException $e) {
            error_log("Error inserting keluar attendance: " . $e->getMessage());
            
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Database error']);
                exit;
            } else {
                header('Location: ?page=dashboard&error=keluar');
                exit;
            }
        }
    }
}

// Re-check attendance status after potential database insert (for success messages)
if (isset($_GET['success']) && ($_GET['success'] === 'masuk' || $_GET['success'] === 'keluar')) {
    try {
        $stmt = $db->prepare("SELECT type, timestamp FROM absensi WHERE user_id = ? AND DATE(timestamp) = ? ORDER BY timestamp ASC");
        $stmt->execute([$user_id, $today]);
        $attendance_today = $stmt->fetchAll();
        
        $sudah_masuk = false;
        $sudah_keluar = false;
        $waktu_masuk = null;
        $waktu_keluar = null;
        
        foreach ($attendance_today as $attendance) {
            if ($attendance['type'] === 'masuk') {
                $sudah_masuk = true;
                $waktu_masuk = date('H:i:s', strtotime($attendance['timestamp']));
            } elseif ($attendance['type'] === 'keluar') {
                $sudah_keluar = true;
                $waktu_keluar = date('H:i:s', strtotime($attendance['timestamp']));
            }
        }
    } catch (PDOException $e) {
        error_log("Error re-checking attendance: " . $e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistem Absensi GPS ICONNET - Dashboard Magang</title>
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
        
        .header-badge {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 0.75rem;
            background: #f3f4f6;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            font-size: 0.875rem;
            color: #374151;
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
        
        .profile-card {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: white;
            padding: 1.5rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
        }
        
        .profile-content {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .profile-avatar {
            width: 4rem;
            height: 4rem;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .profile-info h3 {
            font-size: 1.25rem;
            margin-bottom: 0.25rem;
        }
        
        .profile-info p {
            font-size: 0.875rem;
            opacity: 0.9;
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
        
        .attendance-buttons {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-top: 1.5rem;
        }
        
        .attendance-btn {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.5rem;
            padding: 1.5rem;
            border: none;
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            color: white;
            text-align: center;
            min-height: 120px;
            justify-content: center;
        }
        
        .attendance-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        
        .btn-masuk {
            background: #2563eb;
            box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.1);
        }
        
        .btn-masuk:hover:not(:disabled) {
            background: #1d4ed8;
            transform: translateY(-1px);
            box-shadow: 0 6px 8px -1px rgba(37, 99, 235, 0.15);
        }
        
        .btn-keluar {
            background: #ea580c;
            box-shadow: 0 4px 6px -1px rgba(234, 88, 12, 0.1);
        }
        
        .btn-keluar:hover:not(:disabled) {
            background: #c2410c;
            transform: translateY(-1px);
            box-shadow: 0 6px 8px -1px rgba(234, 88, 12, 0.15);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
            margin-top: 1.5rem;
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
        
        .stat-icon.blue {
            background: #dbeafe;
            color: #2563eb;
        }
        
        .stat-icon.orange {
            background: #fed7aa;
            color: #ea580c;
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
        
        .gps-info {
            margin-top: 1.5rem;
            padding: 1rem;
            background: #dbeafe;
            border: 1px solid #93c5fd;
            border-radius: 8px;
        }
        
        .gps-content {
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
        }
        
        .gps-content svg {
            width: 1.25rem;
            height: 1.25rem;
            color: #2563eb;
            margin-top: 0.125rem;
            flex-shrink: 0;
        }
        
        .gps-text p:first-child {
            font-size: 0.875rem;
            color: #1e40af;
            margin-bottom: 0.25rem;
            font-weight: 500;
        }
        
        .gps-text p:last-child {
            font-size: 0.75rem;
            color: #1e40af;
            opacity: 0.8;
        }
        
        .status-indicator {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1.5rem;
            padding: 0.75rem;
            border-radius: 8px;
            font-weight: 500;
        }
        
        .status-indicator svg {
            width: 1.25rem;
            height: 1.25rem;
        }
        
        .status-success {
            color: #16a34a;
            background: #dcfce7;
            border: 1px solid #bbf7d0;
        }
        
        .status-error {
            color: #dc2626;
            background: #fef2f2;
            border: 1px solid #fecaca;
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
        }
        @media (max-width: 1024px) {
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
            
            .attendance-buttons {
                grid-template-columns: 1fr;
                gap: 0.75rem;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
                gap: 0.75rem;
            }
            
            .profile-content {
                flex-direction: column;
                text-align: center;
                gap: 1rem;
            }
            
            .profile-info h3 {
                font-size: 1.125rem;
            }
        }
        
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        
        /* Modal animations */
        @keyframes modalFadeIn {
            from { 
                opacity: 0; 
                transform: scale(0.95) translateY(-10px); 
            }
            to { 
                opacity: 1; 
                transform: scale(1) translateY(0); 
            }
        }
        
        .modal-content {
            animation: modalFadeIn 0.3s ease-out;
        }
        
        /* Modal backdrop */
        #attendanceModal {
            backdrop-filter: blur(4px);
        }
        
        @media (max-width: 640px) {
            .header-content {
                flex-direction: column;
                gap: 0.75rem;
                align-items: flex-start;
            }
            
            .header-badge {
                font-size: 0.75rem;
                padding: 0.375rem 0.5rem;
            }
            
            .attendance-btn {
                padding: 1rem;
                min-height: 100px;
                font-size: 0.8rem;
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
            <a href="?page=dashboard" class="nav-item <?php echo $current_page === 'dashboard' ? 'active' : ''; ?>">
                <svg fill="currentColor" viewBox="0 0 24 24">
                    <path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/>
                </svg>
                Dashboard
            </a>
            <a href="?page=laporan" class="nav-item <?php echo $current_page === 'laporan' ? 'active' : ''; ?>">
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
                        <h2>
                            <?php
                            $page_titles = [
                                'dashboard' => 'Dashboard',
                                'laporan' => 'Laporan Aktivitas',
                                'riwayat' => 'Riwayat Absensi',
                                'izin' => 'Pengajuan Izin',
                                'profil' => 'Profil'
                            ];
                            echo $page_titles[$current_page] ?? 'Dashboard';
                            ?>
                        </h2>
                        <p><?php 
                            if ($current_page === 'dashboard') {
                                echo 'Selamat datang, ' . htmlspecialchars($current_user['nama_lengkap'] ?? $_SESSION['nama_lengkap']);
                            } else {
                                echo 'Kelola ' . strtolower($page_titles[$current_page] ?? 'Dashboard') . ' Anda dengan mudah';
                            }
                        ?></p>
                    </div>
                </div>
            </div>
        </header>
        
        <div class="content">
            <?php if (isset($_GET['error'])): ?>
                <div style="background: #fef2f2; border: 1px solid #fecaca; color: #dc2626; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem;">
                    <?php if ($_GET['error'] === 'masuk'): ?>
                        ❌ Gagal mencatat absensi masuk. Silakan coba lagi.
                    <?php elseif ($_GET['error'] === 'keluar'): ?>
                        ❌ Gagal mencatat absensi keluar. Silakan coba lagi.
                    <?php elseif ($_GET['error'] === 'gps_invalid'): ?>
                        ❌ GPS tidak valid. Pastikan lokasi aktif dan coba lagi.
                    <?php elseif ($_GET['error'] === 'no_office_location'): ?>
                        ❌ Lokasi kantor belum diatur. Hubungi administrator.
                    <?php elseif ($_GET['error'] === 'too_early'): ?>
                        ❌ Absensi masuk hanya dapat dilakukan mulai pukul 08:00.
                    <?php elseif ($_GET['error'] === 'too_early_keluar'): ?>
                        ❌ Absensi keluar hanya dapat dilakukan mulai pukul 17:00.
                    <?php elseif ($_GET['error'] === 'outside_radius'): ?>
                        ❌ Anda berada di luar radius semua kantor. 
                        <?php if (isset($_GET['office']) && isset($_GET['distance'])): ?>
                            Terdekat: <?php echo htmlspecialchars($_GET['office']); ?> (<?php echo round($_GET['distance']); ?>m).
                        <?php endif; ?>
                        Silakan mendekat ke salah satu lokasi kantor.
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            
            <?php if ($current_page === 'dashboard'): ?>
                <!-- Profile Card -->
                <div class="profile-card">
                    <div class="profile-content">
                        <div class="profile-avatar">
                            <svg fill="currentColor" viewBox="0 0 24 24" style="width: 2rem; height: 2rem;">
                                <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
                            </svg>
                        </div>
                        <div class="profile-info">
                            <h3><?php echo htmlspecialchars($current_user['nama_lengkap'] ?? $_SESSION['nama_lengkap']); ?></h3>
                            <!-- Debug: <?php echo $current_user ? 'Using DB data' : 'Using session data'; ?> -->
                            <p><?php echo htmlspecialchars($current_user['universitas'] ?? 'Universitas'); ?></p>
                            <p>Periode: <?php 
                                if ($current_user && $current_user['periode_mulai'] && $current_user['periode_selesai']) {
                                    echo date('d M Y', strtotime($current_user['periode_mulai'])) . ' - ' . date('d M Y', strtotime($current_user['periode_selesai']));
                                } else {
                                    echo '01 Jan 2025 - 30 Jun 2025';
                                }
                            ?></p>
                            <span class="status-badge">Status: Aktif</span>
                        </div>
                    </div>
                </div>
                
                <!-- Status Kehadiran -->
                <div class="card">
                    <div class="card-header">
                        <h3>Status Kehadiran Hari Ini</h3>
                    </div>
                    <div class="card-content">
                        <div class="status-indicator <?php echo $sudah_masuk ? 'status-success' : 'status-error'; ?>">
                            <?php if ($sudah_masuk): ?>
                                <svg fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
                                </svg>
                                <span>Sudah Absen Masuk</span>
                            <?php else: ?>
                                <svg fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/>
                                </svg>
                                <span>Belum Absen Masuk</span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="attendance-buttons">
                            <button onclick="doAttendance('masuk')" class="attendance-btn btn-masuk" <?php echo $sudah_masuk ? 'style="opacity: 0.5; pointer-events: none;" disabled data-already-done="true"' : ''; ?>>
                                <svg fill="currentColor" viewBox="0 0 24 24" style="width: 1.5rem; height: 1.5rem;">
                                    <path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/>
                                    <path d="M12.5 7H11v6l5.25 3.15.75-1.23-4.5-2.67z"/>
                                </svg>
                                <?php echo $sudah_masuk ? 'Sudah Masuk (' . ($waktu_masuk ?? '') . ')' : 'Absensi Masuk'; ?>
                            </button>
                            <button onclick="doAttendance('keluar')" class="attendance-btn btn-keluar" <?php echo (!$sudah_masuk || $sudah_keluar) ? 'style="opacity: 0.5; pointer-events: none;" disabled data-already-done="true"' : ''; ?>>
                                <svg fill="currentColor" viewBox="0 0 24 24" style="width: 1.5rem; height: 1.5rem;">
                                    <path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/>
                                    <path d="M12.5 7H11v6l5.25 3.15.75-1.23-4.5-2.67z"/>
                                </svg>
                                <?php echo $sudah_keluar ? 'Sudah Keluar (' . ($waktu_keluar ?? '') . ')' : 'Absensi Keluar'; ?>
                            </button>
                        </div>
                        
                        <div class="gps-info">
                            <div class="gps-content">
                                <svg fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/>
                                </svg>
                                <div class="gps-text">
                                    <p>Validasi Lokasi GPS</p>
                                    <?php if (!empty($office_locations)): ?>
                                        <p><?php echo count($office_locations); ?> lokasi kantor aktif</p>
                                        <p id="gps-status">Mengecek lokasi Anda...</p>
                                    <?php else: ?>
                                        <p style="color: #dc2626;">Lokasi kantor belum diatur. Hubungi administrator.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <?php if ($dev_mode_enabled): ?>
                        <!-- Development Mode Panel -->
                        <div class="dev-mode-panel" style="background: #fef3c7; border: 2px solid #f59e0b; border-radius: 8px; padding: 16px; margin-top: 16px;">
                            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
                                <svg style="width: 20px; height: 20px; color: #f59e0b;" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                                </svg>
                                <strong style="color: #92400e;">🔧 DEVELOPMENT MODE</strong>
                            </div>
                            <p style="color: #92400e; font-size: 14px; margin-bottom: 12px;">
                                Mode development aktif. Anda bisa menggunakan koordinat manual untuk testing.
                            </p>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 12px;">
                                <div>
                                    <label style="display: block; font-size: 12px; color: #92400e; margin-bottom: 4px;">Latitude:</label>
                                    <input type="number" id="dev-latitude" step="0.000001" value="<?php echo $dev_coordinates['latitude']; ?>" 
                                           style="width: 100%; padding: 6px; border: 1px solid #f59e0b; border-radius: 4px; font-size: 12px;">
                                </div>
                                <div>
                                    <label style="display: block; font-size: 12px; color: #92400e; margin-bottom: 4px;">Longitude:</label>
                                    <input type="number" id="dev-longitude" step="0.000001" value="<?php echo $dev_coordinates['longitude']; ?>" 
                                           style="width: 100%; padding: 6px; border: 1px solid #f59e0b; border-radius: 4px; font-size: 12px;">
                                </div>
                            </div>
                            <button onclick="useDevCoordinates()" style="width: 100%; padding: 8px; background: #f59e0b; color: white; border: none; border-radius: 4px; font-size: 12px; cursor: pointer;">
                                📍 Gunakan Koordinat Manual
                            </button>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Quick Stats -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-content">
                            <div class="stat-icon green">
                                <svg fill="currentColor" viewBox="0 0 24 24" style="width: 1.5rem; height: 1.5rem;">
                                    <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
                                </svg>
                            </div>
                            <div class="stat-info">
                                <p>Hadir Bulan Ini</p>
                                <p><?php echo $hadir_bulan_ini; ?> Hari</p>
                            </div>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-content">
                            <div class="stat-icon orange">
                                <svg fill="currentColor" viewBox="0 0 24 24" style="width: 1.5rem; height: 1.5rem;">
                                    <path d="M9 11H7v2h2v-2zm4 0h-2v2h2v-2zm4 0h-2v2h2v-2zm2-7h-1V2h-2v2H8V2H6v2H5c-1.1 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V9h14v11z"/>
                                </svg>
                            </div>
                            <div class="stat-info">
                                <p>Izin Diajukan</p>
                                <p><?php echo $total_izin; ?></p>
                            </div>
                        </div>
                    </div>
                </div>
                
            <?php elseif ($current_page === 'laporan'): ?>
                <!-- Laporan Aktivitas -->
                <div class="space-y-6">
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
                    
                    <!-- Debug Information (Remove this after testing) -->
                    <?php if (isset($_GET['debug'])): ?>
                        <div style="background: #fef3c7; border: 1px solid #fbbf24; color: #92400e; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; font-size: 0.875rem;">
                            <strong>Debug Info:</strong><br>
                            User ID: <?php echo $user_id; ?><br>
                            Total Laporan: <?php echo count($laporan_list); ?><br>
                            Laporan Minggu Ini: <?php echo count($laporan_minggu_ini); ?><br>
                            <?php if (!empty($laporan_list)): ?>
                                <br><strong>Sample Data:</strong><br>
                                <?php foreach (array_slice($laporan_list, 0, 3) as $lap): ?>
                                    ID: <?php echo $lap['id']; ?>, 
                                    Tanggal: <?php echo $lap['tanggal']; ?>, 
                                    User ID: <?php echo $lap['user_id']; ?><br>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <!-- End Debug Information -->
                    
                    <div class="card">
                        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                            <h3>Laporan Aktivitas Harian</h3>
                            <div style="display: flex; gap: 0.5rem;">
                                <button onclick="printLaporan()" style="background: #16a34a; color: white; padding: 0.5rem 1rem; border: none; border-radius: 8px; cursor: pointer; display: flex; align-items: center; gap: 0.5rem;">
                                    <i data-lucide="printer" style="width: 1rem; height: 1rem;"></i>
                                    Cetak Laporan
                                </button>
                                <button onclick="openAddLaporanModal()" style="background: #2563eb; color: white; padding: 0.5rem 1rem; border: none; border-radius: 8px; cursor: pointer; display: flex; align-items: center; gap: 0.5rem;">
                                    <svg fill="currentColor" viewBox="0 0 24 24" style="width: 1rem; height: 1rem;">
                                        <path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/>
                                    </svg>
                                    Tambah Laporan
                                </button>
                            </div>
                        </div>
                        <div class="card-content">
                            <?php if (empty($laporan_list)): ?>
                                <div style="text-align: center; padding: 2rem; color: #6b7280;">
                                    <svg fill="currentColor" viewBox="0 0 24 24" style="width: 3rem; height: 3rem; margin: 0 auto 1rem; color: #d1d5db;">
                                        <path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 2 2h8c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/>
                                    </svg>
                                    <p>Belum ada laporan aktivitas</p>
                                    <p style="font-size: 0.875rem; margin-top: 0.5rem;">Klik "Tambah Laporan" untuk membuat laporan aktivitas harian</p>
                                </div>
                            <?php else: ?>
                                <div class="table-container">
                                    <table style="width: 100%; border-collapse: collapse;">
                                        <thead>
                                            <tr style="border-bottom: 1px solid #e5e7eb;">
                                                <th style="text-align: left; padding: 0.75rem; font-weight: 500; color: #374151;">Tanggal</th>
                                                <th style="text-align: left; padding: 0.75rem; font-weight: 500; color: #374151;">Aktivitas</th>
                                                <th style="text-align: left; padding: 0.75rem; font-weight: 500; color: #374151;">Waktu</th>
                                                <th style="text-align: left; padding: 0.75rem; font-weight: 500; color: #374151;">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($laporan_list as $laporan): ?>
                                            <tr style="border-bottom: 1px solid #f3f4f6;">
                                                <td style="padding: 0.75rem; color: #374151;"><?php echo formatTanggal($laporan['tanggal'], 'd/m/Y'); ?></td>
                                                <td style="padding: 0.75rem; color: #374151; max-width: 300px;">
                                                    <div style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?php echo htmlspecialchars($laporan['aktivitas']); ?>">
                                                        <?php echo htmlspecialchars($laporan['aktivitas']); ?>
                                                    </div>
                                                </td>
                                                <td style="padding: 0.75rem; color: #374151; font-family: monospace;">
                                                    <?php echo formatWaktu($laporan['jam_mulai']); ?> - <?php echo formatWaktu($laporan['jam_selesai']); ?>
                                                </td>
                                                <td style="padding: 0.75rem;">
                                                    <div style="display: flex; gap: 0.5rem;">
                                                        <button onclick="openEditLaporanModal(<?php echo htmlspecialchars(json_encode($laporan)); ?>)" 
                                                                style="padding: 0.5rem; color: #2563eb; background: none; border: none; border-radius: 4px; cursor: pointer; transition: background-color 0.2s;" 
                                                                title="Edit Laporan"
                                                                onmouseover="this.style.backgroundColor='#eff6ff'"
                                                                onmouseout="this.style.backgroundColor='transparent'">
                                                            <i data-lucide="edit" style="width: 1rem; height: 1rem;"></i>
                                                        </button>
                                                        <button onclick="deleteLaporan(<?php echo $laporan['id']; ?>, '<?php echo formatTanggal($laporan['tanggal'], 'd/m/Y'); ?>')" 
                                                                style="padding: 0.5rem; color: #dc2626; background: none; border: none; border-radius: 4px; cursor: pointer; transition: background-color 0.2s;" 
                                                                title="Hapus Laporan"
                                                                onmouseover="this.style.backgroundColor='#fef2f2'"
                                                                onmouseout="this.style.backgroundColor='transparent'">
                                                            <i data-lucide="trash-2" style="width: 1rem; height: 1rem;"></i>
                                                        </button>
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
                    
                    <div class="card">
                        <div class="card-header">
                            <h3>Riwayat Aktivitas 5 Hari Kerja Terakhir</h3>
                        </div>
                        <div class="card-content">
                            <?php if (empty($laporan_minggu_ini)): ?>
                                <div style="text-align: center; padding: 1.5rem; color: #6b7280;">
                                    <svg fill="currentColor" viewBox="0 0 24 24" style="width: 2.5rem; height: 2.5rem; margin: 0 auto 1rem; color: #d1d5db;">
                                        <path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/>
                                        <path d="M12.5 7H11v6l5.25 3.15.75-1.23-4.5-2.67z"/>
                                    </svg>
                                    <p>Belum ada aktivitas dalam 5 hari kerja terakhir</p>
                                </div>
                            <?php else: ?>
                                <div class="table-container">
                                    <table style="width: 100%; border-collapse: collapse;">
                                        <thead>
                                            <tr style="border-bottom: 2px solid #e5e7eb; background: #f9fafb;">
                                                <th style="text-align: left; padding: 0.75rem; font-weight: 600; color: #374151;">Hari</th>
                                                <th style="text-align: left; padding: 0.75rem; font-weight: 600; color: #374151;">Tanggal</th>
                                                <th style="text-align: left; padding: 0.75rem; font-weight: 600; color: #374151;">Aktivitas</th>
                                                <th style="text-align: left; padding: 0.75rem; font-weight: 600; color: #374151;">Durasi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php 
                                            // Create array of last 7 days, but only include weekdays (Monday-Friday)
                                            $weekdays = [];
                                            $days_added = 0;
                                            $i = 0;
                                            
                                            while ($days_added < 5) { // Only get 5 weekdays
                                                $date = date('Y-m-d', strtotime("-$i days"));
                                                $dayOfWeek = date('w', strtotime($date)); // 0 = Sunday, 6 = Saturday
                                                
                                                // Only include Monday (1) to Friday (5)
                                                if ($dayOfWeek >= 1 && $dayOfWeek <= 5) {
                                                    $weekdays[$date] = null;
                                                    $days_added++;
                                                }
                                                $i++;
                                            }
                                            
                                            // Reverse to show oldest to newest
                                            $weekdays = array_reverse($weekdays, true);
                                            
                                            // Fill with actual data
                                            foreach ($laporan_minggu_ini as $laporan) {
                                                if (isset($weekdays[$laporan['tanggal']])) {
                                                    $weekdays[$laporan['tanggal']] = $laporan;
                                                }
                                            }
                                            
                                            // Display each weekday
                                            foreach ($weekdays as $date => $laporan):
                                                $dayName = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][date('w', strtotime($date))];
                                                $isToday = $date === date('Y-m-d');
                                            ?>
                                            <tr style="border-bottom: 1px solid #f3f4f6; <?php echo $isToday ? 'background: #eff6ff;' : ''; ?>">
                                                <td style="padding: 0.75rem; color: #374151; font-weight: <?php echo $isToday ? '600' : '400'; ?>">
                                                    <?php echo $dayName; ?>
                                                    <?php if ($isToday): ?>
                                                        <span style="background: #2563eb; color: white; padding: 0.125rem 0.5rem; border-radius: 12px; font-size: 0.75rem; margin-left: 0.5rem;">Hari Ini</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="padding: 0.75rem; color: #374151; font-family: monospace;">
                                                    <?php echo formatTanggal($date, 'd/m/Y'); ?>
                                                </td>
                                                <td style="padding: 0.75rem; color: #374151; max-width: 300px;">
                                                    <?php if ($laporan): ?>
                                                        <div style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?php echo htmlspecialchars($laporan['aktivitas']); ?>">
                                                            <?php echo htmlspecialchars($laporan['aktivitas']); ?>
                                                        </div>
                                                    <?php else: ?>
                                                        <span style="color: #ef4444; font-style: italic;">Belum ada laporan</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="padding: 0.75rem; color: #374151; font-family: monospace;">
                                                    <?php if ($laporan): ?>
                                                        <?php 
                                                        $start = new DateTime($laporan['jam_mulai']);
                                                        $end = new DateTime($laporan['jam_selesai']);
                                                        $duration = $start->diff($end);
                                                        echo $duration->format('%h jam %i menit');
                                                        ?>
                                                    <?php else: ?>
                                                        <span style="color: #9ca3af;">-</span>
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
                
                <!-- Add Laporan Modal -->
                <div id="addLaporanModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000;">
                    <div style="display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 1rem;">
                        <div style="background: white; border-radius: 8px; padding: 1.5rem; width: 100%; max-width: 500px;">
                            <h3 style="font-size: 1.125rem; font-weight: 500; color: #1f2937; margin-bottom: 1rem;">Tambah Laporan Aktivitas</h3>
                            <form method="POST">
                                <input type="hidden" name="action" value="add_laporan">
                                <div style="display: flex; flex-direction: column; gap: 1rem;">
                                    <div>
                                        <label style="display: block; font-size: 0.875rem; font-weight: 500; color: #374151; margin-bottom: 0.25rem;">Tanggal</label>
                                        <input type="date" name="tanggal" required value="<?php echo date('Y-m-d'); ?>"
                                               style="width: 100%; padding: 0.5rem; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.875rem;">
                                    </div>
                                    <div>
                                        <label style="display: block; font-size: 0.875rem; font-weight: 500; color: #374151; margin-bottom: 0.25rem;">Aktivitas</label>
                                        <textarea name="aktivitas" required rows="4" placeholder="Deskripsikan aktivitas yang dilakukan hari ini..."
                                                  style="width: 100%; padding: 0.5rem; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.875rem; resize: vertical;"></textarea>
                                    </div>
                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                                        <div>
                                            <label style="display: block; font-size: 0.875rem; font-weight: 500; color: #374151; margin-bottom: 0.25rem;">Jam Mulai</label>
                                            <input type="time" name="jam_mulai" required
                                                   style="width: 100%; padding: 0.5rem; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.875rem;">
                                        </div>
                                        <div>
                                            <label style="display: block; font-size: 0.875rem; font-weight: 500; color: #374151; margin-bottom: 0.25rem;">Jam Selesai</label>
                                            <input type="time" name="jam_selesai" required
                                                   style="width: 100%; padding: 0.5rem; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.875rem;">
                                        </div>
                                    </div>
                                </div>
                                <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1.5rem;">
                                    <button type="button" onclick="closeAddLaporanModal()" 
                                            style="padding: 0.5rem 1rem; border: 1px solid #d1d5db; background: white; color: #374151; border-radius: 6px; cursor: pointer;">
                                        Batal
                                    </button>
                                    <button type="submit" 
                                            style="padding: 0.5rem 1rem; background: #2563eb; color: white; border: none; border-radius: 6px; cursor: pointer;">
                                        Simpan
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Edit Laporan Modal -->
                <div id="editLaporanModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000;">
                    <div style="display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 1rem;">
                        <div style="background: white; border-radius: 8px; padding: 1.5rem; width: 100%; max-width: 500px;">
                            <h3 style="font-size: 1.125rem; font-weight: 500; color: #1f2937; margin-bottom: 1rem;">Edit Laporan Aktivitas</h3>
                            <form method="POST" id="editLaporanForm">
                                <input type="hidden" name="action" value="update_laporan">
                                <input type="hidden" name="laporan_id" id="edit_laporan_id">
                                <div style="display: flex; flex-direction: column; gap: 1rem;">
                                    <div>
                                        <label style="display: block; font-size: 0.875rem; font-weight: 500; color: #374151; margin-bottom: 0.25rem;">Tanggal</label>
                                        <input type="date" name="tanggal" id="edit_tanggal" required
                                               style="width: 100%; padding: 0.5rem; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.875rem;">
                                    </div>
                                    <div>
                                        <label style="display: block; font-size: 0.875rem; font-weight: 500; color: #374151; margin-bottom: 0.25rem;">Aktivitas</label>
                                        <textarea name="aktivitas" id="edit_aktivitas" required rows="4"
                                                  style="width: 100%; padding: 0.5rem; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.875rem; resize: vertical;"></textarea>
                                    </div>
                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                                        <div>
                                            <label style="display: block; font-size: 0.875rem; font-weight: 500; color: #374151; margin-bottom: 0.25rem;">Jam Mulai</label>
                                            <input type="time" name="jam_mulai" id="edit_jam_mulai" required
                                                   style="width: 100%; padding: 0.5rem; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.875rem;">
                                        </div>
                                        <div>
                                            <label style="display: block; font-size: 0.875rem; font-weight: 500; color: #374151; margin-bottom: 0.25rem;">Jam Selesai</label>
                                            <input type="time" name="jam_selesai" id="edit_jam_selesai" required
                                                   style="width: 100%; padding: 0.5rem; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.875rem;">
                                        </div>
                                    </div>
                                </div>
                                <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1.5rem;">
                                    <button type="button" onclick="closeEditLaporanModal()" 
                                            style="padding: 0.5rem 1rem; border: 1px solid #d1d5db; background: white; color: #374151; border-radius: 6px; cursor: pointer;">
                                        Batal
                                    </button>
                                    <button type="submit" 
                                            style="padding: 0.5rem 1rem; background: #2563eb; color: white; border: none; border-radius: 6px; cursor: pointer;">
                                        Simpan
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Delete Form -->
                <form method="POST" id="deleteLaporanForm" style="display: none;">
                    <input type="hidden" name="action" value="delete_laporan">
                    <input type="hidden" name="laporan_id" id="delete_laporan_id">
                </form>
            <?php endif; ?>
        </div>
    </main>
    
    <!-- Hidden form for GPS attendance -->
    <form method="POST" id="attendanceForm" style="display: none;">
        <input type="hidden" name="action" id="attendanceAction">
        <input type="hidden" name="latitude" id="attendanceLatitude">
        <input type="hidden" name="longitude" id="attendanceLongitude">
    </form>
    
    <script>
        // Office locations data from PHP
        const officeLocation = <?php echo $office_location ? json_encode($office_location) : 'null'; ?>;
        const officeLocations = <?php echo json_encode($office_locations); ?>;
        const devModeEnabled = <?php echo $dev_mode_enabled ? 'true' : 'false'; ?>;
        const devDefaultCoords = <?php echo json_encode($dev_coordinates); ?>;
        let userLocation = null;
        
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
        
        // GPS Functions
        function calculateDistance(lat1, lng1, lat2, lng2) {
            const R = 6371000; // Earth radius in meters
            const dLat = (lat2 - lat1) * Math.PI / 180;
            const dLng = (lng2 - lng1) * Math.PI / 180;
            const a = Math.sin(dLat/2) * Math.sin(dLat/2) +
                      Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                      Math.sin(dLng/2) * Math.sin(dLng/2);
            const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
            return R * c;
        }
        
        function updateGPSStatus() {
            const statusElement = document.getElementById('gps-status');
            if (!statusElement || officeLocations.length === 0) return;
            
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    function(position) {
                        userLocation = {
                            latitude: position.coords.latitude,
                            longitude: position.coords.longitude
                        };
                        
                        // Check distance to ALL active office locations
                        let nearestOffice = null;
                        let nearestDistance = Infinity;
                        let withinRadius = false;
                        
                        officeLocations.forEach(office => {
                            const distance = calculateDistance(
                                userLocation.latitude, userLocation.longitude,
                                parseFloat(office.latitude), parseFloat(office.longitude)
                            );
                            
                            // Track nearest office
                            if (distance < nearestDistance) {
                                nearestDistance = distance;
                                nearestOffice = office;
                            }
                            
                            // Check if within radius of ANY office
                            if (distance <= office.radius) {
                                withinRadius = true;
                                nearestOffice = office;
                                nearestDistance = distance;
                            }
                        });
                        
                        if (withinRadius) {
                            statusElement.innerHTML = `✅ Dalam radius ${nearestOffice.nama} (${Math.round(nearestDistance)}m)`;
                            statusElement.style.color = '#16a34a';
                        } else {
                            statusElement.innerHTML = `❌ Di luar radius semua kantor (terdekat: ${nearestOffice.nama} - ${Math.round(nearestDistance)}m)`;
                            statusElement.style.color = '#dc2626';
                        }
                    },
                    function(error) {
                        statusElement.innerHTML = '❌ GPS tidak dapat diakses. Pastikan lokasi aktif.';
                        statusElement.style.color = '#dc2626';
                        console.error('GPS Error:', error);
                    },
                    {
                        enableHighAccuracy: true,
                        timeout: 10000,
                        maximumAge: 60000
                    }
                );
            } else {
                statusElement.innerHTML = '❌ Browser tidak mendukung GPS.';
                statusElement.style.color = '#dc2626';
            }
        }
        
        // Development Mode Functions
        let devModeCoordinates = null;
        
        function useDevCoordinates() {
            const lat = parseFloat(document.getElementById('dev-latitude').value);
            const lng = parseFloat(document.getElementById('dev-longitude').value);
            
            if (isNaN(lat) || isNaN(lng)) {
                alert('Koordinat tidak valid. Pastikan format angka benar.');
                return;
            }
            
            devModeCoordinates = { latitude: lat, longitude: lng };
            
            // Update GPS status
            const statusElement = document.getElementById('gps-status');
            if (statusElement) {
                statusElement.innerHTML = `✅ Menggunakan koordinat manual: ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
                statusElement.style.color = '#059669';
            }
            
            alert(`📍 Koordinat manual diset: ${lat.toFixed(6)}, ${lng.toFixed(6)}`);
        }
        
        function doAttendance(type) {
            if (officeLocations.length === 0) {
                alert('Lokasi kantor belum diatur. Hubungi administrator.');
                return;
            }
            
            // Time-based validation
            const now = new Date();
            const currentHour = now.getHours();
            const currentMinute = now.getMinutes();
            
            if (type === 'masuk') {
                // Check if it's before 8:00 AM
                if (currentHour < 8) {
                    alert('Absensi masuk hanya dapat dilakukan mulai pukul 08:00.');
                    return;
                }
            } else if (type === 'keluar') {
                // Check if it's before 5:00 PM (17:00)
                if (currentHour < 17) {
                    alert('Absensi keluar hanya dapat dilakukan mulai pukul 17:00.');
                    return;
                }
            }
            
            // Show loading
            const button = event.target.closest('button');
            const originalText = button.innerHTML;
            button.innerHTML = '<svg style="width: 1rem; height: 1rem; animation: spin 1s linear infinite;" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2v4m0 12v4m10-10h-4M6 12H2m15.364-7.364l-2.828 2.828M9.464 9.464L6.636 6.636m12.728 12.728l-2.828-2.828M9.464 14.536l-2.828 2.828"/></svg> Mengambil GPS...';
            button.disabled = true;
            
            if (navigator.geolocation || devModeCoordinates) {
                // Use dev coordinates if available, otherwise get real GPS
                if (devModeCoordinates) {
                    processAttendance(devModeCoordinates.latitude, devModeCoordinates.longitude, type, button, originalText);
                } else {
                    navigator.geolocation.getCurrentPosition(
                        function(position) {
                            processAttendance(position.coords.latitude, position.coords.longitude, type, button, originalText);
                        },
                        function(error) {
                            button.innerHTML = originalText;
                            button.disabled = false;
                            alert('Tidak dapat mengakses GPS. Pastikan lokasi aktif dan coba lagi.');
                            console.error('GPS Error:', error);
                        },
                        {
                            enableHighAccuracy: true,
                            timeout: 10000,
                            maximumAge: 60000
                        }
                    );
                }
            } else {
                button.innerHTML = originalText;
                button.disabled = false;
                alert('Browser tidak mendukung GPS dan development mode tidak aktif.');
            }
        }
        
        function processAttendance(latitude, longitude, type, button, originalText) {
            // Check distance to ALL active office locations
            let nearestOffice = null;
            let nearestDistance = Infinity;
            let withinRadius = false;
            
            officeLocations.forEach(office => {
                const distance = calculateDistance(
                    latitude, longitude,
                    parseFloat(office.latitude), parseFloat(office.longitude)
                );
                
                // Track nearest office
                if (distance < nearestDistance) {
                    nearestDistance = distance;
                    nearestOffice = office;
                }
                
                // Check if within radius of ANY office
                if (distance <= office.radius) {
                    withinRadius = true;
                    nearestOffice = office;
                    nearestDistance = distance;
                }
            });
            
            // Check if within radius of any office
            if (!withinRadius) {
                alert(`Anda berada di luar radius semua kantor. Terdekat: ${nearestOffice.nama} (${Math.round(nearestDistance)}m). Silakan mendekat ke salah satu lokasi kantor.`);
                button.innerHTML = originalText;
                button.disabled = false;
                return;
            }
            
            // Submit attendance via AJAX
            const formData = new FormData();
            formData.append('action', type);
            formData.append('latitude', latitude);
            formData.append('longitude', longitude);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => response.json())
            .then(data => {
                // Reset button
                button.innerHTML = originalText;
                button.disabled = false;
                
                if (data.success) {
                    // Show success modal
                    showAttendanceModal(data.type, data.time);
                    
                    // Refresh page after modal is closed to update attendance status
                    setTimeout(() => {
                        window.location.reload();
                    }, 3000);
                } else {
                    alert('Terjadi kesalahan: ' + (data.error || 'Unknown error'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                button.innerHTML = originalText;
                button.disabled = false;
                alert('Terjadi kesalahan saat menyimpan absensi. Silakan coba lagi.');
            });
        }
        
        // Update attendance button states based on current time
        function updateAttendanceButtonStates() {
            const now = new Date();
            const currentHour = now.getHours();
            const currentMinute = now.getMinutes();
            
            // Get attendance buttons
            const masukButton = document.querySelector('.btn-masuk');
            const keluarButton = document.querySelector('.btn-keluar');
            
            if (masukButton && !masukButton.hasAttribute('data-already-done')) {
                // Enable masuk button only from 8:00 AM onwards
                if (currentHour >= 8) {
                    masukButton.style.opacity = '1';
                    masukButton.style.pointerEvents = 'auto';
                    masukButton.disabled = false;
                    
                    // Show late warning if after 8:15 AM
                    if (currentHour > 8 || (currentHour === 8 && currentMinute > 15)) {
                        const warningText = masukButton.querySelector('.time-warning');
                        if (!warningText) {
                            const warning = document.createElement('div');
                            warning.className = 'time-warning';
                            warning.style.cssText = 'font-size: 0.75rem; color: #f59e0b; margin-top: 0.25rem;';
                            warning.textContent = '⚠️ Terlambat';
                            masukButton.appendChild(warning);
                        }
                    }
                } else {
                    masukButton.style.opacity = '0.5';
                    masukButton.style.pointerEvents = 'none';
                    masukButton.disabled = true;
                    
                    // Add time info
                    const timeInfo = masukButton.querySelector('.time-info');
                    if (!timeInfo) {
                        const info = document.createElement('div');
                        info.className = 'time-info';
                        info.style.cssText = 'font-size: 0.75rem; color: #6b7280; margin-top: 0.25rem;';
                        info.textContent = 'Tersedia mulai 08:00';
                        masukButton.appendChild(info);
                    }
                }
            }
            
            if (keluarButton && !keluarButton.hasAttribute('data-already-done')) {
                // Enable keluar button only from 5:00 PM (17:00) onwards
                if (currentHour >= 17) {
                    keluarButton.style.opacity = '1';
                    keluarButton.style.pointerEvents = 'auto';
                    keluarButton.disabled = false;
                } else {
                    keluarButton.style.opacity = '0.5';
                    keluarButton.style.pointerEvents = 'none';
                    keluarButton.disabled = true;
                    
                    // Add time info
                    const timeInfo = keluarButton.querySelector('.time-info');
                    if (!timeInfo) {
                        const info = document.createElement('div');
                        info.className = 'time-info';
                        info.style.cssText = 'font-size: 0.75rem; color: #6b7280; margin-top: 0.25rem;';
                        info.textContent = 'Tersedia mulai 17:00';
                        keluarButton.appendChild(info);
                    }
                }
            }
        }
        
        // Initialize GPS status check
        document.addEventListener('DOMContentLoaded', function() {
            updateGPSStatus();
            updateAttendanceButtonStates();
            
            // Update GPS status every 30 seconds
            setInterval(updateGPSStatus, 30000);
            
            // Update button states every minute
            setInterval(updateAttendanceButtonStates, 60000);
        });
        
        // Laporan Aktivitas Modal Functions
        function openAddLaporanModal() {
            document.getElementById('addLaporanModal').style.display = 'block';
        }
        
        function closeAddLaporanModal() {
            document.getElementById('addLaporanModal').style.display = 'none';
        }
        
        function openEditLaporanModal(laporan) {
            document.getElementById('edit_laporan_id').value = laporan.id;
            document.getElementById('edit_tanggal').value = laporan.tanggal;
            document.getElementById('edit_aktivitas').value = laporan.aktivitas;
            document.getElementById('edit_jam_mulai').value = laporan.jam_mulai;
            document.getElementById('edit_jam_selesai').value = laporan.jam_selesai;
            document.getElementById('editLaporanModal').style.display = 'block';
        }
        
        function closeEditLaporanModal() {
            document.getElementById('editLaporanModal').style.display = 'none';
        }
        
        function deleteLaporan(laporanId, tanggal) {
            if (confirm('Apakah Anda yakin ingin menghapus laporan aktivitas tanggal ' + tanggal + '? Tindakan ini tidak dapat dibatalkan.')) {
                document.getElementById('delete_laporan_id').value = laporanId;
                document.getElementById('deleteLaporanForm').submit();
            }
        }
        
        // Close laporan modals when clicking outside
        document.getElementById('addLaporanModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeAddLaporanModal();
            }
        });
        
        document.getElementById('editLaporanModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeEditLaporanModal();
            }
        });
        
        // Print Laporan Function
        function printLaporan() {
            // Create a new window for printing
            const printWindow = window.open('', '_blank', 'width=800,height=600');
            
            // Get current date for the report
            const currentDate = new Date().toLocaleDateString('id-ID', {
                weekday: 'long',
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });
            
            // Get user data from PHP
            const userName = '<?php echo htmlspecialchars($current_user['nama_lengkap'] ?? $_SESSION['nama_lengkap']); ?>';
            const userUniversity = '<?php echo htmlspecialchars($current_user['universitas'] ?? 'Universitas'); ?>';
            const userPeriode = '<?php 
                if ($current_user && $current_user['periode_mulai'] && $current_user['periode_selesai']) {
                    echo date('d F Y', strtotime($current_user['periode_mulai'])) . ' - ' . date('d F Y', strtotime($current_user['periode_selesai']));
                } else {
                    echo '01 Januari 2025 - 30 Juni 2025';
                }
            ?>';
            
            // Build the print content
            let printContent = `
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Laporan Aktivitas Harian - ${userName}</title>
                    <style>
                        body {
                            font-family: Arial, sans-serif;
                            margin: 20px;
                            color: #333;
                        }
                        .header {
                            text-align: center;
                            margin-bottom: 30px;
                            border-bottom: 2px solid #2563eb;
                            padding-bottom: 20px;
                        }
                        .header h1 {
                            color: #2563eb;
                            margin: 0;
                            font-size: 24px;
                        }
                        .header h2 {
                            color: #666;
                            margin: 5px 0;
                            font-size: 18px;
                            font-weight: normal;
                        }
                        .info {
                            margin-bottom: 20px;
                        }
                        .info p {
                            margin: 5px 0;
                        }
                        table {
                            width: 100%;
                            border-collapse: collapse;
                            margin-top: 20px;
                        }
                        th, td {
                            border: 1px solid #ddd;
                            padding: 12px;
                            text-align: left;
                        }
                        th {
                            background-color: #f8f9fa;
                            font-weight: bold;
                            color: #2563eb;
                        }
                        tr:nth-child(even) {
                            background-color: #f8f9fa;
                        }
                        .no-data {
                            text-align: center;
                            color: #666;
                            font-style: italic;
                            padding: 20px;
                        }
                        .footer {
                            margin-top: 40px;
                            text-align: right;
                            font-size: 12px;
                            color: #666;
                        }
                        .summary {
                            margin-top: 30px;
                            padding: 15px;
                            background-color: #f0f9ff;
                            border-left: 4px solid #2563eb;
                        }
                        @media print {
                            body { margin: 0; }
                            .no-print { display: none; }
                        }
                    </style>
                </head>
                <body>
                    <div class="header">
                        <h1>LAPORAN AKTIVITAS HARIAN</h1>
                        <h2>Sistem Absensi GPS ICONNET</h2>
                    </div>
                    
                    <div class="info">
                        <p><strong>Nama:</strong> ${userName}</p>
                        <p><strong>Universitas:</strong> ${userUniversity}</p>
                        <p><strong>Periode:</strong> ${userPeriode}</p>
                        <p><strong>Tanggal Cetak:</strong> ${currentDate}</p>
                    </div>
                    
                    <table>
                        <thead>
                            <tr>
                                <th style="width: 5%;">No</th>
                                <th style="width: 15%;">Tanggal</th>
                                <th style="width: 50%;">Aktivitas</th>
                                <th style="width: 15%;">Jam Mulai</th>
                                <th style="width: 15%;">Jam Selesai</th>
                            </tr>
                        </thead>
                        <tbody>
            `;
            
            // Add laporan data
            <?php if (!empty($laporan_list)): ?>
                const laporanData = <?php echo json_encode($laporan_list); ?>;
                
                if (laporanData.length > 0) {
                    laporanData.forEach((laporan, index) => {
                        const tanggal = new Date(laporan.tanggal).toLocaleDateString('id-ID', {
                            weekday: 'long',
                            year: 'numeric',
                            month: 'long',
                            day: 'numeric'
                        });
                        
                        printContent += `
                            <tr>
                                <td>${index + 1}</td>
                                <td>${tanggal}</td>
                                <td>${laporan.aktivitas}</td>
                                <td>${laporan.jam_mulai}</td>
                                <td>${laporan.jam_selesai}</td>
                            </tr>
                        `;
                    });
                    
                    // Add summary
                    printContent += `
                        </tbody>
                    </table>
                    
                    <div class="summary">
                        <h3>Ringkasan</h3>
                        <p><strong>Total Laporan:</strong> ${laporanData.length} aktivitas</p>
                        <p><strong>Periode:</strong> ${new Date(laporanData[laporanData.length - 1].tanggal).toLocaleDateString('id-ID')} - ${new Date(laporanData[0].tanggal).toLocaleDateString('id-ID')}</p>
                    </div>
                    `;
                } else {
                    printContent += `
                        <tr>
                            <td colspan="5" class="no-data">Belum ada data laporan aktivitas</td>
                        </tr>
                        </tbody>
                    </table>
                    `;
                }
            <?php else: ?>
                printContent += `
                    <tr>
                        <td colspan="5" class="no-data">Belum ada data laporan aktivitas</td>
                    </tr>
                    </tbody>
                </table>
                `;
            <?php endif; ?>
            
            printContent += `
                    <div class="footer">
                        <p>Dicetak pada: ${new Date().toLocaleString('id-ID')}</p>
                        <p>Sistem Absensi GPS ICONNET &copy; 2025</p>
                    </div>
                </body>
                </html>
            `;
            
            // Write content to print window
            printWindow.document.write(printContent);
            printWindow.document.close();
            
            // Wait for content to load then print
            printWindow.onload = function() {
                printWindow.print();
                printWindow.onafterprint = function() {
                    printWindow.close();
                };
            };
        }
        
        // Attendance Modal Functions
        function showAttendanceModal(type, time) {
            console.log('showAttendanceModal called with:', type, time);
            const modal = document.getElementById('attendanceModal');
            const icon = document.getElementById('modalIcon');
            const title = document.getElementById('modalTitle');
            const message = document.getElementById('modalMessage');
            
            if (!modal) {
                console.error('Modal element not found');
                return;
            }
            
            // Reset icon styles
            icon.style.cssText = 'width: 4rem; height: 4rem; margin: 0 auto 1rem; border-radius: 50%; display: flex; align-items: center; justify-content: center;';
            
            if (type === 'masuk') {
                icon.style.backgroundColor = '#dcfce7';
                icon.innerHTML = '<svg style="width: 2rem; height: 2rem; color: #16a34a;" fill="currentColor" viewBox="0 0 24 24"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>';
                title.textContent = 'Absensi Masuk Berhasil!';
                title.style.color = '#16a34a';
                message.textContent = `Anda telah berhasil melakukan absensi masuk pada pukul ${time}. Selamat bekerja!`;
            } else if (type === 'keluar') {
                icon.style.backgroundColor = '#dbeafe';
                icon.innerHTML = '<svg style="width: 2rem; height: 2rem; color: #2563eb;" fill="currentColor" viewBox="0 0 24 24"><path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/><path d="M12.5 7H11v6l5.25 3.15.75-1.23-4.5-2.67z"/></svg>';
                title.textContent = 'Absensi Keluar Berhasil!';
                title.style.color = '#2563eb';
                message.textContent = `Anda telah berhasil melakukan absensi keluar pada pukul ${time}. Terima kasih atas kerja keras Anda hari ini!`;
            }
            
            console.log('Showing modal...');
            modal.style.display = 'flex';
        }
        
        function closeAttendanceModal() {
            const modal = document.getElementById('attendanceModal');
            modal.style.display = 'none';
            
            // Remove success parameter from URL
            const url = new URL(window.location);
            url.searchParams.delete('success');
            window.history.replaceState({}, document.title, url.pathname + url.search);
        }
        
        // Initialize modal event listeners when DOM is ready
        document.addEventListener('DOMContentLoaded', function() {
            // Close modal when clicking outside
            const modal = document.getElementById('attendanceModal');
            if (modal) {
                modal.addEventListener('click', function(e) {
                    if (e.target === this) {
                        closeAttendanceModal();
                    }
                });
            }
        });
        
        // Initialize Lucide icons
        lucide.createIcons();
    </script>
    
    <!-- Success Modal -->
    <div id="attendanceModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.5); z-index: 1000; align-items: center; justify-content: center;">
        <div style="display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 1rem;">
            <div style="background: white; border-radius: 8px; padding: 1.5rem; width: 100%; max-width: 400px; animation: modalFadeIn 0.3s ease-out;">
                <div style="text-align: center;">
                    <div id="modalIcon">
                        <!-- Icon will be inserted here -->
                    </div>
                    <h3 id="modalTitle" style="font-size: 1.125rem; font-weight: 500; color: #1f2937; margin-bottom: 0.5rem;"></h3>
                    <p id="modalMessage" style="font-size: 0.875rem; color: #6b7280; margin-bottom: 1.5rem; line-height: 1.5;"></p>
                    <div style="display: flex; justify-content: center; gap: 0.75rem;">
                        <button onclick="closeAttendanceModal()" 
                                style="padding: 0.5rem 1.5rem; background: #2563eb; color: white; border: none; border-radius: 6px; cursor: pointer; transition: background-color 0.2s; font-weight: 500;"
                                onmouseover="this.style.backgroundColor='#1d4ed8'"
                                onmouseout="this.style.backgroundColor='#2563eb'">
                            OK
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>