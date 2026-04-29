<?php
require_once 'config.php';

// Nếu đã đăng nhập → về trang chủ
if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Vui lòng nhập đầy đủ tên đăng nhập và mật khẩu.';
    } else {
        $pdo = DB::getInstance();
        $stmt = $pdo->prepare("
            SELECT u.*, p.name as player_name 
            FROM users u 
            LEFT JOIN players p ON u.player_id = p.id 
            WHERE u.username = ? AND u.is_active = 1
        ");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['player_id'] = $user['player_id'];
            $_SESSION['user_name'] = $user['player_name'] ?? $user['username'];
            $_SESSION['username']  = $user['username'];

            // Cập nhật last_login
            $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);

            $redirect = $_GET['redirect'] ?? 'index.php';
            header("Location: $redirect");
            exit;
        } else {
            $error = 'Tên đăng nhập hoặc mật khẩu không đúng.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập - CLB Pickleball</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', sans-serif;
        }
        .login-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.2);
            padding: 40px;
            width: 100%;
            max-width: 420px;
        }
        .logo-area {
            text-align: center;
            margin-bottom: 30px;
        }
        .logo-icon {
            font-size: 3.5rem;
            display: block;
            margin-bottom: 10px;
        }
        .club-name {
            font-size: 1.5rem;
            font-weight: 700;
            color: #11998e;
        }
        .club-subtitle {
            color: #888;
            font-size: 0.9rem;
        }
        .form-control {
            border-radius: 10px;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            transition: all 0.3s;
        }
        .form-control:focus {
            border-color: #11998e;
            box-shadow: 0 0 0 0.2rem rgba(17,153,142,0.15);
        }
        .input-group-text {
            border-radius: 10px 0 0 10px;
            border: 2px solid #e9ecef;
            background: #f8f9fa;
            color: #11998e;
        }
        .btn-login {
            background: linear-gradient(135deg, #11998e, #38ef7d);
            border: none;
            border-radius: 10px;
            padding: 12px;
            font-weight: 600;
            font-size: 1rem;
            color: white;
            width: 100%;
            transition: all 0.3s;
        }
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(17,153,142,0.4);
            color: white;
        }
        .divider {
            text-align: center;
            color: #aaa;
            margin: 20px 0;
            position: relative;
        }
        .divider::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 1px;
            background: #e9ecef;
        }
        .divider span {
            background: white;
            padding: 0 15px;
            position: relative;
        }
        .guest-btn {
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 10px;
            color: #666;
            text-decoration: none;
            display: block;
            text-align: center;
            transition: all 0.3s;
        }
        .guest-btn:hover {
            border-color: #11998e;
            color: #11998e;
            background: #f0fffe;
        }
        .error-alert {
            border-radius: 10px;
            border: none;
            background: #fff3f3;
            color: #e74c3c;
            padding: 12px 15px;
        }
        .password-toggle {
            cursor: pointer;
            border: 2px solid #e9ecef;
            border-left: none;
            border-radius: 0 10px 10px 0;
            background: #f8f9fa;
            color: #888;
            transition: all 0.3s;
        }
        .password-toggle:hover { color: #11998e; }
        .default-hint {
            font-size: 0.78rem;
            color: #aaa;
            text-align: center;
            margin-top: 15px;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="logo-area">
            <span class="logo-icon">🏸</span>
            <div class="club-name">CLB Pickleball</div>
            <div class="club-subtitle">Hệ thống quản lý thành viên</div>
        </div>

        <?php if ($error): ?>
        <div class="error-alert mb-3">
            <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
        </div>
        <?php endif; ?>

        <form method="POST">
            <div class="mb-3">
                <label class="form-label fw-semibold text-secondary small">TÊN ĐĂNG NHẬP</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-user"></i></span>
                    <input type="text" name="username" class="form-control"
                           placeholder="Nhập tên đăng nhập..."
                           value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                           autocomplete="username" required>
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-semibold text-secondary small">MẬT KHẨU</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-lock"></i></span>
                    <input type="password" name="password" id="passwordInput" class="form-control"
                           placeholder="Nhập mật khẩu..."
                           autocomplete="current-password" required>
                    <button type="button" class="password-toggle btn" onclick="togglePassword()">
                        <i class="fas fa-eye" id="eyeIcon"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn-login">
                <i class="fas fa-sign-in-alt me-2"></i>Đăng nhập
            </button>
        </form>

        <div class="divider"><span>hoặc</span></div>

        <a href="index.php" class="guest-btn">
            <i class="fas fa-eye me-2"></i>Xem trang chủ (không đăng nhập)
        </a>

        <div class="default-hint">
            <i class="fas fa-info-circle me-1"></i>
            Liên hệ Admin để được cấp tài khoản
        </div>
    </div>

    <script>
    function togglePassword() {
        const input = document.getElementById('passwordInput');
        const icon = document.getElementById('eyeIcon');
        if (input.type === 'password') {
            input.type = 'text';
            icon.classList.replace('fa-eye', 'fa-eye-slash');
        } else {
            input.type = 'password';
            icon.classList.replace('fa-eye-slash', 'fa-eye');
        }
    }
    </script>
</body>
</html>
