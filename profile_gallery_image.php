<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
requireLogin();

$galleryId=(int)($_GET['id']??0);
$stmt=$pdo->prepare('SELECT g.user_id,g.image,u.hide_gallery FROM profile_gallery g JOIN users u ON u.id=g.user_id WHERE g.id=?');
$stmt->execute([$galleryId]);
$image=$stmt->fetch(PDO::FETCH_ASSOC);
if(!$image){http_response_code(404);exit;}
if((int)$image['user_id']!==(int)currentUser()['id']&&!empty($image['hide_gallery'])){http_response_code(403);exit;}
if(!preg_match('#^uploads/profiles/[a-f0-9]{32}\.(?:jpg|png|gif|webp)$#',$image['image'])){http_response_code(404);exit;}

$imagePath=__DIR__.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$image['image']);
$imageInfo=is_file($imagePath)?getimagesize($imagePath):false;
if(!$imageInfo){http_response_code(404);exit;}

header('Content-Type: '.$imageInfo['mime']);
header('Content-Length: '.filesize($imagePath));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($imagePath);
