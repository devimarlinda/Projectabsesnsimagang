<?php
// Konfigurasi database
define('DB_HOST', 'localhost');
define('DB_NAME', 'absensi');
define('DB_USER', 'root');
define('DB_PASS', '');

// Konfigurasi aplikasi
define('APP_NAME', 'Sistem Absensi GPS ICONNET');
define('APP_VERSION', '1.0.0');
define('TIMEZONE', 'Asia/Jakarta');

// Set timezone
date_default_timezone_set(TIMEZONE);

// Konfigurasi lokasi kantor
define('KANTOR_LAT', -6.2088);
define('KANTOR_LNG', 106.8456);
define('KANTOR_RADIUS', 50); // meter

class Database {
    private static $instance = null;
    private $pdo;
    
    private function __construct() {
        try {
            $this->pdo = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
        } catch (PDOException $e) {
            die("Koneksi database gagal: " . $e->getMessage());
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->pdo;
    }
}

// Fungsi helper
function formatTanggal($date, $format = 'd/m/Y') {
    return date($format, strtotime($date));
}

function formatWaktu($time, $format = 'H:i') {
    return date($format, strtotime($time));
}

function formatTanggalWaktu($datetime, $format = 'd/m/Y H:i') {
    return date($format, strtotime($datetime));
}

function hitungJarak($lat1, $lng1, $lat2, $lng2) {
    $earth_radius = 6371000; // meter
    
    $lat1_rad = deg2rad($lat1);
    $lng1_rad = deg2rad($lng1);
    $lat2_rad = deg2rad($lat2);
    $lng2_rad = deg2rad($lng2);
    
    $delta_lat = $lat2_rad - $lat1_rad;
    $delta_lng = $lng2_rad - $lng1_rad;
    
    $a = sin($delta_lat/2) * sin($delta_lat/2) + 
         cos($lat1_rad) * cos($lat2_rad) * 
         sin($delta_lng/2) * sin($delta_lng/2);
    $c = 2 * atan2(sqrt($a), sqrt(1-$a));
    
    return $earth_radius * $c;
}

function dalamRadius($lat, $lng, $radius = KANTOR_RADIUS) {
    $jarak = hitungJarak($lat, $lng, KANTOR_LAT, KANTOR_LNG);
    return $jarak <= $radius;
}

function responseJSON($data, $status_code = 200) {
    http_response_code($status_code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim($input)));
}

function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

function generateToken($length = 32) {
    return bin2hex(random_bytes($length));
}

// Fungsi untuk logging
function writeLog($message, $level = 'INFO') {
    $log_file = __DIR__ . '/logs/app.log';
    $log_dir = dirname($log_file);
    
    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0755, true);
    }
    
    $timestamp = date('Y-m-d H:i:s');
    $log_entry = "[{$timestamp}] [{$level}] {$message}" . PHP_EOL;
    
    file_put_contents($log_file, $log_entry, FILE_APPEND | LOCK_EX);
}

// Error handler
function customErrorHandler($errno, $errstr, $errfile, $errline) {
    $error_message = "Error: [{$errno}] {$errstr} in {$errfile} on line {$errline}";
    writeLog($error_message, 'ERROR');
    
    // Jangan tampilkan error di production
    if (ini_get('display_errors')) {
        echo $error_message;
    }
}

set_error_handler('customErrorHandler');

// Exception handler
function customExceptionHandler($exception) {
    $error_message = "Uncaught exception: " . $exception->getMessage() . 
                    " in " . $exception->getFile() . 
                    " on line " . $exception->getLine();
    writeLog($error_message, 'ERROR');
    
    if (ini_get('display_errors')) {
        echo $error_message;
    }
}

set_exception_handler('customExceptionHandler');
?>