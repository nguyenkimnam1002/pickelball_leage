<?php
ini_set('display_errors', 0);
error_reporting(0);

require_once 'config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');
ob_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ob_clean(); http_response_code(405);
    echo json_encode(['error' => 'Method not allowed'], JSON_UNESCAPED_UNICODE); exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (json_last_error() !== JSON_ERROR_NONE) {
    ob_clean(); http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON'], JSON_UNESCAPED_UNICODE); exit;
}

$action = $input['action'] ?? '';
$pdo = DB::getInstance();

try {
    switch ($action) {

        // ============================================================
        // ĐĂNG KÝ RA SÂN / KHÔNG RA SÂN (bởi VĐV đã đăng nhập)
        // ============================================================
        case 'register_attendance':
            if (!isLoggedIn()) throw new Exception('Vui lòng đăng nhập');

            $playerId = getCurrentPlayerId();
            if (!$playerId) throw new Exception('Tài khoản chưa liên kết với VĐV');

            $status = $input['status'] ?? '';
            $date   = $input['date'] ?? getCurrentDate();

            if (!in_array($status, ['attending_17', 'attending_19', 'absent'])) {
                throw new Exception('Trạng thái không hợp lệ');
            }

            // Kiểm tra lock
            $autoLocked  = strtotime($date . ' ' . LOCK_TIME) < time() && $date <= getCurrentDate();
            $adminLocked = isAdminLocked($date);
            if (($autoLocked || $adminLocked) && !isAdmin()) {
                throw new Exception('Đăng ký đã bị khóa, không thể thay đổi');
            }

            // Upsert
            $stmt = $pdo->prepare("
                INSERT INTO daily_registrations (registration_date, player_id, status, registered_at)
                VALUES (?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE status = VALUES(status), registered_at = NOW()
            ");
            $stmt->execute([$date, $playerId, $status]);

            $labels = ['attending_17'=>'Ra sân 17h', 'attending_19'=>'Ra sân 19h', 'absent'=>'Không ra sân'];
            $label = $labels[$status] ?? $status;
            ob_clean();
            echo json_encode(['success' => "Đã đăng ký: $label"], JSON_UNESCAPED_UNICODE);
            break;

        // ============================================================
        // ADMIN: Toggle lock thủ công
        // ============================================================
        case 'admin_toggle_lock':
            if (!isAdmin()) throw new Exception('Không có quyền thực hiện');

            $date = $input['date'] ?? getCurrentDate();

            // Lấy trạng thái hiện tại
            $stmt = $pdo->prepare("SELECT id, admin_locked FROM daily_matches WHERE match_date = ?");
            $stmt->execute([$date]);
            $match = $stmt->fetch();

            if ($match) {
                $newLock = $match['admin_locked'] ? 0 : 1;
                $pdo->prepare("UPDATE daily_matches SET admin_locked = ?, locked_at = ? WHERE id = ?")
                    ->execute([$newLock, $newLock ? date('Y-m-d H:i:s') : null, $match['id']]);
            } else {
                // Tạo mới record
                $pdo->prepare("
                    INSERT INTO daily_matches (match_date, admin_locked, locked_at, status)
                    VALUES (?, 1, NOW(), 'scheduled')
                ")->execute([$date]);
                $newLock = 1;
            }

            ob_clean();
            echo json_encode([
                'success' => $newLock ? 'Đã khóa đăng ký' : 'Đã mở đăng ký',
                'locked'  => (bool)$newLock
            ], JSON_UNESCAPED_UNICODE);
            break;

        // ============================================================
        // ADMIN: Lưu ghi chú buổi
        // ============================================================
        case 'save_match_notes':
            if (!isAdmin()) throw new Exception('Không có quyền thực hiện');

            $date  = $input['date'] ?? getCurrentDate();
            $notes = trim($input['notes'] ?? '');

            $stmt = $pdo->prepare("SELECT id FROM daily_matches WHERE match_date = ?");
            $stmt->execute([$date]);
            $match = $stmt->fetch();

            if ($match) {
                $pdo->prepare("UPDATE daily_matches SET notes = ? WHERE id = ?")
                    ->execute([$notes ?: null, $match['id']]);
            } else {
                $pdo->prepare("INSERT INTO daily_matches (match_date, notes, status) VALUES (?, ?, 'scheduled')")
                    ->execute([$date, $notes ?: null]);
            }

            ob_clean();
            echo json_encode(['success' => 'Đã lưu ghi chú'], JSON_UNESCAPED_UNICODE);
            break;

        // ============================================================
        // ADMIN: Đăng ký hộ VĐV (dùng trong trang players admin)
        // ============================================================
        case 'admin_register_player':
            if (!isAdmin()) throw new Exception('Không có quyền thực hiện');

            $playerId = intval($input['player_id'] ?? 0);
            $status   = $input['status'] ?? 'attending_17';
            $date     = $input['date'] ?? getCurrentDate();

            if (!$playerId) throw new Exception('Thiếu player_id');
            if (!in_array($status, ['attending_17', 'attending_19', 'absent'])) throw new Exception('Trạng thái không hợp lệ');

            $stmt = $pdo->prepare("
                INSERT INTO daily_registrations (registration_date, player_id, status, registered_at)
                VALUES (?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE status = VALUES(status), registered_at = NOW()
            ");
            $stmt->execute([$date, $playerId, $status]);

            ob_clean();
            echo json_encode(['success' => 'Đã cập nhật đăng ký'], JSON_UNESCAPED_UNICODE);
            break;

        // ============================================================
        // ADMIN: Hủy đăng ký của VĐV
        // ============================================================
        case 'admin_remove_registration':
            if (!isAdmin()) throw new Exception('Không có quyền thực hiện');

            $playerId = intval($input['player_id'] ?? 0);
            $date     = $input['date'] ?? getCurrentDate();

            $pdo->prepare("DELETE FROM daily_registrations WHERE registration_date = ? AND player_id = ?")
                ->execute([$date, $playerId]);

            ob_clean();
            echo json_encode(['success' => 'Đã xóa đăng ký'], JSON_UNESCAPED_UNICODE);
            break;

        default:
            ob_clean(); http_response_code(400);
            echo json_encode(['error' => 'Hành động không hợp lệ: ' . $action], JSON_UNESCAPED_UNICODE);
            exit;
    }
} catch (Exception $e) {
    ob_clean(); http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
?>