<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/email.php';
requireLogin();
$user=currentUser();
$userId=(int)$user['id'];

if($_SERVER['REQUEST_METHOD']==='POST'){
  try{
    $action=$_POST['email_action']??'';
    if(!in_array($action,['send_backup_pin','verify_backup_pin','send_primary_pin','verify_primary_pin'],true)){
      http_response_code(400);
      exit('Invalid email action');
    }

    if(in_array($action,['send_backup_pin','send_primary_pin'],true)){
      $password=is_string($_POST['current_password']??null)?$_POST['current_password']:'';
      $passwordStmt=$pdo->prepare('SELECT password FROM users WHERE id=?');
      $passwordStmt->execute([$userId]);
      $storedPassword=$passwordStmt->fetchColumn();
      if(!$password||!is_string($storedPassword)||!password_verify($password,$storedPassword)){
        throw new RuntimeException('Your current password is incorrect.');
      }

      $email=normalizeEmail($_POST['email']??'');
      if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>150){
        throw new RuntimeException('Enter a valid email address.');
      }
      if(normalizeEmail($user['email'])===$email){
        throw new RuntimeException('Use a different email address from your primary email.');
      }
      if(emailUsedByAnotherAccount($pdo,$email,$userId)){
        throw new RuntimeException('This email address is already associated with another account.');
      }

      $purpose=$action==='send_backup_pin'?'set_backup_email':'change_primary_email';
      $pin=createRecoveryCode($pdo,$userId,$purpose,$email);
      try{
        if(!sendVerificationEmail($email,$user['name'],$pin,$action==='send_backup_pin'?'backup email verification':'primary email change')){
          throw new RuntimeException('Email delivery is not configured. Please contact the site administrator.');
        }
      }catch(Throwable $mailError){
        error_log('AgriCycle account email PIN delivery failed: '.$mailError->getMessage());
        throw new RuntimeException('Could not send the PIN. Check the email address or try again later.');
      }
      flash('success','A 6-digit PIN was sent to '.$email.'. It expires in 10 minutes.');
    }else{
      $purpose=$action==='verify_backup_pin'?'set_backup_email':'change_primary_email';
      $pin=is_string($_POST['pin']??null)?trim($_POST['pin']):'';
      $code=consumeRecoveryCode($pdo,$userId,$purpose,$pin);
      if(!$code){
        throw new RuntimeException('The PIN is invalid, expired, or has reached its attempt limit. Request a new PIN.');
      }
      $email=normalizeEmail($code['target_email']);
      if(emailUsedByAnotherAccount($pdo,$email,$userId)){
        throw new RuntimeException('This email address is already associated with another account. Start again with another address.');
      }
      if($action==='verify_backup_pin'){
        $pdo->prepare('UPDATE users SET backup_email=?,backup_email_verified=1 WHERE id=?')->execute([$email,$userId]);
        flash('success','Backup email verified. It can now be used for account recovery.');
      }else{
        $pdo->prepare('UPDATE users SET email=?,email_verified=1 WHERE id=?')->execute([$email,$userId]);
        regenerateSession();
        rotateCsrfToken();
        $_SESSION['_last_activity']=time();
        $_SESSION['user']['email']=$email;
        $_SESSION['user']['email_verified']=1;
        flash('success','Primary email changed successfully.');
      }
    }
  }catch(Throwable $e){
    flash('error',$e->getMessage());
  }
  header('Location:account_email.php');
  exit;
}

$backupPending=$pdo->prepare('SELECT target_email FROM recovery_codes WHERE user_id=? AND purpose=? AND used=0 AND expires_at>=? ORDER BY id DESC LIMIT 1');
$backupPending->execute([$userId,'set_backup_email',date('Y-m-d H:i:s')]);
$pendingBackupEmail=$backupPending->fetchColumn();
$primaryPending=$pdo->prepare('SELECT target_email FROM recovery_codes WHERE user_id=? AND purpose=? AND used=0 AND expires_at>=? ORDER BY id DESC LIMIT 1');
$primaryPending->execute([$userId,'change_primary_email',date('Y-m-d H:i:s')]);
$pendingPrimaryEmail=$primaryPending->fetchColumn();
$emailStatus=$pdo->prepare('SELECT email,backup_email,backup_email_verified FROM users WHERE id=?');
$emailStatus->execute([$userId]);
$emailStatus=$emailStatus->fetch(PDO::FETCH_ASSOC);
$pageTitle='Account email | AgriCycle';
require 'includes/header.php';
?>
<main class="dashboard-page"><div class="container">
  <div class="page-heading"><div><p class="eyebrow-text">ACCOUNT SECURITY</p><h1>Email addresses</h1></div><a class="btn btn-outline-green" href="profile.php">Back to profile</a></div>
  <?php if($m=flash('success')):?><div class="alert alert-success"><?=h($m)?></div><?php endif;?>
  <?php if($m=flash('error')):?><div class="alert alert-danger"><?=h($m)?></div><?php endif;?>
  <div class="account-email-layout">
    <section class="profile-section">
      <h2 class="subheading">Primary email</h2>
      <p>Current email: <strong><?=h($emailStatus['email'])?></strong></p>
      <p>Changing your primary email requires your current password and a PIN sent to the new address.</p>
      <form method="post" class="mb-4"><?=csrfField()?><input type="hidden" name="email_action" value="send_primary_pin">
        <label for="primaryEmail">New primary email</label><input class="form-control" id="primaryEmail" type="email" name="email" maxlength="150" required>
        <label for="primaryEmailPassword">Current password</label><input class="form-control" id="primaryEmailPassword" type="password" name="current_password" autocomplete="current-password" required>
        <button class="btn btn-green mt-3">Send verification PIN</button>
      </form>
      <?php if($pendingPrimaryEmail):?><form method="post"><?=csrfField()?><input type="hidden" name="email_action" value="verify_primary_pin">
        <p>Enter the PIN sent to <strong><?=h($pendingPrimaryEmail)?></strong>.</p>
        <label for="primaryEmailPin">6-digit PIN</label><input class="form-control" id="primaryEmailPin" name="pin" inputmode="numeric" pattern="\d{6}" maxlength="6" required>
        <button class="btn btn-outline-green mt-3">Verify and change primary email</button>
      </form><?php endif;?>
    </section>
    <section class="profile-section">
      <h2 class="subheading">Backup email</h2>
      <?php if(!empty($emailStatus['backup_email'])&&(int)$emailStatus['backup_email_verified']===1):?><p>Verified backup email: <strong><?=h($emailStatus['backup_email'])?></strong></p><?php else:?><p>No verified backup email is set. Add one so you can recover your account if you lose access to your primary email.</p><?php endif;?>
      <form method="post" class="mb-4"><?=csrfField()?><input type="hidden" name="email_action" value="send_backup_pin">
        <label for="backupEmail">Backup email</label><input class="form-control" id="backupEmail" type="email" name="email" maxlength="150" value="<?=!empty($emailStatus['backup_email'])?h($emailStatus['backup_email']):''?>" required>
        <label for="backupEmailPassword">Current password</label><input class="form-control" id="backupEmailPassword" type="password" name="current_password" autocomplete="current-password" required>
        <button class="btn btn-green mt-3">Send verification PIN</button>
      </form>
      <?php if($pendingBackupEmail):?><form method="post"><?=csrfField()?><input type="hidden" name="email_action" value="verify_backup_pin">
        <p>Enter the PIN sent to <strong><?=h($pendingBackupEmail)?></strong>.</p>
        <label for="backupEmailPin">6-digit PIN</label><input class="form-control" id="backupEmailPin" name="pin" inputmode="numeric" pattern="\d{6}" maxlength="6" required>
        <button class="btn btn-outline-green mt-3">Verify backup email</button>
      </form><?php endif;?>
    </section>
  </div>
</div></main>
<?php require 'includes/footer.php';?>
