<?php
$requestModalLabelId=$requestModalId.'Label';
$requestQuantityId='requestQuantity'.(int)$requestListing['id'];
$requestMessageId='requestMessage'.(int)$requestListing['id'];
?>
<div class="modal fade" id="<?=h($requestModalId)?>" tabindex="-1" aria-labelledby="<?=h($requestModalLabelId)?>" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="post" action="requests.php"><?=csrfField()?>
        <input type="hidden" name="listing_id" value="<?=intval($requestListing['id'])?>">
        <div class="modal-header">
          <h5 class="modal-title" id="<?=h($requestModalLabelId)?>">Request <?=h($requestListing['title'])?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <label for="<?=h($requestQuantityId)?>">Quantity needed</label>
          <div class="row g-2 mb-3">
            <div class="col-7"><input class="form-control" id="<?=h($requestQuantityId)?>" name="quantity" type="number" min="0.01" step="0.01" required placeholder="e.g. 20"></div>
            <div class="col-5"><select class="form-select" name="quantity_unit" aria-label="Quantity unit" required><option value="kg">kg</option><option value="grams">Grams</option><option value="sacks">Sacks</option></select></div>
          </div>
          <label for="<?=h($requestMessageId)?>">Message to <?=h($requestListing['provider'])?></label>
          <textarea class="form-control" id="<?=h($requestMessageId)?>" name="message" rows="3" required></textarea>
        </div>
        <div class="modal-footer">
          <button class="btn btn-light" data-bs-dismiss="modal" type="button">Cancel</button>
          <button class="btn btn-green">Send request</button>
        </div>
      </form>
    </div>
  </div>
</div>
