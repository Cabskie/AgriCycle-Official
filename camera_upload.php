<?php
require_once __DIR__.'/includes/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function cameraUploadResponse($statusCode,array $body){
  http_response_code($statusCode);
  echo json_encode($body);
  exit;
}

if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){
  header('Allow: POST');
  cameraUploadResponse(405,['error'=>'POST is required.']);
}

$requestIsHttps=(!empty($_SERVER['HTTPS'])&&strtolower((string)$_SERVER['HTTPS'])!=='off')
  ||(isset($_SERVER['SERVER_PORT'])&&(int)$_SERVER['SERVER_PORT']===443);
$remoteAddress=(string)($_SERVER['REMOTE_ADDR']??'');
$remoteAddressIsValid=filter_var($remoteAddress,FILTER_VALIDATE_IP)!==false;
$remoteAddressIsPrivate=$remoteAddressIsValid
  &&(in_array(strtolower($remoteAddress),['127.0.0.1','::1'],true)
    ||filter_var($remoteAddress,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE)===false);
$allowLocalDevelopmentHttp=AGRICYCLE_ENV==='development'
  &&getenv('AGRICYCLE_ALLOW_LOCAL_CAMERA_HTTP')==='1'
  &&$remoteAddressIsPrivate;
if(!$requestIsHttps&&!$allowLocalDevelopmentHttp){
  cameraUploadResponse(400,['error'=>'HTTPS is required for camera uploads.']);
}

$contentType=strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''))[0]));
if($contentType!=='image/jpeg'){
  cameraUploadResponse(415,['error'=>'Send a JPEG image with Content-Type: image/jpeg.']);
}

$contentLength=$_SERVER['CONTENT_LENGTH']??null;
if($contentLength!==null&&(!ctype_digit((string)$contentLength)||(int)$contentLength>5*1024*1024)){
  cameraUploadResponse(413,['error'=>'Image must be 5 MB or smaller.']);
}

$deviceToken=$_SERVER['HTTP_X_AGRICYCLE_DEVICE_TOKEN']??'';
if(!is_string($deviceToken)||!preg_match('/^[a-f0-9]{64}$/D',$deviceToken)){
  cameraUploadResponse(401,['error'=>'A valid camera device token is required.']);
}

$deviceQuery=$pdo->prepare("SELECT d.user_id,u.status,u.role FROM camera_devices d JOIN users u ON u.id=d.user_id WHERE d.token_hash=? LIMIT 1");
$deviceQuery->execute([hash('sha256',$deviceToken)]);
$device=$deviceQuery->fetch(PDO::FETCH_ASSOC);
if(!$device||$device['status']!=='verified'||!in_array($device['role'],['provider','both','moderator','admin'],true)){
  cameraUploadResponse(401,['error'=>'Camera device is not authorized.']);
}

$input=fopen('php://input','rb');
if($input===false){
  cameraUploadResponse(400,['error'=>'Could not read the image upload.']);
}
$imageData=stream_get_contents($input,5*1024*1024+1);
fclose($input);
if(!is_string($imageData)||$imageData===''||strlen($imageData)>5*1024*1024){
  cameraUploadResponse(413,['error'=>'Image must be non-empty and 5 MB or smaller.']);
}

$imageInfo=@getimagesizefromstring($imageData);
$mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($imageData);
if(!$imageInfo||$mime!=='image/jpeg'||($imageInfo['mime']??'')!=='image/jpeg'){
  cameraUploadResponse(415,['error'=>'The uploaded data is not a valid JPEG image.']);
}
$width=(int)$imageInfo[0];
$height=(int)$imageInfo[1];
if($width<1||$height<1||$width>12000||$height>12000||$width*$height>40000000){
  cameraUploadResponse(413,['error'=>'Image dimensions are too large.']);
}

$uploadDirectory=__DIR__.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'camera-inbox';
if(!is_dir($uploadDirectory)&&!@mkdir($uploadDirectory,0750,true)&&!is_dir($uploadDirectory)){
  error_log('AgriCycle camera upload could not create the inbox directory.');
  cameraUploadResponse(500,['error'=>'Photo storage is unavailable.']);
}
$fileName=bin2hex(random_bytes(16)).'.jpg';
$absolutePath=$uploadDirectory.DIRECTORY_SEPARATOR.$fileName;
if(file_put_contents($absolutePath,$imageData,LOCK_EX)!==strlen($imageData)){
  if(is_file($absolutePath)){@unlink($absolutePath);}
  error_log('AgriCycle camera upload could not save an image.');
  cameraUploadResponse(500,['error'=>'Photo could not be saved.']);
}

try{
  $captureInsert=$pdo->prepare('INSERT INTO camera_captures(user_id,image) VALUES(?,?)');
  $captureInsert->execute([(int)$device['user_id'],'uploads/camera-inbox/'.$fileName]);
  $captureId=(int)$pdo->lastInsertId();
}catch(PDOException $e){
  @unlink($absolutePath);
  error_log('AgriCycle camera capture database insert failed: '.$e->getMessage());
  cameraUploadResponse(500,['error'=>'Photo could not be registered.']);
}

cameraUploadResponse(201,['ok'=>true,'capture_id'=>$captureId]);
