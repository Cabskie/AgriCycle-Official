<?php
require_once __DIR__.'/includes/db.php';
require_once __DIR__.'/includes/functions.php';

$listingId=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if(!$listingId||$listingId<1){http_response_code(404);exit;}

$stmt=$pdo->prepare('SELECT provider_id,image,status,availability_until FROM listings WHERE id=?');
$stmt->execute([$listingId]);
$listing=$stmt->fetch(PDO::FETCH_ASSOC);
if(!$listing){http_response_code(404);exit;}

$user=currentUser();
$isOwner=$user&&(int)$listing['provider_id']===(int)$user['id'];
$isAvailable=empty($listing['availability_until'])||$listing['availability_until']>=date('Y-m-d');
if(!$isOwner&&($listing['status']!=='approved'||!$isAvailable)){http_response_code(404);exit;}

if(!preg_match('#^uploads/([a-f0-9]{32})\.(jpg|png|webp)$#i',(string)$listing['image'],$matches)){
  http_response_code(404);
  exit;
}

$uploadsPath=realpath(__DIR__.DIRECTORY_SEPARATOR.'uploads');
$imagePath=realpath(__DIR__.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.$matches[1].'.'.strtolower($matches[2]));
if(!$uploadsPath||!$imagePath||strpos($imagePath,$uploadsPath.DIRECTORY_SEPARATOR)!==0||!is_file($imagePath)||!is_readable($imagePath)){
  http_response_code(404);
  exit;
}

$imageInfo=@getimagesize($imagePath);
$allowedMimes=['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'];
$extension=strtolower($matches[2]);
if(!$imageInfo||!isset($allowedMimes[$extension])||$imageInfo['mime']!==$allowedMimes[$extension]){
  http_response_code(404);
  exit;
}

header('Content-Type: '.$imageInfo['mime']);
header('Content-Length: '.(string)filesize($imagePath));
header('Content-Disposition: inline; filename="listing-'.$listingId.'.'.$extension.'"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($imagePath);
