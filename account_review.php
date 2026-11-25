<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
requireRole(['moderator','admin']);
$currentUser=currentUser();
$pdo->prepare("UPDATE notifications SET is_read=1 WHERE user_id=? AND type='verification'")->execute([$currentUser['id']]);
if(isset($_POST['user_id'],$_POST['verify'])){
  $userId=filter_var($_POST['user_id'],FILTER_VALIDATE_INT);
  $decision=$_POST['verify'];
  if(!$userId||!is_string($decision)||!in_array($decision,['verified','rejected'],true)){
    http_response_code(400);
    exit('Invalid account verification action');
  }
  $pendingUser=$pdo->prepare("SELECT name,role FROM users WHERE id=? AND status='pending' AND email_verified=1");
  $pendingUser->execute([$userId]);
  $account=$pendingUser->fetch(PDO::FETCH_ASSOC);
  if(!$account||in_array($account['role'],['admin','moderator'],true)){
    flash('error','This account is no longer waiting for verification.');
    header('Location:account_review.php');
    exit;
  }
  if($decision==='verified'){
    $update=$pdo->prepare("UPDATE users SET status='verified',role='both' WHERE id=? AND status='pending' AND email_verified=1");
    $update->execute([$userId]);
  }else{
    $update=$pdo->prepare("UPDATE users SET status='rejected' WHERE id=? AND status='pending' AND email_verified=1");
    $update->execute([$userId]);
  }
  if($update->rowCount()!==1){
    flash('error','This account is no longer waiting for verification.');
    header('Location:account_review.php');
    exit;
  }
  if($decision==='verified'){
    notify($pdo,$userId,'Account verified','Your account has been verified. You can now post listings and submit requests as a provider and requester.','verification');
  }else{
    notify($pdo,$userId,'Verification not approved','Your registration request was not approved. Please contact the barangay moderator for assistance.','verification');
  }
  flash('success','User verification updated.');
  header('Location:account_review.php');
  exit;
}
if(isset($_POST['target_user_id'],$_POST['role_action'])){
  if(($currentUser['role']??'')!=='admin'){http_response_code(403);exit('Only admins can manage moderator roles');}
  $targetId=(int)$_POST['target_user_id'];
  $action=$_POST['role_action'];
  if(!in_array($action,['promote_moderator','demote_provider_requester'],true)){exit('Invalid role action');}
  $st=$pdo->prepare('SELECT name,role,status FROM users WHERE id=?');
  $st->execute([$targetId]);
  $target=$st->fetch(PDO::FETCH_ASSOC);
  if(!$target){exit('User not found');}
  if($action==='promote_moderator'){
    if(in_array($target['role'],['admin','moderator'],true)){
      flash('success','This account already has moderator authority or is an admin');
      header('Location:account_review.php');
      exit;
    }
    $pdo->prepare('UPDATE users SET role=? WHERE id=?')->execute(['moderator',$targetId]);
    notify($pdo,$targetId,'Moderator role assigned','An admin assigned you moderator authority. You can now review listings and reports.','moderation');
    flash('success','User promoted to moderator.');
  }else{
    if($target['role']!=='moderator'){
      flash('error','Only moderator accounts can be demoted to provider and requester.');
      header('Location:account_review.php');
      exit;
    }
    $demote=$pdo->prepare('UPDATE users SET role=? WHERE id=? AND role=?');
    $demote->execute(['both',$targetId,'moderator']);
    if($demote->rowCount()!==1){
      flash('error','This account is no longer a moderator.');
      header('Location:account_review.php');
      exit;
    }
    notify($pdo,$targetId,'Moderator role removed','An admin removed your moderator authority. Your account now has provider and requester access.','moderation');
    flash('success','Moderator demoted to provider and requester.');
  }
  header('Location:account_review.php');
  exit;
}
if(isset($_POST['target_user_id'],$_POST['user_action'])){$targetId=(int)$_POST['target_user_id'];$action=$_POST['user_action'];$allowed=['warn','suspend','unsuspend'];if(!in_array($action,$allowed,true)){exit('Invalid account action');}$st=$pdo->prepare('SELECT name,role,status FROM users WHERE id=?');$st->execute([$targetId]);$target=$st->fetch(PDO::FETCH_ASSOC);if(!$target){exit('User not found');}if(in_array($target['role'],['moderator','admin'],true)){exit('Moderator and admin accounts cannot be moderated here');}if($action==='warn'){$pdo->prepare('UPDATE users SET status=? WHERE id=?')->execute([$target['status'],$targetId]);notify($pdo,$targetId,'Account warning','You received a warning for conduct that violates AgriCycle community guidelines. Further violations may lead to suspension.','warning');$note='Warning sent to the account.';}elseif($action==='suspend'){$pdo->prepare("UPDATE users SET status='suspended' WHERE id=?")->execute([$targetId]);notify($pdo,$targetId,'Account suspended','Your AgriCycle account has been suspended for serious or repeated violations.','moderation');$note='Account suspended.';}else{$pdo->prepare("UPDATE users SET status='verified' WHERE id=?")->execute([$targetId]);notify($pdo,$targetId,'Account unsuspended','Your AgriCycle account has been restored and you may use the platform again.','moderation');$note='Account unsuspended.';}flash('success',$note);header('Location:account_review.php');exit;}
if(isset($_POST['request_id'],$_POST['request_action'])){$requestId=(int)$_POST['request_id'];$action=$_POST['request_action'];$allowed=['remove','restore'];if(!in_array($action,$allowed,true)){exit('Invalid request action');}$st=$pdo->prepare('SELECT r.*,u.name requester,u.role FROM requests r JOIN users u ON u.id=r.requester_id WHERE r.id=?');$st->execute([$requestId]);$request=$st->fetch(PDO::FETCH_ASSOC);if(!$request){exit('Request not found');}if(in_array($request['role'],['moderator','admin'],true)){exit('Moderator and admin requests cannot be moderated here');}if($action==='remove'){$pdo->prepare("UPDATE requests SET status='removed' WHERE id=?")->execute([$requestId]);$pdo->prepare('DELETE FROM comments WHERE target_type=? AND target_id=?')->execute(['request',$requestId]);notify($pdo,(int)$request['requester_id'],'Request removed','One of your requests was removed for violating AgriCycle community guidelines.','moderation');$note='Request content removed.';}else{$pdo->prepare("UPDATE requests SET status='pending' WHERE id=?")->execute([$requestId]);notify($pdo,(int)$request['requester_id'],'Request restored','One of your requests was restored.','moderation');$note='Request restored.';}flash('success',$note);header('Location:account_review.php');exit;}
$pendingUsers=$pdo->query("SELECT id,name,barangay,role FROM users WHERE status='pending' AND email_verified=1 ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$users=$pdo->query("SELECT id,name,email,phone,role,status,barangay FROM users ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$requests=$pdo->query("SELECT r.*,l.title,u.name requester FROM requests r JOIN listings l ON l.id=r.listing_id JOIN users u ON u.id=r.requester_id ORDER BY r.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$pageTitle='Account & Content Review | AgriCycle';require 'includes/header.php';
?>
<main class="dashboard-page"><div class="container"><div class="page-heading"><div><p class="eyebrow-text">COMMUNITY OVERSIGHT</p><h1>Account &amp; content review</h1></div></div><?php if($m=flash('success')):?><div class="alert alert-success"><?=h($m)?></div><?php endif;?><?php if($m=flash('error')):?><div class="alert alert-danger"><?=h($m)?></div><?php endif;?>
<section><h2 class="subheading">Accounts awaiting verification</h2><div class="table-card"><table class="table"><thead><tr><th>Account</th><th>Barangay</th><th>Role</th><th>Action</th></tr></thead><tbody><?php foreach($pendingUsers as$user):?><tr><td><?=h($user['name'])?></td><td><?=h($user['barangay'])?></td><td><?=h($user['role']==='both'?'Provider and requester':ucfirst($user['role']))?></td><td><form method="post" class="action-buttons"><?=csrfField()?><input type="hidden" name="user_id" value="<?=intval($user['id'])?>"><button name="verify" value="verified" class="btn btn-sm btn-green">Verify</button><button name="verify" value="rejected" class="btn btn-sm btn-light">Reject</button></form></td></tr><?php endforeach;if(!$pendingUsers):?><tr><td colspan="4" class="text-center py-4">No accounts awaiting verification.</td></tr><?php endif;?></tbody></table></div></section>
<section><h2 class="subheading">Accounts</h2><div class="table-card"><table class="table"><thead><tr><th>Account</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach($users as$user):?><tr><td><strong><?=h($user['name'])?></strong><small class="d-block text-muted"><?=h($user['email'])?><br><?=h($user['phone'])?></small></td><td><?=h(ucfirst($user['role']))?></td><td><span class="status <?=h($user['status'])?>"><?=h(ucwords(str_replace('_',' ',$user['status'])) )?></span></td><td><?php if(!in_array($user['role'],['moderator','admin'],true)):?><form method="post" class="action-buttons"><?=csrfField()?><input type="hidden" name="target_user_id" value="<?=intval($user['id'])?>"><button name="user_action" value="warn" class="btn btn-sm btn-warning">Warn</button><button name="user_action" value="suspend" class="btn btn-sm btn-danger">Suspend</button><button name="user_action" value="unsuspend" class="btn btn-sm btn-green">Unsuspend</button><?php if(($currentUser['role']??'')==='admin'):?> <button name="role_action" value="promote_moderator" class="btn btn-sm btn-outline-green">Promote to moderator</button><?php endif;?></form><?php else:?><small class="text-muted"><?= $user['role']==='moderator'?'Moderator authority':'Protected role'?></small><?php if(($currentUser['role']??'')==='admin'&&$user['role']==='moderator'):?><form method="post" class="action-buttons"><?=csrfField()?><input type="hidden" name="target_user_id" value="<?=intval($user['id'])?>"><button name="role_action" value="demote_provider_requester" class="btn btn-sm btn-outline-danger">Demote to provider &amp; requester</button></form><?php endif;?><?php endif;?></td></tr><?php endforeach;?></tbody></table></div></section>
<section class="mt-4"><h2 class="subheading">Request content</h2><div class="table-card"><table class="table"><thead><tr><th>Request</th><th>Requester</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach($requests as$request):?><tr><td><strong><?=h($request['title'])?></strong><small class="d-block text-muted"><?=h($request['quantity'])?> · <?=h($request['message'])?></small></td><td><?=h($request['requester'])?></td><td><span class="status <?=h($request['status'])?>"><?=h(ucwords(str_replace('_',' ',$request['status'])) )?></span></td><td><form method="post" class="action-buttons"><?=csrfField()?><input type="hidden" name="request_id" value="<?=intval($request['id'])?>"><button name="request_action" value="remove" class="btn btn-sm btn-danger">Remove content</button><button name="request_action" value="restore" class="btn btn-sm btn-green">Restore</button></form></td></tr><?php endforeach;if(!$requests):?><tr><td colspan="4" class="text-center py-4">No requests found.</td></tr><?php endif;?></tbody></table></div></section></div></main>
<?php require 'includes/footer.php'; ?>
