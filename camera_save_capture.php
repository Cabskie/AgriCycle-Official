<?php
require_once __DIR__.'/includes/db.php';
require_once __DIR__.'/includes/functions.php';
requireVerified();
$user=currentUser();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if(!isProvider()){
  http_response_code(403);
  echo json_encode(['error'=>'Only providers can save camera photos.']);
  exit;
}
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){
  header('Allow: POST');
  http_response_code(405);
  echo json_encode(['error'=>'POST is required.']);
  exit;
}

try{
  $image=saveUploadedImage('capture_image','uploads/camera-inbox');
  if($image===''){throw new RuntimeException('Choose a camera photo to save.');}
}catch(RuntimeException $e){
  http_response_code(400);
  echo json_encode(['error'=>$e->getMessage()]);
  exit;
}

try{
  $captureInsert=$pdo->prepare('INSERT INTO camera_captures(user_id,image) VALUES(?,?)');
  $captureInsert->execute([(int)$user['id'],$image]);
  http_response_code(201);
  echo json_encode(['ok'=>true,'capture_id'=>(int)$pdo->lastInsertId()]);
}catch(PDOException $e){
  $imagePath=cameraCaptureAbsolutePath($image);
  if($imagePath){@unlink($imagePath);}
  error_log('AgriCycle browser camera capture insert failed: '.$e->getMessage());
  http_response_code(500);
  echo json_encode(['error'=>'Photo could not be registered.']);
}
