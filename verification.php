<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/email.php';
requireLogin();
$u=currentUser();
if($_SERVER['REQUEST_METHOD']==='POST'){
  if(isset($_POST['resend_pin'])){
    $now=time();
    $hourAgo=date('Y-m-d H:i:s',$now-3600);
    $recent=$pdo->prepare('SELECT COUNT(*) FROM otp_codes WHERE user_id=? AND channel=? AND created_at>=?');
    $recent->execute([$u['id'],'email',$hourAgo]);
    $recentCount=(int)$recent->fetchColumn();
    $last=$pdo->prepare('SELECT created_at FROM otp_codes WHERE user_id=? AND channel=? ORDER BY id DESC LIMIT 1');
    $last->execute([$u['id'],'email']);
    $lastIssued=$last->fetchColumn();
    if($recentCount>=5){
      flash('error','PIN request limit reached. Please try again later.');
    }elseif($lastIssued&&strtotime($lastIssued)>$now-60){
      flash('error','Please wait at least 60 seconds before requesting another PIN.');
    }else{
      $pin=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
      $pdo->prepare('UPDATE otp_codes SET used=1 WHERE user_id=? AND used=0')->execute([$u['id']]);
      $pdo->prepare('INSERT INTO otp_codes(user_id,code_hash,channel,expires_at,attempts,used,created_at) VALUES(?,?,?,?,0,0,?)')->execute([$u['id'],password_hash($pin,PASSWORD_DEFAULT),'email',date('Y-m-d H:i:s',$now+600),date('Y-m-d H:i:s',$now)]);
      try{
        $sent=sendVerificationEmail($u['email'],$u['name'],$pin);
        flash($sent?'success':'error',$sent?'A new verification PIN was sent to your Gmail.':'Gmail SMTP is not configured. Please contact the site administrator.');
      }catch(Throwable $e){
        error_log('AgriCycle verification email delivery failed: '.$e->getMessage());
        flash('error','Gmail email delivery failed. Please contact the site administrator, then request a new PIN.');
      }
    }
    header('Location:verification.php');exit;
  }
  if(isset($_POST['email_pin'])){
    $pin=is_string($_POST['email_pin'])?$_POST['email_pin']:'';
    $stmt=$pdo->prepare('SELECT * FROM otp_codes WHERE user_id=? AND channel=? AND used=0 ORDER BY id DESC LIMIT 1');
    $stmt->execute([$u['id'],'email']);$otp=$stmt->fetch(PDO::FETCH_ASSOC);
    if(!$otp){flash('error','No active PIN found. Resend a new PIN.');}
    elseif((int)$otp['attempts']>=5){flash('error','Too many incorrect attempts. Resend a new PIN.');}
    elseif(strtotime($otp['expires_at'])<time()){flash('error','The PIN has expired. Resend a new PIN.');}
    else{
      $validPinFormat=preg_match('/^\d{6}$/D',$pin)===1;
      $legacyHash=$validPinFormat&&preg_match('/^[a-f0-9]{64}$/i',$otp['code_hash'])&&hash_equals(strtolower($otp['code_hash']),hash('sha256',$pin));
      $validPin=$validPinFormat&&($legacyHash||password_verify($pin,$otp['code_hash']));
      if(!$validPin){
      $pdo->prepare('UPDATE otp_codes SET attempts=attempts+1 WHERE id=?')->execute([$otp['id']]);flash('error','Incorrect verification PIN.');
      }else{
      $pdo->prepare('UPDATE otp_codes SET used=1 WHERE id=?')->execute([$otp['id']]);
      $pdo->prepare('UPDATE users SET email_verified=1 WHERE id=?')->execute([$u['id']]);
      if($legacyHash){$pdo->prepare('UPDATE otp_codes SET code_hash=? WHERE id=?')->execute([password_hash($pin,PASSWORD_DEFAULT),$otp['id']]);}
      regenerateSession();
      rotateCsrfToken();
      $_SESSION['_last_activity']=time();
      $_SESSION['user']['email_verified']=1;
      $mods=$pdo->query("SELECT id FROM users WHERE role='moderator' OR role='admin'")->fetchAll(PDO::FETCH_COLUMN);
      foreach($mods as$modId){notify($pdo,(int)$modId,'New verification request',$u['name'].' verified their Gmail and is waiting for moderator review.','verification');}
      notify($pdo,$u['id'],'Email verified','Your Gmail address is verified. A barangay moderator will review your account.','verification');
      flash('success','Gmail verified successfully.');
      }
    }
    header('Location:verification.php');exit;
  }
  if(isset($_POST['backup_email_action'])){
    if(empty($u['backup_email'])){
      flash('error','Add a backup email from your profile first.');
    }elseif((int)($u['backup_email_verified']??0)===1){
      flash('success','Your backup email is already verified.');
    }elseif($_POST['backup_email_action']==='resend'){
      try{
        $backupPin=createRecoveryCode($pdo,(int)$u['id'],'set_backup_email',$u['backup_email']);
        if(!sendVerificationEmail($u['backup_email'],$u['name'],$backupPin,'backup email verification')){
          throw new RuntimeException('Email delivery is not configured. Please contact the site administrator.');
        }
        flash('success','A backup email PIN was sent. It expires in 10 minutes.');
      }catch(Throwable $e){
        error_log('AgriCycle backup email PIN delivery failed: '.$e->getMessage());
        flash('error',$e->getMessage());
      }
    }elseif($_POST['backup_email_action']==='verify'){
      $pin=is_string($_POST['backup_email_pin']??null)?trim($_POST['backup_email_pin']):'';
      $code=consumeRecoveryCode($pdo,(int)$u['id'],'set_backup_email',$pin);
      if(!$code||normalizeEmail($code['target_email'])!==normalizeEmail($u['backup_email'])){
        flash('error','The PIN is invalid, expired, or has reached its attempt limit. Request a new PIN.');
      }else{
        $pdo->prepare('UPDATE users SET backup_email_verified=1 WHERE id=? AND backup_email=?')->execute([$u['id'],$code['target_email']]);
        $_SESSION['user']['backup_email_verified']=1;
        flash('success','Your backup email is verified and can be used for account recovery.');
      }
    }else{
      http_response_code(400);exit('Invalid backup email action');
    }
    header('Location:verification.php');exit;
  }
}
$status=$u['status']??'pending';
$verified=(int)($u['email_verified']??1);
$pageTitle='Account Verification | AgriCycle';require 'includes/header.php';
?>
<main class="dashboard-page"><div class="container"><div class="verification-card">
<div class="verification-icon <?=h($status)?>"><?= $verified?'✓':'...'?></div><p class="eyebrow-text">ACCOUNT STATUS</p>
<?php if($m=flash('success')):?><div class="alert alert-success"><?=h($m)?></div><?php endif;?>
<?php if($m=flash('error')):?><div class="alert alert-danger"><?=h($m)?></div><?php endif;?>
<?php if($verified!==1):?><h1>Verify your Gmail</h1><p>Enter the 6-digit PIN sent to <strong><?=h($u['email'])?></strong>. The PIN expires in 10 minutes.</p><form method="post"><?=csrfField()?><label>6-digit PIN</label><input class="form-control text-center" name="email_pin" inputmode="numeric" pattern="\d{6}" maxlength="6" required><button class="btn btn-green w-100 mt-3">Verify Gmail</button></form><form method="post" class="mt-2"><?=csrfField()?><button class="btn btn-outline-green w-100" name="resend_pin" value="1">Resend PIN</button></form>
<?php else:?><h1><?= $status==='verified'?'Your account is verified':($status==='suspended'?'Your account is suspended':($status==='rejected'?'Verification was not approved':'Waiting for moderator verification'))?></h1><p><?php if($status==='pending'):?>Your Gmail is verified. Your registration is waiting for review by a barangay moderator.<?php elseif($status==='verified'):?>You can now post listings, submit requests, and participate in AgriCycle.<?php elseif($status==='suspended'):?>This account has been suspended for serious or repeated violations.<?php else:?>Please contact a barangay moderator for assistance.<?php endif;?></p><?php if($status==='verified'):?><a class="btn btn-green" href="index.php">Explore marketplace</a><?php elseif($status==='rejected'||$status==='suspended'):?><a class="btn btn-outline-green" href="notifications.php">View notification</a><?php endif;?><?php endif;?>
<?php if(!empty($u['backup_email'])):?><hr class="my-4"><h2 class="h5">Backup email</h2><p><?=!empty($u['backup_email_verified'])?'Verified: ':'PIN sent to '?><?=h($u['backup_email'])?></p><?php if(empty($u['backup_email_verified'])):?><form method="post"><?=csrfField()?><label for="backupEmailPin">6-digit backup email PIN</label><input class="form-control text-center" id="backupEmailPin" name="backup_email_pin" inputmode="numeric" pattern="\d{6}" maxlength="6" required><button class="btn btn-green w-100 mt-3" name="backup_email_action" value="verify">Verify backup email</button></form><form method="post" class="mt-2"><?=csrfField()?><button class="btn btn-outline-green w-100" name="backup_email_action" value="resend">Resend backup PIN</button></form><?php endif;?><?php endif;?>
<p class="mt-3"><a href="account_email.php">Manage primary and backup email</a></p>
</div></div></main>
<?php require 'includes/footer.php'; ?>
