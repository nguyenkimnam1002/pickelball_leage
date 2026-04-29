-- ============================================================
-- DATABASE: pickleball_club
-- Quản lý CLB Pickleball - Schema mới
-- ============================================================

-- CREATE DATABASE IF NOT EXISTS pickleball_club CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- USE pickleball_club;

-- ============================================================
-- 1. Bảng vận động viên (giữ cấu trúc gốc, đơn giản hóa)
-- ============================================================
CREATE TABLE players (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    main_position ENUM('Thủ môn', 'Trung vệ', 'Hậu vệ cánh', 'Tiền vệ', 'Tiền đạo') NOT NULL DEFAULT 'Tiền vệ',
    secondary_position ENUM('Thủ môn', 'Trung vệ', 'Hậu vệ cánh', 'Tiền vệ', 'Tiền đạo'),
    main_skill ENUM('Tốt', 'Khá', 'Trung bình') NOT NULL DEFAULT 'Khá',
    secondary_skill ENUM('Tốt', 'Khá', 'Trung bình'),
    is_special_player TINYINT(1) DEFAULT 0,
    status_player TINYINT(1) DEFAULT 1 COMMENT '1=Hoạt động, 0=Đã xóa',
    total_points DECIMAL(8,2) DEFAULT 0.00,
    total_matches INT DEFAULT 0,
    total_wins INT DEFAULT 0,
    total_draws INT DEFAULT 0,
    total_goals INT DEFAULT 0,
    total_assists INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    INDEX idx_status_player (status_player)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 2. Bảng tài khoản người dùng (MỚI)
-- ============================================================
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_id INT NULL COMMENT 'Liên kết với vận động viên, NULL nếu là admin không có VĐV',
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'player') DEFAULT 'player',
    is_active TINYINT(1) DEFAULT 1,
    last_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE SET NULL,
    INDEX idx_username (username),
    INDEX idx_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 3. Bảng đăng ký ra sân hàng ngày (CẬP NHẬT - thêm trạng thái)
-- ============================================================
CREATE TABLE daily_registrations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    registration_date DATE NOT NULL,
    player_id INT NOT NULL,
    status ENUM('attending', 'absent') NOT NULL DEFAULT 'attending'
        COMMENT 'attending=Ra sân, absent=Không ra sân',
    registered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    UNIQUE KEY unique_player_date (registration_date, player_id),
    INDEX idx_date (registration_date),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 4. Bảng quản lý buổi tập / ngày chơi (CẬP NHẬT - đơn giản)
-- ============================================================
CREATE TABLE daily_matches (
    id INT AUTO_INCREMENT PRIMARY KEY,
    match_date DATE NOT NULL UNIQUE,
    team_a_formation JSON,
    team_b_formation JSON,
    team_a_score INT DEFAULT NULL,
    team_b_score INT DEFAULT NULL,
    status ENUM('scheduled', 'locked', 'completed') DEFAULT 'scheduled',
    admin_locked TINYINT(1) DEFAULT 0 COMMENT 'Admin đã khóa thủ công',
    locked_at TIMESTAMP NULL,
    completed_at TIMESTAMP NULL,
    notes TEXT NULL COMMENT 'Ghi chú của admin cho ngày này',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 5. Bảng tham gia trận đấu (giữ nguyên)
-- ============================================================
CREATE TABLE match_participants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    match_id INT NOT NULL,
    player_id INT NOT NULL,
    team ENUM('A', 'B') NOT NULL,
    assigned_position ENUM('Thủ môn', 'Trung vệ', 'Hậu vệ cánh', 'Tiền vệ', 'Tiền đạo') NOT NULL,
    position_type ENUM('Sở trường', 'Sở đoản', 'Không quen') NOT NULL,
    skill_level ENUM('Tốt', 'Khá', 'Trung bình') NOT NULL,
    goals INT DEFAULT 0,
    assists INT DEFAULT 0,
    points_earned DECIMAL(5,2) DEFAULT 0.00,
    FOREIGN KEY (match_id) REFERENCES daily_matches(id) ON DELETE CASCADE,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    UNIQUE KEY unique_player_match (match_id, player_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 6. Bảng thống kê tổng hợp (giữ nguyên)
-- ============================================================
CREATE TABLE player_stats (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_id INT NOT NULL,
    month DATE NOT NULL,
    matches_played INT DEFAULT 0,
    absences INT DEFAULT 0 COMMENT 'Số buổi đăng ký không ra sân',
    no_registration INT DEFAULT 0 COMMENT 'Số buổi không đăng ký',
    wins INT DEFAULT 0,
    goals INT DEFAULT 0,
    assists INT DEFAULT 0,
    points DECIMAL(8,2) DEFAULT 0.00,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    UNIQUE KEY unique_player_month (player_id, month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 7. Cấu hình hệ thống
-- ============================================================
CREATE TABLE system_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    config_key VARCHAR(50) NOT NULL UNIQUE,
    config_value TEXT NOT NULL,
    description TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- DỮ LIỆU MẪU
-- ============================================================

-- Cấu hình hệ thống
INSERT INTO system_config (config_key, config_value, description) VALUES
('lock_time', '16:00:00', 'Thời gian tự động khóa đăng ký hàng ngày (16:00)'),
('club_name', 'CLB Pickleball', 'Tên câu lạc bộ'),
('play_days', 'Monday,Wednesday,Friday', 'Các ngày tập trong tuần'),
('min_players', '4', 'Số VĐV tối thiểu để tổ chức buổi tập'),
('points_win', '3', 'Điểm thưởng khi thắng'),
('points_draw', '1', 'Điểm hòa'),
('points_lose', '0', 'Điểm thua');

-- Vận động viên mẫu (giữ danh sách cũ)
INSERT INTO players (name, main_position, secondary_position, main_skill, secondary_skill) VALUES
('Nguyễn Văn Nam', 'Hậu vệ cánh', 'Tiền vệ', 'Tốt', 'Khá'),
('Nguyễn Văn Tuấn', 'Trung vệ', 'Hậu vệ cánh', 'Tốt', 'Khá'),
('Đào Văn Đăng', 'Tiền đạo', 'Hậu vệ cánh', 'Khá', 'Trung bình'),
('Đàm Minh Thư', 'Hậu vệ cánh', 'Tiền đạo', 'Khá', 'Khá'),
('Hà Văn Nam', 'Trung vệ', 'Hậu vệ cánh', 'Tốt', 'Khá'),
('Đỗ Minh Hoàng', 'Hậu vệ cánh', 'Thủ môn', 'Khá', 'Trung bình'),
('Nguyễn Anh Việt', 'Tiền đạo', 'Hậu vệ cánh', 'Tốt', 'Trung bình'),
('Lê Hoàng Minh', 'Trung vệ', 'Hậu vệ cánh', 'Khá', 'Khá'),
('Nguyễn Xuân Trường', 'Hậu vệ cánh', 'Tiền đạo', 'Khá', 'Khá'),
('Chu Văn Trường', 'Tiền vệ', 'Hậu vệ cánh', 'Tốt', 'Khá'),
('Trần Anh', 'Hậu vệ cánh', 'Tiền đạo', 'Khá', 'Khá'),
('Ngô Quyền', 'Thủ môn', 'Tiền vệ', 'Khá', 'Khá'),
('Trần Quyền', 'Tiền vệ', 'Trung vệ', 'Tốt', 'Khá'),
('Văn Đăng Tuấn', 'Tiền vệ', 'Hậu vệ cánh', 'Tốt', 'Khá'),
('Nguyễn Văn Linh', 'Tiền vệ', 'Hậu vệ cánh', 'Tốt', 'Khá'),
('Trần Minh Tú', 'Hậu vệ cánh', 'Thủ môn', 'Khá', 'Trung bình'),
('Đỗ Văn Tính', 'Tiền đạo', 'Tiền vệ', 'Tốt', 'Khá'),
('Hoàng Văn Hồng', 'Hậu vệ cánh', 'Tiền đạo', 'Khá', 'Khá'),
('Hoàng Văn Chung', 'Trung vệ', 'Hậu vệ cánh', 'Tốt', 'Khá'),
('Nguyễn Quang Tuấn', 'Thủ môn', 'Hậu vệ cánh', 'Tốt', 'Khá');

-- Tài khoản admin mặc định (password: admin123)
INSERT INTO users (player_id, username, password_hash, role) VALUES
(NULL, 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');

-- Tài khoản VĐV (password mặc định: pickleball + id, ví dụ: pickleball1)
-- Sẽ được tạo tự động qua trang quản lý VĐV
-- Hoặc chạy stored procedure bên dưới:

-- Tạo user cho từng VĐV với mật khẩu mặc định là "pb" + id
-- Admin cần chạy lệnh này sau khi tạo xong danh sách VĐV:
-- INSERT INTO users (player_id, username, password_hash, role)
-- SELECT id, LOWER(REPLACE(name, ' ', '.')), '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'player'
-- FROM players WHERE status_player = 1;
-- (password hash trên = 'password' - admin cần đổi sau)
ALTER TABLE daily_registrations 
  MODIFY COLUMN status ENUM('attending_17','attending_19','absent') 
  NOT NULL DEFAULT 'attending_17';
UPDATE daily_registrations SET status='attending_17' WHERE status='attending';