<?php
require_once __DIR__.'/includes/db.php';
require_once __DIR__.'/includes/functions.php';
$viewer=currentUser();

if(isset($_GET['id'])){
  $profileId=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
}elseif($viewer){
  $profileId=(int)$viewer['id'];
}else{
  http_response_code(404);
  exit;
}
if(!$profileId||$profileId<1){http_response_code(404);exit;}

if($viewer){
  $stmt=$pdo->prepare('SELECT profile_picture FROM users WHERE id=?');
}else{
  $stmt=$pdo->prepare("SELECT u.profile_picture FROM users u WHERE u.id=? AND EXISTS (SELECT 1 FROM listings l WHERE l.provider_id=u.id AND l.status='approved' AND (l.availability_until IS NULL OR l.availability_until>=CURRENT_DATE))");
}
$stmt->execute([$profileId]);
$image=$stmt->fetchColumn();
if(!is_string($image)||!preg_match('#^uploads/profiles/([a-f0-9]{32})\.(jpg|png|webp)$#D',$image,$matches)){
  http_response_code(404);
  exit;
}

$uploadsPath=realpath(__DIR__.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'profiles');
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
header('Content-Disposition: inline; filename="profile-'.$profileId.'.'.$extension.'"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($imagePath);
