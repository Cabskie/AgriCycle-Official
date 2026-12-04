<?php
require_once __DIR__.'/includes/db.php';
require_once __DIR__.'/includes/functions.php';
requireVerified();

$captureId=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if(!$captureId||$captureId<1){http_response_code(404);exit;}
$user=currentUser();
$captureQuery=$pdo->prepare('SELECT image FROM camera_captures WHERE id=? AND user_id=?');
$captureQuery->execute([(int)$captureId,(int)$user['id']]);
$image=$captureQuery->fetchColumn();
$imagePath=$image?cameraCaptureAbsolutePath($image):null;
if(!$imagePath){http_response_code(404);exit;}

$imageInfo=@getimagesize($imagePath);
if(!$imageInfo||($imageInfo['mime']??'')!=='image/jpeg'){http_response_code(404);exit;}
header('Content-Type: image/jpeg');
header('Content-Length: '.(string)filesize($imagePath));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($imagePath);
