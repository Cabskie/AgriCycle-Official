<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
requireVerified();
$u=currentUser();
$targetType=$_GET['target_type']??$_POST['target_type']??'';
$targetId=(int)($_GET['target_id']??$_POST['target_id']??0);
if(!in_array($targetType,['listing','request'],true)||$targetId<1){http_response_code(404);exit('Discussion not found');}
if($_SERVER['REQUEST_METHOD']==='POST'){
  $body=trim($_POST['body']??'');
  if($targetType==='request'){
    $check=$pdo->prepare('SELECT r.requester_id,l.provider_id FROM requests r JOIN listings l ON l.id=r.listing_id WHERE r.id=?');
    $check->execute([$targetId]);$participants=$check->fetch(PDO::FETCH_ASSOC);
    if(!$participants||(int)$participants['requester_id']!== (int)$u['id']&&(int)$participants['provider_id']!== (int)$u['id']){http_response_code(403);exit('This request is private to the requester and provider');}
  }
  if(strlen($body)>1000){
    flash('error','Comment must be 1000 characters or fewer');
  }else{
    try{
      $image=saveUploadedImage('comment_image','uploads/comments');
      if($body===''&&$image===''){
        flash('error','Add a comment or image');
      }else{
        $stmt=$pdo->prepare('INSERT INTO comments(target_type,target_id,user_id,body,image) VALUES(?,?,?,?,?)');
        $stmt->execute([$targetType,$targetId,$u['id'],$body,$image]);
        flash('success','Comment added');
      }
    }catch(Throwable $e){
      flash('error',$e->getMessage());
    }
  }
  header('Location:comments.php?target_type='.urlencode($targetType).'&target_id='.$targetId);exit;
}
if($targetType==='listing'){
  $stmt=$pdo->prepare('SELECT l.*,u.name owner_name,u.id owner_id FROM listings l JOIN users u ON u.id=l.provider_id WHERE l.id=?');
  $stmt->execute([$targetId]);$target=$stmt->fetch(PDO::FETCH_ASSOC);if($target&&in_array($target['status'],['hidden','removed'],true)){http_response_code(404);exit('Discussion unavailable');}$title=$target?'Comments on '.$target['title']:'Listing discussion';
}else{
  $stmt=$pdo->prepare('SELECT r.*,l.title,l.provider_id,ru.name requester_name,pu.name provider_name FROM requests r JOIN listings l ON l.id=r.listing_id JOIN users ru ON ru.id=r.requester_id JOIN users pu ON pu.id=l.provider_id WHERE r.id=?');
  $stmt->execute([$targetId]);$target=$stmt->fetch(PDO::FETCH_ASSOC);if($target&&$target['status']==='removed'){http_response_code(404);exit('Discussion unavailable');}if($target&&(int)$target['requester_id']!== (int)$u['id']&&(int)$target['provider_id']!== (int)$u['id']){http_response_code(403);exit('This request is private to the requester and provider');}$title=$target?'Comments on request for '.$target['title']:'Request discussion';
}
if(!$target){http_response_code(404);exit('Discussion not found');}
$stmt=$pdo->prepare('SELECT c.*,u.name,u.role FROM comments c JOIN users u ON u.id=c.user_id WHERE c.target_type=? AND c.target_id=? ORDER BY c.created_at ASC');
$stmt->execute([$targetType,$targetId]);$comments=$stmt->fetchAll(PDO::FETCH_ASSOC);
$pageTitle=h($title).' | AgriCycle';require 'includes/header.php';
?>
<main class="dashboard-page"><div class="container"><div class="page-heading"><div><p class="eyebrow-text">COMMUNITY DISCUSSION</p><h1><?=h($title)?></h1></div><a class="btn btn-outline-green" href="<?= $targetType==='listing'?'index.php':'requests.php'?>">Back</a></div>
<?php if($m=flash('success')):?><div class="alert alert-success"><?=h($m)?></div><?php endif;?><?php if($m=flash('error')):?><div class="alert alert-danger"><?=h($m)?></div><?php endif;?>
<div class="discussion-layout"><section class="discussion-thread"><h2 class="subheading">Comments</h2><?php foreach($comments as$c):?><article class="comment-card"><div class="avatar"><?=h(strtoupper(substr($c['name'],0,1)))?></div><div class="comment-content"><div class="comment-meta"><strong><?=h($c['name'])?></strong><small><?=h(date('M d, Y h:i A',strtotime($c['created_at'])))?></small></div><?php if(trim($c['body'])!==''):?><p><?=nl2br(h($c['body']))?></p><?php endif;?><?php if(!empty($c['image'])):?><img src="comment_image.php?id=<?=intval($c['id'])?>" alt="Comment image" class="comment-image"><?php endif;?></div></article><?php endforeach;if(!$comments):?><div class="table-card empty-mini">No comments yet. Start the discussion.</div><?php endif;?></section>
<aside class="discussion-sidebar"><div class="table-card report-card"><h2 class="subheading">Participants</h2><?php $role=$u['role']??'';$canReport=!in_array($role,['moderator','admin'],true);if($targetType==='listing'):?><p><strong><?=h($target['owner_name'])?></strong><br><small>Listing provider</small></p><?php if($canReport):?><a class="btn btn-sm btn-outline-danger" href="report.php?target_type=listing&amp;target_id=<?=$targetId?>&amp;reported_user_id=<?=$target['owner_id']?>">Report this provider</a><?php endif;?><?php else:?><p><strong><?=h($target['requester_name'])?></strong><br><small>Requester</small></p><p><strong><?=h($target['provider_name'])?></strong><br><small>Provider</small></p><?php if($canReport):?><a class="btn btn-sm btn-outline-danger" href="report.php?target_type=request&amp;target_id=<?=$targetId?>&amp;reported_user_id=<?=$target['requester_id']?>">Report requester</a> <a class="btn btn-sm btn-outline-danger" href="report.php?target_type=request&amp;target_id=<?=$targetId?>&amp;reported_user_id=<?=$target['provider_id']?>">Report provider</a><?php endif;?><?php endif;?></div></aside></div>
<form method="post" class="comment-form" enctype="multipart/form-data"><?=csrfField()?><input type="hidden" name="target_type" value="<?=h($targetType)?>"><input type="hidden" name="target_id" value="<?=$targetId?>"><label for="comment-body">Add a comment</label><textarea id="comment-body" class="form-control" name="body" rows="3" maxlength="1000" placeholder="Ask a question or share helpful information..."></textarea><label for="comment-image" class="mt-3">Attach image <small class="text-muted">(optional)</small></label><input id="comment-image" class="form-control" type="file" name="comment_image" accept="image/jpeg,image/png,image/webp"><button class="btn btn-green mt-3">Post comment</button></form></div></main>
<?php require 'includes/footer.php'; ?>
