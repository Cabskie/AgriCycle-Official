<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/email.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    $email = normalizeEmail($_POST['email'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      throw new InvalidArgumentException('Invalid email address');
    }
    $backupEmail = normalizeEmail($_POST['backup_email'] ?? '');
    if ($backupEmail !== '' && (!filter_var($backupEmail, FILTER_VALIDATE_EMAIL) || strlen($backupEmail) > 150)) {
      throw new InvalidArgumentException('Enter a valid backup email address.');
    }
    if ($backupEmail !== '' && $backupEmail === $email) {
      throw new InvalidArgumentException('Use a different email address for your backup email.');
    }
    $phoneInput = is_string($_POST['phone'] ?? null) ? trim($_POST['phone']) : '';
    if (!preg_match('/^(?:09[0-9]{9}|\+639[0-9]{9}|639[0-9]{9})$/D', $phoneInput)) {
      flash('error', 'Enter a Philippine mobile number as 09XXXXXXXXX, +639XXXXXXXXX, or 639XXXXXXXXX.');
      header('Location: register.php');
      exit;
    }
    $phone = normalizePhone($phoneInput);
    $age = (int)($_POST['age'] ?? 0);
    if ($age < 13 || $age > 120) {
      flash('error', 'Enter a valid age between 13 and 120.');
      header('Location: register.php');
      exit;
    }
    $address = '';
    $name = trim($_POST['name'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $barangay = trim($_POST['barangay'] ?? '');
    if ($name === '' || strlen($name) > 100 || strlen($email) > 150 || strlen($password) < 6 || strlen($password) > 1024) {
      throw new InvalidArgumentException('Name and a password of at least 6 characters are required');
    }
    if (!in_array($barangay, barangayOptions(), true)) {
      throw new InvalidArgumentException('Choose a valid barangay');
    }
    $pin = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $issuedAt = time();
    $sendBackupPin = $backupEmail !== '';
    $pdo->beginTransaction();
    try {
      $incompleteRegistrationId = findIncompleteRegistrationId($pdo, $email, $phone);
      if (emailUsedByAnotherAccount($pdo, $email, $incompleteRegistrationId)) {
        throw new RuntimeException('This email address is already associated with another account.');
      }
      if ($backupEmail !== '' && emailUsedByAnotherAccount($pdo, $backupEmail, $incompleteRegistrationId)) {
        throw new RuntimeException('This backup email is already associated with another account.');
      }
      if ($incompleteRegistrationId !== null) {
        $existingBackupStmt=$pdo->prepare('SELECT backup_email,backup_email_verified FROM users WHERE id=?');
        $existingBackupStmt->execute([$incompleteRegistrationId]);
        $existingBackup=$existingBackupStmt->fetch(PDO::FETCH_ASSOC);
        if($backupEmail!==''&&$existingBackup&&normalizeEmail($existingBackup['backup_email']??'')===$backupEmail&&(int)$existingBackup['backup_email_verified']===0){
          $activeBackupCode=$pdo->prepare('SELECT id FROM recovery_codes WHERE user_id=? AND purpose=? AND target_email=? AND used=0 AND expires_at>=? ORDER BY id DESC LIMIT 1');
          $activeBackupCode->execute([$incompleteRegistrationId,'set_backup_email',$backupEmail,date('Y-m-d H:i:s',$issuedAt)]);
          $sendBackupPin=(bool)$activeBackupCode->fetchColumn();
        }
        $stmt = $pdo->prepare("UPDATE users SET name=?,email=?,backup_email=?,backup_email_verified=0,password=?,phone=?,barangay=?,address=?,age=?,role='member',status='pending',email_verified=0 WHERE id=? AND role='member' AND status='pending' AND email_verified=0");
        $stmt->execute([$name, $email, $backupEmail ?: null, password_hash($password, PASSWORD_DEFAULT), $phone, $barangay, $address, $age, $incompleteRegistrationId]);
        if ($stmt->rowCount() !== 1) {
          throw new RuntimeException('The incomplete registration could not be updated.');
        }
        $newUserId = $incompleteRegistrationId;
      } else {
        $stmt = $pdo->prepare('INSERT INTO users(name,email,backup_email,backup_email_verified,password,phone,barangay,address,age,role,status,email_verified) VALUES(?,?,?,?,?,?,?,?,?,?,?,0)');
        $stmt->execute([$name, $email, $backupEmail ?: null, 0, password_hash($password, PASSWORD_DEFAULT), $phone, $barangay, $address, $age, 'member', 'pending']);
        $newUserId = (int)$pdo->lastInsertId();
      }
      $pdo->prepare('UPDATE otp_codes SET used=1 WHERE user_id=? AND used=0')->execute([$newUserId]);
      if($backupEmail===''){
        $pdo->prepare('UPDATE recovery_codes SET used=1 WHERE user_id=? AND purpose=? AND used=0')->execute([$newUserId,'set_backup_email']);
      }
      $pdo->prepare('INSERT INTO otp_codes(user_id,code_hash,channel,expires_at,attempts,used,created_at) VALUES(?,?,?,?,0,0,?)')
        ->execute([$newUserId, password_hash($pin, PASSWORD_DEFAULT), 'email', date('Y-m-d H:i:s', $issuedAt + 600), date('Y-m-d H:i:s', $issuedAt)]);
      if ($sendBackupPin) {
        $backupPin = createRecoveryCode($pdo, $newUserId, 'set_backup_email', $backupEmail);
      }
      $pdo->commit();
    } catch (Throwable $e) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      throw $e;
    }
    $mailErrorMessage = null;
    try {
      $sent = sendVerificationEmail($email, $name, $pin);
      if (!$sent) {
        $mailErrorMessage = 'Gmail SMTP is not configured. Please contact the site administrator.';
      }
    } catch (Throwable $mailError) {
      error_log('AgriCycle verification email delivery failed: ' . $mailError->getMessage());
      $sent = false;
      $mailErrorMessage = 'Gmail email delivery failed. Please contact the site administrator, then request a new PIN.';
    }
    if ($sendBackupPin) {
      try {
        if (!sendVerificationEmail($backupEmail, $name, $backupPin, 'backup email verification')) {
          throw new RuntimeException('Could not send the backup email PIN.');
        }
      } catch (Throwable $backupMailError) {
        error_log('AgriCycle backup email PIN delivery failed: ' . $backupMailError->getMessage());
        $mailErrorMessage = 'Your registration was saved, but we could not send the backup email PIN. You can resend it from the verification page.';
      }
    }
    notify($pdo, $newUserId, $sent ? 'Email verification PIN sent' : 'Email verification PIN not sent', $sent ? 'Check your Gmail inbox for the 6-digit PIN.' : $mailErrorMessage, $sent ? 'verification' : 'general');
    if (!$sent) {
      flash('error', $mailErrorMessage);
    }
    regenerateSession();
    rotateCsrfToken();
    $_SESSION['user'] = [
      'id' => $newUserId, 'name' => $name, 'email' => $email, 'phone' => $phone,
      'backup_email' => $backupEmail ?: null, 'backup_email_verified' => 0,
      'role' => 'member', 'status' => 'pending', 'barangay' => $barangay,
      'address' => $address, 'age' => $age, 'hide_phone' => 0, 'hide_address' => 0,
      'profile_picture' => null, 'email_verified' => 0,
    ];
    $_SESSION['_last_activity'] = time();
    $_SESSION['pending_email_user'] = $newUserId;
    flash('success', $incompleteRegistrationId !== null
      ? 'Registration details updated. Enter the new email verification PIN to continue.'
      : 'Registration submitted. Enter the email verification PIN to continue.');
    header('Location: verification.php');
    exit;
  } catch (Throwable $e) {
    flash('error', 'Email or phone number is already registered or details are incomplete.');
  }
}

$pageTitle = 'Register | AgriCycle';
require 'includes/header.php';
?>
<main class="auth-page register-page"><section class="auth-card"><div class="auth-brand"><span class="brand-mark">A</span><strong>AgriCycle</strong></div><h1>Join the community</h1><p>Your account will be reviewed by a barangay moderator.</p><?php if($e=flash('error')):?><div class="alert alert-danger"><?=h($e)?></div><?php endif;?>
<form method="post">
  <?=csrfField()?>
  <div class="row g-3">
    <div class="col-md-6"><label for="registerName">Full name</label><input class="form-control" id="registerName" name="name" required></div>
    <div class="col-md-3"><label for="registerAge">Age</label><input class="form-control" id="registerAge" name="age" type="number" min="13" max="120" required></div>
    <div class="col-md-3"><label for="registerPhone">Phone</label><input class="form-control" id="registerPhone" name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="13" pattern="(?:09[0-9]{9}|\+639[0-9]{9}|639[0-9]{9})" title="Enter 09XXXXXXXXX, +639XXXXXXXXX, or 639XXXXXXXXX." placeholder="09XXXXXXXXX" aria-describedby="registerPhoneHelp" required><small id="registerPhoneHelp" class="form-text text-muted">Use 11 digits starting with 09, 13 characters starting with +639, or 12 digits starting with 639.</small></div>
    <div class="col-12"><label for="registerEmail">Email address</label><input class="form-control" id="registerEmail" type="email" name="email" required></div>
    <div class="col-12"><label for="registerBackupEmail">Backup email (optional)</label><input class="form-control" id="registerBackupEmail" type="email" name="backup_email" autocomplete="email" placeholder="Use an address you can access if you lose your primary email"><small class="form-text text-muted">We will send a separate PIN to verify it before it can be used for recovery.</small></div>
    <div class="col-md-6"><label for="registerBarangay">Barangay</label><select class="form-control" id="registerBarangay" name="barangay" required><option value="">Select barangay</option><?php foreach(barangayOptions() as$barangay):?><option value="<?=h($barangay)?>"><?=h($barangay)?></option><?php endforeach;?></select></div>
    <div class="col-12">
      <label for="registerPassword">Password</label>
      <div class="input-group">
        <input class="form-control" id="registerPassword" type="password" name="password" minlength="6" maxlength="1024" autocomplete="new-password" required>
        <button class="btn btn-outline-green" id="toggleRegisterPassword" type="button" aria-label="Show password" aria-pressed="false">Show</button>
      </div>
    </div>
  </div>
  <button class="btn btn-green w-100 mt-3">Submit registration</button>
</form>
<div class="auth-switch">Already registered? <a href="login.php">Log in</a></div>
</section></main>
<script>
  const registerPassword = document.getElementById('registerPassword');
  const toggleRegisterPassword = document.getElementById('toggleRegisterPassword');
  toggleRegisterPassword.addEventListener('click', () => {
    const showPassword = registerPassword.type === 'password';
    registerPassword.type = showPassword ? 'text' : 'password';
    toggleRegisterPassword.textContent = showPassword ? 'Hide' : 'Show';
    toggleRegisterPassword.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
    toggleRegisterPassword.setAttribute('aria-pressed', String(showPassword));
  });
</script>
<?php require 'includes/footer.php'; ?>
