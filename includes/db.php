<?php
$config = __DIR__ . '/config.php';
if (file_exists($config)) require_once $config;

try {
    if (defined('DB_DSN')) {
        $pdo = new PDO(DB_DSN, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } else {
        $pdo = new PDO('sqlite:' . dirname(__DIR__) . '/agricycle.sqlite');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }
} catch (Throwable $e) {
    error_log('AgriCycle database connection failed: ' . $e->getMessage());
    die('Database connection failed.');
}

$usingMysql = defined('DB_DSN') && str_starts_with(DB_DSN, 'mysql:');
if (!$usingMysql) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT UNIQUE NOT NULL, password TEXT NOT NULL, phone TEXT, barangay TEXT, role TEXT DEFAULT 'member', status TEXT DEFAULT 'pending', email_verified INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
    $userColumns=$pdo->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_ASSOC);
    if(!array_filter($userColumns,function($column){return $column['name']==='email_verified';})){$pdo->exec("ALTER TABLE users ADD COLUMN email_verified INTEGER DEFAULT 1");}
    $profileColumns=[
        'age'=>'INTEGER','address'=>'TEXT','profile_picture'=>'TEXT','hide_phone'=>'INTEGER DEFAULT 0','hide_address'=>'INTEGER DEFAULT 0',
        'backup_email'=>'TEXT','backup_email_verified'=>'INTEGER NOT NULL DEFAULT 0',
        'bio'=>'TEXT','gender'=>'TEXT','farm_business'=>'TEXT','crop_waste_interests'=>'TEXT',
        'hide_bio'=>'INTEGER DEFAULT 0','hide_gender'=>'INTEGER DEFAULT 0','hide_farm_business'=>'INTEGER DEFAULT 0',
        'hide_crop_waste_interests'=>'INTEGER DEFAULT 0','hide_stats'=>'INTEGER DEFAULT 0','hide_gallery'=>'INTEGER DEFAULT 0'
    ];
    $userColumns=$pdo->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_ASSOC);
    $existingColumns=[];
    foreach($userColumns as$column){$existingColumns[]=$column['name'];}
    foreach($profileColumns as$name=>$definition){if(!in_array($name,$existingColumns,true)){$pdo->exec("ALTER TABLE users ADD COLUMN $name $definition");}}
    $pdo->exec("CREATE TABLE IF NOT EXISTS listings (id INTEGER PRIMARY KEY AUTOINCREMENT, provider_id INTEGER NOT NULL, title TEXT NOT NULL, waste_type TEXT NOT NULL, quantity TEXT NOT NULL, price TEXT DEFAULT 'Free', location TEXT NOT NULL, reuse TEXT, description TEXT, image TEXT, status TEXT DEFAULT 'pending', availability_until TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
    $listingColumns=$pdo->query("PRAGMA table_info(listings)")->fetchAll(PDO::FETCH_ASSOC);
    if(!array_filter($listingColumns,function($column){return $column['name']==='availability_until';})){$pdo->exec("ALTER TABLE listings ADD COLUMN availability_until TEXT");}
    $pdo->exec("UPDATE listings SET availability_until=date('now','+30 days') WHERE availability_until IS NULL");
    $pdo->exec("CREATE TABLE IF NOT EXISTS requests (id INTEGER PRIMARY KEY AUTOINCREMENT, listing_id INTEGER NOT NULL, requester_id INTEGER NOT NULL, quantity TEXT, message TEXT, status TEXT DEFAULT 'pending', provider_completed INTEGER DEFAULT 0, requester_completed INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
    $requestColumns=$pdo->query("PRAGMA table_info(requests)")->fetchAll(PDO::FETCH_ASSOC);
    $existingRequestColumns=[];
    foreach($requestColumns as$column){$existingRequestColumns[]=$column['name'];}
    foreach(['provider_completed'=>'INTEGER DEFAULT 0','requester_completed'=>'INTEGER DEFAULT 0'] as$name=>$definition){if(!in_array($name,$existingRequestColumns,true)){$pdo->exec("ALTER TABLE requests ADD COLUMN $name $definition");}}
    $pdo->exec("CREATE TABLE IF NOT EXISTS profile_gallery (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, image TEXT NOT NULL, caption TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, title TEXT NOT NULL, message TEXT NOT NULL, type TEXT DEFAULT 'general', is_read INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS comments (id INTEGER PRIMARY KEY AUTOINCREMENT, target_type TEXT NOT NULL, target_id INTEGER NOT NULL, user_id INTEGER NOT NULL, body TEXT NOT NULL, image TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
    $commentColumns=$pdo->query("PRAGMA table_info(comments)")->fetchAll(PDO::FETCH_ASSOC);
    if(!array_filter($commentColumns,function($column){return $column['name']==='image';})){$pdo->exec("ALTER TABLE comments ADD COLUMN image TEXT");}
    $pdo->exec("CREATE TABLE IF NOT EXISTS reports (id INTEGER PRIMARY KEY AUTOINCREMENT, reporter_id INTEGER NOT NULL, reported_user_id INTEGER NOT NULL, target_type TEXT, target_id INTEGER, reason TEXT NOT NULL, details TEXT, status TEXT DEFAULT 'pending', created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS otp_codes (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, code_hash TEXT NOT NULL, channel TEXT NOT NULL DEFAULT 'email', expires_at TEXT NOT NULL, attempts INTEGER DEFAULT 0, used INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS recovery_codes (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, purpose TEXT NOT NULL, target_email TEXT NOT NULL, code_hash TEXT NOT NULL, expires_at TEXT NOT NULL, attempts INTEGER NOT NULL DEFAULT 0, used INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_recovery_codes_user_purpose ON recovery_codes(user_id,purpose,used,created_at)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, email_hash CHAR(64) NOT NULL, ip_hash CHAR(64) NOT NULL, attempted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_login_attempts_email_time ON login_attempts(email_hash, attempted_at)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_login_attempts_ip_time ON login_attempts(ip_hash, attempted_at)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_login_attempts_attempted_at ON login_attempts(attempted_at)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS camera_devices (user_id INTEGER PRIMARY KEY, token_hash CHAR(64) NOT NULL UNIQUE, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS camera_captures (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, image TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_camera_captures_user_created ON camera_captures(user_id, created_at)");
}else{
    $mysqlProfileColumns=[
        'bio'=>'TEXT NULL','gender'=>'VARCHAR(80) NULL','farm_business'=>'TEXT NULL','crop_waste_interests'=>'TEXT NULL',
        'backup_email'=>'VARCHAR(150) NULL','backup_email_verified'=>'TINYINT(1) NOT NULL DEFAULT 0',
        'hide_bio'=>'TINYINT(1) NOT NULL DEFAULT 0','hide_gender'=>'TINYINT(1) NOT NULL DEFAULT 0',
        'hide_farm_business'=>'TINYINT(1) NOT NULL DEFAULT 0','hide_crop_waste_interests'=>'TINYINT(1) NOT NULL DEFAULT 0',
        'hide_stats'=>'TINYINT(1) NOT NULL DEFAULT 0','hide_gallery'=>'TINYINT(1) NOT NULL DEFAULT 0'
    ];
    $columnExists=$pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    foreach($mysqlProfileColumns as$name=>$definition){
        $columnExists->execute(['users',$name]);
        if(!$columnExists->fetchColumn()){$pdo->exec("ALTER TABLE users ADD COLUMN $name $definition");}
    }
    foreach(['provider_completed','requester_completed'] as$name){
        $columnExists->execute(['requests',$name]);
        if(!$columnExists->fetchColumn()){$pdo->exec("ALTER TABLE requests ADD COLUMN $name TINYINT(1) NOT NULL DEFAULT 0");}
    }
    $columnExists->execute(['listings','availability_until']);
    if(!$columnExists->fetchColumn()){$pdo->exec("ALTER TABLE listings ADD COLUMN availability_until DATE NULL");}
    $pdo->exec("UPDATE listings SET availability_until=DATE_ADD(CURRENT_DATE, INTERVAL 30 DAY) WHERE availability_until IS NULL");
    $pdo->exec("CREATE TABLE IF NOT EXISTS profile_gallery (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, image VARCHAR(255) NOT NULL, caption VARCHAR(255), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS recovery_codes (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, purpose VARCHAR(40) NOT NULL, target_email VARCHAR(150) NOT NULL, code_hash VARCHAR(255) NOT NULL, expires_at DATETIME NOT NULL, attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, used TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_recovery_codes_user_purpose (user_id,purpose,used,created_at))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email_hash CHAR(64) NOT NULL, ip_hash CHAR(64) NOT NULL, attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_login_attempts_email_time (email_hash, attempted_at), INDEX idx_login_attempts_ip_time (ip_hash, attempted_at), INDEX idx_login_attempts_attempted_at (attempted_at))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS camera_devices (user_id INT UNSIGNED PRIMARY KEY, token_hash CHAR(64) NOT NULL UNIQUE, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS camera_captures (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, image VARCHAR(255) NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_camera_captures_user_created (user_id, created_at))");
    $otpHashColumn = $pdo->prepare("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='otp_codes' AND COLUMN_NAME='code_hash'");
    $otpHashColumn->execute();
    $otpHashLength = $otpHashColumn->fetchColumn();
    if ($otpHashLength !== false && (int)$otpHashLength < 255) {
        $pdo->exec("ALTER TABLE otp_codes MODIFY code_hash VARCHAR(255) NOT NULL");
    }
}

$isProduction = AGRICYCLE_ENV !== 'development';
if (!$isProduction && !$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn()) {
    $hash = password_hash('admin123', PASSWORD_DEFAULT);
    $pdo->prepare("INSERT INTO users(name,email,password,phone,barangay,role,status) VALUES(?,?,?,?,?,?,?)")
        ->execute(['Municipal Agricultural Officer','admin@agricycle.local',$hash,'0917 000 0000','Municipal Office','admin','verified']);
    $pdo->prepare("INSERT INTO users(name,email,password,phone,barangay,role,status) VALUES(?,?,?,?,?,?,?)")
        ->execute(['Maria Santos','moderator@agricycle.local',password_hash('mod123', PASSWORD_DEFAULT),'0917 111 2222','San Roque','moderator','verified']);
    $pdo->prepare("INSERT INTO users(name,email,password,phone,barangay,role,status) VALUES(?,?,?,?,?,?,?)")
        ->execute(['Juan dela Cruz','provider@agricycle.local',password_hash('user123', PASSWORD_DEFAULT),'0917 333 4444','San Roque','provider','verified']);
    $pdo->prepare("INSERT INTO users(name,email,password,phone,barangay,role,status) VALUES(?,?,?,?,?,?,?)")
        ->execute(['Ana Reyes','requester@agricycle.local',password_hash('user123', PASSWORD_DEFAULT),'0917 555 6666','San Vicente','requester','verified']);
}

$demoProviderId = $pdo->query("SELECT id FROM users WHERE email='provider@agricycle.local' AND role IN ('provider','both') LIMIT 1")->fetchColumn();
if (!$isProduction && $demoProviderId && !$pdo->query("SELECT COUNT(*) FROM listings")->fetchColumn()) {
    $stmt = $pdo->prepare("INSERT INTO listings(provider_id,title,waste_type,quantity,price,location,reuse,description,status,availability_until) VALUES(?,?,?,?,?,?,?,?,?,?)");
    $availabilityUntil=date('Y-m-d',strtotime('+30 days'));
    $stmt->execute([$demoProviderId,'Dried Rice Straw','Rice straw','120 kg','Free','Brgy. San Roque','Compost / Mulching','Clean, dry rice straw suitable for mulch and compost.','approved',$availabilityUntil]);
    $stmt->execute([$demoProviderId,'Fresh Corn Stalks','Corn stalk','80 pieces','₱200','Brgy. San Vicente','Animal feed','Recently harvested corn stalks; pickup near the market.','approved',$availabilityUntil]);
    $stmt->execute([$demoProviderId,'Clean Rice Hull','Rice husks','50 sacks','Free','Brgy. Salvacion','Gardening','Washed and sun-dried rice hull for garden beds.','approved',$availabilityUntil]);
}
