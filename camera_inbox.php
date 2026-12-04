<?php
require_once __DIR__.'/includes/db.php';
require_once __DIR__.'/includes/functions.php';
requireVerified();
$u=currentUser();
if(!isProvider()){http_response_code(403);exit('Only providers can use the camera inbox.');}

if($_SERVER['REQUEST_METHOD']==='POST'){
  $action=$_POST['camera_action']??'';
  if($action==='generate_token'){
    $deviceToken=bin2hex(random_bytes(32));
    try{
      $pdo->beginTransaction();
      $pdo->prepare('DELETE FROM camera_devices WHERE user_id=?')->execute([(int)$u['id']]);
      $pdo->prepare('INSERT INTO camera_devices(user_id,token_hash) VALUES(?,?)')->execute([(int)$u['id'],hash('sha256',$deviceToken)]);
      $pdo->commit();
      $_SESSION['camera_device_token_once']=$deviceToken;
      flash('success','Camera token created. Copy it now; it will only be shown once.');
    }catch(PDOException $e){
      if($pdo->inTransaction()){$pdo->rollBack();}
      error_log('AgriCycle camera token creation failed: '.$e->getMessage());
      flash('error','The camera token could not be created.');
    }
  }elseif($action==='revoke_token'){
    try{
      $pdo->prepare('DELETE FROM camera_devices WHERE user_id=?')->execute([(int)$u['id']]);
      unset($_SESSION['camera_device_token_once']);
      flash('success','Camera access revoked. The device token no longer works.');
    }catch(PDOException $e){
      error_log('AgriCycle camera token revocation failed: '.$e->getMessage());
      flash('error','Camera access could not be revoked.');
    }
  }elseif($action==='delete_capture'||$action==='attach_capture'){
    $captureId=filter_var($_POST['capture_id']??null,FILTER_VALIDATE_INT);
    $captureId=$captureId===false?0:(int)$captureId;
    try{
      $captureQuery=$pdo->prepare('SELECT id,image FROM camera_captures WHERE id=? AND user_id=?');
      $captureQuery->execute([$captureId,(int)$u['id']]);
      $capture=$captureQuery->fetch(PDO::FETCH_ASSOC);
      if(!$capture){throw new RuntimeException('That camera photo was not found in your inbox.');}
      $capturePath=cameraCaptureAbsolutePath($capture['image']);
      if(!$capturePath){throw new RuntimeException('The camera photo file is missing or invalid.');}

      if($action==='delete_capture'){
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM camera_captures WHERE id=? AND user_id=?')->execute([$captureId,(int)$u['id']]);
        $pdo->commit();
        if(!@unlink($capturePath)){error_log('AgriCycle could not remove camera capture file '.$capture['image']);}
        flash('success','Camera photo deleted.');
      }else{
        $listingId=filter_var($_POST['listing_id']??null,FILTER_VALIDATE_INT);
        $listingId=$listingId===false?0:(int)$listingId;
        $listingQuery=$pdo->prepare('SELECT id,image FROM listings WHERE id=? AND provider_id=?');
        $listingQuery->execute([$listingId,(int)$u['id']]);
        $listing=$listingQuery->fetch(PDO::FETCH_ASSOC);
        if(!$listing){throw new RuntimeException('Choose one of your own listings.');}

        $pdo->beginTransaction();
        $pdo->prepare('UPDATE listings SET image=? WHERE id=? AND provider_id=?')->execute([$capture['image'],$listingId,(int)$u['id']]);
        $pdo->prepare('DELETE FROM camera_captures WHERE id=? AND user_id=?')->execute([$captureId,(int)$u['id']]);
        $pdo->commit();

        if(!empty($listing['image'])&&$listing['image']!==$capture['image']){
          $oldImagePath=storedUploadAbsolutePath($listing['image']);
          if($oldImagePath&&!@unlink($oldImagePath)){error_log('AgriCycle could not remove replaced listing image '.$listing['image']);}
        }
        flash('success','Camera photo attached to your listing.');
      }
    }catch(RuntimeException $e){
      if($pdo->inTransaction()){$pdo->rollBack();}
      flash('error',$e->getMessage());
    }catch(PDOException $e){
      if($pdo->inTransaction()){$pdo->rollBack();}
      error_log('AgriCycle camera inbox update failed: '.$e->getMessage());
      flash('error','The camera inbox could not be updated.');
    }
  }else{
    flash('error','Invalid camera inbox action.');
  }
  header('Location:camera_inbox.php');
  exit;
}

$tokenQuery=$pdo->prepare('SELECT created_at FROM camera_devices WHERE user_id=?');
$tokenQuery->execute([(int)$u['id']]);
$deviceCreatedAt=$tokenQuery->fetchColumn();
$capturesQuery=$pdo->prepare('SELECT id,image,created_at FROM camera_captures WHERE user_id=? ORDER BY created_at DESC,id DESC');
$capturesQuery->execute([(int)$u['id']]);
$captures=$capturesQuery->fetchAll(PDO::FETCH_ASSOC);
$listingsQuery=$pdo->prepare('SELECT id,title,status FROM listings WHERE provider_id=? ORDER BY created_at DESC');
$listingsQuery->execute([(int)$u['id']]);
$listings=$listingsQuery->fetchAll(PDO::FETCH_ASSOC);
$oneTimeToken=$_SESSION['camera_device_token_once']??null;
unset($_SESSION['camera_device_token_once']);
$pageTitle='Camera Inbox | AgriCycle';
require __DIR__.'/includes/header.php';
?>
<main class="dashboard-page"><div class="container">
  <div class="page-heading"><div><p class="eyebrow-text">ESP32-CAM</p><h1>Camera inbox</h1><p class="text-muted mb-0">Save camera photos here, then attach them to one of your listings.</p></div><div class="d-flex flex-wrap gap-2"><a class="btn btn-green" href="camera_live.php">Live camera</a><a class="btn btn-outline-green" href="listings.php">Back to listings</a></div></div>
  <?php if($m=flash('success')):?><div class="alert alert-success"><?=h($m)?></div><?php endif;?>
  <?php if($m=flash('error')):?><div class="alert alert-danger"><?=h($m)?></div><?php endif;?>

  <section class="table-card p-4 mb-4">
    <h2 class="h5">Connect your ESP32-CAM</h2>
    <p class="text-muted">The live-camera page saves photos through your signed-in browser and does not need this token. Create a device token only if your firmware will upload directly to AgriCycle; keep it secret and enter it only in that firmware.</p>
    <?php if($oneTimeToken):?>
      <div class="alert alert-warning"><strong>Copy this token now—it will not be shown again.</strong><br><code class="d-block text-break mt-2"><?=h($oneTimeToken)?></code></div>
    <?php endif;?>
    <p>Upload endpoint: <code>https://your-site.example/camera_upload.php</code></p>
    <p>Request headers: <code>Content-Type: image/jpeg</code> and <code>X-AgriCycle-Device-Token: &lt;your token&gt;</code></p>
    <div class="d-flex flex-wrap gap-2">
      <form method="post"><?=csrfField()?><input type="hidden" name="camera_action" value="generate_token"><button class="btn btn-green"><?= $deviceCreatedAt?'Rotate device token':'Generate device token' ?></button></form>
      <?php if($deviceCreatedAt):?><form method="post" onsubmit="return confirm('Revoke this camera token? The ESP32 will no longer be able to upload.')"><?=csrfField()?><input type="hidden" name="camera_action" value="revoke_token"><button class="btn btn-outline-danger">Revoke device access</button></form><?php endif;?>
    </div>
    <?php if($deviceCreatedAt):?><small class="text-muted d-block mt-2">A device token is active. Created <?=h(date('M j, Y',strtotime($deviceCreatedAt)))?>.</small><?php endif;?>
  </section>

  <section>
    <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h4 mb-0">Saved camera photos</h2><span class="text-muted"><?=count($captures)?> photo<?=count($captures)===1?'':'s'?></span></div>
    <?php if(!$captures):?>
      <div class="table-card p-4 text-muted">No camera photos yet. Once the ESP32 uploads a JPEG, it will appear here.</div>
    <?php else:?>
      <div class="row g-3">
        <?php foreach($captures as$capture):?>
          <div class="col-sm-6 col-lg-4"><article class="table-card p-3 h-100">
            <span class="badge rounded-pill text-bg-success mb-2">Captured with AgriCycle device</span>
            <img class="img-fluid rounded mb-3" src="camera_capture_image.php?id=<?=intval($capture['id'])?>" alt="Camera capture from <?=h(date('M j, Y g:i a',strtotime($capture['created_at'])))?>">
            <p class="small text-muted">Captured <?=h(date('M j, Y g:i a',strtotime($capture['created_at'])))?></p>
            <?php if($listings):?>
              <form method="post" class="d-grid gap-2"><?=csrfField()?><input type="hidden" name="camera_action" value="attach_capture"><input type="hidden" name="capture_id" value="<?=intval($capture['id'])?>">
                <label class="form-label mb-0" for="listing-<?=intval($capture['id'])?>">Attach to listing</label>
                <select class="form-select" name="listing_id" id="listing-<?=intval($capture['id'])?>" required><option value="">Choose a listing</option><?php foreach($listings as$listing):?><option value="<?=intval($listing['id'])?>"><?=h($listing['title'])?> (<?=h(ucfirst($listing['status']))?>)</option><?php endforeach;?></select>
                <button class="btn btn-green">Attach photo</button>
              </form>
            <?php else:?>
              <p class="small text-muted">Create a listing first, then return here to attach this photo.</p>
            <?php endif;?>
            <form method="post" class="mt-2" onsubmit="return confirm('Delete this camera photo?')"><?=csrfField()?><input type="hidden" name="camera_action" value="delete_capture"><input type="hidden" name="capture_id" value="<?=intval($capture['id'])?>"><button class="btn btn-sm btn-outline-danger w-100">Delete photo</button></form>
          </article></div>
        <?php endforeach;?>
      </div>
    <?php endif;?>
  </section>
</div></main>
<?php require __DIR__.'/includes/footer.php';?>
