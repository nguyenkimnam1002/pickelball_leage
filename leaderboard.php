<?php
require_once 'config.php';

$pdo = DB::getInstance();

// Tháng được chọn (mặc định tháng hiện tại)
$currentMonth = $_GET['month'] ?? date('Y-m');
$period       = $_GET['period'] ?? 'month'; // month | all

// Danh sách tháng có dữ liệu (12 tháng năm hiện tại + năm trước nếu cần)
$availableMonths = [];
$currentYear = date('Y');
for ($i = 1; $i <= 12; $i++) {
    $availableMonths[] = sprintf('%04d-%02d', $currentYear, $i);
}
rsort($availableMonths);

// Tổng số ngày chơi trong kỳ (có ít nhất 1 VĐV đăng ký)
if ($period === 'month') {
    $monthStart = $currentMonth . '-01';
    $monthEnd   = date('Y-m-t', strtotime($monthStart));

    $totalDaysStmt = $pdo->prepare("
        SELECT COUNT(DISTINCT registration_date) 
        FROM daily_registrations 
        WHERE registration_date BETWEEN ? AND ?
    ");
    $totalDaysStmt->execute([$monthStart, $monthEnd]);
    $totalDays = $totalDaysStmt->fetchColumn();

    // Leaderboard tháng
    $stmt = $pdo->prepare("
        SELECT 
            p.id, p.name, p.main_position, p.is_special_player,
            COUNT(CASE WHEN dr.status = 'attending' THEN 1 END) as attending_count,
            COUNT(CASE WHEN dr.status = 'absent'    THEN 1 END) as absent_count,
            COUNT(CASE WHEN dr.status IS NULL AND dates.rdate IS NOT NULL THEN 1 END) as noreg_count
        FROM players p
        -- Cross join với các ngày có tổ chức trong tháng
        CROSS JOIN (
            SELECT DISTINCT registration_date as rdate
            FROM daily_registrations
            WHERE registration_date BETWEEN ? AND ?
        ) dates
        LEFT JOIN daily_registrations dr ON dr.player_id = p.id AND dr.registration_date = dates.rdate
        WHERE p.status_player = 1
        GROUP BY p.id, p.name, p.main_position, p.is_special_player
        ORDER BY attending_count DESC, absent_count ASC, noreg_count ASC, p.name ASC
    ");
    $stmt->execute([$monthStart, $monthEnd]);
} else {
    // Toàn thời gian
    $totalDaysStmt = $pdo->query("SELECT COUNT(DISTINCT registration_date) FROM daily_registrations");
    $totalDays = $totalDaysStmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT 
            p.id, p.name, p.main_position, p.is_special_player,
            COUNT(CASE WHEN dr.status = 'attending' THEN 1 END) as attending_count,
            COUNT(CASE WHEN dr.status = 'absent'    THEN 1 END) as absent_count,
            COUNT(CASE WHEN dr.status IS NULL AND dates.rdate IS NOT NULL THEN 1 END) as noreg_count
        FROM players p
        CROSS JOIN (
            SELECT DISTINCT registration_date as rdate FROM daily_registrations
        ) dates
        LEFT JOIN daily_registrations dr ON dr.player_id = p.id AND dr.registration_date = dates.rdate
        WHERE p.status_player = 1
        GROUP BY p.id, p.name, p.main_position, p.is_special_player
        ORDER BY attending_count DESC, absent_count ASC, noreg_count ASC, p.name ASC
    ");
    $stmt->execute([]);
}

$leaderboard = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bảng xếp hạng - CLB Pickleball</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f0f7f0; font-family: 'Segoe UI', sans-serif; }
        .navbar { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%) !important; }
        .navbar-brand, .nav-link, .navbar-text { color: white !important; }
        .page-header { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%); color: white; padding: 28px 0; margin-bottom: 28px; }
        .card-custom { border-radius: 15px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); border: none; }
        .filter-bar {
            background: white; border-radius: 14px; padding: 15px 20px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.06); margin-bottom: 20px;
            display: flex; gap: 12px; align-items: center; flex-wrap: wrap;
        }
        .filter-bar select, .filter-bar .btn { border-radius: 8px; }
        .lb-table { width: 100%; border-collapse: separate; border-spacing: 0 6px; }
        .lb-table thead th {
            background: #f8f9fa; padding: 10px 14px; font-size: 0.8rem;
            font-weight: 700; color: #666; text-transform: uppercase; letter-spacing: 0.4px;
            border: none;
        }
        .lb-table tbody tr {
            background: white; border-radius: 10px;
            transition: all 0.2s; cursor: default;
        }
        .lb-table tbody tr:hover { transform: translateX(3px); box-shadow: 0 4px 15px rgba(0,0,0,0.08); }
        .lb-table tbody td { padding: 12px 14px; border: none; vertical-align: middle; }
        .lb-table tbody tr td:first-child { border-radius: 10px 0 0 10px; }
        .lb-table tbody tr td:last-child  { border-radius: 0 10px 10px 0; }
        .rank-medal { font-size: 1.4rem; }
        .rank-num { font-weight: 700; color: #aaa; font-size: 0.95rem; }
        .player-name { font-weight: 600; font-size: 0.95rem; }
        .stat-val { font-size: 1.1rem; font-weight: 700; }
        .stat-attending { color: #2e7d32; }
        .stat-absent    { color: #e65100; }
        .stat-noreg     { color: #c62828; }
        .attendance-bar {
            height: 8px; border-radius: 4px; background: #e0e0e0; overflow: hidden;
            min-width: 80px;
        }
        .attendance-bar .fill { height: 100%; border-radius: 4px; background: #4caf50; }
        .top1 { background: linear-gradient(90deg, #fffde7, white) !important; }
        .top2 { background: linear-gradient(90deg, #f5f5f5, white) !important; }
        .top3 { background: linear-gradient(90deg, #fff3e0, white) !important; }
        .bottom-warning { background: linear-gradient(90deg, #fff5f5, white) !important; }
        .penalty-badge { font-size: 0.72rem; }
        .summary-bar {
            display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 20px;
        }
        .summary-pill {
            flex: 1; min-width: 120px; background: white; border-radius: 12px;
            padding: 14px 18px; text-align: center;
            box-shadow: 0 2px 12px rgba(0,0,0,0.06);
        }
        .summary-pill .s-num { font-size: 1.6rem; font-weight: 700; }
        .summary-pill .s-lbl { font-size: 0.8rem; color: #888; }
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
                <?php if (isLoggedIn()): ?>
                <li class="nav-item"><a class="nav-link" href="register.php"><i class="fas fa-calendar-check me-1"></i>Đăng ký</a></li>
                <?php endif; ?>
                <li class="nav-item"><a class="nav-link active" href="leaderboard.php"><i class="fas fa-trophy me-1"></i>Xếp hạng</a></li>
                <?php if (isAdmin()): ?>
                <li class="nav-item"><a class="nav-link" href="match_result.php"><i class="fas fa-clipboard-list me-1"></i>Quản lý buổi</a></li>
                <li class="nav-item"><a class="nav-link" href="players.php"><i class="fas fa-users me-1"></i>VĐV</a></li>
                <?php endif; ?>
            </ul>
            <div class="d-flex align-items-center gap-2">
                <?php if (isLoggedIn()): ?>
                <span class="navbar-text small"><i class="fas fa-user-circle me-1"></i><?= htmlspecialchars(getCurrentUserName()) ?></span>
                <a href="logout.php" class="btn btn-sm btn-outline-light"><i class="fas fa-sign-out-alt me-1"></i>Đăng xuất</a>
                <?php else: ?>
                <a href="login.php" class="btn btn-sm btn-light text-success fw-semibold"><i class="fas fa-sign-in-alt me-1"></i>Đăng nhập</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<div class="page-header">
    <div class="container">
        <h2 class="mb-1 fw-bold"><i class="fas fa-trophy me-2"></i>Bảng xếp hạng chuyên cần</h2>
        <div class="opacity-90">Thống kê tinh thần tập luyện của các thành viên CLB</div>
    </div>
</div>

<div class="container pb-5">

    <!-- Filter bar -->
    <div class="filter-bar">
        <span class="fw-semibold text-secondary small me-2">📊 Xem theo:</span>
        <a href="?period=all" class="btn btn-sm <?= $period === 'all' ? 'btn-success' : 'btn-outline-secondary' ?>">
            <i class="fas fa-infinity me-1"></i>Toàn thời gian
        </a>
        <a href="?period=month&month=<?= $currentMonth ?>" class="btn btn-sm <?= $period === 'month' ? 'btn-success' : 'btn-outline-secondary' ?>">
            <i class="fas fa-calendar me-1"></i>Theo tháng
        </a>
        <?php if ($period === 'month'): ?>
        <select class="form-select form-select-sm" style="max-width:160px"
                onchange="location.href='?period=month&month='+this.value">
            <?php foreach ($availableMonths as $m): ?>
            <option value="<?= $m ?>" <?= $m === $currentMonth ? 'selected' : '' ?>>
                Tháng <?= date('m/Y', strtotime($m . '-01')) ?>
            </option>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>
        <span class="ms-auto text-muted small">
            <i class="fas fa-calendar-check me-1"></i>
            <?= $totalDays ?> buổi trong kỳ
        </span>
    </div>

    <!-- Summary -->
    <?php
    $totalAttending = array_sum(array_column($leaderboard, 'attending_count'));
    $totalAbsent    = array_sum(array_column($leaderboard, 'absent_count'));
    $totalNoReg     = array_sum(array_column($leaderboard, 'noreg_count'));
    $noRegCount     = count(array_filter($leaderboard, fn($r) => $r['noreg_count'] > 0));
    ?>
    <div class="summary-bar">
        <div class="summary-pill">
            <div class="s-num" style="color:#2e7d32"><?= count($leaderboard) ?></div>
            <div class="s-lbl">👥 Thành viên</div>
        </div>
        <div class="summary-pill">
            <div class="s-num" style="color:#1565c0"><?= $totalDays ?></div>
            <div class="s-lbl">📅 Buổi tập</div>
        </div>
        <div class="summary-pill">
            <div class="s-num" style="color:#2e7d32"><?= $totalAttending ?></div>
            <div class="s-lbl">✅ Lượt ra sân</div>
        </div>
        <div class="summary-pill">
            <div class="s-num" style="color:#e65100"><?= $totalAbsent ?></div>
            <div class="s-lbl">❌ Lượt nghỉ</div>
        </div>
        <div class="summary-pill">
            <div class="s-num" style="color:#c62828"><?= $totalNoReg ?></div>
            <div class="s-lbl">⚠️ Lượt không đk</div>
        </div>
    </div>

    <!-- Table -->
    <div class="card card-custom">
        <div class="card-body p-3 p-md-4">

            <?php if (empty($leaderboard)): ?>
            <div class="text-center text-muted py-5">
                <div class="fs-1 mb-3">📋</div>
                <p>Chưa có dữ liệu đăng ký trong kỳ này</p>
            </div>
            <?php else: ?>

            <!-- Desktop table -->
            <div class="d-none d-md-block table-responsive">
                <table class="lb-table">
                    <thead>
                        <tr>
                            <th style="width:50px">Hạng</th>
                            <th>Thành viên</th>
                            <th class="text-center" style="width:80px">✅ Ra sân</th>
                            <th class="text-center" style="width:80px">❌ Nghỉ</th>
                            <th class="text-center" style="width:100px">⚠️ Không ĐK</th>
                            <th style="width:130px">Chuyên cần</th>
                            <th class="text-center" style="width:80px">Tỷ lệ</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($leaderboard as $idx => $row):
                        $rank = $idx + 1;
                        $rowClass = '';
                        if ($rank === 1) $rowClass = 'top1';
                        elseif ($rank === 2) $rowClass = 'top2';
                        elseif ($rank === 3) $rowClass = 'top3';
                        elseif ($row['noreg_count'] > 2) $rowClass = 'bottom-warning';

                        $rate = $totalDays > 0 ? round($row['attending_count'] / $totalDays * 100) : 0;
                    ?>
                    <tr class="<?= $rowClass ?>">
                        <td>
                            <?php if ($rank === 1): ?><span class="rank-medal">🥇</span>
                            <?php elseif ($rank === 2): ?><span class="rank-medal">🥈</span>
                            <?php elseif ($rank === 3): ?><span class="rank-medal">🥉</span>
                            <?php else: ?><span class="rank-num"><?= $rank ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="player-name"><?= htmlspecialchars($row['name']) ?></div>
                            <?php if ($row['is_special_player']): ?>
                            <span class="badge bg-warning text-dark" style="font-size:.68rem">⭐ Admin</span>
                            <?php endif; ?>
                            <?php if ($row['noreg_count'] > 0): ?>
                            <span class="badge bg-danger penalty-badge ms-1">⚠️ <?= $row['noreg_count'] ?>x không ĐK</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <span class="stat-val stat-attending"><?= $row['attending_count'] ?></span>
                        </td>
                        <td class="text-center">
                            <span class="stat-val stat-absent"><?= $row['absent_count'] ?></span>
                        </td>
                        <td class="text-center">
                            <span class="stat-val <?= $row['noreg_count'] > 0 ? 'stat-noreg' : 'text-muted' ?>">
                                <?= $row['noreg_count'] ?>
                            </span>
                        </td>
                        <td>
                            <div class="attendance-bar">
                                <div class="fill" style="width:<?= $rate ?>%"></div>
                            </div>
                        </td>
                        <td class="text-center">
                            <span class="fw-bold <?= $rate >= 80 ? 'text-success' : ($rate >= 50 ? 'text-warning' : 'text-danger') ?>">
                                <?= $rate ?>%
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile cards -->
            <div class="d-md-none">
                <?php foreach ($leaderboard as $idx => $row):
                    $rank = $idx + 1;
                    $rate = $totalDays > 0 ? round($row['attending_count'] / $totalDays * 100) : 0;
                    $bgClass = $rank <= 3 ? ['top1','top2','top3'][$rank-1] : ($row['noreg_count'] > 2 ? 'bottom-warning' : '');
                ?>
                <div class="player-row mb-2 <?= $bgClass ?>" style="border-radius:12px; padding:14px 16px; flex-wrap:wrap; gap:8px">
                    <div style="min-width:30px; font-size:1.2rem">
                        <?= $rank === 1 ? '🥇' : ($rank === 2 ? '🥈' : ($rank === 3 ? '🥉' : "<span class='text-muted fw-bold'>$rank</span>")) ?>
                    </div>
                    <div class="flex-grow-1">
                        <div class="fw-semibold"><?= htmlspecialchars($row['name']) ?></div>
                        <div style="font-size:.78rem; color:#666; margin-top:4px">
                            ✅ <?= $row['attending_count'] ?> &nbsp;
                            ❌ <?= $row['absent_count'] ?> &nbsp;
                            ⚠️ <span class="<?= $row['noreg_count'] > 0 ? 'text-danger fw-bold' : 'text-muted' ?>"><?= $row['noreg_count'] ?></span>
                        </div>
                    </div>
                    <div class="text-end">
                        <div class="fw-bold <?= $rate >= 80 ? 'text-success' : ($rate >= 50 ? 'text-warning' : 'text-danger') ?>">
                            <?= $rate ?>%
                        </div>
                        <div style="font-size:.72rem; color:#aaa">chuyên cần</div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Chú thích -->
            <div class="mt-4 p-3" style="background:#f8f9fa; border-radius:10px; font-size:.8rem; color:#666">
                <strong>Chú thích:</strong>
                ✅ Ra sân = Đăng ký tham dự &nbsp;|&nbsp;
                ❌ Nghỉ = Đăng ký không ra sân &nbsp;|&nbsp;
                ⚠️ Không ĐK = Chưa bấm đăng ký (có thể bị phạt) &nbsp;|&nbsp;
                Tỷ lệ = Ra sân / Tổng buổi
            </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
