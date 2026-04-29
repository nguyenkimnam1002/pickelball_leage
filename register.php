<?php
require_once 'config.php';
requireLogin();

$pdo = DB::getInstance();
$currentDate    = getCurrentDate();
$currentPlayerId = getCurrentPlayerId();

$autoLocked  = getCurrentTime() >= LOCK_TIME && $currentDate === getCurrentDate();
$adminLocked = isAdminLocked($currentDate);
$isLocked    = ($autoLocked || $adminLocked) && !isAdmin();

$allPlayers = $pdo->query("SELECT * FROM players WHERE status_player = 1 ORDER BY name")->fetchAll();

$stmt = $pdo->prepare("SELECT player_id, status, registered_at FROM daily_registrations WHERE registration_date = ?");
$stmt->execute([$currentDate]);
$todayRegs = [];
foreach ($stmt->fetchAll() as $row) {
    $todayRegs[$row['player_id']] = $row;
}

$attend17 = array_filter($allPlayers, fn($p) => ($todayRegs[$p['id']]['status'] ?? '') === 'attending_17');
$attend19 = array_filter($allPlayers, fn($p) => ($todayRegs[$p['id']]['status'] ?? '') === 'attending_19');
$absent   = array_filter($allPlayers, fn($p) => ($todayRegs[$p['id']]['status'] ?? '') === 'absent');
$noReg    = array_filter($allPlayers, fn($p) => !isset($todayRegs[$p['id']]));

$myReg    = $currentPlayerId ? ($todayRegs[$currentPlayerId] ?? null) : null;
$myStatus = $myReg['status'] ?? '';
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
        body{background:#f0f7f0;font-family:'Segoe UI',sans-serif}
        .navbar{background:linear-gradient(135deg,#11998e 0%,#38ef7d 100%)!important}
        .navbar-brand,.nav-link,.navbar-text{color:white!important}
        .page-header{background:linear-gradient(135deg,#11998e 0%,#38ef7d 100%);color:white;padding:25px 0;margin-bottom:25px}
        .status-banner{border-radius:12px;padding:14px 20px;font-weight:600;font-size:1rem;display:flex;align-items:center;gap:10px}
        .status-open{background:#e8f5e9;color:#2e7d32;border:2px solid #a5d6a7}
        .status-locked{background:#fce4ec;color:#c62828;border:2px solid #f48fb1}
        .reg-btn-group{display:flex;gap:10px;margin-top:18px}
        .reg-btn{flex:1;padding:14px 8px;border-radius:14px;font-size:.95rem;font-weight:600;border:3px solid transparent;cursor:pointer;transition:all .25s;display:flex;flex-direction:column;align-items:center;gap:5px;background:white}
        .reg-btn .btn-icon{font-size:1.5rem}
        .reg-btn .btn-time{font-size:.72rem;opacity:.8;font-weight:500}
        .reg-btn-17{color:#1565c0;border-color:#90caf9;background:#e3f2fd}
        .reg-btn-17:hover,.reg-btn-17.active{background:#1565c0;color:white;border-color:#1565c0;transform:translateY(-3px);box-shadow:0 8px 20px rgba(21,101,192,.35)}
        .reg-btn-19{color:#2e7d32;border-color:#a5d6a7;background:#e8f5e9}
        .reg-btn-19:hover,.reg-btn-19.active{background:#2e7d32;color:white;border-color:#2e7d32;transform:translateY(-3px);box-shadow:0 8px 20px rgba(46,125,50,.35)}
        .reg-btn-absent{color:#e65100;border-color:#ffcc80;background:#fff3e0}
        .reg-btn-absent:hover,.reg-btn-absent.active{background:#e65100;color:white;border-color:#e65100;transform:translateY(-3px);box-shadow:0 8px 20px rgba(230,81,0,.35)}
        .reg-btn:disabled{opacity:.45;cursor:not-allowed;transform:none!important;box-shadow:none!important}
        .my-status-box{border-radius:14px;padding:16px 20px;margin-bottom:18px}
        .my-status-17{background:#1565c0;color:white}
        .my-status-19{background:#2e7d32;color:white}
        .my-status-absent{background:#ff9800}
        .my-status-none{background:#f5f5f5;border:2px solid #dee2e6}
        .card-custom{border-radius:15px;box-shadow:0 4px 20px rgba(0,0,0,.08);border:none}
        .player-list{display:flex;flex-direction:column;gap:7px}
        .player-item{background:white;border-radius:10px;padding:9px 14px;display:flex;align-items:center;gap:10px;border:1px solid #e9ecef;font-size:.88rem}
        .player-item .num{font-weight:700;color:#bbb;min-width:20px;font-size:.78rem}
        .player-item .pname{flex:1;font-weight:500}
        .player-item .ptime{color:#aaa;font-size:.75rem}
        .player-item.att17{border-left:4px solid #1565c0}
        .player-item.att19{border-left:4px solid #4caf50}
        .player-item.absent{border-left:4px solid #ff9800}
        .player-item.noreg{border-left:4px solid #e0e0e0;opacity:.65}
        .section-title{font-weight:700;font-size:.85rem;letter-spacing:.4px;text-transform:uppercase;margin-bottom:9px;display:flex;align-items:center;gap:8px}
        .count-badge{display:inline-flex;align-items:center;justify-content:center;min-width:24px;height:24px;border-radius:12px;font-size:.75rem;font-weight:700;padding:0 5px}
        .stat-card{flex:1;text-align:center;padding:13px 10px;border-radius:12px}
        .stat-card .stat-num{font-size:1.7rem;font-weight:700}
        .stat-card .stat-lbl{font-size:.75rem;opacity:.85;margin-top:2px}
        .admin-tools{background:#fff8e1;border:2px solid #ffe082;border-radius:12px;padding:14px 16px}
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php">&#127944; CLB Pickleball</a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
            <span class="navbar-toggler-icon" style="filter:invert(1)"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link" href="index.php"><i class="fas fa-home me-1"></i>Trang ch&#7911;</a></li>
                <li class="nav-item"><a class="nav-link active" href="register.php"><i class="fas fa-calendar-check me-1"></i>&#272;&#259;ng k&#253;</a></li>
                <li class="nav-item"><a class="nav-link" href="leaderboard.php"><i class="fas fa-trophy me-1"></i>X&#7871;p h&#7841;ng</a></li>
                <?php if(isAdmin()): ?>
                <li class="nav-item"><a class="nav-link" href="match_result.php"><i class="fas fa-clipboard-list me-1"></i>Qu&#7843;n l&#253; bu&#7893;i</a></li>
                <li class="nav-item"><a class="nav-link" href="players.php"><i class="fas fa-users me-1"></i>V&#272;V</a></li>
                <?php endif; ?>
            </ul>
            <div class="d-flex align-items-center gap-2">
                <span class="navbar-text small"><i class="fas fa-user-circle me-1"></i><?php echo htmlspecialchars(getCurrentUserName()); ?><?php if(isAdmin()): ?><span class="badge bg-warning text-dark ms-1">Admin</span><?php endif; ?></span>
                <a href="logout.php" class="btn btn-sm btn-outline-light"><i class="fas fa-sign-out-alt me-1"></i>&#272;&#259;ng xu&#7845;t</a>
            </div>
        </div>
    </div>
</nav>
<div class="page-header">
    <div class="container">
        <h2 class="mb-1 fw-bold"><i class="fas fa-calendar-check me-2"></i>&#272;&#259;ng k&#253; ra s&#226;n</h2>
        <div class="opacity-90">&#128197; <?php echo date('l, d/m/Y', strtotime($currentDate)); ?> &mdash; H&#7841;n &#273;&#259;ng k&#253;: <strong>19:00 h&#244;m nay</strong></div>
    </div>
</div>
<div class="container pb-5">

<div class="status-banner <?php echo $isLocked?'status-locked':'status-open'; ?> mb-4">
    <?php if($isLocked): ?>
        <i class="fas fa-lock fa-lg"></i>
        <div><div>&#272;&#259;ng k&#253; &#273;&#227; &#273;&#243;ng</div><small class="fw-normal opacity-75"><?php echo $adminLocked?'Admin &#273;&#227; kh&#243;a th&#7911; c&#244;ng':'&#272;&#227; qua 19:00 &mdash; t&#7921; &#273;&#7897;ng kh&#243;a'; ?></small></div>
    <?php else: ?>
        <i class="fas fa-lock-open fa-lg"></i>
        <div><div>&#272;ang m&#7903; &#273;&#259;ng k&#253;</div><small class="fw-normal opacity-75">T&#7921; &#273;&#7897;ng &#273;&#243;ng l&#250;c 19:00 h&#244;m nay</small></div>
        <div class="ms-auto fw-normal" id="countdown" style="font-size:.88rem"></div>
    <?php endif; ?>
</div>

<div class="d-flex gap-2 mb-4 flex-wrap">
    <div class="stat-card" style="background:#e3f2fd;color:#1565c0"><div class="stat-num"><?php echo count($attend17); ?></div><div class="stat-lbl">&#128340; Ra s&#226;n 17h</div></div>
    <div class="stat-card" style="background:#e8f5e9;color:#2e7d32"><div class="stat-num"><?php echo count($attend19); ?></div><div class="stat-lbl">&#128342; Ra s&#226;n 19h</div></div>
    <div class="stat-card" style="background:#fff3e0;color:#e65100"><div class="stat-num"><?php echo count($absent); ?></div><div class="stat-lbl">&#10060; Kh&#244;ng ra s&#226;n</div></div>
    <div class="stat-card" style="background:#f5f5f5;color:#757575"><div class="stat-num"><?php echo count($noReg); ?></div><div class="stat-lbl">&#9888;&#65039; Ch&#432;a &#273;&#259;ng k&#253;</div></div>
</div>

<div class="row g-4">
<div class="col-lg-5">

<?php if($currentPlayerId): ?>
<div class="card card-custom mb-4">
<div class="card-body p-4">
<h5 class="fw-bold mb-1"><i class="fas fa-user-check me-2 text-success"></i>&#272;&#259;ng k&#253; c&#7911;a t&#244;i</h5>
<p class="text-muted small mb-3">Xin ch&#224;o, <strong><?php echo htmlspecialchars(getCurrentUserName()); ?></strong>!</p>
<?php if($myStatus==='attending_17'): ?>
<div class="my-status-box my-status-17"><div class="fw-bold fs-6 mb-1">&#128340; B&#7841;n &#273;&#227; &#273;&#259;ng k&#253; RA S&#194;N 17H</div><small>&#272;&#259;ng k&#253; l&#250;c: <?php echo date('H:i',strtotime($myReg['registered_at'])); ?></small></div>
<?php elseif($myStatus==='attending_19'): ?>
<div class="my-status-box my-status-19"><div class="fw-bold fs-6 mb-1">&#128342; B&#7841;n &#273;&#227; &#273;&#259;ng k&#253; RA S&#194;N 19H</div><small>&#272;&#259;ng k&#253; l&#250;c: <?php echo date('H:i',strtotime($myReg['registered_at'])); ?></small></div>
<?php elseif($myStatus==='absent'): ?>
<div class="my-status-box my-status-absent"><div class="fw-bold fs-6 mb-1">&#10060; B&#7841;n &#273;&#227; &#273;&#259;ng k&#253; KH&#212;NG RA S&#194;N</div><small>&#272;&#259;ng k&#253; l&#250;c: <?php echo date('H:i',strtotime($myReg['registered_at'])); ?></small></div>
<?php else: ?>
<div class="my-status-box my-status-none"><div class="fw-bold text-secondary">&#9888;&#65039; B&#7841;n ch&#432;a &#273;&#259;ng k&#253; h&#244;m nay</div><small class="text-danger">Kh&#244;ng &#273;&#259;ng k&#253; s&#7869; b&#7883; ghi nh&#7853;n v&#224; c&#243; th&#7875; b&#7883; ph&#7841;t!</small></div>
<?php endif; ?>
<?php if(!$isLocked): ?>
<div class="reg-btn-group">
    <button class="reg-btn reg-btn-17 <?php echo $myStatus==='attending_17'?'active':''; ?>" onclick="submitRegistration('attending_17')" id="btn17">
        <span class="btn-icon">&#128340;</span><span>Ra s&#226;n</span><span class="btn-time">17:00</span>
    </button>
    <button class="reg-btn reg-btn-19 <?php echo $myStatus==='attending_19'?'active':''; ?>" onclick="submitRegistration('attending_19')" id="btn19">
        <span class="btn-icon">&#128342;</span><span>Ra s&#226;n</span><span class="btn-time">19:00</span>
    </button>
    <button class="reg-btn reg-btn-absent <?php echo $myStatus==='absent'?'active':''; ?>" onclick="submitRegistration('absent')" id="btnAbsent">
        <span class="btn-icon">&#10060;</span><span>Kh&#244;ng</span><span class="btn-time">ra s&#226;n</span>
    </button>
</div>
<p class="text-muted small mt-2 mb-0 text-center"><i class="fas fa-info-circle me-1"></i>C&#243; th&#7875; thay &#273;&#7893;i &#273;&#7871;n 19:00 h&#244;m nay</p>
<?php else: ?>
<p class="text-center text-muted small mt-3 mb-0"><i class="fas fa-lock me-1"></i>&#272;&#259;ng k&#253; &#273;&#227; &#273;&#243;ng, kh&#244;ng th&#7875; thay &#273;&#7893;i</p>
<?php endif; ?>
</div>
</div>
<?php else: ?>
<div class="card card-custom mb-4"><div class="card-body p-4 text-center"><div class="fs-2 mb-2">&#128100;</div><p class="text-muted">T&#224;i kho&#7843;n ch&#432;a li&#234;n k&#7871;t V&#272;V. Li&#234;n h&#7879; Admin.</p></div></div>
<?php endif; ?>

<?php if(isAdmin()): ?>
<div class="admin-tools mb-4">
    <div class="fw-bold mb-3"><i class="fas fa-tools me-2"></i>C&#244;ng c&#7909; Admin</div>
    <div class="d-flex gap-2 flex-wrap">
        <button class="btn btn-sm btn-warning" onclick="adminToggleLock()">
            <i class="fas fa-<?php echo $adminLocked?'lock-open':'lock'; ?> me-1"></i>
            <?php echo $adminLocked?'M&#7903; &#273;&#259;ng k&#253;':'Kh&#243;a &#273;&#259;ng k&#253;'; ?>
        </button>
        <a href="match_result.php" class="btn btn-sm btn-secondary"><i class="fas fa-clipboard-list me-1"></i>Xem chi ti&#7871;t ng&#224;y</a>
    </div>
    <p class="small text-muted mt-2 mb-0"><?php echo $adminLocked?'&#128274; Admin &#273;&#227; kh&#243;a':($autoLocked?'&#128274; T&#7921; &#273;&#7897;ng kh&#243;a (sau 19h)':'&#128275; &#272;ang m&#7903;'); ?></p>
</div>
<?php endif; ?>
</div>

<div class="col-lg-7">
<div class="card card-custom">
<div class="card-body p-4">
<h5 class="fw-bold mb-4"><i class="fas fa-list-check me-2 text-success"></i>Danh s&#225;ch h&#244;m nay</h5>

<!-- RA SAN 17H -->
<div class="section-title" style="color:#1565c0">&#128340; Ra s&#226;n 17:00 <span class="count-badge bg-primary text-white"><?php echo count($attend17); ?></span></div>
<div class="player-list mb-4">
<?php if(empty($attend17)): ?><div class="text-muted small ps-2">Ch&#432;a c&#243; ai &#273;&#259;ng k&#253; ca 17h</div>
<?php else: $i=1; foreach($attend17 as $p): ?>
<div class="player-item att17">
    <span class="num"><?php echo $i++; ?></span>
    <span class="pname"><?php echo htmlspecialchars($p['name']); ?></span>
    <span class="ptime"><?php echo date('H:i',strtotime($todayRegs[$p['id']]['registered_at'])); ?></span>
    <?php if($p['id']==$currentPlayerId): ?><span class="badge bg-primary ms-1" style="font-size:.65rem">B&#7841;n</span><?php endif; ?>
</div>
<?php endforeach; endif; ?>
</div>

<!-- RA SAN 19H -->
<div class="section-title" style="color:#2e7d32">&#128342; Ra s&#226;n 19:00 <span class="count-badge bg-success text-white"><?php echo count($attend19); ?></span></div>
<div class="player-list mb-4">
<?php if(empty($attend19)): ?><div class="text-muted small ps-2">Ch&#432;a c&#243; ai &#273;&#259;ng k&#253; ca 19h</div>
<?php else: $i=1; foreach($attend19 as $p): ?>
<div class="player-item att19">
    <span class="num"><?php echo $i++; ?></span>
    <span class="pname"><?php echo htmlspecialchars($p['name']); ?></span>
    <span class="ptime"><?php echo date('H:i',strtotime($todayRegs[$p['id']]['registered_at'])); ?></span>
    <?php if($p['id']==$currentPlayerId): ?><span class="badge bg-success ms-1" style="font-size:.65rem">B&#7841;n</span><?php endif; ?>
</div>
<?php endforeach; endif; ?>
</div>

<!-- KHONG RA SAN -->
<div class="section-title" style="color:#e65100">&#10060; Kh&#244;ng ra s&#226;n <span class="count-badge bg-warning text-dark"><?php echo count($absent); ?></span></div>
<div class="player-list mb-4">
<?php if(empty($absent)): ?><div class="text-muted small ps-2">Kh&#244;ng c&#243; ai &#273;&#259;ng k&#253; ngh&#7881;</div>
<?php else: $i=1; foreach($absent as $p): ?>
<div class="player-item absent">
    <span class="num"><?php echo $i++; ?></span>
    <span class="pname"><?php echo htmlspecialchars($p['name']); ?></span>
    <span class="ptime"><?php echo date('H:i',strtotime($todayRegs[$p['id']]['registered_at'])); ?></span>
    <?php if($p['id']==$currentPlayerId): ?><span class="badge bg-warning text-dark ms-1" style="font-size:.65rem">B&#7841;n</span><?php endif; ?>
</div>
<?php endforeach; endif; ?>
</div>

<!-- CHUA DANG KY -->
<div class="section-title" style="color:#757575">&#9888;&#65039; Ch&#432;a &#273;&#259;ng k&#253; <span class="count-badge bg-secondary text-white"><?php echo count($noReg); ?></span><?php if(count($noReg)>0): ?><span class="text-danger small fw-normal">(c&#243; th&#7875; b&#7883; ph&#7841;t)</span><?php endif; ?></div>
<div class="player-list">
<?php if(empty($noReg)): ?><div class="text-success small ps-2 fw-semibold"><i class="fas fa-check-circle me-1"></i>T&#7845;t c&#7843; &#273;&#227; &#273;&#259;ng k&#253;! &#127881;</div>
<?php else: $i=1; foreach($noReg as $p): ?>
<div class="player-item noreg">
    <span class="num"><?php echo $i++; ?></span>
    <span class="pname"><?php echo htmlspecialchars($p['name']); ?></span>
    <?php if($p['id']==$currentPlayerId): ?><span class="badge bg-danger ms-1" style="font-size:.65rem">B&#7841;n!</span><?php endif; ?>
</div>
<?php endforeach; endif; ?>
</div>

</div></div>
</div></div>
</div>
<?php include 'footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function updateCountdown(){
    const now=new Date(),lock=new Date();
    lock.setHours(19,0,0,0);
    const diff=lock-now,el=document.getElementById('countdown');
    if(!el)return;
    if(diff<=0){el.textContent='Đã qua 19:00';return;}
    const h=Math.floor(diff/3600000),m=Math.floor((diff%3600000)/60000),s=Math.floor((diff%60000)/1000);
    el.textContent='⏳ Còn '+(h>0?h+'h ':'')+m+'m '+s+'s';
}
setInterval(updateCountdown,1000);updateCountdown();

async function submitRegistration(status){
    ['btn17','btn19','btnAbsent'].forEach(id=>{const b=document.getElementById(id);if(b)b.disabled=true;});
    try{
        const res=await fetch('api.php',{method:'POST',headers:{'Content-Type':'application/json'},
            body:JSON.stringify({action:'register_attendance',status:status,date:'<?php echo $currentDate; ?>'})});
        const data=await res.json();
        if(data.success)location.reload();
        else{alert('Lỗi: '+(data.error||'Không xác định'));['btn17','btn19','btnAbsent'].forEach(id=>{const b=document.getElementById(id);if(b)b.disabled=false;});}
    }catch(e){alert('Lỗi kết nối.');['btn17','btn19','btnAbsent'].forEach(id=>{const b=document.getElementById(id);if(b)b.disabled=false;});}
}
async function adminToggleLock(){
    if(!confirm('Thay đổi trạng thái khóa?'))return;
    const res=await fetch('api.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'admin_toggle_lock',date:'<?php echo $currentDate; ?>'})});
    const data=await res.json();
    if(data.success)location.reload();else alert('Lỗi: '+data.error);
}
</script>
</body></html>