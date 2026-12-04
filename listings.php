<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
requireVerified();
$u=currentUser();

function validAvailabilityDate($value){
  if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$value)){return false;}
  $date=DateTime::createFromFormat('!Y-m-d',$value);
  return $date&&$date->format('Y-m-d')===$value&&$value>=date('Y-m-d');
}

function listingText($value,$maxLength,$required=false){
  if(!is_string($value)){throw new RuntimeException('Invalid listing details.');}
  $value=trim($value);
  if(($required&&$value==='')||strlen($value)>$maxLength){throw new RuntimeException('Check the listing details and character limits.');}
  return $value;
}

function formatListingQuantity($amount,$unit){
  if(!is_string($amount)||!preg_match('/^\d+(?:\.\d+)?$/',$amount)||(float)$amount<=0){
    throw new RuntimeException('Enter a quantity greater than zero using numbers only.');
  }
  if(!is_string($unit)||!in_array($unit,['kilograms','grams','sacks'],true)){
    throw new RuntimeException('Choose kilograms, grams, or sacks as the quantity unit.');
  }
  return $amount.' '.$unit;
}

function listingQuantityParts($quantity){
  if(!preg_match('/^\s*(\d+(?:\.\d+)?)\s*([a-zA-Z]*)\s*$/',(string)$quantity,$matches)){
    return ['amount'=>'','unit'=>''];
  }
  $storedUnit=strtolower($matches[2]);
  $unitMap=['kg'=>'kilograms','kilogram'=>'kilograms','kilograms'=>'kilograms','g'=>'grams','gram'=>'grams','grams'=>'grams','sack'=>'sacks','sacks'=>'sacks'];
  return ['amount'=>$matches[1],'unit'=>$unitMap[$storedUnit]??''];
}

if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['listing_action'])){
  if(!isProvider()){http_response_code(403);exit('Only providers can manage listings');}
  if(!in_array($_POST['listing_action'],['delete','edit'],true)){http_response_code(400);exit('Invalid listing action');}
  $listingId=(int)($_POST['listing_id']??0);
  $info=$pdo->prepare('SELECT * FROM listings WHERE id=? AND provider_id=?');
  $info->execute([$listingId,$u['id']]);
  $listing=$info->fetch(PDO::FETCH_ASSOC);
  if(!$listing){http_response_code(403);exit('You can only manage your own listings');}

  if($_POST['listing_action']==='delete'){
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM comments WHERE target_type=? AND target_id=?')->execute(['listing',$listingId]);
    $pdo->prepare('DELETE FROM requests WHERE listing_id=?')->execute([$listingId]);
    if(!empty($listing['image'])&&is_file(__DIR__.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$listing['image']))){@unlink(__DIR__.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$listing['image']));}
    $pdo->prepare('DELETE FROM listings WHERE id=?')->execute([$listingId]);
    $pdo->commit();
    flash('success','Listing deleted');
    header('Location:listings.php');
    exit;
  }

  try{
    $availabilityUntil=$_POST['availability_until']??'';
    if(!validAvailabilityDate($availabilityUntil)){throw new RuntimeException('Choose an Availability Until date of today or later.');}
    $quantity=formatListingQuantity($_POST['quantity']??null,$_POST['quantity_unit']??null);
    $title=listingText($_POST['title']??null,150,true);
    $price=listingText($_POST['price']??'',100);
    $location=listingText($_POST['location']??null,150,true);
    $reuse=listingText($_POST['reuse']??'',255);
    $description=listingText($_POST['description']??'',5000);
    $image=saveUploadedImage('listing_image','uploads');
    $newStatus=in_array($u['role']??'',['moderator','admin'],true)||in_array($listing['status'],['approved','hidden'],true)?'approved':'pending';
    if($image){
      if(!empty($listing['image'])){
        $oldImagePath=__DIR__.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$listing['image']);
        if(is_file($oldImagePath)){@unlink($oldImagePath);}
      }
      $pdo->prepare('UPDATE listings SET title=?,quantity=?,price=?,location=?,reuse=?,description=?,image=?,availability_until=?,status=? WHERE id=?')->execute([
        $title,$quantity,$price,$location,$reuse,$description,$image,$availabilityUntil,$newStatus,$listingId
      ]);
    }else{
      $pdo->prepare('UPDATE listings SET title=?,quantity=?,price=?,location=?,reuse=?,description=?,availability_until=?,status=? WHERE id=?')->execute([
        $title,$quantity,$price,$location,$reuse,$description,$availabilityUntil,$newStatus,$listingId
      ]);
    }
    flash('success',$newStatus==='approved'?'Listing updated. It is visible until '.$availabilityUntil.'.':'Listing updated and submitted for review.');
  }catch(Throwable $e){
    flash('error',$e->getMessage());
  }
  header('Location:listings.php');
  exit;
}

if($_SERVER['REQUEST_METHOD']==='POST'){
  try{
    $availabilityUntil=$_POST['availability_until']??'';
    if(!validAvailabilityDate($availabilityUntil)){throw new RuntimeException('Choose an Availability Until date of today or later.');}
    $quantity=formatListingQuantity($_POST['quantity']??null,$_POST['quantity_unit']??null);
    $title=listingText($_POST['title']??null,150,true);
    $price=listingText($_POST['price']??'',100);
    $location=listingText($_POST['location']??null,150,true);
    $reuse=listingText($_POST['reuse']??'',255);
    $description=listingText($_POST['description']??'',5000);
    $role=grantActivityRole($pdo,$u['id'],'provider');
    $autoApprove=in_array($role,['moderator','admin'],true);
    $image=saveUploadedImage('listing_image','uploads');
    $stmt=$pdo->prepare('INSERT INTO listings(provider_id,title,waste_type,quantity,price,location,reuse,description,image,status,availability_until) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
    $status=$autoApprove?'approved':'pending';
    $stmt->execute([$u['id'],$title,'Crop waste',$quantity,$price,$location,$reuse,$description,$image,$status,$availabilityUntil]);
    if(!$autoApprove){
      $moderatorQuery=$pdo->prepare("SELECT id FROM users WHERE role IN ('moderator','admin') AND id<>?");
      $moderatorQuery->execute([(int)$u['id']]);
      $moderators=$moderatorQuery->fetchAll(PDO::FETCH_COLUMN);
      foreach($moderators as$moderatorId){
        notify($pdo,(int)$moderatorId,'New listing for review',$u['name'].' submitted "'.$title.'" for approval.','listing_review');
      }
    }
    flash('success',$autoApprove?'Listing published. It is now visible until '.$availabilityUntil.'.':'Listing submitted for moderator review.');
  }catch(Throwable $e){
    flash('error',$e->getMessage());
  }
  header('Location:listings.php');
  exit;
}

$stmt=$pdo->prepare('SELECT * FROM listings WHERE provider_id=? ORDER BY created_at DESC');
$stmt->execute([$u['id']]);
$mine=$stmt->fetchAll(PDO::FETCH_ASSOC);
$today=date('Y-m-d');
$pageTitle='My Listings | AgriCycle';
require 'includes/header.php';
?>
<main class="dashboard-page"><div class="container">
  <div class="page-heading"><div><p class="eyebrow-text">YOUR OFFERS</p><h1>Manage listings</h1></div><div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-green" href="camera_inbox.php">Camera inbox</a><button class="btn btn-green" data-bs-toggle="modal" data-bs-target="#listingModal">＋ New listing</button></div></div>
  <?php if($m=flash('success')):?><div class="alert alert-success"><?=h($m)?></div><?php endif;?>
  <?php if($m=flash('error')):?><div class="alert alert-danger"><?=h($m)?></div><?php endif;?>
  <div class="table-card"><table class="table align-middle"><thead><tr><th>Material</th><th>Quantity</th><th>Price</th><th>Availability until</th><th>Status</th><th>Submitted</th><th>Actions</th></tr></thead><tbody>
    <?php foreach($mine as$l):
      $expired=$l['status']==='approved'&&!empty($l['availability_until'])&&$l['availability_until']<$today;
      $statusLabel=$expired?'Expired':ucfirst($l['status']);
    ?><tr>
      <td><strong><?=h($l['title'])?></strong><small class="d-block text-muted"><?=h($l['waste_type'])?></small></td>
      <td><?=h($l['quantity'])?></td>
      <td><?=h($l['price'])?></td>
      <td><?=!empty($l['availability_until'])?h(date('M d, Y',strtotime($l['availability_until']))):'No expiry set'?></td>
      <td><span class="status <?=$expired?'expired':h($l['status'])?>"><?=h($statusLabel)?></span></td>
      <td><?=h(date('M d, Y',strtotime($l['created_at'])))?></td>
      <td><div class="action-buttons">
        <a class="btn btn-sm btn-outline-green" href="comments.php?target_type=listing&amp;target_id=<?=intval($l['id'])?>">Comments</a>
        <button class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#editListing<?=$l['id']?>"><?=$expired?'Extend / repost':'Edit'?></button>
        <form method="post" onsubmit="return confirm('Delete this listing permanently?')"><?=csrfField()?><input type="hidden" name="listing_id" value="<?=intval($l['id'])?>"><button class="btn btn-sm btn-danger" name="listing_action" value="delete">Delete</button></form>
      </div></td>
    </tr><?php endforeach;?>
    <?php if(!$mine):?><tr><td colspan="7" class="text-center py-5">You have not posted any listings yet.</td></tr><?php endif;?>
  </tbody></table></div>
</div></main>

<div class="modal fade" id="listingModal"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content"><form method="post" enctype="multipart/form-data"><?=csrfField()?>
  <div class="modal-header"><h5>Post crop waste</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div class="row g-3">
    <div class="col-md-12"><label>Listing title</label><input class="form-control" name="title" required placeholder="e.g. Dried rice straw"></div>
    <div class="col-md-4"><label>Quantity</label><div class="row g-2"><div class="col-7"><input class="form-control" name="quantity" type="number" min="0.01" step="any" inputmode="decimal" required placeholder="50"></div><div class="col-5"><select class="form-select" name="quantity_unit" required><option value="">Unit</option><option value="kilograms">Kilograms</option><option value="grams">Grams</option><option value="sacks">Sacks</option></select></div></div></div>
    <div class="col-md-4"><label>Price</label><input class="form-control" name="price" value="Free"></div>
    <div class="col-md-4"><label>Location</label><input class="form-control" name="location" required placeholder="Barangay"></div>
    <div class="col-md-6"><label>Availability Until</label><input class="form-control" type="date" name="availability_until" min="<?=$today?>" value="<?=h(date('Y-m-d',strtotime('+30 days')))?>" required></div>
    <div class="col-md-6"><label>Listing image <small class="text-muted">(Recommended)</small></label><input class="form-control" type="file" name="listing_image" accept="image/jpeg,image/png,image/webp"></div>
    <div class="col-12"><label>Possible reuse</label><input class="form-control" name="reuse" placeholder="Composting, mulch, animal feed..."></div>
    <div class="col-12"><label>Description</label><textarea class="form-control" name="description" rows="3"></textarea></div>
  </div></div>
  <div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal" type="button">Cancel</button><button class="btn btn-green"><?=in_array($u['role']??'',['moderator','admin'],true)?'Publish listing':'Submit for review'?></button></div>
</form></div></div></div>

<?php foreach($mine as$l):$quantityParts=listingQuantityParts($l['quantity']);?>
<div class="modal fade" id="editListing<?=intval($l['id'])?>"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content"><form method="post" enctype="multipart/form-data"><?=csrfField()?>
  <input type="hidden" name="listing_id" value="<?=intval($l['id'])?>"><input type="hidden" name="listing_action" value="edit">
  <div class="modal-header"><h5><?=$l['status']==='approved'&&!empty($l['availability_until'])&&$l['availability_until']<$today?'Extend availability / repost':'Edit listing'?></h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div class="row g-3">
    <div class="col-md-12"><label>Listing title</label><input class="form-control" name="title" value="<?=h($l['title'])?>" required></div>
    <div class="col-md-4"><label>Quantity</label><div class="row g-2"><div class="col-7"><input class="form-control" name="quantity" type="number" min="0.01" step="any" inputmode="decimal" value="<?=h($quantityParts['amount'])?>" required></div><div class="col-5"><select class="form-select" name="quantity_unit" required><option value="">Choose unit</option><option value="kilograms" <?=$quantityParts['unit']==='kilograms'?'selected':''?>>Kilograms</option><option value="grams" <?=$quantityParts['unit']==='grams'?'selected':''?>>Grams</option><option value="sacks" <?=$quantityParts['unit']==='sacks'?'selected':''?>>Sacks</option></select></div></div></div>
    <div class="col-md-4"><label>Price</label><input class="form-control" name="price" value="<?=h($l['price'])?>"></div>
    <div class="col-md-4"><label>Location</label><input class="form-control" name="location" value="<?=h($l['location'])?>" required></div>
    <div class="col-md-6"><label>Availability Until</label><input class="form-control" type="date" name="availability_until" min="<?=$today?>" value="<?=!empty($l['availability_until'])&&$l['availability_until']>=$today?h($l['availability_until']):h(date('Y-m-d',strtotime('+30 days')))?>" required></div>
    <div class="col-12"><?php if(!empty($l['image'])):?><?php if(isCameraCapturedImage($l['image'])):?><span class="badge rounded-pill text-bg-success mb-2">Captured with AgriCycle device</span><br><?php endif;?><img src="listing_image.php?id=<?=intval($l['id'])?>" alt="Current listing image" class="listing-preview mb-2"><?php endif;?></div>
    <div class="col-12"><label>Replace listing image <small class="text-muted">(optional)</small></label><input class="form-control" type="file" name="listing_image" accept="image/jpeg,image/png,image/webp"></div>
    <div class="col-12"><label>Possible reuse</label><input class="form-control" name="reuse" value="<?=h($l['reuse'])?>"></div>
    <div class="col-12"><label>Description</label><textarea class="form-control" name="description" rows="3"><?=h($l['description'])?></textarea></div>
  </div></div>
  <div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal" type="button">Cancel</button><button class="btn btn-green"><?=$l['status']==='approved'?'Save changes / repost':'Save changes'?></button></div>
</form></div></div></div>
<?php endforeach;?>
<?php require 'includes/footer.php';?>
