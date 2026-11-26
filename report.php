<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
requireVerified();
$u=currentUser();
if(in_array($u['role'],['moderator','admin'],true)){header('Location:review_reports.php');exit;}
$reportedUserId=(int)($_GET['reported_user_id']??$_POST['reported_user_id']??0);
$targetType=$_POST['target_type']??$_GET['target_type']??'user';
$targetId=(int)($_POST['target_id']??$_GET['target_id']??0);
if($_SERVER['REQUEST_METHOD']==='POST'){
  $reason=is_string($_POST['reason']??null)?$_POST['reason']:'';
  $details=is_string($_POST['details']??null)?trim($_POST['details']):'';
  $allowedReasons=['malicious_intent','spam','harassment','fraud','other'];
  $reportedStmt=$pdo->prepare('SELECT id,role,status,email_verified FROM users WHERE id=?');
  $reportedStmt->execute([$reportedUserId]);
  $reportedAccount=$reportedStmt->fetch(PDO::FETCH_ASSOC);
  $targetIsValid=false;
  if($targetType==='user'&&$targetId===0){
    $targetIsValid=true;
  }elseif($targetType==='listing'&&$targetId>0){
    $targetStmt=$pdo->prepare('SELECT provider_id FROM listings WHERE id=?');
    $targetStmt->execute([$targetId]);
    $targetIsValid=(int)$targetStmt->fetchColumn()===$reportedUserId;
  }elseif($targetType==='request'&&$targetId>0){
    $targetStmt=$pdo->prepare('SELECT requester_id,provider_id FROM requests JOIN listings ON listings.id=requests.listing_id WHERE requests.id=?');
    $targetStmt->execute([$targetId]);
    $participants=$targetStmt->fetch(PDO::FETCH_ASSOC);
    $targetIsValid=$participants&&in_array($reportedUserId,[(int)$participants['requester_id'],(int)$participants['provider_id']],true);
  }
  if($reportedUserId<1||$reportedUserId===(int)$u['id']||!$reportedAccount||$reportedAccount['status']!=='verified'||(int)$reportedAccount['email_verified']!==1||in_array($reportedAccount['role'],['admin','moderator'],true)){
    flash('error','Select an eligible, verified user other than yourself.');
  }elseif(!$targetIsValid){
    flash('error','The selected user is not associated with that content.');
  }elseif(!in_array($reason,$allowedReasons,true)){
    flash('error','Select a valid report reason.');
  }elseif(strlen($details)>1000){
    flash('error','Details must be 1000 characters or fewer.');
  }else{
    $stmt=$pdo->prepare('INSERT INTO reports(reporter_id,reported_user_id,target_type,target_id,reason,details,status) VALUES(?,?,?,?,?,?,?)');
    $stmt->execute([$u['id'],$reportedUserId,$targetType,$targetType==='user'?null:$targetId,$reason,$details,'pending']);
    notify($pdo,$u['id'],'Report submitted','Your report is pending review by a barangay moderator.','report');
    $mods=$pdo->query("SELECT id FROM users WHERE role='moderator' OR role='admin'")->fetchAll(PDO::FETCH_COLUMN);
    foreach($mods as$modId){notify($pdo,(int)$modId,'New user report',$u['name'].' submitted a report for review.','report');}
    flash('success','Report submitted. A moderator will review it.');
  }
  header('Location:report.php');exit;
}
$stmt=$pdo->prepare("SELECT id,name,role FROM users WHERE id=? AND status='verified' AND email_verified=1 AND role NOT IN ('admin','moderator')");$stmt->execute([$reportedUserId]);$reported=$reportedUserId?$stmt->fetch(PDO::FETCH_ASSOC):null;
if(!$reported){$stmt=$pdo->prepare("SELECT id,name,role FROM users WHERE id<>? AND status='verified' AND email_verified=1 AND role NOT IN ('admin','moderator') ORDER BY name");$stmt->execute([(int)$u['id']]);$reportedRows=$stmt->fetchAll(PDO::FETCH_ASSOC);}else{$reportedRows=[];}
$stmt=$pdo->prepare("SELECT r.*,u.name reported_name FROM reports r JOIN users u ON u.id=r.reported_user_id WHERE r.reporter_id=? ORDER BY r.created_at DESC");$stmt->execute([$u['id']]);$myReports=$stmt->fetchAll(PDO::FETCH_ASSOC);
$pageTitle='Report user | AgriCycle';require 'includes/header.php';
?>
<main class="dashboard-page"><div class="container"><div class="page-heading"><div><p class="eyebrow-text">SAFETY REPORT</p><h1>Report a user</h1></div></div><div class="auth-card report-form-card"><?php if($m=flash('success')):?><div class="alert alert-success"><?=h($m)?></div><?php endif;?><?php if($m=flash('error')):?><div class="alert alert-danger"><?=h($m)?></div><?php endif;?>
<form method="post"><?=csrfField()?><input type="hidden" name="target_type" value="<?=h($targetType)?>"><input type="hidden" name="target_id" value="<?=$targetId?>"><label>Reported user</label><?php if($reported):?><input type="hidden" name="reported_user_id" value="<?=$reported['id']?>"><input class="form-control" value="<?=h($reported['name'])?>" readonly><?php else:?><select class="form-control" name="reported_user_id" required><option value="">Select a user</option><?php foreach($reportedRows as$r):?><option value="<?=$r['id']?>"><?=h($r['name'])?></option><?php endforeach;?></select><?php endif;?>
<label>Reason</label><select class="form-control" name="reason" required><option value="">Select reason</option><option value="malicious_intent">Malicious intent</option><option value="spam">Spam or repeated unwanted posts</option><option value="harassment">Harassment or abuse</option><option value="fraud">Fraud or misleading activity</option><option value="other">Other</option></select><label>Details</label><textarea class="form-control" name="details" rows="5" maxlength="1000" placeholder="Describe what happened and include useful context."></textarea><button class="btn btn-green w-100 mt-3">Submit report</button></form></div>
<div class="mt-4"><h2 class="subheading">My reports</h2><div class="table-card"><table class="table"><thead><tr><th>Reported user</th><th>Reason</th><th>Status</th><th>Submitted</th></tr></thead><tbody><?php foreach($myReports as$r):?><tr><td><strong><?=h($r['reported_name'])?></strong></td><td><?=h(ucwords(str_replace('_',' ',$r['reason'])))?></td><td><span class="status <?=h($r['status'])?>"><?=h(ucwords(str_replace('_',' ',$r['status'])))?></span></td><td><?=h(date('M d, Y',strtotime($r['created_at'])))?></td></tr><?php endforeach;if(!$myReports):?><tr><td colspan="4" class="text-center py-4">You have not submitted any reports.</td></tr><?php endif;?></tbody></table></div></div></div></main>
<?php require 'includes/footer.php'; ?>
