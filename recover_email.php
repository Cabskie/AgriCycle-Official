<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/email.php';

if($_SERVER['REQUEST_METHOD']==='POST'){
  $action=$_POST['email_recovery_action']??'';
  try{
    if($action==='send_backup_pin'){
      $backupEmail=normalizeEmail($_POST['backup_email']??'');
      if(!filter_var($backupEmail,FILTER_VALIDATE_EMAIL)){
        throw new RuntimeException('Enter the verified backup email address on the account.');
      }
      $user=findUserByEmail($pdo,$backupEmail,true);
      if(!$user||$user['status']==='suspended'){
        unset($_SESSION['primary_email_recovery_user_id'],$_SESSION['primary_email_recovery_stage']);
        flash('success','If a matching account has a verified backup email, a recovery PIN has been sent.');
      }else{
        $pin=createRecoveryCode($pdo,(int)$user['id'],'recover_primary_backup',$backupEmail);
        if(!sendVerificationEmail($backupEmail,$user['name'],$pin,'primary email recovery')){
          throw new RuntimeException('Email delivery is not configured. Please contact the site administrator.');
        }
        $_SESSION['primary_email_recovery_user_id']=(int)$user['id'];
        $_SESSION['primary_email_recovery_stage']='verify_backup';
        flash('success','If a matching account has a verified backup email, a recovery PIN has been sent.');
      }
    }elseif($action==='verify_backup_pin'){
      $userId=(int)($_SESSION['primary_email_recovery_user_id']??0);
      if(!$userId||($_SESSION['primary_email_recovery_stage']??'')!=='verify_backup'){
        throw new RuntimeException('Start a new recovery request.');
      }
      $pin=is_string($_POST['pin']??null)?trim($_POST['pin']):'';
      $code=consumeRecoveryCode($pdo,$userId,'recover_primary_backup',$pin);
      if(!$code) throw new RuntimeException('The PIN is invalid, expired, or has reached its attempt limit. Start again.');
      $_SESSION['primary_email_recovery_stage']='enter_new_email';
      $_SESSION['primary_email_recovery_verified_at']=time();
      flash('success','Backup email verified. Enter your new primary email address.');
    }elseif($action==='send_new_email_pin'){
      $userId=(int)($_SESSION['primary_email_recovery_user_id']??0);
      if(!$userId||($_SESSION['primary_email_recovery_stage']??'')!=='enter_new_email'||time()-(int)($_SESSION['primary_email_recovery_verified_at']??0)>600){
        throw new RuntimeException('Verify your backup email again to continue.');
      }
      $email=normalizeEmail($_POST['new_email']??'');
      if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>150){
        throw new RuntimeException('Enter a valid new primary email address.');
      }
      if(emailUsedByAnotherAccount($pdo,$email,$userId)){
        throw new RuntimeException('This email address is already associated with another account.');
      }
      $userStmt=$pdo->prepare('SELECT name,status FROM users WHERE id=?');
      $userStmt->execute([$userId]);
      $user=$userStmt->fetch(PDO::FETCH_ASSOC);
      if(!$user||$user['status']==='suspended') throw new RuntimeException('This account cannot be recovered.');
      $pin=createRecoveryCode($pdo,$userId,'recover_primary_new',$email);
      if(!sendVerificationEmail($email,$user['name'],$pin,'new primary email verification')){
        throw new RuntimeException('Email delivery is not configured. Please contact the site administrator.');
      }
      $_SESSION['primary_email_recovery_stage']='verify_new_email';
      flash('success','A verification PIN was sent to your new email address.');
    }elseif($action==='verify_new_email_pin'){
      $userId=(int)($_SESSION['primary_email_recovery_user_id']??0);
      if(!$userId||($_SESSION['primary_email_recovery_stage']??'')!=='verify_new_email'||time()-(int)($_SESSION['primary_email_recovery_verified_at']??0)>600){
        throw new RuntimeException('Verify your backup email again to continue.');
      }
      $pin=is_string($_POST['pin']??null)?trim($_POST['pin']):'';
      $code=consumeRecoveryCode($pdo,$userId,'recover_primary_new',$pin);
      if(!$code) throw new RuntimeException('The PIN is invalid, expired, or has reached its attempt limit. Start again.');
      $newEmail=normalizeEmail($code['target_email']);
      if(emailUsedByAnotherAccount($pdo,$newEmail,$userId)){
        throw new RuntimeException('This email address is already associated with another account.');
      }
      $update=$pdo->prepare('UPDATE users SET email=?,email_verified=1 WHERE id=? AND status<>?');
      $update->execute([$newEmail,$userId,'suspended']);
      if($update->rowCount()!==1) throw new RuntimeException('Could not update the primary email.');
      $pdo->prepare('UPDATE recovery_codes SET used=1 WHERE user_id=? AND used=0')->execute([$userId]);
      unset($_SESSION['primary_email_recovery_user_id'],$_SESSION['primary_email_recovery_stage'],$_SESSION['primary_email_recovery_verified_at']);
      flash('success','Primary email changed. You can now log in using the new address.');
    }else{
      http_response_code(400);
      exit('Invalid email recovery action');
    }
  }catch(Throwable $e){
    error_log('AgriCycle primary email recovery failed: '.$e->getMessage());
    flash('error',$e->getMessage());
  }
  header('Location:recover_email.php');
  exit;
}

$stage=$_SESSION['primary_email_recovery_stage']??'start';
$pageTitle='Recover primary email | AgriCycle';
require 'includes/header.php';
?>
<main class="auth-page"><section class="auth-card">
  <div class="auth-brand"><span class="brand-mark">A</span><strong>AgriCycle</strong></div>
  <h1>Recover primary email</h1>
  <p>Verify your backup email first, then verify the new primary address before it replaces the old one.</p>
  <?php if($m=flash('success')):?><div class="alert alert-success"><?=h($m)?></div><?php endif;?>
  <?php if($m=flash('error')):?><div class="alert alert-danger"><?=h($m)?></div><?php endif;?>
  <?php if($stage==='start'):?><form method="post"><?=csrfField()?><input type="hidden" name="email_recovery_action" value="send_backup_pin">
    <label for="recoveryBackupEmail">Verified backup email</label><input class="form-control" id="recoveryBackupEmail" type="email" name="backup_email" autocomplete="email" required>
    <button class="btn btn-green w-100 mt-3">Send recovery PIN</button>
  </form>
  <?php elseif($stage==='verify_backup'):?><form method="post"><?=csrfField()?><input type="hidden" name="email_recovery_action" value="verify_backup_pin">
    <label for="backupRecoveryPin">6-digit PIN sent to your backup email</label><input class="form-control" id="backupRecoveryPin" name="pin" inputmode="numeric" pattern="\d{6}" maxlength="6" required>
    <button class="btn btn-green w-100 mt-3">Verify backup email</button>
  </form>
  <?php elseif($stage==='enter_new_email'):?><form method="post"><?=csrfField()?><input type="hidden" name="email_recovery_action" value="send_new_email_pin">
    <label for="newPrimaryEmail">New primary email</label><input class="form-control" id="newPrimaryEmail" type="email" name="new_email" autocomplete="email" maxlength="150" required>
    <button class="btn btn-green w-100 mt-3">Send PIN to new email</button>
  </form>
  <?php elseif($stage==='verify_new_email'):?><form method="post"><?=csrfField()?><input type="hidden" name="email_recovery_action" value="verify_new_email_pin">
    <label for="newPrimaryEmailPin">6-digit PIN sent to your new email</label><input class="form-control" id="newPrimaryEmailPin" name="pin" inputmode="numeric" pattern="\d{6}" maxlength="6" required>
    <button class="btn btn-green w-100 mt-3">Verify and change primary email</button>
  </form><?php endif;?>
  <div class="auth-switch"><a href="forgot_password.php">Back to password recovery</a></div>
  <div class="auth-switch"><a href="login.php">Back to log in</a></div>
</section></main>
<?php require 'includes/footer.php';?>
