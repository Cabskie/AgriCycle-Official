<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/email.php';

if($_SERVER['REQUEST_METHOD']==='POST'){
  $action=$_POST['recovery_action']??'';
  if($action==='send_pin'){
    $email=normalizeEmail($_POST['email']??'');
    $method=$_POST['email_method']??'primary';
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)||!in_array($method,['primary','backup'],true)){
      flash('error','Enter a valid email address and choose a recovery method.');
      header('Location:forgot_password.php');
      exit;
    }
    $user=findUserByEmail($pdo,$email,$method==='backup');
    if(!$user||($method==='primary'&&(int)$user['email_verified']!==1)||$user['status']==='suspended'){
      unset($_SESSION['password_reset_user_id'],$_SESSION['password_reset_purpose']);
      flash('success','If the account and email are eligible, a recovery PIN has been sent.');
      header('Location:forgot_password.php');
      exit;
    }
    $purpose=$method==='primary'?'password_reset_primary':'password_reset_backup';
    $recipient=$method==='primary'?$user['email']:$user['backup_email'];
    try{
      $pin=createRecoveryCode($pdo,(int)$user['id'],$purpose,$recipient);
      if(!sendVerificationEmail($recipient,$user['name'],$pin,'password reset')){
        throw new RuntimeException('Email delivery is not configured. Please contact the site administrator.');
      }
      $_SESSION['password_reset_user_id']=(int)$user['id'];
      $_SESSION['password_reset_purpose']=$purpose;
      flash('success','If the account and email are eligible, a recovery PIN has been sent.');
    }catch(Throwable $e){
      unset($_SESSION['password_reset_user_id'],$_SESSION['password_reset_purpose']);
      error_log('AgriCycle password recovery PIN delivery failed: '.$e->getMessage());
      flash('error',$e->getMessage());
    }
    header('Location:forgot_password.php');
    exit;
  }
  if($action==='reset_password'){
    $userId=(int)($_SESSION['password_reset_user_id']??0);
    $purpose=$_SESSION['password_reset_purpose']??'';
    $pin=is_string($_POST['pin']??null)?trim($_POST['pin']):'';
    $password=is_string($_POST['new_password']??null)?$_POST['new_password']:'';
    $confirmation=is_string($_POST['confirm_password']??null)?$_POST['confirm_password']:'';
    if(!$userId||!in_array($purpose,['password_reset_primary','password_reset_backup'],true)){
      flash('error','Start a new password recovery request.');
      header('Location:forgot_password.php');
      exit;
    }
    if(strlen($password)<6||strlen($password)>1024||!hash_equals($password,$confirmation)){
      flash('error','Use a password of at least 6 characters and make sure both entries match.');
      header('Location:forgot_password.php');
      exit;
    }
    try{
      $pdo->beginTransaction();
      $code=consumeRecoveryCode($pdo,$userId,$purpose,$pin);
      if(!$code){
        $pdo->commit();
        flash('error','The PIN is invalid, expired, or has reached its attempt limit. Request a new PIN.');
        header('Location:forgot_password.php');
        exit;
      }
      $update=$pdo->prepare('UPDATE users SET password=? WHERE id=? AND status<>?');
      $update->execute([password_hash($password,PASSWORD_DEFAULT),$userId,'suspended']);
      if($update->rowCount()!==1) throw new RuntimeException('Could not update your password.');
      $pdo->prepare('UPDATE recovery_codes SET used=1 WHERE user_id=? AND used=0')->execute([$userId]);
      $pdo->commit();
      unset($_SESSION['password_reset_user_id'],$_SESSION['password_reset_purpose']);
      regenerateSession();
      rotateCsrfToken();
      flash('success','Password reset successfully. You can now log in.');
      header('Location:login.php');
      exit;
    }catch(Throwable $e){
      if($pdo->inTransaction()) $pdo->rollBack();
      flash('error',$e->getMessage());
      header('Location:forgot_password.php');
      exit;
    }
  }
  http_response_code(400);
  exit('Invalid recovery action');
}

$canReset=!empty($_SESSION['password_reset_user_id'])&&in_array($_SESSION['password_reset_purpose']??'',[
  'password_reset_primary','password_reset_backup'
],true);
$pageTitle='Forgot password | AgriCycle';
require 'includes/header.php';
?>
<main class="auth-page"><section class="auth-card">
  <div class="auth-brand"><span class="brand-mark">A</span><strong>AgriCycle</strong></div>
  <h1>Forgot password?</h1>
  <p>Request a PIN sent to your primary email or verified backup email.</p>
  <?php if($m=flash('success')):?><div class="alert alert-success"><?=h($m)?></div><?php endif;?>
  <?php if($m=flash('error')):?><div class="alert alert-danger"><?=h($m)?></div><?php endif;?>
  <form method="post" class="mb-4"><?=csrfField()?><input type="hidden" name="recovery_action" value="send_pin">
    <label for="recoveryEmail">Email address</label><input class="form-control" id="recoveryEmail" type="email" name="email" autocomplete="email" required>
    <label for="emailMethod">Send PIN to</label><select class="form-select" id="emailMethod" name="email_method"><option value="primary">This account's primary email</option><option value="backup">This account's verified backup email</option></select>
    <button class="btn btn-green w-100 mt-3">Send recovery PIN</button>
  </form>
  <?php if($canReset):?><form method="post"><?=csrfField()?><input type="hidden" name="recovery_action" value="reset_password">
    <label for="resetPin">6-digit PIN</label><input class="form-control" id="resetPin" name="pin" inputmode="numeric" pattern="\d{6}" maxlength="6" required>
    <label for="resetPassword">New password</label><div class="input-group"><input class="form-control" id="resetPassword" type="password" name="new_password" minlength="6" maxlength="1024" autocomplete="new-password" required><button class="btn btn-outline-green" type="button" data-password-toggle="resetPassword" aria-label="Show password" aria-pressed="false">Show</button></div>
    <label for="resetPasswordConfirm">Confirm new password</label><div class="input-group"><input class="form-control" id="resetPasswordConfirm" type="password" name="confirm_password" minlength="6" maxlength="1024" autocomplete="new-password" required><button class="btn btn-outline-green" type="button" data-password-toggle="resetPasswordConfirm" aria-label="Show password" aria-pressed="false">Show</button></div>
    <button class="btn btn-green w-100 mt-3">Reset password</button>
  </form><?php endif;?>
  <div class="auth-switch"><a href="recover_email.php">Lost access to your primary email?</a></div>
  <div class="auth-switch"><a href="login.php">Back to log in</a></div>
</section></main>
<?php require 'includes/footer.php';?>
