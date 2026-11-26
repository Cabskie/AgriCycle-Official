<?php
require_once __DIR__.'/includes/db.php';
require_once __DIR__.'/includes/functions.php';
requireVerified();

$commentId=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if(!$commentId||$commentId<1){http_response_code(404);exit;}

$stmt=$pdo->prepare('SELECT target_type,target_id,image FROM comments WHERE id=?');
$stmt->execute([$commentId]);
$comment=$stmt->fetch(PDO::FETCH_ASSOC);
if(!$comment||empty($comment['image'])){http_response_code(404);exit;}

if($comment['target_type']==='listing'){
  $target=$pdo->prepare('SELECT status FROM listings WHERE id=?');
  $target->execute([(int)$comment['target_id']]);
  $status=$target->fetchColumn();
  if($status===false||in_array($status,['hidden','removed'],true)){http_response_code(404);exit;}
}elseif($comment['target_type']==='request'){
  $target=$pdo->prepare('SELECT r.requester_id,r.status,l.provider_id FROM requests r JOIN listings l ON l.id=r.listing_id WHERE r.id=?');
  $target->execute([(int)$comment['target_id']]);
  $request=$target->fetch(PDO::FETCH_ASSOC);
  if(!$request||$request['status']==='removed'){http_response_code(404);exit;}
  $userId=(int)currentUser()['id'];
  if((int)$request['requester_id']!==$userId&&(int)$request['provider_id']!==$userId){http_response_code(403);exit;}
}else{
  http_response_code(404);
  exit;
}

if(!preg_match('#^uploads/comments/([a-f0-9]{32})\.(jpg|png|webp)$#D',(string)$comment['image'],$matches)){
  http_response_code(404);
  exit;
}

$uploadsPath=realpath(__DIR__.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'comments');
$imagePath=$uploadsPath?realpath($uploadsPath.DIRECTORY_SEPARATOR.$matches[1].'.'.$matches[2]):false;
if(!$uploadsPath||!$imagePath||strpos($imagePath,$uploadsPath.DIRECTORY_SEPARATOR)!==0||!is_file($imagePath)||!is_readable($imagePath)){
  http_response_code(404);
  exit;
}

$imageInfo=@getimagesize($imagePath);
$allowedMimes=['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'];
$extension=$matches[2];
if(!$imageInfo||!isset($allowedMimes[$extension])||$imageInfo['mime']!==$allowedMimes[$extension]){
  http_response_code(404);
  exit;
}

header('Content-Type: '.$imageInfo['mime']);
header('Content-Length: '.(string)filesize($imagePath));
header('Content-Disposition: inline; filename="comment-'.$commentId.'.'.$extension.'"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($imagePath);
