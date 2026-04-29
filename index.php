<?php
require_once 'config.php';

$pdo = DB::getInstance();
$currentDate = getCurrentDate();

// Thống kê tổng
$totalPlayers = $pdo->query("SELECT COUNT(*) FROM players WHERE status_player = 1")->fetchColumn();
$totalDays    = $pdo->query("SELECT COUNT(DISTINCT registration_date) FROM daily_registrations")->fetchColumn();

// Ngày gần nhất có đăng ký
$stmt = $pdo->prepare("
    SELECT registration_date as rdate,
           SUM(CASE WHEN status='attending' THEN 1 ELSE 0 END) as cnt
    FROM daily_registrations
    WHERE registration_date <= ?
    GROUP BY registration_date
    ORDER BY registration_date DESC LIMIT 1
");
$stmt->execute([$currentDate]);
$lastDay = $stmt->fetch();

// Đăng ký hôm nay
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM daily_registrations
    WHERE registration_date = ? AND status = 'attending'
");
$stmt->execute([$currentDate]);
$todayAttending = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM daily_registrations WHERE registration_date = ?");
$stmt->execute([$currentDate]);
$todayRegistered = $stmt->fetchColumn();
$todayNoReg = $totalPlayers - $todayRegistered;

// Top VĐV chuyên cần tháng này
$monthStart = date('Y-m-01');
$monthEnd   = date('Y-m-t');
$stmt = $pdo->prepare("
    SELECT p.name, p.is_special_player,
           COUNT(CASE WHEN dr.status='attending' THEN 1 END) as attending
    FROM players p
    LEFT JOIN daily_registrations dr ON dr.player_id = p.id
        AND dr.registration_date BETWEEN ? AND ?
    WHERE p.status_player = 1
    GROUP BY p.id, p.name, p.is_special_player
    ORDER BY attending DESC
    LIMIT 5
");
$stmt->execute([$monthStart, $monthEnd]);
$topAttendees = $stmt->fetchAll();

// Lịch sử 5 buổi gần nhất
$stmt = $pdo->prepare("
    SELECT 
        registration_date as rdate,
        SUM(CASE WHEN status='attending' THEN 1 ELSE 0 END) as attending,
        SUM(CASE WHEN status='absent'    THEN 1 ELSE 0 END) as absent
    FROM daily_registrations
    WHERE registration_date < ?
    GROUP BY registration_date
    ORDER BY registration_date DESC
    LIMIT 5
");
$stmt->execute([$currentDate]);
$recentDays = $stmt->fetchAll();

// Trạng thái đăng ký hôm nay của người dùng
$myReg = null;
if (isLoggedIn() && getCurrentPlayerId()) {
    $stmt = $pdo->prepare("
        SELECT status FROM daily_registrations
        WHERE registration_date = ? AND player_id = ?
    ");
    $stmt->execute([$currentDate, getCurrentPlayerId()]);
    $myReg = $stmt->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CLB Pickleball - Trang chủ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f0f7f0; font-family: 'Segoe UI', sans-serif; }
        .navbar { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%) !important; }
        .navbar-brand, .nav-link, .navbar-text { color: white !important; }
        .hero {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            color: white; padding: 60px 0 40px; text-align: center;
        }
        .hero h1 { font-size: 2.8rem; font-weight: 800; margin-bottom: 10px; }
        .hero p { font-size: 1.15rem; opacity: 0.9; }
        .hero-icon { font-size: 5rem; margin-bottom: 15px; display: block; }
        .card-custom { border-radius: 16px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); border: none; }
        .stat-card {
            border-radius: 16px; padding: 22px; text-align: center;
            color: white; transition: transform 0.2s;
        }
        .stat-card:hover { transform: translateY(-4px); }
        .stat-card .s-icon { font-size: 2.2rem; margin-bottom: 8px; }
        .stat-card .s-num  { font-size: 2.4rem; font-weight: 800; line-height: 1; }
        .stat-card .s-lbl  { font-size: 0.85rem; opacity: 0.88; margin-top: 4px; }
        .my-status-alert {
            border-radius: 14px; padding: 16px 20px; font-size: 1rem;
            font-weight: 600; display: flex; align-items: center; gap: 12px;
        }
        .action-card {
            border-radius: 14px; padding: 20px; background: white;
            border: 2px solid #e9ecef; text-decoration: none; color: inherit;
            transition: all 0.25s; display: block; text-align: center;
        }
        .action-card:hover { border-color: #11998e; transform: translateY(-3px); color: inherit;
            box-shadow: 0 8px 25px rgba(17,153,142,0.15); }
        .action-card .ac-icon { font-size: 2.4rem; margin-bottom: 8px; }
        .action-card .ac-title { font-weight: 700; font-size: 1rem; }
        .action-card .ac-desc { font-size: 0.8rem; color: #888; margin-top: 3px; }
        .recent-item {
            display: flex; align-items: center; padding: 10px 0;
            border-bottom: 1px solid #f0f0f0; gap: 12px;
        }
        .recent-item:last-child { border-bottom: none; }
        .top-player {
            display: flex; align-items: center; padding: 10px 14px;
            background: white; border-radius: 10px; margin-bottom: 8px;
            border: 1px solid #e9ecef; gap: 10px;
        }
        .section-title { font-weight: 700; font-size: 1.1rem; margin-bottom: 16px;
            display: flex; align-items: center; gap: 8px; }
        .login-prompt { background: linear-gradient(135deg, #f8f9fa, white);
            border-radius: 14px; padding: 25px; text-align: center; border: 2px dashed #dee2e6; }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php"><i class="fas fa-table-tennis-paddle-ball me-1"></i> CLB Pickleball</a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
            <span class="navbar-toggler-icon" style="filter:invert(1)"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link active" href="index.php"><i class="fas fa-home me-1"></i>Trang chủ</a></li>
                <?php if (isLoggedIn()): ?>
                <li class="nav-item"><a class="nav-link" href="register.php"><i class="fas fa-calendar-check me-1"></i>Đăng ký ra sân</a></li>
                <?php endif; ?>
                <li class="nav-item"><a class="nav-link" href="leaderboard.php"><i class="fas fa-trophy me-1"></i>Xếp hạng</a></li>
                <?php if (isAdmin()): ?>
                <li class="nav-item"><a class="nav-link" href="match_result.php"><i class="fas fa-clipboard-list me-1"></i>Quản lý buổi</a></li>
                <li class="nav-item"><a class="nav-link" href="players.php"><i class="fas fa-users me-1"></i>Quản lý VĐV</a></li>
                <?php endif; ?>
            </ul>
            <div class="d-flex align-items-center gap-2">
                <?php if (isLoggedIn()): ?>
                <span class="navbar-text small">
                    <i class="fas fa-user-circle me-1"></i><?= htmlspecialchars(getCurrentUserName()) ?>
                    <?php if (isAdmin()): ?><span class="badge bg-warning text-dark ms-1">Admin</span><?php endif; ?>
                </span>
                <a href="logout.php" class="btn btn-sm btn-outline-light">
                    <i class="fas fa-sign-out-alt me-1"></i>Đăng xuất
                </a>
                <?php else: ?>
                <a href="login.php" class="btn btn-sm btn-light fw-semibold" style="color:#11998e">
                    <i class="fas fa-sign-in-alt me-1"></i>Đăng nhập
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<!-- HERO -->
<div class="hero">
    <div class="container">
        <span class="hero-icon"><i class="fas fa-table-tennis-paddle-ball"></i></span>
        <h1>Pickleball Vĩnh Yên Champion</h1>
        <p>Hệ thống quản lý CLB Pickelball bán chuyên</p>
        <p class="opacity-75 mt-2">📅 <?= date('l, d/m/Y') ?></p>
    </div>
</div>

<div class="container py-4">

    <!-- My status alert (nếu đăng nhập) -->
    <?php if (isLoggedIn() && getCurrentPlayerId()): ?>
    <div class="my-status-alert mb-4 <?= $myReg === 'attending' ? 'bg-success text-white' : ($myReg === 'absent' ? 'bg-warning' : 'bg-danger text-white') ?>">
        <?php if ($myReg === 'attending'): ?>
            <i class="fas fa-check-circle fa-lg"></i>
            <div>Hôm nay bạn đã đăng ký <strong>ra sân</strong> ✅</div>
        <?php elseif ($myReg === 'absent'): ?>
            <i class="fas fa-times-circle fa-lg"></i>
            <div>Hôm nay bạn đăng ký <strong>không ra sân</strong> ❌</div>
        <?php else: ?>
            <i class="fas fa-exclamation-triangle fa-lg"></i>
            <div>
                <strong>Bạn chưa đăng ký hôm nay!</strong>
                <a href="register.php" class="text-white ms-2 fw-bold text-decoration-underline">Đăng ký ngay →</a>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- THỐNG KÊ -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="stat-card" style="background:linear-gradient(135deg,#11998e,#38ef7d)">
                <div class="s-icon">👥</div>
                <div class="s-num"><?= $totalPlayers ?></div>
                <div class="s-lbl">Thành viên</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-card" style="background:linear-gradient(135deg,#667eea,#764ba2)">
                <div class="s-icon">📅</div>
                <div class="s-num"><?= $totalDays ?></div>
                <div class="s-lbl">Buổi tổ chức</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-card" style="background:linear-gradient(135deg,#f093fb,#f5576c)">
                <div class="s-icon">✅</div>
                <div class="s-num"><?= $todayAttending ?></div>
                <div class="s-lbl">Ra sân hôm nay</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-card" style="background:linear-gradient(135deg,#4facfe,#00f2fe)">
                <div class="s-icon">⚠️</div>
                <div class="s-num"><?= $todayNoReg ?></div>
                <div class="s-lbl">Chưa đăng ký HN</div>
            </div>
        </div>
    </div>

    <!-- QUICK ACTIONS -->
    <div class="row g-3 mb-4">
        <?php if (isLoggedIn()): ?>
        <div class="col-6 col-md-3">
            <a href="register.php" class="action-card">
                <div class="ac-icon">📝</div>
                <div class="ac-title">Đăng ký ra sân</div>
                <div class="ac-desc">Đăng ký hôm nay</div>
            </a>
        </div>
        <?php else: ?>
        <div class="col-6 col-md-3">
            <a href="login.php" class="action-card" style="border-color:#11998e">
                <div class="ac-icon">🔑</div>
                <div class="ac-title">Đăng nhập</div>
                <div class="ac-desc">Để đăng ký ra sân</div>
            </a>
        </div>
        <?php endif; ?>

        <div class="col-6 col-md-3">
            <a href="leaderboard.php" class="action-card">
                <div class="ac-icon">🏆</div>
                <div class="ac-title">Bảng xếp hạng</div>
                <div class="ac-desc">Chuyên cần tháng này</div>
            </a>
        </div>

        <?php if (isAdmin()): ?>
        <div class="col-6 col-md-3">
            <a href="match_result.php" class="action-card">
                <div class="ac-icon">📋</div>
                <div class="ac-title">Quản lý buổi</div>
                <div class="ac-desc">Lịch sử & thống kê</div>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="players.php" class="action-card">
                <div class="ac-icon">👤</div>
                <div class="ac-title">Quản lý VĐV</div>
                <div class="ac-desc">Danh sách thành viên</div>
            </a>
        </div>
        <?php else: ?>
        <div class="col-6 col-md-3">
            <a href="register.php" class="action-card">
                <div class="ac-icon">📊</div>
                <div class="ac-title">Xem đăng ký</div>
                <div class="ac-desc">Ai ra sân hôm nay</div>
            </a>
        </div>
        <?php endif; ?>
    </div>

    <div class="row g-4">
        <!-- Top chuyên cần tháng -->
        <div class="col-lg-6">
            <div class="card card-custom">
                <div class="card-body p-4">
                    <div class="section-title">
                        <i class="fas fa-star text-warning"></i>
                        Top chuyên cần tháng <?= date('m/Y') ?>
                    </div>
                    <?php if (empty($topAttendees)): ?>
                        <p class="text-muted text-center small py-3">Chưa có dữ liệu</p>
                    <?php else: ?>
                        <?php foreach ($topAttendees as $idx => $p): ?>
                        <div class="top-player">
                            <span style="font-size:1.3rem">
                                <?= $idx === 0 ? '🥇' : ($idx === 1 ? '🥈' : ($idx === 2 ? '🥉' : '  ')) ?>
                            </span>
                            <span class="flex-grow-1 fw-semibold"><?= htmlspecialchars($p['name']) ?></span>
                            <?php if ($p['is_special_player']): ?>
                            <span class="badge bg-warning text-dark me-1" style="font-size:.68rem">⭐</span>
                            <?php endif; ?>
                            <span class="fw-bold text-success"><?= $p['attending'] ?> buổi</span>
                        </div>
                        <?php endforeach; ?>
                        <div class="text-end mt-2">
                            <a href="leaderboard.php" class="text-success small fw-semibold">
                                Xem đầy đủ →
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Lịch sử gần đây -->
        <div class="col-lg-6">
            <div class="card card-custom">
                <div class="card-body p-4">
                    <div class="section-title">
                        <i class="fas fa-history text-primary"></i>
                        5 buổi gần nhất
                    </div>
                    <?php if (empty($recentDays)): ?>
                        <p class="text-muted text-center small py-3">Chưa có lịch sử</p>
                    <?php else: ?>
                        <?php foreach ($recentDays as $d): ?>
                        <div class="recent-item">
                            <div>
                                <div class="fw-semibold"><?= date('d/m/Y (D)', strtotime($d['rdate'])) ?></div>
                            </div>
                            <div class="ms-auto d-flex gap-3 text-sm">
                                <span class="text-success">✅ <?= $d['attending'] ?></span>
                                <span class="text-warning">❌ <?= $d['absent'] ?></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php if (isAdmin()): ?>
                        <div class="text-end mt-2">
                            <a href="match_result.php" class="text-success small fw-semibold">
                                Quản lý buổi →
                            </a>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Login prompt nếu chưa đăng nhập -->
    <?php if (!isLoggedIn()): ?>
    <div class="login-prompt mt-4">
        <div class="fs-2 mb-2"><i class="fas fa-table-tennis-paddle-ball text-success"></i></div>
        <h5 class="fw-bold">Bạn là thành viên CLB?</h5>
        <p class="text-muted mb-3">Đăng nhập để đăng ký ra sân, xem lịch sử cá nhân và nhiều tính năng khác</p>
        <a href="login.php" class="btn btn-success px-4 fw-bold">
            <i class="fas fa-sign-in-alt me-2"></i>Đăng nhập ngay
        </a>
    </div>
    <?php endif; ?>

</div>

<?php include 'footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
