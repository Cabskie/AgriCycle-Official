CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) UNIQUE NOT NULL,
  backup_email VARCHAR(150) NULL,
  backup_email_verified TINYINT(1) NOT NULL DEFAULT 0,
  password VARCHAR(255) NOT NULL,
  phone VARCHAR(30), barangay VARCHAR(100), age TINYINT UNSIGNED, address VARCHAR(255), profile_picture VARCHAR(255), hide_phone TINYINT(1) DEFAULT 0, hide_address TINYINT(1) DEFAULT 0,
  bio TEXT, gender VARCHAR(80), farm_business TEXT, crop_waste_interests TEXT,
  hide_bio TINYINT(1) DEFAULT 0, hide_gender TINYINT(1) DEFAULT 0, hide_farm_business TINYINT(1) DEFAULT 0, hide_crop_waste_interests TINYINT(1) DEFAULT 0, hide_stats TINYINT(1) DEFAULT 0, hide_gallery TINYINT(1) DEFAULT 0,
  role ENUM('member','provider','requester','both','moderator','admin') DEFAULT 'member', status ENUM('pending','verified','rejected','suspended') DEFAULT 'pending', email_verified TINYINT(1) DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE listings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, provider_id INT UNSIGNED NOT NULL, title VARCHAR(150) NOT NULL, waste_type VARCHAR(100) NOT NULL, quantity VARCHAR(100) NOT NULL, price VARCHAR(100) DEFAULT 'Free', location VARCHAR(150) NOT NULL, reuse VARCHAR(255), description TEXT, image VARCHAR(255), status ENUM('pending','approved','rejected','hidden','removed') DEFAULT 'pending', availability_until DATE NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, listing_id INT UNSIGNED NOT NULL, requester_id INT UNSIGNED NOT NULL, quantity VARCHAR(100), message TEXT, status ENUM('pending','accepted','declined','completed','removed') DEFAULT 'pending', provider_completed TINYINT(1) DEFAULT 0, requester_completed TINYINT(1) DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE profile_gallery (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, image VARCHAR(255) NOT NULL, caption VARCHAR(255), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, title VARCHAR(150) NOT NULL, message TEXT NOT NULL, type VARCHAR(30) DEFAULT 'general', is_read TINYINT(1) DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, target_type ENUM('listing','request') NOT NULL, target_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, body TEXT, image VARCHAR(255), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, reporter_id INT UNSIGNED NOT NULL, reported_user_id INT UNSIGNED NOT NULL, target_type ENUM('listing','request','user') DEFAULT 'user', target_id INT UNSIGNED, reason ENUM('malicious_intent','spam','harassment','fraud','other') NOT NULL, details TEXT, status ENUM('pending','under_review','resolved','dismissed') DEFAULT 'pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE otp_codes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, code_hash VARCHAR(255) NOT NULL, channel ENUM('email') DEFAULT 'email', expires_at DATETIME NOT NULL, attempts TINYINT UNSIGNED DEFAULT 0, used TINYINT(1) DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE recovery_codes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  purpose VARCHAR(40) NOT NULL,
  target_email VARCHAR(150) NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  used TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_recovery_codes_user_purpose (user_id, purpose, used, created_at)
);
CREATE TABLE login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email_hash CHAR(64) NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_login_attempts_email_time (email_hash, attempted_at),
  INDEX idx_login_attempts_ip_time (ip_hash, attempted_at),
  INDEX idx_login_attempts_attempted_at (attempted_at)
);
CREATE TABLE camera_devices (
  user_id INT UNSIGNED PRIMARY KEY,
  token_hash CHAR(64) NOT NULL UNIQUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE camera_captures (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  image VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_camera_captures_user_created (user_id, created_at)
);
