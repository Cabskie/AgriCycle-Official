<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
requireVerified();
$u=currentUser();

if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['listing_id'])){
  $listingId=(int)$_POST['listing_id'];
  $quantityInput=$_POST['quantity']??'';
  $quantityUnitInput=$_POST['quantity_unit']??'';
  $messageInput=$_POST['message']??'';
  $quantityAmount=is_string($quantityInput)?trim($quantityInput):'';
  $quantityUnit=is_string($quantityUnitInput)?$quantityUnitInput:'';
  $message=is_string($messageInput)?trim($messageInput):'';
  $validQuantity=preg_match('/^\d+(?:\.\d{1,2})?$/D',$quantityAmount)===1&&strlen($quantityAmount)<=20&&(float)$quantityAmount>0;
  if($listingId<1||!$validQuantity||!in_array($quantityUnit,['kg','grams','sacks'],true)||$message===''||strlen($message)>1000){
    flash('error','Enter a valid quantity in kg, grams, or sacks and a message of 1,000 characters or fewer.');
    header('Location:requests.php');
    exit;
  }
  $quantity=$quantityAmount.' '.$quantityUnit;
  $availableListing=$pdo->prepare('SELECT id,title,provider_id FROM listings WHERE id=? AND status=\'approved\' AND (availability_until IS NULL OR availability_until>=CURRENT_DATE)');
  $availableListing->execute([$listingId]);
  $availableListing=$availableListing->fetch(PDO::FETCH_ASSOC);
  if(!$availableListing){http_response_code(404);exit('This listing is no longer available');}
  if((int)$availableListing['provider_id']===(int)$u['id']){http_response_code(403);exit('You cannot request your own listing');}
  grantActivityRole($pdo,$u['id'],'requester');
  $u=currentUser();
  $stmt=$pdo->prepare('INSERT INTO requests(listing_id,requester_id,quantity,message,status) VALUES(?,?,?,?,?)');
  $stmt->execute([$listingId,$u['id'],$quantity,$message,'pending']);
  notify($pdo,(int)$availableListing['provider_id'],'New crop waste request',$u['name'].' submitted a request for '.$availableListing['title'].'.','request');
  flash('success','Request sent to the provider.');
  header('Location:requests.php');
  exit;
}

if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['request_id'],$_POST['action'])){
  $requestId=(int)$_POST['request_id'];
  $userId=(int)$u['id'];
  $requestInfo=$pdo->prepare('SELECT r.*,l.title,l.provider_id FROM requests r JOIN listings l ON l.id=r.listing_id WHERE r.id=?');
  $requestInfo->execute([$requestId]);
  $info=$requestInfo->fetch(PDO::FETCH_ASSOC);
  if(!$info){http_response_code(404);exit('Request not found');}

  if($_POST['action']==='confirm_complete'){
    if((int)$info['provider_id']!==$userId&&(int)$info['requester_id']!==$userId){http_response_code(403);exit('Only the provider and requester can confirm this exchange');}
    if($info['status']==='completed'){
      flash('success','This exchange is already completed.');
    }elseif($info['status']!=='accepted'){
      flash('error','Only accepted requests can be marked complete.');
    }else{
      $pdo->beginTransaction();
      try{
        $confirmationColumn=(int)$info['provider_id']===$userId?'provider_completed':'requester_completed';
        $pdo->prepare("UPDATE requests SET $confirmationColumn=1 WHERE id=? AND status='accepted'")->execute([$requestId]);
        $confirmations=$pdo->prepare('SELECT provider_completed,requester_completed FROM requests WHERE id=?');
        $confirmations->execute([$requestId]);
        $confirmations=$confirmations->fetch(PDO::FETCH_ASSOC);
        $completedNow=false;
        if($confirmations['provider_completed']&&$confirmations['requester_completed']){
          $completionUpdate=$pdo->prepare("UPDATE requests SET status='completed' WHERE id=? AND status='accepted'");
          $completionUpdate->execute([$requestId]);
          $completedNow=$completionUpdate->rowCount()>0;
        }
        $pdo->commit();
      }catch(Throwable $e){
        if($pdo->inTransaction()){$pdo->rollBack();}
        throw $e;
      }
      if($completedNow){
        notify($pdo,(int)$info['provider_id'],'Exchange completed','Both parties confirmed the exchange for '.$info['title'].'.','request');
        notify($pdo,(int)$info['requester_id'],'Exchange completed','Both parties confirmed the exchange for '.$info['title'].'.','request');
        flash('success','Exchange completed.');
      }else{
        flash('success','Your confirmation was saved. The exchange will be completed when the other party confirms.');
      }
    }
    header('Location:requests.php');
    exit;
  }

  if(!in_array($_POST['action'],['accept','decline'],true)){http_response_code(400);exit('Invalid request action');}
  if(!isProvider()){http_response_code(403);exit('Only providers can manage incoming requests');}
  if((int)$info['provider_id']!==$userId){http_response_code(403);exit('You can only manage requests for your own listings');}
  $status=$_POST['action']==='accept'?'accepted':'declined';
  $pdo->prepare('UPDATE requests SET status=? WHERE id=? AND status=?')->execute([$status,$requestId,'pending']);
  notify($pdo,(int)$info['requester_id'],'Request '.$status,'The provider '.$status.' your request for '.$info['title'].'.','request');
  flash('success','Request updated.');
  header('Location:requests.php');
  exit;
}

$mine=$pdo->prepare('SELECT r.*,l.title,l.location,u.name provider FROM requests r JOIN listings l ON l.id=r.listing_id JOIN users u ON u.id=l.provider_id WHERE r.requester_id=? ORDER BY r.created_at DESC');
$mine->execute([$u['id']]);
$mine=$mine->fetchAll(PDO::FETCH_ASSOC);
$incoming=[];
$canManage=isProvider();
if($canManage){
  $st=$pdo->prepare('SELECT r.*,l.title,l.location,u.name requester FROM requests r JOIN listings l ON l.id=r.listing_id JOIN users u ON u.id=r.requester_id WHERE l.provider_id=? ORDER BY r.created_at DESC');
  $st->execute([$u['id']]);
  $incoming=$st->fetchAll(PDO::FETCH_ASSOC);
}
$listingId=(int)($_GET['listing']??0);
$listing=null;
if($listingId){
  $st=$pdo->prepare('SELECT l.*,u.name provider FROM listings l JOIN users u ON u.id=l.provider_id WHERE l.id=? AND l.status="approved" AND (l.availability_until IS NULL OR l.availability_until>=CURRENT_DATE)');
  $st->execute([$listingId]);
  $listing=$st->fetch(PDO::FETCH_ASSOC);
}
$pageTitle='Requests | AgriCycle';
require 'includes/header.php';
?>
<main class="dashboard-page"><div class="container">
  <div class="page-heading"><div><p class="eyebrow-text">EXCHANGE ACTIVITY</p><h1>Requests</h1></div><?php if($listing):?><button class="btn btn-green" data-bs-toggle="modal" data-bs-target="#requestModal">Request this material</button><?php endif;?></div>
  <?php if($m=flash('success')):?><div class="alert alert-success"><?=h($m)?></div><?php endif;?>
  <?php if($m=flash('error')):?><div class="alert alert-danger"><?=h($m)?></div><?php endif;?>
  <div class="dashboard-grid">
    <section><h2 class="subheading">My requests</h2><div class="request-list">
      <?php foreach($mine as$r):?><article class="request-card"><div class="request-icon">♻</div><div><strong><?=h($r['title'])?></strong><p><?=h($r['location'])?> · <?=h($r['quantity'])?></p><small>Provider: <?=h($r['provider'])?></small></div><div class="request-actions"><a class="btn btn-sm btn-outline-green" href="comments.php?target_type=request&amp;target_id=<?=intval($r['id'])?>">Comments</a><?php if($r['status']==='accepted'&&!$r['requester_completed']):?><form method="post"><?=csrfField()?><input type="hidden" name="request_id" value="<?=intval($r['id'])?>"><button name="action" value="confirm_complete" class="btn btn-sm btn-green">Confirm completion</button></form><?php elseif($r['status']==='accepted'):?><span class="status pending">You confirmed</span><?php else:?><span class="status <?=h($r['status'])?>"><?=h(ucfirst($r['status']))?></span><?php endif;?></div></article><?php endforeach;?>
      <?php if(!$mine):?><div class="table-card empty-mini">No requests submitted yet.</div><?php endif;?>
    </div></section>
    <?php if($incoming):?><section><h2 class="subheading">Incoming requests</h2><div class="request-list">
      <?php foreach($incoming as$r):?><article class="request-card"><div class="request-icon">R</div><div><strong><?=h($r['title'])?></strong><p><?=h($r['requester'])?> · <?=h($r['quantity'])?></p><small><?=h($r['message'])?></small></div><div class="request-actions"><a class="btn btn-sm btn-outline-green" href="comments.php?target_type=request&amp;target_id=<?=intval($r['id'])?>">Comments</a><?php if($r['status']==='pending'):?><form method="post" class="action-buttons"><?=csrfField()?><input type="hidden" name="request_id" value="<?=intval($r['id'])?>"><button name="action" value="accept" class="btn btn-sm btn-green">Accept</button><button name="action" value="decline" class="btn btn-sm btn-light">Decline</button></form><?php elseif($r['status']==='accepted'&&!$r['provider_completed']):?><form method="post"><?=csrfField()?><input type="hidden" name="request_id" value="<?=intval($r['id'])?>"><button name="action" value="confirm_complete" class="btn btn-sm btn-green">Confirm completion</button></form><?php elseif($r['status']==='accepted'):?><span class="status pending">You confirmed</span><?php else:?><span class="status <?=h($r['status'])?>"><?=h(ucfirst($r['status']))?></span><?php endif;?></div></article><?php endforeach;?>
    </div></section><?php endif;?>
  </div>
</div></main>
<?php if($listing):?><div class="modal fade" id="requestModal"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="post"><?=csrfField()?><input type="hidden" name="listing_id" value="<?=$listingId?>"><div class="modal-header"><h5>Request <?=h($listing['title'])?></h5><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><label for="requestQuantity">Quantity needed</label><div class="row g-2 mb-3"><div class="col-7"><input class="form-control" id="requestQuantity" name="quantity" type="number" min="0.01" step="0.01" required placeholder="e.g. 20"></div><div class="col-5"><select class="form-select" name="quantity_unit" aria-label="Quantity unit" required><option value="kg">kg</option><option value="grams">Grams</option><option value="sacks">Sacks</option></select></div></div><label for="requestMessage">Message to <?=h($listing['provider'])?></label><textarea class="form-control" id="requestMessage" name="message" rows="3" required></textarea></div><div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal" type="button">Cancel</button><button class="btn btn-green">Send request</button></div></form></div></div></div><?php endif;?>
<?php require 'includes/footer.php';?>
