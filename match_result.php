<?php
require_once 'config.php';
requireLogin();

$pdo = DB::getInstance();
$currentDate = getCurrentDate();

// Lấy ngày được chọn (mặc định hôm nay)
$selectedDate = $_GET['date'] ?? $currentDate;

// Lấy danh sách các ngày đã có hoạt động (có đăng ký) - phân trang
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = 10;
$offset  = ($page - 1) * $perPage;

$totalDays = $pdo->query("
    SELECT COUNT(DISTINCT registration_date) FROM daily_registrations
")->fetchColumn();
$totalPages = max(1, ceil($totalDays / $perPage));

$stmt = $pdo->prepare("
    SELECT 
        dr.registration_date as rdate,
        SUM(CASE WHEN dr.status IN ('attending_17','attending_19') THEN 1 ELSE 0 END) as attending_count,
        SUM(CASE WHEN dr.status = 'absent'    THEN 1 ELSE 0 END) as absent_count,
        COUNT(DISTINCT p.id) as registered_count,
        dm.status as match_status,
        dm.admin_locked,
        dm.notes,
        dm.id as match_id
    FROM daily_registrations dr
    JOIN players p ON dr.player_id = p.id AND p.status_player = 1
    LEFT JOIN daily_matches dm ON dm.match_date = dr.registration_date
    GROUP BY dr.registration_date, dm.status, dm.admin_locked, dm.notes, dm.id
    ORDER BY dr.registration_date DESC
    LIMIT ? OFFSET ?
");
$stmt->execute([$perPage, $offset]);
$daysList = $stmt->fetchAll();

// Tổng số VĐV đang hoạt động
$totalPlayers = $pdo->query("SELECT COUNT(*) FROM players WHERE status_player = 1")->fetchColumn();

// Lấy chi tiết ngày được chọn
$stmt = $pdo->prepare("
    SELECT 
        p.id, p.name, p.main_position, p.main_skill, p.is_special_player,
        dr.status as reg_status, dr.registered_at
    FROM players p
    LEFT JOIN daily_registrations dr ON dr.player_id = p.id AND dr.registration_date = ?
    WHERE p.status_player = 1
    ORDER BY dr.status DESC, dr.registered_at ASC, p.name ASC
");
$stmt->execute([$selectedDate]);
$dayPlayers = $stmt->fetchAll();

$dayAttending = array_filter($dayPlayers, fn($p) => in_array($p['reg_status'], ['attending_17','attending_19']));
$dayAtt17     = array_filter($dayPlayers, fn($p) => $p['reg_status'] === 'attending_17');
$dayAtt19     = array_filter($dayPlayers, fn($p) => $p['reg_status'] === 'attending_19');
$dayAbsent    = array_filter($dayPlayers, fn($p) => $p['reg_status'] === 'absent');
$dayNoReg     = array_filter($dayPlayers, fn($p) => $p['reg_status'] === null);

// Lấy thông tin match của ngày chọn
$stmt = $pdo->prepare("SELECT * FROM daily_matches WHERE match_date = ?");
$stmt->execute([$selectedDate]);
$selectedMatch = $stmt->fetch();

$isSelectedLocked = $selectedMatch && ($selectedMatch['admin_locked'] || 
    ($selectedDate <= $currentDate && strtotime($selectedDate . ' 16:00:00') < time()));
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý buổi tập - CLB Pickleball</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f0f7f0; font-family: 'Segoe UI', sans-serif; }
        .navbar { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%) !important; }
        .navbar-brand, .nav-link, .navbar-text { color: white !important; }
        .page-header { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%); color: white; padding: 25px 0; margin-bottom: 25px; }
        .card-custom { border-radius: 15px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); border: none; }
        .day-item {
            border-radius: 10px; padding: 12px 16px; cursor: pointer;
            border: 2px solid transparent; transition: all 0.2s;
            background: white; margin-bottom: 8px;
        }
        .day-item:hover { border-color: #11998e; }
        .day-item.selected { border-color: #11998e; background: #e8f5e9; }
        .day-item .day-date { font-weight: 700; font-size: 0.95rem; }
        .day-item .day-stats { font-size: 0.78rem; color: #666; }
        .status-pill {
            font-size: 0.72rem; font-weight: 600; padding: 3px 8px;
            border-radius: 20px; display: inline-block;
        }
        .pill-open   { background: #e8f5e9; color: #2e7d32; }
        .pill-locked { background: #fce4ec; color: #c62828; }
        .player-row {
            display: flex; align-items: center; padding: 10px 14px;
            background: white; border-radius: 10px; margin-bottom: 6px;
            border: 1px solid #e9ecef; gap: 10px; font-size: 0.88rem;
        }
        .player-row.attending { border-left: 4px solid #4caf50; }
        .player-row.absent    { border-left: 4px solid #ff9800; }
        .player-row.noreg     { border-left: 4px solid #bdbdbd; opacity: 0.65; }
        .stat-box {
            flex: 1; text-align: center; padding: 15px;
            border-radius: 12px; font-weight: 700;
        }
        .stat-box .num { font-size: 2rem; }
        .stat-box .lbl { font-size: 0.8rem; opacity: 0.85; }
        .section-hd { font-weight: 700; font-size: 0.85rem; text-transform: uppercase;
            letter-spacing: 0.5px; margin-bottom: 10px; display: flex; align-items: center; gap: 8px; }
        .badge-count { min-width: 24px; height: 24px; border-radius: 12px; display: inline-flex;
            align-items: center; justify-content: center; font-size: 0.75rem; padding: 0 6px; }
        .notes-box { background: #fff8e1; border: 2px solid #ffe082; border-radius: 10px; padding: 12px; }
        .admin-action-btn { border-radius: 8px; font-size: 0.85rem; }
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
                <?php if (isAdmin()): ?>
                <li class="nav-item"><a class="nav-link active" href="match_result.php"><i class="fas fa-clipboard-list me-1"></i>Quản lý buổi</a></li>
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

<div class="page-header">
    <div class="container">
        <h2 class="mb-1 fw-bold"><i class="fas fa-clipboard-list me-2"></i>Quản lý buổi tập</h2>
        <div class="opacity-90">Thống kê đăng ký ra sân theo từng ngày</div>
    </div>
</div>

<div class="container pb-5">
<div class="row g-4">

    <!-- LEFT: Danh sách ngày -->
    <div class="col-lg-4">
        <div class="card card-custom">
            <div class="card-body p-3">
                <div class="fw-bold mb-3 fs-6">
                    <i class="fas fa-calendar-alt me-2 text-success"></i>Lịch sử buổi tập
                </div>

                <?php if (empty($daysList)): ?>
                    <p class="text-muted text-center small py-3">Chưa có dữ liệu đăng ký</p>
                <?php else: ?>
                    <?php foreach ($daysList as $d): ?>
                    <?php
                        $isLock = $d['admin_locked'] || strtotime($d['rdate'] . ' 16:00:00') < time();
                        $noRegCount = $totalPlayers - $d['registered_count'];
                    ?>
                    <a href="?date=<?= $d['rdate'] ?>" class="text-decoration-none">
                        <div class="day-item <?= $selectedDate === $d['rdate'] ? 'selected' : '' ?>">
                            <div class="d-flex justify-content-between align-items-start">
                                <div class="day-date"><?= date('d/m/Y (D)', strtotime($d['rdate'])) ?></div>
                                <span class="status-pill <?= $isLock ? 'pill-locked' : 'pill-open' ?>">
                                    <?= $isLock ? '🔒 Đóng' : '🔓 Mở' ?>
                                </span>
                            </div>
                            <div class="day-stats mt-1">
                                ✅ <?= $d['attending_count'] ?> ra sân &nbsp;
                                ❌ <?= $d['absent_count'] ?> nghỉ &nbsp;
                                ⚠️ <?= $noRegCount ?> chưa đk
                            </div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                <?php endif; ?>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                <div class="d-flex justify-content-center gap-1 mt-3">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="?page=<?= $i ?>&date=<?= $selectedDate ?>"
                       class="btn btn-sm <?= $i === $page ? 'btn-success' : 'btn-outline-secondary' ?>">
                        <?= $i ?>
                    </a>
                    <?php endfor; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- RIGHT: Chi tiết ngày được chọn -->
    <div class="col-lg-8">
        <div class="card card-custom">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                    <div>
                        <h5 class="fw-bold mb-1">
                            📅 <?= date('l, d/m/Y', strtotime($selectedDate)) ?>
                        </h5>
                        <span class="status-pill <?= $isSelectedLocked ? 'pill-locked' : 'pill-open' ?>">
                            <?= $isSelectedLocked ? '🔒 Đã đóng' : '🔓 Đang mở' ?>
                        </span>
                    </div>
                    <?php if (isAdmin()): ?>
                    <div class="d-flex gap-2">
                        <button class="btn btn-warning admin-action-btn btn-sm" onclick="toggleLock('<?= $selectedDate ?>')">
                            <i class="fas fa-<?= ($selectedMatch['admin_locked'] ?? 0) ? 'lock-open' : 'lock' ?> me-1"></i>
                            <?= ($selectedMatch['admin_locked'] ?? 0) ? 'Mở đăng ký' : 'Khóa đăng ký' ?>
                        </button>
                        <button class="btn btn-outline-secondary admin-action-btn btn-sm" onclick="editNotes('<?= $selectedDate ?>', <?= json_encode($selectedMatch['notes'] ?? '') ?>)">
                            <i class="fas fa-sticky-note me-1"></i>Ghi chú
                        </button>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Ghi chú -->
                <?php if (!empty($selectedMatch['notes'])): ?>
                <div class="notes-box mb-4">
                    <i class="fas fa-sticky-note me-2 text-warning"></i>
                    <strong>Ghi chú Admin:</strong> <?= htmlspecialchars($selectedMatch['notes']) ?>
                </div>
                <?php endif; ?>

                <!-- Thống kê tổng -->
                <div class="d-flex gap-3 mb-4 flex-wrap">
                    <div class="stat-box" style="background:#e3f2fd; color:#1565c0">
                        <div class="num"><?= count($dayAtt17) ?></div>
                        <div class="lbl">🕔 17h</div>
                    </div>
                    <div class="stat-box" style="background:#e8f5e9; color:#2e7d32">
                        <div class="num"><?= count($dayAtt19) ?></div>
                        <div class="lbl">🕖 19h</div>
                    </div>
                    <div class="stat-box" style="background:#fff3e0; color:#e65100">
                        <div class="num"><?= count($dayAbsent) ?></div>
                        <div class="lbl">❌ Không ra sân</div>
                    </div>
                    <div class="stat-box" style="background:#fafafa; color:#757575">
                        <div class="num"><?= count($dayNoReg) ?></div>
                        <div class="lbl">⚠️ Chưa đăng ký</div>
                    </div>
                    <div class="stat-box" style="background:#e3f2fd; color:#1565c0">
                        <div class="num"><?= $totalPlayers ?></div>
                        <div class="lbl">👥 Tổng VĐV</div>
                    </div>
                </div>

                <!-- Ra sân 17h -->
                <div class="section-hd" style="color:#1565c0">
                    🕔 Ra sân 17:00
                    <span class="badge-count bg-primary text-white"><?= count($dayAtt17) ?></span>
                </div>
                <div class="mb-3">
                    <?php if (empty($dayAtt17)): ?>
                        <p class="text-muted small ps-2">Chưa có ai đăng ký ca 17h</p>
                    <?php else: ?>
                        <?php $i = 1; foreach ($dayAtt17 as $p): ?>
                        <div class="player-row attending" style="border-left-color:#1565c0">
                            <span class="text-muted fw-bold" style="min-width:22px;font-size:.8rem"><?= $i++ ?></span>
                            <span class="flex-grow-1 fw-semibold"><?= htmlspecialchars($p['name']) ?></span>
                            <span class="text-muted" style="font-size:.78rem"><?= date('H:i', strtotime($p['registered_at'])) ?></span>
                            <?php if ($p['is_special_player']): ?><span class="badge bg-warning text-dark" style="font-size:.68rem">⭐</span><?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <!-- Ra sân 19h -->
                <div class="section-hd" style="color:#2e7d32">
                    🕖 Ra sân 19:00
                    <span class="badge-count bg-success text-white"><?= count($dayAtt19) ?></span>
                </div>
                <div class="mb-4">
                    <?php if (empty($dayAtt19)): ?>
                        <p class="text-muted small ps-2">Chưa có ai đăng ký ca 19h</p>
                    <?php else: ?>
                        <?php $i = 1; foreach ($dayAtt19 as $p): ?>
                        <div class="player-row attending">
                            <span class="text-muted fw-bold" style="min-width:22px;font-size:.8rem"><?= $i++ ?></span>
                            <span class="flex-grow-1 fw-semibold"><?= htmlspecialchars($p['name']) ?></span>
                            <span class="text-muted" style="font-size:.78rem"><?= date('H:i', strtotime($p['registered_at'])) ?></span>
                            <?php if ($p['is_special_player']): ?><span class="badge bg-warning text-dark" style="font-size:.68rem">⭐</span><?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Danh sách KHÔNG RA SÂN -->
                <div class="section-hd" style="color:#e65100">
                    ❌ Không ra sân
                    <span class="badge-count bg-warning text-dark"><?= count($dayAbsent) ?></span>
                </div>
                <div class="mb-4">
                    <?php if (empty($dayAbsent)): ?>
                        <p class="text-muted small ps-2">Không có ai đăng ký nghỉ</p>
                    <?php else: ?>
                        <?php $i = 1; foreach ($dayAbsent as $p): ?>
                        <div class="player-row absent">
                            <span class="text-muted fw-bold" style="min-width:22px;font-size:.8rem"><?= $i++ ?></span>
                            <span class="flex-grow-1 fw-semibold"><?= htmlspecialchars($p['name']) ?></span>
                            <span class="text-muted" style="font-size:.78rem"><?= date('H:i', strtotime($p['registered_at'])) ?></span>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Danh sách CHƯA ĐĂNG KÝ -->
                <div class="section-hd" style="color:#757575">
                    ⚠️ Chưa đăng ký
                    <span class="badge-count bg-secondary text-white"><?= count($dayNoReg) ?></span>
                    <?php if (count($dayNoReg) > 0): ?>
                    <span class="text-danger fw-normal" style="font-size:.78rem">(phạt tinh thần trách nhiệm)</span>
                    <?php endif; ?>
                </div>
                <div>
                    <?php if (empty($dayNoReg)): ?>
                        <p class="text-success small ps-2 fw-semibold">
                            <i class="fas fa-check-circle me-1"></i>Tất cả VĐV đã đăng ký hôm nay! 🎉
                        </p>
                    <?php else: ?>
                        <?php $i = 1; foreach ($dayNoReg as $p): ?>
                        <div class="player-row noreg">
                            <span class="text-muted fw-bold" style="min-width:22px;font-size:.8rem"><?= $i++ ?></span>
                            <span class="flex-grow-1"><?= htmlspecialchars($p['name']) ?></span>
                            <span class="badge bg-danger" style="font-size:.7rem">Chưa đk</span>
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

<!-- Modal Ghi chú -->
<div class="modal fade" id="notesModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">📝 Ghi chú buổi tập</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <textarea id="notesText" class="form-control" rows="4" placeholder="Ghi chú cho buổi tập này..."></textarea>
            </div>
            <div class="modal-footer border-0">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                <button class="btn btn-success" onclick="saveNotes()">Lưu ghi chú</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
let currentNotesDate = '';

async function toggleLock(date) {
    if (!confirm('Thay đổi trạng thái khóa đăng ký cho ngày ' + date + '?')) return;
    const res = await fetch('api.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({action: 'admin_toggle_lock', date: date})
    });
    const data = await res.json();
    if (data.success) location.reload();
    else alert('Lỗi: ' + data.error);
}

function editNotes(date, currentNotes) {
    currentNotesDate = date;
    document.getElementById('notesText').value = currentNotes || '';
    new bootstrap.Modal(document.getElementById('notesModal')).show();
}

async function saveNotes() {
    const notes = document.getElementById('notesText').value;
    const res = await fetch('api.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({action: 'save_match_notes', date: currentNotesDate, notes: notes})
    });
    const data = await res.json();
    if (data.success) location.reload();
    else alert('Lỗi: ' + data.error);
}
</script>
</body>
</html>