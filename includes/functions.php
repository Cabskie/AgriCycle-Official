<?php
$requestIsHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
$secureCookies = getenv('AGRICYCLE_SECURE_COOKIES') === '1' || $requestIsHttps;
if (getenv('AGRICYCLE_FORCE_HTTPS') === '1' && !$requestIsHttps) {
  http_response_code(400);
  exit('HTTPS is required.');
}
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
session_set_cookie_params([
  'lifetime' => 0,
  'path' => '/',
  'secure' => $secureCookies,
  'httponly' => true,
  'samesite' => 'Lax',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
  session_start();
}
if (!empty($_SESSION['user'])) {
  if (isset($_SESSION['_last_activity']) && time() - (int)$_SESSION['_last_activity'] > 1800) {
    $_SESSION = [];
    session_regenerate_id(true);
  } else {
    $_SESSION['_last_activity'] = time();
  }
}
function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function barangayOptions(): array {
  return [
    'Ada','Amanluran','Arado','Atipolo','Balud','Bangon','Bantagan','Baras','Binolo','Binongto-an',
    'Bislig','Buntay','Cabalagnan','Cabarasan Guti','Cabonga-an','Cabuynan','Cahumayhumayan','Calogcog',
    'Calsadahay','Camire','Canbalisara','Canramos','Catigbian','Catmon','Cogon','Guindag-an','Guingawan',
    'Hilagpad','Kiling','Lapay','Licod','Limbuhan Daku','Limbuhan Guti','Linao','Magay','Maghulod',
    'Malaguicay','Maribi','Mohon','Pago','Pasil','Pikas','Buntay (Poblacion)','Canramos (Poblacion)',
    'Licod (Poblacion)','San Miguel (Poblacion)','Salvador','San Isidro','San Roque (Poblacion)',
    'San Victor','Santa Cruz','Santa Elena','Santo Niño (Poblacion)','Solano',
    'San Roque','San Vicente','Salvacion',
  ];
}
function currentUser(){ return $_SESSION['user'] ?? null; }
function csrfToken(){
  if(empty($_SESSION['_csrf_token'])||!is_string($_SESSION['_csrf_token'])){
    $_SESSION['_csrf_token']=bin2hex(random_bytes(32));
  }
  return $_SESSION['_csrf_token'];
}
function csrfField(){ return '<input type="hidden" name="_csrf_token" value="'.h(csrfToken()).'">'; }
function rotateCsrfToken(){ $_SESSION['_csrf_token']=bin2hex(random_bytes(32)); }
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
  $submittedToken=$_POST['_csrf_token']??'';
  if(!is_string($submittedToken)||!isset($_SESSION['_csrf_token'])||!is_string($_SESSION['_csrf_token'])||!hash_equals($_SESSION['_csrf_token'],$submittedToken)){
    http_response_code(403);
    exit('The form security token is invalid or expired. Refresh the page and try again.');
  }
}
function regenerateSession(){ if (session_status() === PHP_SESSION_ACTIVE) { session_regenerate_id(true); } }
function requireLogin(){
  if (!currentUser()) { header('Location: login.php'); exit; }
  global $pdo;
  if (!isset($pdo) || !($pdo instanceof PDO)) { throw new RuntimeException('Database is unavailable for account authorization'); }
  $stmt = $pdo->prepare('SELECT * FROM users WHERE id=?');
  $stmt->execute([(int)currentUser()['id']]);
  $account = $stmt->fetch(PDO::FETCH_ASSOC);
  if (!$account || ($account['status'] ?? '') === 'suspended') {
    $_SESSION = [];
    session_regenerate_id(true);
    if ($account && ($account['status'] ?? '') === 'suspended') { flash('error', 'This account has been suspended. Contact a barangay moderator.'); }
    header('Location: login.php');
    exit;
  }
  unset($account['password']);
  $_SESSION['user'] = $account;
}
function requireRole(array $roles){ requireLogin(); if (!in_array(currentUser()['role'],$roles,true)) { http_response_code(403); exit('Access denied'); } }
function requireVerified(){ requireLogin(); if ((currentUser()['status'] ?? '') !== 'verified') { header('Location: verification.php'); exit; } }
function isProvider(){ $role=currentUser()['role']??''; return in_array($role,['provider','both','admin','moderator'],true); }
function isRequester(){ $role=currentUser()['role']??''; return in_array($role,['requester','both','admin','moderator'],true); }
function grantActivityRole($pdo,$userId,$activity){
  $st=$pdo->prepare('SELECT role FROM users WHERE id=?');$st->execute([(int)$userId]);$role=$st->fetchColumn()?:'member';
  if(in_array($role,['moderator','admin'],true)) return $role;
  $activityRole=$activity==='provider'?'provider':'requester';
  $newRole=$role==='member'?$activityRole:($role=== 'provider'&&$activityRole=== 'requester'?'both':($role=== 'requester'&&$activityRole=== 'provider'?'both':$role));
  if($newRole!==$role){$pdo->prepare('UPDATE users SET role=? WHERE id=?')->execute([$newRole,(int)$userId]);if(!empty($_SESSION['user'])){$_SESSION['user']['role']=$newRole;}}
  return $newRole;
}
function notify($pdo,$userId,$title,$message,$type='general'){ $stmt=$pdo->prepare('INSERT INTO notifications(user_id,title,message,type,is_read) VALUES(?,?,?,?,0)'); $stmt->execute([(int)$userId,$title,$message,$type]); }
function flash($key,$value=null){ if ($value !== null) { $_SESSION['flash'][$key]=$value; return; } $v=$_SESSION['flash'][$key]??null; unset($_SESSION['flash'][$key]); return $v; }
function normalizeEmail($email){
  $email=strtolower(trim((string)$email));
  if(!str_contains($email,'@')) return $email;
  [$local,$domain]=explode('@',$email,2);
  if(in_array($domain,['gmail.com','googlemail.com'],true)){
    $local=explode('+',$local,2)[0];
    $local=str_replace('.','',$local);
    $domain='gmail.com';
  }
  return $local.'@'.$domain;
}
function normalizePhone($phone){
  $digits=preg_replace('/\D+/', '', (string)$phone);
  if(str_starts_with($digits,'63')&&strlen($digits)===12){
    $digits='0'.substr($digits,2);
  }elseif(str_starts_with($digits,'9')&&strlen($digits)===10){
    $digits='0'.$digits;
  }
  return $digits;
}
function findIncompleteRegistrationId(PDO $pdo,string $email,string $phone): ?int {
  $existingUsers=$pdo->query('SELECT id,email,phone,role,status,email_verified FROM users')->fetchAll(PDO::FETCH_ASSOC);
  $matches=[];
  foreach($existingUsers as$registeredUser){
    if(normalizeEmail($registeredUser['email'])!==$email&&normalizePhone($registeredUser['phone'])!==$phone) continue;
    if($registeredUser['role']!=='member'||$registeredUser['status']!=='pending'||(int)$registeredUser['email_verified']!==0){
      throw new RuntimeException('The email address or phone number is already registered.');
    }
    $matches[]=(int)$registeredUser['id'];
  }
  if(count($matches)>1){
    throw new RuntimeException('More than one incomplete registration matches these details.');
  }
  return $matches[0]??null;
}
function emailUsedByAnotherAccount(PDO $pdo,string $email,?int $excludeUserId=null): bool {
  $users=$pdo->query('SELECT id,email,backup_email FROM users')->fetchAll(PDO::FETCH_ASSOC);
  foreach($users as$user){
    if($excludeUserId!==null&&(int)$user['id']===$excludeUserId) continue;
    if(normalizeEmail($user['email'])===$email||(!empty($user['backup_email'])&&normalizeEmail($user['backup_email'])===$email)) return true;
  }
  return false;
}
function findUserByEmail(PDO $pdo,string $email,bool $backupOnly=false): ?array {
  $users=$pdo->query('SELECT id,name,email,backup_email,backup_email_verified,status,email_verified FROM users')->fetchAll(PDO::FETCH_ASSOC);
  foreach($users as$user){
    if($backupOnly){
      if(!empty($user['backup_email'])&&(int)$user['backup_email_verified']===1&&normalizeEmail($user['backup_email'])===$email) return $user;
    }elseif(normalizeEmail($user['email'])===$email){
      return $user;
    }
  }
  return null;
}
function createRecoveryCode(PDO $pdo,int $userId,string $purpose,string $targetEmail): string {
  $now=time();
  $recent=$pdo->prepare('SELECT COUNT(*) FROM recovery_codes WHERE user_id=? AND purpose=? AND created_at>=?');
  $recent->execute([$userId,$purpose,date('Y-m-d H:i:s',$now-3600)]);
  if((int)$recent->fetchColumn()>=5) throw new RuntimeException('PIN request limit reached. Please try again later.');
  $last=$pdo->prepare('SELECT created_at FROM recovery_codes WHERE user_id=? AND purpose=? ORDER BY id DESC LIMIT 1');
  $last->execute([$userId,$purpose]);
  $lastIssued=$last->fetchColumn();
  if($lastIssued&&strtotime($lastIssued)>$now-60) throw new RuntimeException('Please wait at least 60 seconds before requesting another PIN.');
  $pdo->prepare('UPDATE recovery_codes SET used=1 WHERE user_id=? AND purpose=? AND used=0')->execute([$userId,$purpose]);
  $pin=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
  $pdo->prepare('INSERT INTO recovery_codes(user_id,purpose,target_email,code_hash,expires_at,attempts,used,created_at) VALUES(?,?,?,?,?,0,0,?)')
    ->execute([$userId,$purpose,$targetEmail,password_hash($pin,PASSWORD_DEFAULT),date('Y-m-d H:i:s',$now+600),date('Y-m-d H:i:s',$now)]);
  return $pin;
}
function consumeRecoveryCode(PDO $pdo,int $userId,string $purpose,string $pin): ?array {
  $stmt=$pdo->prepare('SELECT * FROM recovery_codes WHERE user_id=? AND purpose=? AND used=0 ORDER BY id DESC LIMIT 1');
  $stmt->execute([$userId,$purpose]);
  $code=$stmt->fetch(PDO::FETCH_ASSOC);
  if(!$code||strtotime($code['expires_at'])<time()||(int)$code['attempts']>=5) return null;
  if(preg_match('/^\d{6}$/D',$pin)!==1||!password_verify($pin,$code['code_hash'])){
    $pdo->prepare('UPDATE recovery_codes SET attempts=attempts+1 WHERE id=?')->execute([$code['id']]);
    return null;
  }
  $pdo->prepare('UPDATE recovery_codes SET used=1 WHERE id=? AND used=0')->execute([$code['id']]);
  return $code;
}
function isSeriousNotification(array $notification){
  $type=strtolower($notification['type']??'');
  $title=strtolower($notification['title']??'');
  $message=strtolower($notification['message']??'');
  if(in_array($type,['warning','moderation'],true)) return true;
  foreach(['warning','suspended','suspension','removed','violation','hidden','banned'] as$term){
    if(str_contains($title,$term)||str_contains($message,$term)) return true;
  }
  return false;
}
function saveUploadedImage($fieldName,$directory='uploads'){
  if(empty($_FILES[$fieldName])||($_FILES[$fieldName]['error']??UPLOAD_ERR_NO_FILE)==UPLOAD_ERR_NO_FILE) return '';
  $file=$_FILES[$fieldName];
  if(($file['error']??UPLOAD_ERR_OK)!==UPLOAD_ERR_OK) throw new RuntimeException('Image upload failed');
  if(($file['size']??0)>5*1024*1024) throw new RuntimeException('Image must be 5 MB or smaller');
  $allowed=[
    'image/jpeg'=>'jpg',
    'image/png'=>'png',
    'image/webp'=>'webp',
  ];
  $finfo=new finfo(FILEINFO_MIME_TYPE);
  $mime=$finfo->file($file['tmp_name']);
  $info=@getimagesize($file['tmp_name']);
  if(!$info||!isset($allowed[$mime])||$info['mime']!==$mime) throw new RuntimeException('Only valid JPG, PNG, or WEBP images are allowed');
  $width=(int)$info[0];$height=(int)$info[1];
  if($width<1||$height<1||$width>12000||$height>12000||$width*$height>40000000) throw new RuntimeException('Image dimensions are too large');
  $root=dirname(__DIR__);
  $uploadDir=$root.'/'.$directory;
  if(!is_dir($uploadDir)&&!mkdir($uploadDir,0775,true)) throw new RuntimeException('Could not create upload directory');
  $name=bin2hex(random_bytes(16)).'.'.$allowed[$info['mime']];
  $target=$uploadDir.'/'.$name;
  if(!move_uploaded_file($file['tmp_name'],$target)) throw new RuntimeException('Could not save uploaded image');
  return $directory.'/'.$name;
}
function cameraCaptureAbsolutePath($image){
  if(!is_string($image)||!preg_match('#^uploads/camera-inbox/([a-f0-9]{32})\.jpg$#i',$image,$matches)) return null;
  $uploadRoot=realpath(__DIR__.DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'camera-inbox');
  $imagePath=$uploadRoot?realpath($uploadRoot.DIRECTORY_SEPARATOR.$matches[1].'.jpg'):false;
  if(!$uploadRoot||!$imagePath||strpos($imagePath,$uploadRoot.DIRECTORY_SEPARATOR)!==0||!is_file($imagePath)||!is_readable($imagePath)) return null;
  return $imagePath;
}
function isCameraCapturedImage($image){
  return is_string($image)&&preg_match('#^uploads/camera-inbox/[a-f0-9]{32}\.jpg$#iD',$image)===1;
}
function storedUploadAbsolutePath($image){
  if(!is_string($image)||!preg_match('#^uploads/(?:camera-inbox/)?[a-f0-9]{32}\.(jpg|png|webp)$#i',$image)) return null;
  $uploadRoot=realpath(__DIR__.DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'uploads');
  $imagePath=$uploadRoot?realpath(dirname(__DIR__).DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$image)):false;
  if(!$uploadRoot||!$imagePath||strpos($imagePath,$uploadRoot.DIRECTORY_SEPARATOR)!==0||!is_file($imagePath)||!is_readable($imagePath)) return null;
  return $imagePath;
}
