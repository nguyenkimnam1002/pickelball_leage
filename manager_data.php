<?php
// ob_start PHẢI là dòng đầu tiên - trước mọi thứ kể cả require
ob_start();
require_once 'config.php';

// Chỉ tài khoản 'admin' gốc (super admin) mới được vào
if (!isSuperAdmin()) {
    // Hiển thị trang chặn thay vì redirect thẳng — rõ ràng hơn cho người dùng
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="vi">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Không có quyền truy cập</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
        <style>
            body { background: #f0f7f0; font-family: 'Segoe UI', sans-serif;
                   min-height: 100vh; display: flex; align-items: center; justify-content: center; }
            .block-card { background: white; border-radius: 20px;
                box-shadow: 0 20px 60px rgba(0,0,0,0.12); padding: 50px 40px;
                text-align: center; max-width: 420px; width: 100%; }
            .block-icon { font-size: 4rem; margin-bottom: 16px; }
            .block-code { font-size: 4rem; font-weight: 800; color: #e53935; line-height: 1; }
            .block-title { font-size: 1.3rem; font-weight: 700; color: #333; margin: 10px 0 8px; }
            .block-desc { color: #888; font-size: 0.9rem; line-height: 1.6; }
        </style>
    </head>
    <body>
        <div class="block-card">
            <div class="block-icon">🔐</div>
            <div class="block-code">403</div>
            <div class="block-title">Không có quyền truy cập</div>
            <div class="block-desc">
                Trang này chỉ dành riêng cho <strong>Super Admin</strong> hệ thống.<br>
                Tài khoản của bạn không có quyền truy cập công cụ này.
            </div>
            <div class="mt-4 d-flex gap-2 justify-content-center">
                <a href="index.php" class="btn btn-success px-4">
                    <i class="fas fa-home me-1"></i>Trang chủ
                </a>
                <?php if (!isLoggedIn()): ?>
                <a href="login.php" class="btn btn-outline-secondary px-4">
                    <i class="fas fa-sign-in-alt me-1"></i>Đăng nhập
                </a>
                <?php endif; ?>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// Bật output buffering để tránh PHP warnings làm hỏng JSON response
ob_start();

$pdo = DB::getInstance();
$currentDate = getCurrentDate();

// ============================================================
// HANDLE AJAX REQUESTS SỚM — trước khi có bất kỳ HTML output nào
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ajaxAction = $_POST['action'] ?? '';
    $ajaxDate   = $_POST['target_date'] ?? $currentDate;

    if (in_array($ajaxAction, ['ajax_get_registrations', 'ajax_set_registration'])) {
        // Tắt error display, chỉ log - không để PHP error làm hỏng JSON
        ini_set('display_errors', 0);
        error_reporting(0);
        ob_clean(); // Xóa sạch bất kỳ output nào trước đó
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-cache');
        try {
            if ($ajaxAction === 'ajax_get_registrations') {
                $allP = $pdo->prepare("
                    SELECT p.id, p.name, p.main_skill, p.is_special_player,
                           dr.status as reg_status, dr.registered_at
                    FROM players p
                    LEFT JOIN daily_registrations dr
                        ON dr.player_id = p.id AND dr.registration_date = ?
                    WHERE p.status_player = 1
                    ORDER BY p.name ASC
                ");
                $allP->execute([$ajaxDate]);
                echo json_encode(['players' => $allP->fetchAll(), 'date' => $ajaxDate], JSON_UNESCAPED_UNICODE);
            } else {
                // ajax_set_registration
                $pid    = intval($_POST['player_id'] ?? 0);
                $status = $_POST['status'] ?? '';
                if (!$pid) { echo json_encode(['error' => 'Thiếu player_id']); exit; }
                if ($status === 'remove') {
                    $pdo->prepare("DELETE FROM daily_registrations WHERE registration_date=? AND player_id=?")
                        ->execute([$ajaxDate, $pid]);
                    echo json_encode(['success' => true, 'status' => null], JSON_UNESCAPED_UNICODE);
                } elseif (in_array($status, ['attending', 'absent'])) {
                    $pdo->prepare("
                        INSERT INTO daily_registrations (registration_date, player_id, status, registered_at)
                        VALUES (?, ?, ?, NOW())
                        ON DUPLICATE KEY UPDATE status=VALUES(status), registered_at=NOW()
                    ")->execute([$ajaxDate, $pid, $status]);
                    echo json_encode(['success' => true, 'status' => $status], JSON_UNESCAPED_UNICODE);
                } else {
                    echo json_encode(['error' => 'status không hợp lệ: ' . $status]);
                }
            }
        } catch (Exception $e) {
            echo json_encode(['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
        }
        exit;
    }
}

// Debug endpoint: manager_data.php?debug=1 sẽ trả về JSON thuần để kiểm tra
if (isset($_GET['debug'])) {
    ob_clean();
    ini_set('display_errors', 0);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status'   => 'ok',
        'php'      => PHP_VERSION,
        'user'     => $_SESSION['username'] ?? 'unknown',
        'is_super' => isSuperAdmin(),
        'time'     => date('Y-m-d H:i:s'),
        'ob_level' => ob_get_level(),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ============================================================
// XỬ LÝ ACTION THÔNG THƯỜNG (form POST)
// ============================================================
$result = null;
$resultType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action      = $_POST['action'] ?? '';
    $targetDate  = $_POST['target_date'] ?? $currentDate;

    try {
        switch ($action) {

            case 'seed_registrations':
                // Tạo đăng ký mẫu cho ngày chỉ định (ngẫu nhiên ra sân / nghỉ)
                $pdo->prepare("DELETE FROM daily_registrations WHERE registration_date = ?")->execute([$targetDate]);
                $stmt = $pdo->query("SELECT id FROM players WHERE status_player = 1 ORDER BY RAND() LIMIT 16");
                $players = $stmt->fetchAll(PDO::FETCH_COLUMN);

                $attend = array_slice($players, 0, 12);  // 12 ra sân
                $absent = array_slice($players, 12);      // 4 nghỉ

                $ins = $pdo->prepare("INSERT INTO daily_registrations (registration_date, player_id, status, registered_at) VALUES (?, ?, ?, ?)");
                foreach ($attend as $pid) {
                    $fakeTime = date('Y-m-d', strtotime($targetDate)) . ' ' . sprintf('%02d:%02d:%02d', rand(7,15), rand(0,59), rand(0,59));
                    $ins->execute([$targetDate, $pid, 'attending', $fakeTime]);
                }
                foreach ($absent as $pid) {
                    $fakeTime = date('Y-m-d', strtotime($targetDate)) . ' ' . sprintf('%02d:%02d:%02d', rand(7,15), rand(0,59), rand(0,59));
                    $ins->execute([$targetDate, $pid, 'absent', $fakeTime]);
                }
                $result = "✅ Đã tạo đăng ký mẫu cho <strong>$targetDate</strong>: 12 ra sân, 4 nghỉ, " . (getTotalPlayers() - 16) . " chưa đăng ký";
                break;

            case 'seed_history':
                // Tạo lịch sử 14 ngày qua
                $count = 0;
                for ($i = 1; $i <= 14; $i++) {
                    $date = date('Y-m-d', strtotime("-{$i} days"));
                    $pdo->prepare("DELETE FROM daily_registrations WHERE registration_date = ?")->execute([$date]);

                    $total = rand(12, 20);
                    $stmt  = $pdo->query("SELECT id FROM players WHERE status_player = 1 ORDER BY RAND() LIMIT $total");
                    $players = $stmt->fetchAll(PDO::FETCH_COLUMN);

                    $attendCount = (int)($total * 0.75);
                    $ins = $pdo->prepare("INSERT INTO daily_registrations (registration_date, player_id, status, registered_at) VALUES (?, ?, ?, ?)");
                    foreach ($players as $idx => $pid) {
                        $st = $idx < $attendCount ? 'attending' : 'absent';
                        $fakeTime = $date . ' ' . sprintf('%02d:%02d:%02d', rand(7,15), rand(0,59), rand(0,59));
                        $ins->execute([$date, $pid, $st, $fakeTime]);
                    }
                    $count++;
                }
                $result = "✅ Đã tạo lịch sử đăng ký cho <strong>$count ngày</strong> (14 ngày qua)";
                break;

            case 'clear_date':
                $pdo->prepare("DELETE FROM daily_registrations WHERE registration_date = ?")->execute([$targetDate]);
                $pdo->prepare("DELETE FROM daily_matches WHERE match_date = ?")->execute([$targetDate]);
                $result = "🗑️ Đã xóa toàn bộ dữ liệu ngày <strong>$targetDate</strong>";
                $resultType = 'warning';
                break;

            case 'clear_all_registrations':
                $pdo->exec("DELETE FROM daily_registrations");
                $pdo->exec("DELETE FROM daily_matches");
                $result = "⚠️ Đã xóa toàn bộ dữ liệu đăng ký và buổi tập";
                $resultType = 'danger';
                break;

            case 'reset_all':
                $pdo->exec("DELETE FROM daily_registrations");
                $pdo->exec("DELETE FROM match_participants");
                $pdo->exec("DELETE FROM daily_matches");
                $pdo->exec("DELETE FROM player_stats");
                $pdo->exec("UPDATE players SET total_points=0, total_matches=0, total_wins=0, total_draws=0, total_goals=0, total_assists=0");
                $result = "⚠️ Đã RESET toàn bộ dữ liệu về 0!";
                $resultType = 'danger';
                break;

            case 'unlock_date':
                $pdo->prepare("UPDATE daily_matches SET admin_locked=0, locked_at=NULL WHERE match_date=?")->execute([$targetDate]);
                $result = "🔓 Đã mở khóa đăng ký cho ngày <strong>$targetDate</strong>";
                break;

            case 'lock_date':
                $stmt = $pdo->prepare("SELECT id FROM daily_matches WHERE match_date=?");
                $stmt->execute([$targetDate]);
                $m = $stmt->fetch();
                if ($m) {
                    $pdo->prepare("UPDATE daily_matches SET admin_locked=1, locked_at=NOW() WHERE match_date=?")->execute([$targetDate]);
                } else {
                    $pdo->prepare("INSERT INTO daily_matches (match_date, admin_locked, locked_at, status) VALUES (?,1,NOW(),'scheduled')")->execute([$targetDate]);
                }
                $result = "🔒 Đã khóa đăng ký cho ngày <strong>$targetDate</strong>";
                break;

            // AJAX cases đã được xử lý ở trên (trước switch) — không cần ở đây

            default:
                $result = 'Hành động không xác định';
                $resultType = 'danger';
        }
    } catch (Exception $e) {
        $result = '❌ Lỗi: ' . $e->getMessage();
        $resultType = 'danger';
    }
}

function getTotalPlayers() {
    global $pdo;
    return $pdo->query("SELECT COUNT(*) FROM players WHERE status_player=1")->fetchColumn();
}

// ============================================================
// THỐNG KÊ HIỆN TẠI
// ============================================================
$totalPlayers  = getTotalPlayers();
$totalDays     = $pdo->query("SELECT COUNT(DISTINCT registration_date) FROM daily_registrations")->fetchColumn();
$totalUsers    = $pdo->query("SELECT COUNT(*) FROM users WHERE is_active=1")->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM daily_registrations WHERE registration_date=? AND status IN ('attending_17','attending_19')");
$stmt->execute([$currentDate]);
$todayAttend = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM daily_registrations WHERE registration_date=? AND status='absent'");
$stmt->execute([$currentDate]);
$todayAbsent = $stmt->fetchColumn();

$todayNoReg = $totalPlayers - $todayAttend - $todayAbsent;

// 5 ngày gần đây
$recentDays = $pdo->query("
    SELECT registration_date as d,
           SUM(status IN ('attending_17','attending_19')) as attend,
           SUM(status='absent') as absent,
           COUNT(*) as total_reg
    FROM daily_registrations
    GROUP BY registration_date
    ORDER BY registration_date DESC
    LIMIT 7
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Data - CLB Pickleball (Admin)</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f0f7f0; font-family: 'Segoe UI', sans-serif; }
        .navbar { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%) !important; }
        .navbar-brand, .nav-link, .navbar-text { color: white !important; }
        .page-header {
            background: repeating-linear-gradient(
                45deg, #1a1a2e, #1a1a2e 10px, #16213e 10px, #16213e 20px
            );
            color: white; padding: 25px 0; margin-bottom: 25px;
        }
        .page-header .admin-badge {
            background: #ff4757; color: white; padding: 4px 12px;
            border-radius: 20px; font-size: 0.8rem; font-weight: 700;
            letter-spacing: 1px; text-transform: uppercase;
        }
        .card-custom { border-radius: 15px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); border: none; }
        .action-section {
            border-radius: 14px; padding: 20px 22px; margin-bottom: 16px;
            border-left: 5px solid;
        }
        .action-safe    { background: #e8f5e9; border-color: #4caf50; }
        .action-warning { background: #fff8e1; border-color: #ffc107; }
        .action-danger  { background: #fff3f3; border-color: #ef5350; }
        .action-title { font-weight: 700; font-size: 1rem; margin-bottom: 4px; }
        .action-desc  { font-size: 0.83rem; color: #666; margin-bottom: 14px; }
        .stat-mini {
            background: white; border-radius: 10px; padding: 12px 16px;
            text-align: center; border: 1px solid #e9ecef;
        }
        .stat-mini .sn { font-size: 1.6rem; font-weight: 700; }
        .stat-mini .sl { font-size: 0.75rem; color: #888; }
        .day-row { background: white; border-radius: 8px; padding: 10px 14px;
            margin-bottom: 6px; font-size: 0.88rem; display: flex; align-items: center; gap: 12px;
            border: 1px solid #e9ecef; }
        .btn-action { border-radius: 8px; font-size: 0.85rem; font-weight: 600; }
        .date-input { border-radius: 8px; border: 2px solid #dee2e6; padding: 8px 12px; font-size: 0.9rem; }
        .date-input:focus { border-color: #11998e; outline: none; }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php">🏸 CLB Pickleball</a>
        <div class="collapse navbar-collapse">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link" href="index.php"><i class="fas fa-home me-1"></i>Trang chủ</a></li>
                <li class="nav-item"><a class="nav-link" href="register.php"><i class="fas fa-calendar-check me-1"></i>Đăng ký</a></li>
                <li class="nav-item"><a class="nav-link" href="match_result.php"><i class="fas fa-clipboard-list me-1"></i>Quản lý buổi</a></li>
                <li class="nav-item"><a class="nav-link" href="players.php"><i class="fas fa-users me-1"></i>VĐV</a></li>
                <?php if (isSuperAdmin()): ?>
                <li class="nav-item"><a class="nav-link active" href="manager_data.php"><i class="fas fa-flask me-1"></i>Test Data</a></li>
                <?php endif; ?>
            </ul>
            <div class="d-flex align-items-center gap-2">
                <span class="navbar-text small">
                    <i class="fas fa-user-shield me-1"></i><?= htmlspecialchars(getCurrentUserName()) ?>
                    <span class="badge bg-warning text-dark ms-1">Admin</span>
                </span>
                <a href="logout.php" class="btn btn-sm btn-outline-light"><i class="fas fa-sign-out-alt me-1"></i>Đăng xuất</a>
            </div>
        </div>
    </div>
</nav>

<div class="page-header">
    <div class="container d-flex align-items-center gap-3">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="admin-badge">🔐 Admin Only</span>
            </div>
            <h2 class="fw-bold mb-0">🧪 Công cụ Test & Quản lý dữ liệu</h2>
            <div class="opacity-75 mt-1 small">Tạo dữ liệu mẫu, reset, kiểm tra hệ thống — chỉ Admin mới thấy trang này</div>
        </div>
    </div>
</div>

<div class="container pb-5">

    <?php if ($result): ?>
    <div class="alert alert-<?= $resultType ?> alert-dismissible rounded-3 mb-4 fw-semibold">
        <?= $result ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- LEFT: ACTIONS -->
        <div class="col-lg-7">

            <!-- Chọn ngày mục tiêu (dùng chung cho các action) -->
            <div class="card-custom bg-white p-4 mb-4">
                <div class="fw-bold mb-2"><i class="fas fa-calendar-alt me-2 text-success"></i>Ngày mục tiêu</div>
                <p class="text-muted small mb-2">Một số hành động bên dưới sẽ áp dụng cho ngày này</p>
                <input type="date" id="globalDate" class="date-input" value="<?= $currentDate ?>">
                <span class="ms-2 text-muted small" id="globalDateLabel"></span>
            </div>

            <!-- SAFE ACTIONS -->
            <div class="action-section action-safe">
                <div class="action-title">🟢 Tạo dữ liệu mẫu</div>
                <div class="action-desc">Tạo đăng ký ngẫu nhiên cho ngày đã chọn hoặc lịch sử 14 ngày — dữ liệu cũ sẽ bị ghi đè</div>

                <div class="d-flex gap-2 flex-wrap">
                    <form method="POST" class="d-inline" onsubmit="syncDate(this)">
                        <input type="hidden" name="action" value="seed_registrations">
                        <input type="hidden" name="target_date" class="syncDateField" value="<?= $currentDate ?>">
                        <button type="submit" class="btn btn-success btn-action">
                            <i class="fas fa-user-check me-1"></i>Tạo đăng ký cho ngày đã chọn
                        </button>
                    </form>

                    <form method="POST" class="d-inline" onsubmit="return confirm('Tạo lịch sử 14 ngày qua (ghi đè dữ liệu cũ)?')">
                        <input type="hidden" name="action" value="seed_history">
                        <button type="submit" class="btn btn-outline-success btn-action">
                            <i class="fas fa-history me-1"></i>Tạo lịch sử 14 ngày
                        </button>
                    </form>
                </div>
            </div>

            <!-- LOCK/UNLOCK -->
            <div class="action-section action-warning">
                <div class="action-title">🟡 Khóa / Mở đăng ký + Quản lý thủ công</div>
                <div class="action-desc">
                    Bấm <strong>"Mở &amp; Chỉnh sửa"</strong> để quản lý đăng ký từng VĐV trong ngày đã chọn.
                    Bấm <strong>"Khóa"</strong> để đóng đăng ký lại sau khi chỉnh xong.
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" class="btn btn-warning btn-action fw-semibold"
                            onclick="openEditModal()">
                        <i class="fas fa-lock-open me-1"></i>Mở &amp; Chỉnh sửa đăng ký
                    </button>

                    <form method="POST" class="d-inline" onsubmit="syncDate(this)">
                        <input type="hidden" name="action" value="lock_date">
                        <input type="hidden" name="target_date" class="syncDateField" value="<?= $currentDate ?>">
                        <button type="submit" class="btn btn-outline-warning btn-action">
                            <i class="fas fa-lock me-1"></i>Khóa ngày đã chọn
                        </button>
                    </form>
                </div>
            </div>

            <!-- DANGER ACTIONS -->
            <div class="action-section action-danger">
                <div class="action-title">🔴 Xóa dữ liệu</div>
                <div class="action-desc">Các thao tác xóa không thể hoàn tác — hãy chắc chắn trước khi thực hiện</div>

                <div class="d-flex gap-2 flex-wrap">
                    <form method="POST" class="d-inline" onsubmit="syncDate(this); return confirm('Xóa toàn bộ dữ liệu ngày đã chọn?')">
                        <input type="hidden" name="action" value="clear_date">
                        <input type="hidden" name="target_date" class="syncDateField" value="<?= $currentDate ?>">
                        <button type="submit" class="btn btn-outline-danger btn-action">
                            <i class="fas fa-calendar-times me-1"></i>Xóa ngày đã chọn
                        </button>
                    </form>

                    <form style="display: none !important" method="POST" class="d-inline" onsubmit="return confirm('XÓA TOÀN BỘ lịch sử đăng ký và buổi tập? Không thể hoàn tác!')">
                        <input type="hidden" name="action" value="clear_all_registrations">
                        <button type="submit" class="btn btn-danger btn-action">
                            <i class="fas fa-trash me-1"></i>Xóa tất cả lịch sử
                        </button>
                    </form>

                    <form style="display: none !important" method="POST" class="d-inline" onsubmit="return confirm('⚠️ RESET TOÀN BỘ HỆ THỐNG về 0? Xóa hết dữ liệu đăng ký, trận đấu, thống kê VĐV. KHÔNG THỂ HOÀN TÁC!')">
                        <input type="hidden" name="action" value="reset_all">
                        <button type="submit" class="btn btn-danger btn-action" style="background:#b71c1c; border-color:#b71c1c">
                            <i class="fas fa-bomb me-1"></i>RESET toàn bộ hệ thống
                        </button>
                    </form>
                </div>
            </div>

            <!-- LINKS nhanh -->
            <div class="card-custom bg-white p-4">
                <div class="fw-bold mb-3"><i class="fas fa-external-link-alt me-2 text-primary"></i>Xem nhanh kết quả</div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="register.php" class="btn btn-outline-success btn-action">
                        <i class="fas fa-calendar-check me-1"></i>Trang đăng ký
                    </a>
                    <a href="match_result.php" class="btn btn-outline-primary btn-action">
                        <i class="fas fa-clipboard-list me-1"></i>Quản lý buổi
                    </a>
                    <a href="leaderboard.php" class="btn btn-outline-warning btn-action">
                        <i class="fas fa-trophy me-1"></i>Bảng xếp hạng
                    </a>
                    <a href="players.php" class="btn btn-outline-secondary btn-action">
                        <i class="fas fa-users me-1"></i>Quản lý VĐV
                    </a>
                </div>
            </div>
        </div>

        <!-- RIGHT: TRẠNG THÁI -->
        <div class="col-lg-5">

            <!-- Thống kê hệ thống -->
            <div class="card-custom bg-white p-4 mb-4">
                <div class="fw-bold mb-3"><i class="fas fa-chart-bar me-2 text-success"></i>Trạng thái hệ thống</div>
                <div class="row g-2 mb-3">
                    <div class="col-4">
                        <div class="stat-mini">
                            <div class="sn text-success"><?= $totalPlayers ?></div>
                            <div class="sl">VĐV active</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="stat-mini">
                            <div class="sn text-primary"><?= $totalUsers ?></div>
                            <div class="sl">Tài khoản</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="stat-mini">
                            <div class="sn text-warning"><?= $totalDays ?></div>
                            <div class="sl">Ngày có DK</div>
                        </div>
                    </div>
                </div>

                <div class="fw-semibold small text-muted mb-2">📅 Hôm nay (<?= date('d/m/Y') ?>)</div>
                <div class="row g-2">
                    <div class="col-4">
                        <div class="stat-mini">
                            <div class="sn" style="color:#2e7d32"><?= $todayAttend ?></div>
                            <div class="sl">✅ Ra sân</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="stat-mini">
                            <div class="sn" style="color:#e65100"><?= $todayAbsent ?></div>
                            <div class="sl">❌ Nghỉ</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="stat-mini">
                            <div class="sn" style="color:#757575"><?= $todayNoReg ?></div>
                            <div class="sl">⚠️ Chưa ĐK</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Cấu hình hệ thống -->
            <div class="card-custom bg-white p-4 mb-4">
                <div class="fw-bold mb-3"><i class="fas fa-cog me-2 text-secondary"></i>Cấu hình hiện tại</div>
                <table class="table table-sm mb-0" style="font-size:.85rem">
                    <tr><td class="text-muted border-0">Lock time</td>
                        <td class="fw-semibold border-0"><?= LOCK_TIME ?></td></tr>
                    <tr><td class="text-muted border-0">Min players</td>
                        <td class="fw-semibold border-0"><?= MIN_PLAYERS ?></td></tr>
                    <tr><td class="text-muted border-0">TEST_MODE</td>
                        <td class="border-0">
                            <?php if (defined('TEST_MODE') && TEST_MODE): ?>
                            <span class="badge bg-warning text-dark">BẬT — Admin không bị lock</span>
                            <?php else: ?>
                            <span class="badge bg-secondary">TẮT</span>
                            <?php endif; ?>
                        </td></tr>
                    <tr><td class="text-muted border-0">Giờ hiện tại</td>
                        <td class="fw-semibold border-0"><?= date('H:i:s') ?></td></tr>
                </table>
            </div>

            <!-- Lịch sử 7 ngày -->
            <div class="card-custom bg-white p-4">
                <div class="fw-bold mb-3"><i class="fas fa-history me-2 text-primary"></i>7 ngày gần đây</div>
                <?php if (empty($recentDays)): ?>
                    <p class="text-muted small text-center py-2">Chưa có dữ liệu đăng ký</p>
                <?php else: ?>
                    <?php foreach ($recentDays as $d): ?>
                    <?php $noReg = $totalPlayers - $d['total_reg']; ?>
                    <div class="day-row">
                        <div class="fw-semibold" style="min-width:90px">
                            <?= date('d/m (D)', strtotime($d['d'])) ?>
                        </div>
                        <div class="flex-grow-1 d-flex gap-2" style="font-size:.8rem">
                            <span class="text-success">✅<?= $d['attend'] ?></span>
                            <span class="text-warning">❌<?= $d['absent'] ?></span>
                            <span class="text-muted">⚠️<?= $noReg ?></span>
                        </div>
                        <a href="match_result.php?date=<?= $d['d'] ?>"
                           class="text-muted" style="font-size:.75rem">xem →</a>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

<?php include 'footer.php'; ?>

<!-- ============================================================ -->
<!-- MODAL CHỈNH SỬA ĐĂNG KÝ THEO NGÀY -->
<!-- ============================================================ -->
<div class="modal fade" id="editRegModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0" style="border-radius:18px; overflow:hidden">
            <div class="modal-header border-0 pb-2" style="background:linear-gradient(135deg,#11998e,#38ef7d); color:white">
                <div>
                    <h5 class="modal-title fw-bold mb-0">
                        <i class="fas fa-edit me-2"></i>Quản lý đăng ký
                    </h5>
                    <small id="modalDateLabel" class="opacity-90"></small>
                </div>
                <div class="ms-auto d-flex gap-2 align-items-center">
                    <span id="modalStats" class="small opacity-90"></span>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
            </div>

            <!-- Filter tabs -->
            <div class="px-4 pt-3 pb-0 bg-white border-bottom">
                <div class="d-flex gap-1 flex-wrap">
                    <button class="btn btn-sm btn-success filter-btn active" onclick="filterPlayers('all', this)">
                        Tất cả <span id="cnt-all" class="badge bg-white text-success ms-1">0</span>
                    </button>
                    <button class="btn btn-sm btn-outline-success filter-btn" onclick="filterPlayers('attending', this)">
                        ✅ Ra sân <span id="cnt-attend" class="badge bg-success text-white ms-1">0</span>
                    </button>
                    <button class="btn btn-sm btn-outline-warning filter-btn" onclick="filterPlayers('absent', this)">
                        ❌ Nghỉ <span id="cnt-absent" class="badge bg-warning text-dark ms-1">0</span>
                    </button>
                    <button class="btn btn-sm btn-outline-secondary filter-btn" onclick="filterPlayers('noreg', this)">
                        ⚠️ Chưa ĐK <span id="cnt-noreg" class="badge bg-secondary text-white ms-1">0</span>
                    </button>
                    <div class="ms-auto">
                        <input type="text" id="searchPlayer" class="form-control form-control-sm"
                               placeholder="🔍 Tìm tên..." oninput="filterPlayers(currentFilter, null)"
                               style="width:140px; border-radius:8px">
                    </div>
                </div>
            </div>

            <div class="modal-body p-0">
                <!-- Loading -->
                <div id="modalLoading" class="text-center py-5">
                    <div class="spinner-border text-success" role="status"></div>
                    <div class="mt-2 text-muted small">Đang tải danh sách...</div>
                </div>

                <!-- Player list -->
                <div id="playerListContainer" class="d-none">
                    <table class="table mb-0" id="playerTable">
                        <thead>
                            <tr style="background:#f8f9fa; position:sticky; top:0; z-index:1">
                                <th class="ps-4 py-2 border-0 text-muted small fw-bold">#</th>
                                <th class="py-2 border-0 text-muted small fw-bold">Tên VĐV</th>
                                <th class="py-2 border-0 text-muted small fw-bold text-center">Trạng thái</th>
                                <th class="pe-4 py-2 border-0 text-muted small fw-bold text-center">Thay đổi</th>
                            </tr>
                        </thead>
                        <tbody id="playerTableBody"></tbody>
                    </table>
                </div>
            </div>

            <div class="modal-footer border-0 bg-light py-2 px-4">
                <div class="text-muted small me-auto" id="modalFooterNote">
                    <i class="fas fa-info-circle me-1"></i>Thay đổi được lưu ngay lập tức
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
                <form method="POST" class="d-inline" id="lockAfterEditForm" onsubmit="syncDate(this)">
                    <input type="hidden" name="action" value="lock_date">
                    <input type="hidden" name="target_date" class="syncDateField" value="<?= $currentDate ?>">
                    <button type="submit" class="btn btn-sm btn-warning fw-semibold">
                        <i class="fas fa-lock me-1"></i>Lưu &amp; Khóa ngày này
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ============================================================
// SYNC DATE
// ============================================================
function syncDate(form) {
    const date = document.getElementById('globalDate').value;
    document.querySelectorAll('.syncDateField').forEach(f => f.value = date);
}

document.getElementById('globalDate').addEventListener('change', function() {
    const d = new Date(this.value + 'T00:00:00');
    const opts = {weekday:'long', day:'2-digit', month:'2-digit', year:'numeric'};
    document.getElementById('globalDateLabel').textContent =
        '→ ' + d.toLocaleDateString('vi-VN', opts);
});
document.getElementById('globalDate').dispatchEvent(new Event('change'));

// ============================================================
// MODAL CHỈNH SỬA ĐĂNG KÝ
// ============================================================
let allPlayers = [];
let currentFilter = 'all';
let editingDate = '';

async function openEditModal() {
    editingDate = document.getElementById('globalDate').value;
    if (!editingDate) { alert('Vui lòng chọn ngày mục tiêu!'); return; }

    // Đặt label
    const d = new Date(editingDate + 'T00:00:00');
    document.getElementById('modalDateLabel').textContent =
        '📅 ' + d.toLocaleDateString('vi-VN', {weekday:'long', day:'2-digit', month:'2-digit', year:'numeric'});

    // Hiện modal trước (UX tốt hơn)
    document.getElementById('modalLoading').classList.remove('d-none');
    document.getElementById('playerListContainer').classList.add('d-none');
    const modal = new bootstrap.Modal(document.getElementById('editRegModal'));
    modal.show();

    // Load data (unlock + get cùng 1 request)
    await loadPlayers();
}

async function loadPlayers() {
    const fd = new FormData();
    fd.append('action', 'ajax_get_registrations');
    fd.append('target_date', editingDate);
    fd.append('do_unlock', '1'); // Mở khóa và lấy data cùng lúc

    try {
        const res = await fetch('ajax_registration.php', { method:'POST', body: fd });
        const text = await res.text();
        let data;
        try { data = JSON.parse(text); }
        catch(pe) {
            document.getElementById('modalLoading').innerHTML =
                '<div class="text-danger p-4 small"><b>❌ Server trả về lỗi PHP:</b><br><pre style="font-size:.75rem;text-align:left;max-height:200px;overflow:auto">' + escHtml(text.substring(0,500)) + '</pre></div>';
            return;
        }
        allPlayers = data.players || [];
        renderPlayers();
        document.getElementById('modalLoading').classList.add('d-none');
        document.getElementById('playerListContainer').classList.remove('d-none');
    } catch(e) {
        document.getElementById('modalLoading').innerHTML =
            '<div class="text-danger p-4">❌ Lỗi tải dữ liệu: ' + e.message + '</div>';
    }
}

function renderPlayers() {
    const filter  = currentFilter;
    const search  = document.getElementById('searchPlayer').value.toLowerCase().trim();

    const attending = allPlayers.filter(p => p.reg_status === 'attending');
    const absent    = allPlayers.filter(p => p.reg_status === 'absent');
    const noreg     = allPlayers.filter(p => !p.reg_status);

    document.getElementById('cnt-all').textContent    = allPlayers.length;
    document.getElementById('cnt-attend').textContent = attending.length;
    document.getElementById('cnt-absent').textContent = absent.length;
    document.getElementById('cnt-noreg').textContent  = noreg.length;

    // Stats dòng header
    document.getElementById('modalStats').textContent =
        `✅${attending.length} ❌${absent.length} ⚠️${noreg.length}`;

    let filtered = allPlayers;
    if (filter === 'attending') filtered = attending;
    else if (filter === 'absent') filtered = absent;
    else if (filter === 'noreg')  filtered = noreg;

    if (search) filtered = filtered.filter(p => p.name.toLowerCase().includes(search));

    const tbody = document.getElementById('playerTableBody');
    if (filtered.length === 0) {
        tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-4 small">Không có VĐV nào</td></tr>`;
        return;
    }

    tbody.innerHTML = filtered.map((p, idx) => {
        const st = p.reg_status;
        const rowBg = st === 'attending' ? 'rgba(76,175,80,0.06)' :
                      st === 'absent'    ? 'rgba(255,152,0,0.06)' : '';
        const leftBorder = st === 'attending' ? '3px solid #4caf50' :
                           st === 'absent'    ? '3px solid #ff9800' : '3px solid transparent';
        const statusLabel =
            st === 'attending' ? '<span class="badge bg-success">✅ Ra sân</span>' :
            st === 'absent'    ? '<span class="badge bg-warning text-dark">❌ Nghỉ</span>' :
            '<span class="badge bg-secondary">⚠️ Chưa đk</span>';
        const timeLabel = p.registered_at
            ? `<small class="text-muted d-block">${p.registered_at.substring(11,16)}</small>` : '';
        const special = p.is_special_player ? '⭐ ' : '';
        const skillColor = p.main_skill === 'Tốt' ? '#2e7d32' : p.main_skill === 'Khá' ? '#e65100' : '#757575';

        return `<tr style="background:${rowBg}; border-left:${leftBorder}" data-status="${st||''}" data-pid="${p.id}">
            <td class="ps-4 py-2 border-0 text-muted small">${idx+1}</td>
            <td class="py-2 border-0">
                <div class="fw-semibold">${special}${escHtml(p.name)}</div>
                <small style="color:${skillColor}">${p.main_skill}</small>
                ${timeLabel}
            </td>
            <td class="py-2 border-0 text-center">${statusLabel}</td>
            <td class="pe-4 py-2 border-0 text-center">
                <div class="d-flex gap-1 justify-content-center">
                    <button class="btn btn-sm ${st==='attending'?'btn-success':'btn-outline-success'} px-2 py-1"
                            style="font-size:.78rem; border-radius:8px"
                            onclick="setReg(${p.id}, 'attending', this)"
                            title="Ra sân">✅</button>
                    <button class="btn btn-sm ${st==='absent'?'btn-warning':'btn-outline-warning'} px-2 py-1"
                            style="font-size:.78rem; border-radius:8px"
                            onclick="setReg(${p.id}, 'absent', this)"
                            title="Nghỉ">❌</button>
                    <button class="btn btn-sm ${!st?'btn-secondary':'btn-outline-secondary'} px-2 py-1"
                            style="font-size:.78rem; border-radius:8px"
                            onclick="setReg(${p.id}, 'remove', this)"
                            title="Xóa đăng ký">🗑</button>
                </div>
            </td>
        </tr>`;
    }).join('');
}

function filterPlayers(filter, btn) {
    currentFilter = filter;
    document.querySelectorAll('.filter-btn').forEach(b => {
        b.classList.remove('active');
        if (b.classList.contains('btn-success')) b.classList.add('btn-outline-success'), b.classList.remove('btn-success');
        if (b.classList.contains('btn-warning')) b.classList.add('btn-outline-warning'), b.classList.remove('btn-warning');
    });
    if (btn) {
        btn.classList.add('active');
        btn.classList.remove('btn-outline-success','btn-outline-warning','btn-outline-secondary');
        if (filter === 'attending') btn.classList.add('btn-success');
        else if (filter === 'absent') btn.classList.add('btn-warning');
        else btn.classList.add(filter === 'all' ? 'btn-success' : 'btn-secondary');
    }
    renderPlayers();
}

async function setReg(pid, status, btnEl) {
    // Tắt nút trong row đó khi đang xử lý
    const row = btnEl.closest('tr');
    row.querySelectorAll('button').forEach(b => b.disabled = true);

    const fd = new FormData();
    fd.append('action', 'ajax_set_registration');
    fd.append('target_date', editingDate);
    fd.append('player_id', pid);
    fd.append('status', status);

    try {
        const res  = await fetch('ajax_registration.php', { method:'POST', body: fd });
        const text2 = await res.text();
        let data;
        try { data = JSON.parse(text2); } catch(e) { alert('Server lỗi: ' + text2.substring(0,200)); row.querySelectorAll('button').forEach(b => b.disabled = false); return; }
        if (data && data.success) {
            // Cập nhật local state
            const p = allPlayers.find(x => x.id == pid);
            if (p) p.reg_status = data.status;
            renderPlayers();
        } else {
            alert('Lỗi: ' + (data ? (data.error || 'Không xác định') : 'Không có response'));
            row.querySelectorAll('button').forEach(b => b.disabled = false);
        }
    } catch(e) {
        alert('Lỗi kết nối: ' + e.message);
        row.querySelectorAll('button').forEach(b => b.disabled = false);
    }
}

function escHtml(str) {
    return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}
</script>
</body>
</html>