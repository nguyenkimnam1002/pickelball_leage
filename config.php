<?php
// config.php - Cấu hình hệ thống CLB Pickleball

// ============================================================
// DATABASE
// ============================================================
class Database {
    private $host = 'localhost';
    private $dbname = 'pickleball_club';
    private $username = 'root';
    private $password = '';
    private $pdo;

    public function __construct() {
        try {
            $this->pdo = new PDO(
                "mysql:host={$this->host};dbname={$this->dbname};charset=utf8mb4",
                $this->username,
                $this->password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
        } catch (PDOException $e) {
            die("Lỗi kết nối database: " . $e->getMessage());
        }
    }

    public function getConnection() { return $this->pdo; }
}

class DB {
    private static $instance = null;
    private static $pdo = null;

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new Database();
            self::$pdo = self::$instance->getConnection();
        }
        return self::$pdo;
    }
}

// ============================================================
// CONSTANTS
// ============================================================
define('LOCK_TIME', '19:00:00');       // Tự động lock đăng ký lúc 19h       // Tự động lock đăng ký lúc 16h
define('MIN_PLAYERS', 4);
define('POINTS_WIN', 3.0);
define('POINTS_DRAW', 1.0);
define('POINTS_LOSE', 0.0);
define('SPECIAL_POINTS_WIN', 4.5);
define('SPECIAL_POINTS_DRAW', 1.5);
define('SPECIAL_POINTS_LOSE', 0.0);
define('CLUB_NAME', 'CLB Pickleball');
define('TEST_MODE', true);             // Bật để admin luôn có thể sửa

// Timezone Việt Nam
date_default_timezone_set('Asia/Ho_Chi_Minh');

// ============================================================
// SESSION & AUTH
// ============================================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function isAdmin() {
    return isLoggedIn() && ($_SESSION['user_role'] ?? '') === 'admin';
}

/**
 * Super Admin = tài khoản username 'admin' gốc (không liên kết VĐV)
 * Đây là tài khoản duy nhất được truy cập Test Data
 */
function isSuperAdmin() {
    return isLoggedIn()
        && ($_SESSION['user_role'] ?? '') === 'admin'
        && ($_SESSION['username'] ?? '') === 'admin';
}

function requireSuperAdmin($redirect = 'index.php') {
    requireLogin();
    if (!isSuperAdmin()) {
        header("Location: $redirect?error=no_permission");
        exit;
    }
}

function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

function getCurrentPlayerId() {
    return $_SESSION['player_id'] ?? null;
}

function getCurrentUserName() {
    return $_SESSION['user_name'] ?? 'Khách';
}

function requireLogin($redirect = 'login.php') {
    if (!isLoggedIn()) {
        header("Location: $redirect");
        exit;
    }
}

function requireAdmin($redirect = 'index.php') {
    requireLogin();
    if (!isAdmin()) {
        header("Location: $redirect?error=no_permission");
        exit;
    }
}

// ============================================================
// DATE/TIME HELPERS
// ============================================================
function getCurrentDate() { return date('Y-m-d'); }
function getCurrentTime() { return date('H:i:s'); }
function getCurrentDateTime() { return date('Y-m-d H:i:s'); }

/**
 * Kiểm tra đăng ký có bị khóa không (tự động sau 16h HOẶC admin đã khóa)
 */
function isRegistrationLocked($date = null) {
    if (defined('TEST_MODE') && TEST_MODE && isAdmin()) {
        return false; // Admin TEST_MODE: không bao giờ lock
    }

    $date = $date ?? getCurrentDate();
    $today = getCurrentDate();

    // Ngày đã qua → luôn khóa
    if ($date < $today) return true;

    // Ngày hôm nay → kiểm tra giờ 16h
    if ($date === $today) {
        return getCurrentTime() >= LOCK_TIME;
    }

    return false; // Ngày tương lai → chưa khóa
}

/**
 * Kiểm tra admin đã lock thủ công chưa
 */
function isAdminLocked($date = null) {
    $date = $date ?? getCurrentDate();
    $pdo = DB::getInstance();
    $stmt = $pdo->prepare("SELECT admin_locked FROM daily_matches WHERE match_date = ?");
    $stmt->execute([$date]);
    $row = $stmt->fetch();
    return $row && $row['admin_locked'] == 1;
}

// ============================================================
// FORMATTING HELPERS
// ============================================================
function formatPosition($position) {
    $icons = [
        'Thủ môn' => '🥅',
        'Trung vệ' => '🛡️',
        'Hậu vệ cánh' => '⚡',
        'Tiền vệ' => '⚽',
        'Tiền đạo' => '🎯'
    ];
    return ($icons[$position] ?? '') . ' ' . $position;
}

function formatSkill($skill) {
    $colors = ['Tốt' => 'success', 'Khá' => 'warning', 'Trung bình' => 'secondary'];
    return ['text' => $skill, 'color' => $colors[$skill] ?? 'secondary'];
}

function formatPoints($points) {
    $points = (float)$points;
    return ($points == intval($points)) ? number_format($points, 0) : number_format($points, 1);
}

function calculatePoints($isWin, $isDraw, $isSpecialPlayer) {
    if ($isSpecialPlayer) {
        if ($isWin) return (float)SPECIAL_POINTS_WIN;
        if ($isDraw) return (float)SPECIAL_POINTS_DRAW;
        return (float)SPECIAL_POINTS_LOSE;
    }
    if ($isWin) return (float)POINTS_WIN;
    if ($isDraw) return (float)POINTS_DRAW;
    return (float)POINTS_LOSE;
}

function formatWinDrawLoss($wins, $draws, $losses) {
    return "{$wins}-{$draws}-{$losses}";
}

function calculateWinRate($wins, $totalMatches) {
    if ($totalMatches == 0) return 0;
    return round(($wins / $totalMatches) * 100, 1);
}

// ============================================================
// RESPONSE HELPERS (for API)
// ============================================================
function jsonResponse($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function errorResponse($message, $status = 400) {
    jsonResponse(['error' => $message], $status);
}

function successResponse($message, $data = null) {
    $response = ['success' => $message];
    if ($data !== null) $response['data'] = $data;
    jsonResponse($response);
}
?>