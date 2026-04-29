<?php
require_once 'config.php';
requireAdmin();

$pdo = DB::getInstance();
$msg = '';
$msgType = 'success';

// ============================================================
// HANDLE ACTIONS
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_player') {
        $name     = trim($_POST['name'] ?? '');
        $skill    = $_POST['main_skill'] ?? 'Khá';
        $special  = isset($_POST['is_special_player']) ? 1 : 0;
        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? '');
        $role     = in_array($_POST['user_role'] ?? '', ['admin','player']) ? $_POST['user_role'] : 'player';

        if ($name && $username && $password) {
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO players (name, main_position, main_skill, is_special_player, status_player)
                    VALUES (?, 'Tiền vệ', ?, ?, 1)
                ");
                $stmt->execute([$name, $skill, $special]);
                $playerId = $pdo->lastInsertId();

                $hash = password_hash($password, PASSWORD_DEFAULT);
                $pdo->prepare("INSERT INTO users (player_id, username, password_hash, role) VALUES (?, ?, ?, ?)")
                    ->execute([$playerId, $username, $hash, $role]);
                $pdo->commit();
                $roleLabel = $role === 'admin' ? ' (👑 Admin)' : '';
                $msg = "Đã thêm VĐV <strong>$name</strong> và tạo tài khoản <strong>$username</strong>$roleLabel!";
            } catch (Exception $e) {
                $pdo->rollBack();
                $msg = 'Lỗi: ' . $e->getMessage();
                $msgType = 'danger';
            }
        } else {
            $msg = 'Vui lòng điền đầy đủ thông tin bắt buộc.';
            $msgType = 'danger';
        }
    }

    elseif ($action === 'update_player') {
        $id      = intval($_POST['player_id']);
        $name    = trim($_POST['name'] ?? '');
        $skill   = $_POST['main_skill'] ?? 'Khá';
        $special = isset($_POST['is_special_player']) ? 1 : 0;
        $pdo->prepare("UPDATE players SET name=?, main_skill=?, is_special_player=?, updated_at=NOW() WHERE id=?")
            ->execute([$name, $skill, $special, $id]);
        $msg = "Đã cập nhật VĐV <strong>$name</strong>";
    }

    elseif ($action === 'toggle_status') {
        $id = intval($_POST['player_id']);
        $stmt = $pdo->prepare("SELECT status_player, name FROM players WHERE id=?");
        $stmt->execute([$id]);
        $p = $stmt->fetch();
        $newStatus = $p['status_player'] ? 0 : 1;
        $pdo->prepare("UPDATE players SET status_player=?, deleted_at=? WHERE id=?")
            ->execute([$newStatus, $newStatus ? null : date('Y-m-d H:i:s'), $id]);
        $msg = $newStatus ? "Đã kích hoạt lại VĐV <strong>{$p['name']}</strong>" : "Đã vô hiệu hóa VĐV <strong>{$p['name']}</strong>";
    }

    elseif ($action === 'reset_password') {
        $userId   = intval($_POST['user_id']);
        $password = trim($_POST['new_password'] ?? '');
        if (strlen($password) >= 4) {
            $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")
                ->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
            $msg = 'Đã đặt lại mật khẩu thành công';
        } else {
            $msg = 'Mật khẩu phải ít nhất 4 ký tự'; $msgType = 'danger';
        }
    }

    elseif ($action === 'create_account') {
        $playerId = intval($_POST['player_id']);
        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? '');
        $role     = in_array($_POST['user_role'] ?? '', ['admin','player']) ? $_POST['user_role'] : 'player';
        if ($username && $password) {
            try {
                $pdo->prepare("INSERT INTO users (player_id, username, password_hash, role) VALUES (?, ?, ?, ?)")
                    ->execute([$playerId, $username, password_hash($password, PASSWORD_DEFAULT), $role]);
                $roleLabel = $role === 'admin' ? ' (👑 Admin)' : '';
                $msg = "Đã tạo tài khoản <strong>$username</strong>$roleLabel";
            } catch (Exception $e) {
                $msg = 'Lỗi: ' . ($e->getCode() === '23000' ? "Username '$username' đã tồn tại" : $e->getMessage());
                $msgType = 'danger';
            }
        }
    }

    elseif ($action === 'toggle_admin') {
        $userId = intval($_POST['user_id']);
        if ($userId === (int)getCurrentUserId()) {
            $msg = 'Bạn không thể tự thay đổi quyền Admin của chính mình!';
            $msgType = 'danger';
        } else {
            $stmt = $pdo->prepare("SELECT role, username FROM users WHERE id=?");
            $stmt->execute([$userId]);
            $u = $stmt->fetch();
            $newRole = $u['role'] === 'admin' ? 'player' : 'admin';
            $pdo->prepare("UPDATE users SET role=? WHERE id=?")->execute([$newRole, $userId]);
            $msg = $newRole === 'admin'
                ? "👑 Đã bổ nhiệm <strong>{$u['username']}</strong> làm Admin"
                : "Đã thu hồi quyền Admin của <strong>{$u['username']}</strong>";
        }
    }

    header('Location: players.php' . ($msg ? '?msg=' . urlencode(strip_tags($msg)) . '&type=' . $msgType : ''));
    exit;
}

if (isset($_GET['msg'])) {
    $msg = htmlspecialchars($_GET['msg']);
    $msgType = $_GET['type'] ?? 'success';
}

// Lấy danh sách VĐV kèm tài khoản (cả admin lẫn player)
$players = $pdo->query("
    SELECT p.*, u.id as user_id, u.username, u.role as user_role,
           u.is_active as user_active, u.last_login
    FROM players p
    LEFT JOIN users u ON u.player_id = p.id
    ORDER BY p.status_player DESC, (u.role='admin') DESC, p.name ASC
")->fetchAll();

// Admin không liên kết VĐV (admin gốc)
$standaloneAdmins = $pdo->query("
    SELECT * FROM users WHERE player_id IS NULL AND role='admin'
")->fetchAll();

$activeCount     = count(array_filter($players, fn($p) => $p['status_player']));
$withAccount     = count(array_filter($players, fn($p) => $p['user_id']));
$withoutAccount  = count(array_filter($players, fn($p) => !$p['user_id'] && $p['status_player']));
$adminCount      = count(array_filter($players, fn($p) => $p['user_role'] === 'admin')) + count($standaloneAdmins);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý VĐV - CLB Pickleball</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f0f7f0; font-family: 'Segoe UI', sans-serif; }
        .navbar { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%) !important; }
        .navbar-brand, .nav-link, .navbar-text { color: white !important; }
        .page-header { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%); color: white; padding: 25px 0; margin-bottom: 25px; }
        .card-custom { border-radius: 15px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); border: none; }
        .player-row:hover { background: #f8fff8 !important; }
        .player-row.inactive { opacity: 0.5; }
        .player-row.is-admin-row td { background: #fffbea !important; }
        .btn-action { border-radius: 8px; font-size: 0.8rem; padding: 4px 10px; }
        .skill-badge { font-size: 0.72rem; padding: 3px 8px; border-radius: 12px; }
        .btn-crown { background: #ff6f00; color: white; border: none; }
        .btn-crown:hover { background: #e65100; color: white; }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php">🏸 CLB Pickleball</a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
            <span class="navbar-toggler-icon" style="filter:invert(1)"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link" href="index.php"><i class="fas fa-home me-1"></i>Trang chủ</a></li>
                <li class="nav-item"><a class="nav-link" href="register.php"><i class="fas fa-calendar-check me-1"></i>Đăng ký</a></li>
                <li class="nav-item"><a class="nav-link" href="leaderboard.php"><i class="fas fa-trophy me-1"></i>Xếp hạng</a></li>
                <li class="nav-item"><a class="nav-link" href="match_result.php"><i class="fas fa-clipboard-list me-1"></i>Quản lý buổi</a></li>
                <li class="nav-item"><a class="nav-link active" href="players.php"><i class="fas fa-users me-1"></i>VĐV</a></li>
                <?php if (isSuperAdmin()): ?>
                <li class="nav-item"><a class="nav-link" href="manager_data.php"><i class="fas fa-flask me-1"></i>Manager Data</a></li>
                <?php endif; ?>
            </ul>
            <div class="d-flex align-items-center gap-2">
                <span class="navbar-text small">
                    <i class="fas fa-user-circle me-1"></i><?= htmlspecialchars(getCurrentUserName()) ?>
                    <span class="badge bg-warning text-dark ms-1">Admin</span>
                </span>
                <a href="logout.php" class="btn btn-sm btn-outline-light"><i class="fas fa-sign-out-alt me-1"></i>Đăng xuất</a>
            </div>
        </div>
    </div>
</nav>

<div class="page-header">
    <div class="container">
        <h2 class="fw-bold mb-1"><i class="fas fa-users me-2"></i>Quản lý Vận động viên</h2>
        <div class="opacity-90">Quản lý thành viên, tài khoản đăng nhập và phân quyền Admin</div>
    </div>
</div>

<div class="container pb-5">

    <?php if ($msg): ?>
    <div class="alert alert-<?= $msgType ?> alert-dismissible rounded-3 mb-4 fw-semibold">
        <?= $msg ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- Thống kê -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card-custom p-3 text-center bg-white">
                <div class="fs-3 fw-bold text-success"><?= $activeCount ?></div>
                <div class="small text-muted">VĐV hoạt động</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card-custom p-3 text-center bg-white">
                <div class="fs-3 fw-bold text-primary"><?= $withAccount ?></div>
                <div class="small text-muted">Có tài khoản</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card-custom p-3 text-center bg-white">
                <div class="fs-3 fw-bold text-warning"><?= $withoutAccount ?></div>
                <div class="small text-muted">Chưa có TK</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card-custom p-3 text-center bg-white">
                <div class="fs-3 fw-bold" style="color:#e65100"><?= $adminCount ?></div>
                <div class="small text-muted">👑 Admin</div>
            </div>
        </div>
    </div>

    <div class="mb-4 d-flex gap-2 flex-wrap">
        <button class="btn btn-success fw-semibold" data-bs-toggle="modal" data-bs-target="#addPlayerModal">
            <i class="fas fa-user-plus me-2"></i>Thêm VĐV mới
        </button>
        <?php if (isSuperAdmin()): ?>
        <a href="manager_data.php" class="btn btn-outline-secondary fw-semibold">
            <i class="fas fa-flask me-2"></i>Công cụ Manager Data
        </a>
        <?php endif; ?>
    </div>

    <!-- Admin không có VĐV -->
    <?php if (!empty($standaloneAdmins)): ?>
    <div class="card-custom mb-4" style="border-left:5px solid #ffc107">
        <div class="card-body p-3 p-md-4">
            <div class="fw-bold mb-3" style="color:#e65100"><i class="fas fa-user-shield me-2"></i>Admin hệ thống (không phải VĐV)</div>
            <?php foreach ($standaloneAdmins as $sa): ?>
            <div class="d-flex align-items-center gap-3 py-2 border-bottom">
                <span class="fs-5">👑</span>
                <div class="flex-grow-1">
                    <strong><?= htmlspecialchars($sa['username']) ?></strong>
                    <span class="badge ms-2" style="background:#ff6f00;font-size:.68rem">Admin</span>
                </div>
                <span class="text-muted small"><?= $sa['last_login'] ? date('d/m/Y H:i', strtotime($sa['last_login'])) : 'Chưa login' ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Bảng VĐV -->
    <div class="card card-custom">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr style="background:#f8f9fa">
                            <th class="ps-4 py-3 border-0 text-muted small fw-bold">#</th>
                            <th class="py-3 border-0 text-muted small fw-bold">VĐV</th>
                            <th class="py-3 border-0 text-muted small fw-bold">Trình độ</th>
                            <th class="py-3 border-0 text-muted small fw-bold">Tài khoản</th>
                            <th class="py-3 border-0 text-muted small fw-bold">Quyền</th>
                            <th class="py-3 border-0 text-muted small fw-bold">Trạng thái</th>
                            <th class="pe-4 py-3 border-0 text-muted small fw-bold text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $i = 1; foreach ($players as $p):
                        $isAdminUser = ($p['user_role'] === 'admin');
                        $isSelf      = ((int)$p['user_id'] === (int)getCurrentUserId());
                    ?>
                    <tr class="player-row <?= !$p['status_player'] ? 'inactive' : '' ?> <?= $isAdminUser ? 'is-admin-row' : '' ?>">
                        <td class="ps-4 py-3 border-0 text-muted"><?= $i++ ?></td>
                        <td class="py-3 border-0">
                            <div class="fw-semibold">
                                <?= htmlspecialchars($p['name']) ?>
                                <?php if ($isSelf): ?>
                                <span class="badge bg-info text-dark ms-1" style="font-size:.65rem">Bạn</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($p['is_special_player']): ?>
                            <span class="badge bg-warning text-dark" style="font-size:.65rem">⭐ Đặc biệt</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3 border-0">
                            <span class="skill-badge <?= $p['main_skill']==='Tốt' ? 'bg-success text-white' : ($p['main_skill']==='Khá' ? 'bg-warning text-dark' : 'bg-secondary text-white') ?>">
                                <?= $p['main_skill'] ?>
                            </span>
                        </td>
                        <td class="py-3 border-0">
                            <?php if ($p['user_id']): ?>
                            <div class="fw-semibold" style="font-size:.85rem">
                                <i class="fas fa-user-check text-success me-1"></i><?= htmlspecialchars($p['username']) ?>
                            </div>
                            <div class="text-muted" style="font-size:.72rem">
                                <?= $p['last_login'] ? date('d/m H:i', strtotime($p['last_login'])) : 'Chưa đăng nhập' ?>
                            </div>
                            <?php else: ?>
                            <span class="text-warning" style="font-size:.82rem"><i class="fas fa-user-times me-1"></i>Chưa có TK</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3 border-0">
                            <?php if ($isAdminUser): ?>
                            <span class="badge btn-crown" style="font-size:.72rem">👑 Admin</span>
                            <?php elseif ($p['user_id']): ?>
                            <span class="badge bg-secondary" style="font-size:.72rem">VĐV</span>
                            <?php else: ?>
                            <span class="text-muted" style="font-size:.75rem">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3 border-0">
                            <?= $p['status_player'] ? '<span class="badge bg-success">Hoạt động</span>' : '<span class="badge bg-secondary">Vô hiệu</span>' ?>
                        </td>
                        <td class="pe-4 py-3 border-0 text-end">
                            <div class="d-flex gap-1 justify-content-end flex-wrap">
                                <!-- Sửa VĐV -->
                                <button class="btn btn-outline-primary btn-action" title="Sửa thông tin"
                                        onclick="editPlayer(<?= htmlspecialchars(json_encode($p)) ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <!-- Đặt lại MK / Tạo TK -->
                                <?php if ($p['user_id']): ?>
                                <button class="btn btn-outline-warning btn-action" title="Đặt lại mật khẩu"
                                        onclick="resetPassword(<?= $p['user_id'] ?>, '<?= htmlspecialchars($p['name']) ?>')">
                                    <i class="fas fa-key"></i>
                                </button>
                                <?php else: ?>
                                <button class="btn btn-outline-success btn-action" title="Tạo tài khoản"
                                        onclick="createAccount(<?= $p['id'] ?>, '<?= htmlspecialchars($p['name']) ?>')">
                                    <i class="fas fa-user-plus"></i>
                                </button>
                                <?php endif; ?>
                                <!-- Toggle Admin (chỉ khi có TK và không phải chính mình) -->
                                <?php if ($p['user_id'] && !$isSelf): ?>
                                <form method="POST" class="d-inline"
                                      onsubmit="return confirm('<?= $isAdminUser ? 'Thu hồi quyền Admin của ' : 'Bổ nhiệm ' ?><?= htmlspecialchars($p['name']) ?><?= $isAdminUser ? '?' : ' làm Admin?' ?>')">
                                    <input type="hidden" name="action" value="toggle_admin">
                                    <input type="hidden" name="user_id" value="<?= $p['user_id'] ?>">
                                    <button type="submit" title="<?= $isAdminUser ? 'Thu hồi Admin' : 'Bổ nhiệm Admin' ?>"
                                            class="btn btn-action <?= $isAdminUser ? 'btn-crown' : 'btn-outline-secondary' ?>">
                                        <?= $isAdminUser ? '👑' : '☆' ?>
                                    </button>
                                </form>
                                <?php elseif ($isSelf): ?>
                                <button class="btn btn-action btn-crown disabled" title="Không thể tự thay đổi quyền của mình" disabled>👑</button>
                                <?php endif; ?>
                                <!-- Toggle Status -->
                                <?php if (!$isSelf): ?>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="player_id" value="<?= $p['id'] ?>">
                                    <button type="submit"
                                            title="<?= $p['status_player'] ? 'Vô hiệu hóa' : 'Kích hoạt lại' ?>"
                                            class="btn btn-action <?= $p['status_player'] ? 'btn-outline-danger' : 'btn-outline-secondary' ?>"
                                            onclick="return confirm('<?= $p['status_player'] ? 'Vô hiệu hóa' : 'Kích hoạt lại' ?> VĐV này?')">
                                        <i class="fas fa-<?= $p['status_player'] ? 'ban' : 'check' ?>"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>

<!-- Modal Thêm VĐV -->
<div class="modal fade" id="addPlayerModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4">
            <form method="POST">
                <input type="hidden" name="action" value="add_player">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold">👤 Thêm VĐV mới</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Họ và tên *</label>
                        <input type="text" name="name" class="form-control rounded-3" required placeholder="Nguyễn Văn A">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold small">Trình độ</label>
                            <select name="main_skill" class="form-select rounded-3">
                                <option value="Tốt">Tốt</option>
                                <option value="Khá" selected>Khá</option>
                                <option value="Trung bình">Trung bình</option>
                            </select>
                        </div>
                        <div class="col-6 d-flex align-items-end pb-1">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_special_player" id="specialNew">
                                <label class="form-check-label small" for="specialNew">⭐ Thành viên đặc biệt</label>
                            </div>
                        </div>
                    </div>
                    <hr class="my-3">
                    <p class="text-muted small mb-3 fw-semibold"><i class="fas fa-key me-1"></i>Tạo tài khoản đăng nhập</p>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold small">Tên đăng nhập *</label>
                            <input type="text" name="username" class="form-control rounded-3" required placeholder="nguyenvana">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold small">Mật khẩu *</label>
                            <input type="text" name="password" class="form-control rounded-3" required placeholder="Mật khẩu mặc định">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold small">Quyền tài khoản</label>
                        <select name="user_role" class="form-select rounded-3" onchange="showAdminWarn('adminWarnNew', this.value)">
                            <option value="player" selected>🏸 Vận động viên thường</option>
                            <option value="admin">👑 Admin (có quyền quản trị)</option>
                        </select>
                    </div>
                    <div id="adminWarnNew" class="alert alert-warning py-2 small rounded-3 d-none">
                        ⚠️ Tài khoản Admin có toàn quyền quản trị hệ thống. Chỉ cấp cho người tin cậy.
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-success fw-semibold"><i class="fas fa-user-plus me-1"></i>Thêm VĐV</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Sửa VĐV -->
<div class="modal fade" id="editPlayerModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4">
            <form method="POST">
                <input type="hidden" name="action" value="update_player">
                <input type="hidden" name="player_id" id="editPlayerId">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold">✏️ Sửa thông tin VĐV</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Họ và tên</label>
                        <input type="text" name="name" id="editName" class="form-control rounded-3" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label fw-semibold small">Trình độ</label>
                            <select name="main_skill" id="editSkill" class="form-select rounded-3">
                                <option value="Tốt">Tốt</option>
                                <option value="Khá">Khá</option>
                                <option value="Trung bình">Trung bình</option>
                            </select>
                        </div>
                        <div class="col-6 d-flex align-items-end pb-1">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_special_player" id="editSpecial">
                                <label class="form-check-label small" for="editSpecial">⭐ Thành viên đặc biệt</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Lưu thay đổi</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Reset MK -->
<div class="modal fade" id="resetPwModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 rounded-4">
            <form method="POST">
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="user_id" id="resetUserId">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold">🔑 Đặt lại mật khẩu</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small" id="resetPlayerName"></p>
                    <input type="text" name="new_password" class="form-control rounded-3" required placeholder="Mật khẩu mới (min 4 ký tự)">
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-warning btn-sm fw-semibold">Đặt lại</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Tạo TK -->
<div class="modal fade" id="createAccModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4">
            <form method="POST">
                <input type="hidden" name="action" value="create_account">
                <input type="hidden" name="player_id" id="createPlayerId">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold">👤 Tạo tài khoản</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3 fw-semibold" id="createPlayerName"></p>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <input type="text" name="username" class="form-control rounded-3" required placeholder="Tên đăng nhập">
                        </div>
                        <div class="col-6">
                            <input type="text" name="password" class="form-control rounded-3" required placeholder="Mật khẩu">
                        </div>
                    </div>
                    <div class="mb-2">
                        <select name="user_role" id="createRoleSelect" class="form-select rounded-3"
                                onchange="showAdminWarn('adminWarnCreate', this.value)">
                            <option value="player" selected>🏸 Vận động viên thường</option>
                            <option value="admin">👑 Admin (có quyền quản trị)</option>
                        </select>
                    </div>
                    <div id="adminWarnCreate" class="alert alert-warning py-2 small rounded-3 d-none">
                        ⚠️ Quyền Admin có toàn quyền quản trị hệ thống.
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-success btn-sm fw-semibold">Tạo tài khoản</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function editPlayer(p) {
    document.getElementById('editPlayerId').value = p.id;
    document.getElementById('editName').value = p.name;
    document.getElementById('editSkill').value = p.main_skill;
    document.getElementById('editSpecial').checked = p.is_special_player == 1;
    new bootstrap.Modal(document.getElementById('editPlayerModal')).show();
}
function resetPassword(userId, name) {
    document.getElementById('resetUserId').value = userId;
    document.getElementById('resetPlayerName').textContent = 'VĐV: ' + name;
    new bootstrap.Modal(document.getElementById('resetPwModal')).show();
}
function createAccount(playerId, name) {
    document.getElementById('createPlayerId').value = playerId;
    document.getElementById('createPlayerName').textContent = 'VĐV: ' + name;
    document.getElementById('createRoleSelect').value = 'player';
    document.getElementById('adminWarnCreate').classList.add('d-none');
    new bootstrap.Modal(document.getElementById('createAccModal')).show();
}
function showAdminWarn(id, val) {
    document.getElementById(id).classList.toggle('d-none', val !== 'admin');
}
</script>
</body>
</html>
