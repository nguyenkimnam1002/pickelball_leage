<?php
/**
 * ajax_registration.php
 * File AJAX độc lập - xử lý get/set đăng ký cho admin test tool
 * Tách riêng để tránh mọi conflict với HTML output của test_data.php
 */
ini_set('display_errors', 0);
error_reporting(0);
ob_start();

require_once 'config.php';

ob_clean();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

// Auth check
if (!isSuperAdmin()) {
    echo json_encode(['error' => 'Không có quyền truy cập'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$action = $_POST['action'] ?? '';
$date   = $_POST['target_date'] ?? date('Y-m-d');

try {
    $pdo = DB::getInstance();

    if ($action === 'ajax_get_registrations') {
        // Unlock trước nếu cần (flag từ JS)
        if (!empty($_POST['do_unlock'])) {
            $stmt = $pdo->prepare("SELECT id FROM daily_matches WHERE match_date=?");
            $stmt->execute([$date]);
            $m = $stmt->fetch();
            if ($m) {
                $pdo->prepare("UPDATE daily_matches SET admin_locked=0, locked_at=NULL WHERE match_date=?")
                    ->execute([$date]);
            }
        }

        $stmt = $pdo->prepare("
            SELECT p.id, p.name, p.main_skill, p.is_special_player,
                   dr.status as reg_status, dr.registered_at
            FROM players p
            LEFT JOIN daily_registrations dr
                ON dr.player_id = p.id AND dr.registration_date = ?
            WHERE p.status_player = 1
            ORDER BY p.name ASC
        ");
        $stmt->execute([$date]);
        $players = $stmt->fetchAll();
        echo json_encode(['success' => true, 'players' => $players, 'date' => $date], JSON_UNESCAPED_UNICODE);

    } elseif ($action === 'ajax_set_registration') {
        $pid    = intval($_POST['player_id'] ?? 0);
        $status = $_POST['status'] ?? '';

        if (!$pid) {
            echo json_encode(['error' => 'Thiếu player_id']);
            exit;
        }

        if ($status === 'remove') {
            $pdo->prepare("DELETE FROM daily_registrations WHERE registration_date=? AND player_id=?")
                ->execute([$date, $pid]);
            echo json_encode(['success' => true, 'status' => null], JSON_UNESCAPED_UNICODE);

        } elseif (in_array($status, ['attending_17', 'attending_19', 'absent'])) {
            $pdo->prepare("
                INSERT INTO daily_registrations (registration_date, player_id, status, registered_at)
                VALUES (?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE status=VALUES(status), registered_at=NOW()
            ")->execute([$date, $pid, $status]);
            echo json_encode(['success' => true, 'status' => $status], JSON_UNESCAPED_UNICODE);

        } else {
            echo json_encode(['error' => 'status không hợp lệ: ' . htmlspecialchars($status)]);
        }

    } else {
        echo json_encode(['error' => 'action không hợp lệ: ' . htmlspecialchars($action)]);
    }

} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}