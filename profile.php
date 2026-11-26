<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
requireLogin();
$current=currentUser();
$profileId=(int)($_GET['id']??$current['id']);
$isOwner=$profileId===(int)$current['id'];

if($_SERVER['REQUEST_METHOD']==='POST'&&$isOwner){
  try{
    $action=$_POST['profile_action']??'save_profile';
    if($action==='add_gallery_image'){
      $image=saveUploadedImage('gallery_image','uploads/profiles');
      if(!$image){throw new RuntimeException('Choose an image to add to your gallery');}
      $pdo->prepare('INSERT INTO profile_gallery(user_id,image,caption) VALUES(?,?,?)')->execute([$profileId,$image,trim($_POST['gallery_caption']??'')]);
      flash('success','Gallery image added.');
    }elseif($action==='delete_gallery_image'){
      $galleryId=(int)($_POST['gallery_id']??0);
      $stmt=$pdo->prepare('SELECT image FROM profile_gallery WHERE id=? AND user_id=?');
      $stmt->execute([$galleryId,$profileId]);
      $image=$stmt->fetchColumn();
      if(!$image){throw new RuntimeException('Gallery image not found');}
      $pdo->prepare('DELETE FROM profile_gallery WHERE id=? AND user_id=?')->execute([$galleryId,$profileId]);
      if(strpos($image,'uploads/profiles/')===0){
        $imagePath=__DIR__.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$image);
        if(is_file($imagePath)){@unlink($imagePath);}
      }
      flash('success','Gallery image removed.');
    }elseif($action==='change_password'){
      $currentPassword=is_string($_POST['current_password']??null)?$_POST['current_password']:'';
      $newPassword=is_string($_POST['new_password']??null)?$_POST['new_password']:'';
      $confirmPassword=is_string($_POST['confirm_password']??null)?$_POST['confirm_password']:'';
      if($currentPassword===''||$newPassword===''||$confirmPassword===''){
        throw new RuntimeException('Complete all password fields.');
      }
      if(strlen($newPassword)<6||strlen($newPassword)>1024){
        throw new RuntimeException('Your new password must be between 6 and 1024 characters.');
      }
      if(!hash_equals($newPassword,$confirmPassword)){
        throw new RuntimeException('The new passwords do not match.');
      }
      $passwordStmt=$pdo->prepare('SELECT password FROM users WHERE id=?');
      $passwordStmt->execute([$profileId]);
      $storedPassword=$passwordStmt->fetchColumn();
      if(!is_string($storedPassword)||!password_verify($currentPassword,$storedPassword)){
        throw new RuntimeException('Your current password is incorrect.');
      }
      if(password_verify($newPassword,$storedPassword)){
        throw new RuntimeException('Choose a new password different from your current password.');
      }
      $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($newPassword,PASSWORD_DEFAULT),$profileId]);
      regenerateSession();
      rotateCsrfToken();
      $_SESSION['_last_activity']=time();
      flash('success','Password changed successfully.');
    }elseif($action==='save_profile'){
      $picture=saveUploadedImage('profile_picture','uploads/profiles');
      $phone=normalizePhone($_POST['phone']??'');
      if(!preg_match('/^09\d{9}$/',$phone)){throw new RuntimeException('Enter a valid Philippine mobile number');}
      $age=(int)($_POST['age']??0);
      if($age<13||$age>120){throw new RuntimeException('Enter a valid age between 13 and 120');}
      $name=trim($_POST['name']??'');
      if($name===''){throw new RuntimeException('Display name cannot be empty');}
      $phoneUsers=$pdo->prepare('SELECT id,phone FROM users WHERE id!=?');
      $phoneUsers->execute([$profileId]);
      foreach($phoneUsers->fetchAll(PDO::FETCH_ASSOC) as$phoneUser){
        if(normalizePhone($phoneUser['phone'])===$phone){throw new RuntimeException('This phone number is already used by another account');}
      }

      $bio=trim($_POST['bio']??'');
      $gender=trim($_POST['gender']??'');
      $farmBusiness=trim($_POST['farm_business']??'');
      $cropWasteInterests=trim($_POST['crop_waste_interests']??'');
      $hidePhone=isset($_POST['hide_phone'])?1:0;
      $hideAddress=isset($_POST['hide_address'])?1:0;
      $hideBio=isset($_POST['hide_bio'])?1:0;
      $hideGender=isset($_POST['hide_gender'])?1:0;
      $hideFarmBusiness=isset($_POST['hide_farm_business'])?1:0;
      $hideCropWasteInterests=isset($_POST['hide_crop_waste_interests'])?1:0;
      $hideStats=isset($_POST['hide_stats'])?1:0;
      $hideGallery=isset($_POST['hide_gallery'])?1:0;
      $address=trim($_POST['address']??'');
      $barangay=trim($_POST['barangay']??'');
      if(strlen($name)>100||strlen($address)>255||strlen($barangay)>100||strlen($bio)>1000||strlen($gender)>80||strlen($farmBusiness)>2000||strlen($cropWasteInterests)>2000){
        throw new RuntimeException('One or more profile fields exceed their allowed length.');
      }
      if($barangay!==''&&!in_array($barangay,barangayOptions(),true)){
        throw new RuntimeException('Choose a valid barangay.');
      }

      if($picture){
        $old=$pdo->prepare('SELECT profile_picture FROM users WHERE id=?');
        $old->execute([$profileId]);
        $oldPicture=$old->fetchColumn();
        $pdo->prepare('UPDATE users SET name=?,phone=?,age=?,barangay=?,address=?,bio=?,gender=?,farm_business=?,crop_waste_interests=?,hide_phone=?,hide_address=?,hide_bio=?,hide_gender=?,hide_farm_business=?,hide_crop_waste_interests=?,hide_stats=?,hide_gallery=?,profile_picture=? WHERE id=?')->execute([
          $name,$phone,$age,$barangay,$address,$bio,$gender,$farmBusiness,$cropWasteInterests,$hidePhone,$hideAddress,$hideBio,$hideGender,$hideFarmBusiness,$hideCropWasteInterests,$hideStats,$hideGallery,$picture,$profileId
        ]);
        if($oldPicture&&strpos($oldPicture,'uploads/profiles/')===0){
          $oldPath=__DIR__.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$oldPicture);
          if(is_file($oldPath)){@unlink($oldPath);}
        }
      }else{
        $pdo->prepare('UPDATE users SET name=?,phone=?,age=?,barangay=?,address=?,bio=?,gender=?,farm_business=?,crop_waste_interests=?,hide_phone=?,hide_address=?,hide_bio=?,hide_gender=?,hide_farm_business=?,hide_crop_waste_interests=?,hide_stats=?,hide_gallery=? WHERE id=?')->execute([
          $name,$phone,$age,$barangay,$address,$bio,$gender,$farmBusiness,$cropWasteInterests,$hidePhone,$hideAddress,$hideBio,$hideGender,$hideFarmBusiness,$hideCropWasteInterests,$hideStats,$hideGallery,$profileId
        ]);
      }
      $_SESSION['user']['name']=$name;
      $_SESSION['user']['phone']=$phone;
      $_SESSION['user']['age']=$age;
      $_SESSION['user']['barangay']=$barangay;
      $_SESSION['user']['address']=$address;
      if($picture){$_SESSION['user']['profile_picture']=$picture;}
      flash('success','Profile updated.');
    }else{
      http_response_code(400);
      exit('Invalid profile action');
    }
  }catch(Throwable $e){
    flash('error',$e->getMessage());
  }
  header('Location:profile.php');
  exit;
}

$stmt=$pdo->prepare('SELECT id,name,email,phone,barangay,address,age,profile_picture,hide_phone,hide_address,bio,gender,farm_business,crop_waste_interests,hide_bio,hide_gender,hide_farm_business,hide_crop_waste_interests,hide_stats,hide_gallery FROM users WHERE id=?');
$stmt->execute([$profileId]);
$profile=$stmt->fetch(PDO::FETCH_ASSOC);
if(!$profile){http_response_code(404);exit('Profile not found');}

$statsQuery=$pdo->prepare('SELECT
  (SELECT COUNT(*) FROM listings WHERE provider_id=? AND status=\'approved\' AND (availability_until IS NULL OR availability_until>=CURRENT_DATE)) AS active_listings,
  (SELECT COUNT(*) FROM requests WHERE requester_id=? AND status IN (\'accepted\',\'completed\')) AS successful_requests,
  (SELECT COUNT(DISTINCT r.id) FROM requests r JOIN listings l ON l.id=r.listing_id WHERE r.status=\'completed\' AND (r.requester_id=? OR l.provider_id=?)) AS completed_exchanges');
$statsQuery->execute([$profileId,$profileId,$profileId,$profileId]);
$stats=$statsQuery->fetch(PDO::FETCH_ASSOC);
$galleryQuery=$pdo->prepare('SELECT id,image,caption FROM profile_gallery WHERE user_id=? ORDER BY created_at DESC,id DESC');
$galleryQuery->execute([$profileId]);
$gallery=$galleryQuery->fetchAll(PDO::FETCH_ASSOC);

$pageTitle=h($profile['name'].' Profile').' | AgriCycle';
require 'includes/header.php';
?>
<main class="dashboard-page"><div class="container">
  <div class="page-heading"><div><p class="eyebrow-text">COMMUNITY PROFILE</p><h1><?=h($profile['name'])?></h1></div></div>
  <?php if($m=flash('success')):?><div class="alert alert-success"><?=h($m)?></div><?php endif;?>
  <?php if($m=flash('error')):?><div class="alert alert-danger"><?=h($m)?></div><?php endif;?>
  <div class="profile-layout">
    <div class="profile-sidebar-column">
    <aside class="profile-card">
      <div class="profile-picture-wrap"><?php if(!empty($profile['profile_picture'])):?><img src="profile_picture.php?id=<?=intval($profile['id'])?>" alt="<?=h($profile['name'])?>" class="profile-picture"><?php else:?><div class="profile-picture profile-placeholder"><?=h(strtoupper(substr($profile['name'],0,1)))?></div><?php endif;?></div>
      <h2><?=h($profile['name'])?></h2>
      <div class="profile-info">
        <span><strong>Age</strong><?=!empty($profile['age'])?intval($profile['age']):'Not specified'?></span>
        <span><strong>Barangay</strong><?=h($profile['barangay']?:'Not specified')?></span>
        <span><strong>Address</strong><?=!$isOwner&&!empty($profile['hide_address'])?'Hidden':h($profile['address']?:'Not specified')?></span>
        <span><strong>Phone</strong><?=!$isOwner&&!empty($profile['hide_phone'])?'Hidden':h($profile['phone']?:'Not specified')?></span>
      </div>
    </aside>
      <section class="profile-section profile-about">
        <h2 class="subheading">About</h2>
        <div class="profile-detail-grid">
          <div><strong>Short bio</strong><p><?=!$isOwner&&!empty($profile['hide_bio'])?'Hidden':nl2br(h($profile['bio']?:'Not provided'))?></p></div>
          <div><strong>Gender</strong><p><?=!$isOwner&&!empty($profile['hide_gender'])?'Hidden':h($profile['gender']?:'Not provided')?></p></div>
          <div><strong>Farm / business or agricultural activities</strong><p><?=!$isOwner&&!empty($profile['hide_farm_business'])?'Hidden':nl2br(h($profile['farm_business']?:'Not provided'))?></p></div>
          <div><strong>Crop-waste interests</strong><p><?=!$isOwner&&!empty($profile['hide_crop_waste_interests'])?'Hidden':nl2br(h($profile['crop_waste_interests']?:'Not provided'))?></p></div>
        </div>
      </section>
    </div>
    <div class="profile-main">
      <?php if($isOwner||empty($profile['hide_stats'])):?><section class="profile-section">
        <h2 class="subheading">Activity</h2>
        <div class="profile-stats">
          <div class="stat-card"><span>Active listings</span><strong><?=intval($stats['active_listings'])?></strong></div>
          <div class="stat-card"><span>Completed exchanges</span><strong><?=intval($stats['completed_exchanges'])?></strong></div>
          <div class="stat-card"><span>Successful requests</span><strong><?=intval($stats['successful_requests'])?></strong></div>
        </div>
      </section><?php else:?><section class="profile-section"><h2 class="subheading">Activity</h2><p class="profile-hidden">Hidden for privacy</p></section><?php endif;?>
      <?php if($isOwner||empty($profile['hide_gallery'])):?><section class="profile-section">
        <h2 class="subheading">Farm and product gallery</h2>
        <?php if($gallery):?><div class="profile-gallery"><?php foreach($gallery as$item):?><figure class="profile-gallery-item"><img src="profile_gallery_image.php?id=<?=intval($item['id'])?>" alt="<?=h($item['caption']?:'Farm or agricultural product')?>"><figcaption><?=h($item['caption']?:'Farm or agricultural product')?></figcaption><?php if($isOwner):?><form method="post"><?=csrfField()?><input type="hidden" name="profile_action" value="delete_gallery_image"><input type="hidden" name="gallery_id" value="<?=intval($item['id'])?>"><button class="btn btn-sm btn-outline-danger">Remove image</button></form><?php endif;?></figure><?php endforeach;?></div><?php elseif($isOwner):?><p class="profile-muted">Add photos of your farm, crops, or agricultural products.</p><?php else:?><p class="profile-muted">No gallery images yet.</p><?php endif;?>
        <?php if($isOwner):?><form method="post" enctype="multipart/form-data" class="gallery-upload-form"><?=csrfField()?><input type="hidden" name="profile_action" value="add_gallery_image"><label for="galleryImage">Add a gallery image</label><input class="form-control" id="galleryImage" type="file" name="gallery_image" accept="image/jpeg,image/png,image/webp" required><label for="galleryCaption">Caption</label><input class="form-control" id="galleryCaption" name="gallery_caption" maxlength="255" placeholder="Farm, crop, or product"><button class="btn btn-green mt-3">Add to gallery</button></form><?php endif;?>
      </section><?php else:?><section class="profile-section"><h2 class="subheading">Farm and product gallery</h2><p class="profile-hidden">Hidden for privacy</p></section><?php endif;?>

      <?php if($isOwner):?><section class="profile-edit table-card"><form method="post" enctype="multipart/form-data"><?=csrfField()?>
        <input type="hidden" name="profile_action" value="save_profile">
        <h2 class="subheading">Edit profile</h2>
        <div class="row g-3">
          <div class="col-md-6"><label>Display name</label><input class="form-control" name="name" value="<?=h($profile['name'])?>" required></div>
          <div class="col-md-3"><label>Age</label><input class="form-control" name="age" type="number" min="13" max="120" value="<?=h($profile['age'])?>" required></div>
          <div class="col-md-3"><label>Phone</label><input class="form-control" name="phone" type="tel" inputmode="tel" maxlength="13" pattern="(?:09[0-9]{9}|\+63[0-9]{10}|63[0-9]{10})" title="Enter 09 followed by 9 digits, or +63 followed by 10 digits." value="<?=h(normalizePhone($profile['phone']))?>" required></div>
          <div class="col-md-6"><label>Barangay</label><select class="form-control" name="barangay"><option value="">Select barangay</option><?php foreach(barangayOptions() as$barangay):?><option value="<?=h($barangay)?>" <?=$profile['barangay']===$barangay?'selected':''?>><?=h($barangay)?></option><?php endforeach;?></select></div>
          <div class="col-md-6"><label>Address</label><input class="form-control" name="address" value="<?=h($profile['address'])?>"></div>
          <div class="col-12"><label>Profile picture</label><input class="form-control" type="file" name="profile_picture" accept="image/jpeg,image/png,image/webp"></div>
          <div class="col-md-6"><label>Short bio</label><textarea class="form-control" name="bio" rows="3" maxlength="1000"><?=h($profile['bio'])?></textarea></div>
          <div class="col-md-6"><label>Gender</label><input class="form-control" name="gender" maxlength="80" value="<?=h($profile['gender'])?>" placeholder="Optional"></div>
          <div class="col-md-6"><label>Farm / business or agricultural activities</label><textarea class="form-control" name="farm_business" rows="3" maxlength="2000"><?=h($profile['farm_business'])?></textarea></div>
          <div class="col-md-6"><label>Crop-waste interests</label><textarea class="form-control" name="crop_waste_interests" rows="3" maxlength="2000" placeholder="e.g. rice straw for composting"><?=h($profile['crop_waste_interests'])?></textarea></div>
          <div class="col-12"><h3 class="profile-visibility-heading">Visibility to other users</h3></div>
          <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="hide_phone" id="hidePhone" <?=$profile['hide_phone']?'checked':''?>><label class="form-check-label" for="hidePhone">Hide phone number</label></div></div>
          <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="hide_address" id="hideAddress" <?=$profile['hide_address']?'checked':''?>><label class="form-check-label" for="hideAddress">Hide address</label></div></div>
          <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="hide_bio" id="hideBio" <?=$profile['hide_bio']?'checked':''?>><label class="form-check-label" for="hideBio">Hide bio</label></div></div>
          <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="hide_gender" id="hideGender" <?=$profile['hide_gender']?'checked':''?>><label class="form-check-label" for="hideGender">Hide gender</label></div></div>
          <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="hide_farm_business" id="hideFarmBusiness" <?=$profile['hide_farm_business']?'checked':''?>><label class="form-check-label" for="hideFarmBusiness">Hide farm / business details</label></div></div>
          <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="hide_crop_waste_interests" id="hideCropWasteInterests" <?=$profile['hide_crop_waste_interests']?'checked':''?>><label class="form-check-label" for="hideCropWasteInterests">Hide crop-waste interests</label></div></div>
          <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="hide_stats" id="hideStats" <?=$profile['hide_stats']?'checked':''?>><label class="form-check-label" for="hideStats">Hide activity counts</label></div></div>
          <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="hide_gallery" id="hideGallery" <?=$profile['hide_gallery']?'checked':''?>><label class="form-check-label" for="hideGallery">Hide farm and product gallery</label></div></div>
        </div>
        <button class="btn btn-green mt-3">Save profile</button>
      </form></section><?php endif;?>
      <?php if($isOwner):?><section class="profile-edit table-card"><form method="post"><?=csrfField()?>
        <input type="hidden" name="profile_action" value="change_password">
        <h2 class="subheading">Change password</h2>
        <p>Manage your primary email and set a verified backup email for account recovery. <a href="account_email.php">Manage email addresses</a></p>
        <div class="row g-3">
          <div class="col-12"><label for="currentPassword">Current password</label><div class="input-group"><input class="form-control" id="currentPassword" type="password" name="current_password" autocomplete="current-password" required><button class="btn btn-outline-green" type="button" data-password-toggle="currentPassword" aria-label="Show password" aria-pressed="false">Show</button></div></div>
          <div class="col-md-6"><label for="newPassword">New password</label><div class="input-group"><input class="form-control" id="newPassword" type="password" name="new_password" minlength="6" maxlength="1024" autocomplete="new-password" required><button class="btn btn-outline-green" type="button" data-password-toggle="newPassword" aria-label="Show password" aria-pressed="false">Show</button></div></div>
          <div class="col-md-6"><label for="confirmPassword">Confirm new password</label><div class="input-group"><input class="form-control" id="confirmPassword" type="password" name="confirm_password" minlength="6" maxlength="1024" autocomplete="new-password" required><button class="btn btn-outline-green" type="button" data-password-toggle="confirmPassword" aria-label="Show password" aria-pressed="false">Show</button></div></div>
        </div>
        <button class="btn btn-green mt-3">Change password</button>
      </form></section><?php endif;?>
    </div>
  </div>
</div></main>
<?php require 'includes/footer.php';?>
