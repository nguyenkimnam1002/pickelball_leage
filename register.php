<?php
require_once 'config.php';
requireLogin();

$pdo = DB::getInstance();
$currentDate = getCurrentDate();
$currentPlayerId = getCurrentPlayerId();

// Kiểm tra lock: tự động sau 16h HOẶC admin đã khóa thủ công
$autoLocked = getCurrentTime() >= LOCK_TIME && $currentDate === $currentDate;
$adminLocked = isAdminLocked($currentDate);
$isLocked = ($autoLocked || $adminLocked) && !isAdmin();

// Lấy danh sách tất cả VĐV đang hoạt động
$stmt = $pdo->query("SELECT * FROM players WHERE status_player = 1 ORDER BY name");
$allPlayers = $stmt->fetchAll();

// Lấy đăng ký hôm nay
$stmt = $pdo->prepare("
    SELECT dr.player_id, dr.status, dr.registered_at
    FROM daily_registrations dr
    WHERE dr.registration_date = ?
");
$stmt->execute([$currentDate]);
$todayRegs = [];
foreach ($stmt->fetchAll() as $row) {
    $todayRegs[$row['player_id']] = $row;
}

// Phân nhóm
$attending = array_filter($allPlayers, fn($p) => isset($todayRegs[$p['id']]) && $todayRegs[$p['id']]['status'] === 'attending');
$absent    = array_filter($allPlayers, fn($p) => isset($todayRegs[$p['id']]) && $todayRegs[$p['id']]['status'] === 'absent');
$noReg     = array_filter($allPlayers, fn($p) => !isset($todayRegs[$p['id']]));

// Xác định đăng ký hiện tại của người dùng đang đăng nhập
$myRegistration = $currentPlayerId ? ($todayRegs[$currentPlayerId] ?? null) : null;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng ký ra sân - CLB Pickleball</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f0f7f0; font-family: 'Segoe UI', sans-serif; }
        .navbar { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%) !important; }
        .navbar-brand, .nav-link, .navbar-text { color: white !important; }
        .nav-link:hover { opacity: 0.85; }
        .page-header {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            color: white; padding: 25px 0; margin-bottom: 25px;
        }
        .card-custom { border-radius: 15px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); border: none; }
        .status-banner {
            border-radius: 12px; padding: 14px 20px;
            font-weight: 600; font-size: 1rem;
            display: flex; align-items: center; gap: 10px;
        }
        .status-open   { background: #e8f5e9; color: #2e7d32; border: 2px solid #a5d6a7; }
        .status-locked { background: #fce4ec; color: #c62828; border: 2px solid #f48fb1; }

        /* Nút đăng ký to, dễ bấm trên mobile */
        .reg-btn-group { display: flex; gap: 12px; margin-top: 20px; }
        .reg-btn {
            flex: 1; padding: 16px 10px; border-radius: 14px;
            font-size: 1.1rem; font-weight: 600;
            border: 3px solid transparent; cursor: pointer;
            transition: all 0.25s; display: flex; flex-direction: column;
            align-items: center; gap: 6px;
        }
        .reg-btn .btn-icon { font-size: 1.8rem; }
        .reg-btn-attend {
            background: #e8f5e9; color: #2e7d32; border-color: #a5d6a7;
        }
        .reg-btn-attend:hover, .reg-btn-attend.active {
            background: #2e7d32; color: white; border-color: #2e7d32;
            transform: translateY(-3px); box-shadow: 0 8px 20px rgba(46,125,50,0.3);
        }
        .reg-btn-absent {
            background: #fff3e0; color: #e65100; border-color: #ffcc80;
        }
        .reg-btn-absent:hover, .reg-btn-absent.active {
            background: #e65100; color: white; border-color: #e65100;
            transform: translateY(-3px); box-shadow: 0 8px 20px rgba(230,81,0,0.3);
        }
        .reg-btn:disabled { opacity: 0.5; cursor: not-allowed; transform: none !important; }

        /* Danh sách VĐV */
        .player-list { display: flex; flex-direction: column; gap: 8px; }
        .player-item {
            background: white; border-radius: 10px; padding: 10px 14px;
            display: flex; align-items: center; gap: 10px;
            border: 1px solid #e9ecef; font-size: 0.9rem;
        }
        .player-item .num { font-weight: 700; color: #aaa; min-width: 22px; font-size: 0.8rem; }
        .player-item .pname { flex: 1; font-weight: 500; }
        .player-item .ptime { color: #aaa; font-size: 0.78rem; }
        .player-item.attending { border-left: 4px solid #4caf50; }
        .player-item.absent    { border-left: 4px solid #ff9800; }
        .player-item.noreg     { border-left: 4px solid #e0e0e0; opacity: 0.7; }

        .section-title {
            font-weight: 700; font-size: 0.9rem; letter-spacing: 0.5px;
            text-transform: uppercase; margin-bottom: 10px;
            display: flex; align-items: center; gap: 8px;
        }
        .count-badge {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 26px; height: 26px; border-radius: 13px;
            font-size: 0.8rem; font-weight: 700; padding: 0 6px;
        }
        .stat-card {
            border-radius: 12px; padding: 15px 20px; text-align: center;
            flex: 1;
        }
        .stat-card .stat-num { font-size: 1.8rem; font-weight: 700; }
        .stat-card .stat-label { font-size: 0.8rem; opacity: 0.8; }
        .my-status-box {
            border-radius: 14px; padding: 18px 20px; margin-bottom: 20px;
        }
        .admin-tools { background: #fff8e1; border: 2px solid #ffe082; border-radius: 12px; padding: 15px; }
    </style>
</head>
<body>

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php">🏸 CLB Pickleball</a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
            <span class="navbar-toggler-icon" style="filter:invert(1)"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link" href="index.php"><i class="fas fa-home me-1"></i>Trang chủ</a></li>
                <li class="nav-item"><a class="nav-link active" href="register.php"><i class="fas fa-calendar-check me-1"></i>Đăng ký</a></li>
                <li class="nav-item"><a class="nav-link" href="leaderboard.php"><i class="fas fa-trophy me-1"></i>Xếp hạng</a></li>
                <?php if (isAdmin()): ?>
                <li class="nav-item"><a class="nav-link" href="match_result.php"><i class="fas fa-clipboard-list me-1"></i>Quản lý buổi</a></li>
                <li class="nav-item"><a class="nav-link" href="players.php"><i class="fas fa-users me-1"></i>VĐV</a></li>
                <?php endif; ?>
            </ul>
            <div class="d-flex align-items-center gap-2">
                <span class="navbar-text small">
                    <i class="fas fa-user-circle me-1"></i><?= htmlspecialchars(getCurrentUserName()) ?>
                    <?php if (isAdmin()): ?><span class="badge bg-warning text-dark ms-1">Admin</span><?php endif; ?>
                </span>
                <a href="logout.php" class="btn btn-sm btn-outline-light">
                    <i class="fas fa-sign-out-alt me-1"></i>Đăng xuất
                </a>
            </div>
        </div>
    </div>
</nav>

<!-- PAGE HEADER -->
<div class="page-header">
    <div class="container">
        <h2 class="mb-1 fw-bold">
            <i class="fas fa-calendar-check me-2"></i>Đăng ký ra sân
        </h2>
        <div class="opacity-90">
            📅 <?= date('l, d/m/Y', strtotime($currentDate)) ?>
            — Hạn đăng ký: <strong>16:00 hôm nay</strong>
        </div>
    </div>
</div>

<div class="container pb-5">

    <!-- TRẠNG THÁI ĐĂNG KÝ -->
    <div class="status-banner <?= $isLocked ? 'status-locked' : 'status-open' ?> mb-4">
        <?php if ($isLocked): ?>
            <i class="fas fa-lock fa-lg"></i>
            <div>
                <div>Đăng ký đã đóng</div>
                <small class="fw-normal opacity-75">
                    <?= $adminLocked ? 'Admin đã khóa thủ công' : 'Đã qua 16:00 — tự động khóa' ?>
                </small>
            </div>
        <?php else: ?>
            <i class="fas fa-lock-open fa-lg"></i>
            <div>
                <div>Đang mở đăng ký</div>
                <small class="fw-normal opacity-75">Tự động đóng lúc 16:00 hôm nay</small>
            </div>
            <div class="ms-auto fw-normal" id="countdown" style="font-size:0.9rem"></div>
        <?php endif; ?>
    </div>

    <!-- THỐNG KÊ NHANH -->
    <div class="d-flex gap-3 mb-4 flex-wrap">
        <div class="stat-card" style="background:#e8f5e9; color:#2e7d32">
            <div class="stat-num"><?= count($attending) ?></div>
            <div class="stat-label">✅ Ra sân</div>
        </div>
        <div class="stat-card" style="background:#fff3e0; color:#e65100">
            <div class="stat-num"><?= count($absent) ?></div>
            <div class="stat-label">❌ Không ra sân</div>
        </div>
        <div class="stat-card" style="background:#f5f5f5; color:#757575">
            <div class="stat-num"><?= count($noReg) ?></div>
            <div class="stat-label">⚠️ Chưa đăng ký</div>
        </div>
    </div>

    <div class="row g-4">
        <!-- LEFT: Đăng ký của tôi -->
        <div class="col-lg-5">

            <?php if ($currentPlayerId): ?>
            <!-- KHUNG ĐĂNG KÝ CÁ NHÂN -->
            <div class="card card-custom mb-4">
                <div class="card-body p-4">
                    <h5 class="fw-bold mb-1">
                        <i class="fas fa-user-check me-2 text-success"></i>Đăng ký của tôi
                    </h5>
                    <p class="text-muted small mb-3">Xin chào, <strong><?= htmlspecialchars(getCurrentUserName()) ?></strong>!</p>

                    <!-- Trạng thái hiện tại -->
                    <?php if ($myRegistration): ?>
                    <div class="my-status-box <?= $myRegistration['status'] === 'attending' ? 'bg-success text-white' : 'bg-warning' ?>">
                        <div class="fw-bold fs-5 mb-1">
                            <?= $myRegistration['status'] === 'attending' ? '✅ Bạn đã đăng ký RA SÂN' : '❌ Bạn đã đăng ký KHÔNG RA SÂN' ?>
                        </div>
                        <small>Đăng ký lúc: <?= date('H:i', strtotime($myRegistration['registered_at'])) ?></small>
                    </div>
                    <?php else: ?>
                    <div class="my-status-box bg-light border-2 border" style="border-color:#dee2e6!important">
                        <div class="fw-bold text-secondary">⚠️ Bạn chưa đăng ký hôm nay</div>
                        <small class="text-danger">Nếu không đăng ký sẽ bị ghi nhận "Chưa đăng ký" và có thể bị phạt!</small>
                    </div>
                    <?php endif; ?>

                    <!-- Nút đăng ký -->
                    <?php if (!$isLocked): ?>
                    <div class="reg-btn-group">
                        <button class="reg-btn reg-btn-attend <?= ($myRegistration['status'] ?? '') === 'attending' ? 'active' : '' ?>"
                                onclick="submitRegistration('attending')" id="btnAttend">
                            <span class="btn-icon">✅</span>
                            <span>Ra sân</span>
                        </button>
                        <button class="reg-btn reg-btn-absent <?= ($myRegistration['status'] ?? '') === 'absent' ? 'active' : '' ?>"
                                onclick="submitRegistration('absent')" id="btnAbsent">
                            <span class="btn-icon">❌</span>
                            <span>Không ra sân</span>
                        </button>
                    </div>
                    <p class="text-muted small mt-2 mb-0 text-center">
                        <i class="fas fa-info-circle me-1"></i>Bạn có thể thay đổi đến 16:00 hôm nay
                    </p>
                    <?php else: ?>
                    <p class="text-center text-muted small mt-3 mb-0">
                        <i class="fas fa-lock me-1"></i>Đăng ký đã đóng, không thể thay đổi
                    </p>
                    <?php endif; ?>
                </div>
            </div>
            <?php else: ?>
            <div class="card card-custom mb-4">
                <div class="card-body p-4 text-center">
                    <div class="fs-2 mb-2">👤</div>
                    <p class="text-muted">Tài khoản của bạn chưa được liên kết với vận động viên.</p>
                    <p class="text-muted small">Liên hệ Admin để được thiết lập.</p>
                </div>
            </div>
            <?php endif; ?>

            <!-- ADMIN TOOLS -->
            <?php if (isAdmin()): ?>
            <div class="admin-tools mb-4">
                <div class="fw-bold mb-3"><i class="fas fa-tools me-2"></i>Công cụ Admin</div>
                <div class="d-flex gap-2 flex-wrap">
                    <button class="btn btn-sm btn-warning" onclick="adminToggleLock()">
                        <i class="fas fa-<?= $adminLocked ? 'lock-open' : 'lock' ?> me-1"></i>
                        <?= $adminLocked ? 'Mở đăng ký' : 'Khóa đăng ký' ?>
                    </button>
                    <a href="match_result.php" class="btn btn-sm btn-secondary">
                        <i class="fas fa-clipboard-list me-1"></i>Xem chi tiết ngày
                    </a>
                </div>
                <p class="small text-muted mt-2 mb-0">
                    Trạng thái: <?= $adminLocked ? '🔒 Admin đã khóa' : ($autoLocked ? '🔒 Tự động khóa (sau 16h)' : '🔓 Đang mở') ?>
                </p>
            </div>
            <?php endif; ?>
        </div>

        <!-- RIGHT: Danh sách đăng ký -->
        <div class="col-lg-7">
            <div class="card card-custom">
                <div class="card-body p-4">
                    <h5 class="fw-bold mb-4">
                        <i class="fas fa-list-check me-2 text-success"></i>Danh sách hôm nay
                    </h5>

                    <!-- RA SÂN -->
                    <div class="section-title" style="color:#2e7d32">
                        <span>✅ Ra sân</span>
                        <span class="count-badge bg-success text-white"><?= count($attending) ?></span>
                    </div>
                    <div class="player-list mb-4">
                        <?php if (empty($attending)): ?>
                            <div class="text-muted small ps-2">Chưa có ai đăng ký ra sân</div>
                        <?php else: ?>
                            <?php $i = 1; foreach ($attending as $p): ?>
                            <div class="player-item attending">
                                <span class="num"><?= $i++ ?></span>
                                <span class="pname"><?= htmlspecialchars($p['name']) ?></span>
                                <span class="ptime">
                                    <?= date('H:i', strtotime($todayRegs[$p['id']]['registered_at'])) ?>
                                </span>
                                <?php if ($p['id'] == $currentPlayerId): ?>
                                    <span class="badge bg-success ms-1" style="font-size:0.7rem">Bạn</span>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- KHÔNG RA SÂN -->
                    <div class="section-title" style="color:#e65100">
                        <span>❌ Không ra sân</span>
                        <span class="count-badge bg-warning text-dark"><?= count($absent) ?></span>
                    </div>
                    <div class="player-list mb-4">
                        <?php if (empty($absent)): ?>
                            <div class="text-muted small ps-2">Chưa có ai đăng ký nghỉ</div>
                        <?php else: ?>
                            <?php $i = 1; foreach ($absent as $p): ?>
                            <div class="player-item absent">
                                <span class="num"><?= $i++ ?></span>
                                <span class="pname"><?= htmlspecialchars($p['name']) ?></span>
                                <span class="ptime">
                                    <?= date('H:i', strtotime($todayRegs[$p['id']]['registered_at'])) ?>
                                </span>
                                <?php if ($p['id'] == $currentPlayerId): ?>
                                    <span class="badge bg-warning text-dark ms-1" style="font-size:0.7rem">Bạn</span>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- CHƯA ĐĂNG KÝ -->
                    <div class="section-title" style="color:#757575">
                        <span>⚠️ Chưa đăng ký</span>
                        <span class="count-badge bg-secondary text-white"><?= count($noReg) ?></span>
                        <?php if (count($noReg) > 0): ?>
                        <span class="text-danger small fw-normal">(sẽ bị ghi nhận phạt)</span>
                        <?php endif; ?>
                    </div>
                    <div class="player-list">
                        <?php if (empty($noReg)): ?>
                            <div class="text-success small ps-2 fw-semibold">
                                <i class="fas fa-check-circle me-1"></i>Tất cả đã đăng ký! 🎉
                            </div>
                        <?php else: ?>
                            <?php $i = 1; foreach ($noReg as $p): ?>
                            <div class="player-item noreg">
                                <span class="num"><?= $i++ ?></span>
                                <span class="pname"><?= htmlspecialchars($p['name']) ?></span>
                                <?php if ($p['id'] == $currentPlayerId): ?>
                                    <span class="badge bg-danger ms-1" style="font-size:0.7rem">Bạn!</span>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                </div>
            </div>
        </div>
    </div>

</div>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Đếm ngược đến 16:00
function updateCountdown() {
    const now = new Date();
    const lock = new Date();
    lock.setHours(16, 0, 0, 0);
    const diff = lock - now;
    if (diff <= 0) {
        const el = document.getElementById('countdown');
        if (el) el.textContent = '⏰ Đã qua 16:00';
        return;
    }
    const h = Math.floor(diff / 3600000);
    const m = Math.floor((diff % 3600000) / 60000);
    const s = Math.floor((diff % 60000) / 1000);
    const el = document.getElementById('countdown');
    if (el) el.textContent = `⏳ Còn ${h > 0 ? h + 'h ' : ''}${m}m ${s}s`;
}
setInterval(updateCountdown, 1000);
updateCountdown();

// Đăng ký
async function submitRegistration(status) {
    const btnAttend = document.getElementById('btnAttend');
    const btnAbsent = document.getElementById('btnAbsent');
    if (btnAttend) btnAttend.disabled = true;
    if (btnAbsent) btnAbsent.disabled = true;

    try {
        const res = await fetch('api.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                action: 'register_attendance',
                status: status,
                date: '<?= $currentDate ?>'
            })
        });
        const data = await res.json();
        if (data.success) {
            location.reload();
        } else {
            alert('Lỗi: ' + (data.error || 'Không xác định'));
            if (btnAttend) btnAttend.disabled = false;
            if (btnAbsent) btnAbsent.disabled = false;
        }
    } catch (e) {
        alert('Lỗi kết nối. Vui lòng thử lại.');
        if (btnAttend) btnAttend.disabled = false;
        if (btnAbsent) btnAbsent.disabled = false;
    }
}

// Admin toggle lock
async function adminToggleLock() {
    if (!confirm('Xác nhận thay đổi trạng thái khóa đăng ký?')) return;
    const res = await fetch('api.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({action: 'admin_toggle_lock', date: '<?= $currentDate ?>'})
    });
    const data = await res.json();
    if (data.success) location.reload();
    else alert('Lỗi: ' + data.error);
}
</script>
</body>
</html>
