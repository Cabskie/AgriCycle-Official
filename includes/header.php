<?php
require_once __DIR__.'/functions.php';
require_once __DIR__.'/db.php';
$u=currentUser();
$stylesVersion=filemtime(__DIR__.'/../assets/styles.css');
$notifications=[];
$unreadCount=0;
$moderationUnreadCount=0;
$moderationUnreadCounts=['listing_review'=>0,'report'=>0,'verification'=>0];
if($u){
  $nstmt=$pdo->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 8');
  $nstmt->execute([$u['id']]);
  $notifications=$nstmt->fetchAll(PDO::FETCH_ASSOC);
  $ustmt=$pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
  $ustmt->execute([$u['id']]);
  $unreadCount=(int)$ustmt->fetchColumn();
  if(in_array($u['role']??'',['moderator','admin'],true)){
    $mstmt=$pdo->prepare("SELECT type,COUNT(*) AS unread_count FROM notifications WHERE user_id=? AND is_read=0 AND type IN ('listing_review','report','verification') GROUP BY type");
    $mstmt->execute([$u['id']]);
    foreach($mstmt->fetchAll(PDO::FETCH_ASSOC) as$moderationNotification){
      $moderationUnreadCounts[$moderationNotification['type']]=(int)$moderationNotification['unread_count'];
    }
    $moderationUnreadCount=array_sum($moderationUnreadCounts);
  }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=h($pageTitle ?? 'AgriCycle')?></title>
<script>try{if(localStorage.getItem('agricycle-theme')==='dark'){document.documentElement.dataset.theme='dark';}}catch(error){}</script>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="assets/styles.css?v=<?=$stylesVersion?>">
</head>
<body>
<nav class="navbar navbar-expand-lg app-nav"><div class="container">
<div class="brand-controls"><a class="navbar-brand" href="index.php"><span class="brand-mark">A</span><span>Agri<span>Cycle</span></span></a><button class="btn theme-toggle theme-toggle-mobile" type="button" aria-label="Switch to dark mode" title="Switch to dark mode"><span aria-hidden="true">☾</span></button></div>
<div class="mobile-nav-controls">
<?php if($u): ?>
<div class="dropdown mobile-notification-control"><button class="btn bell-btn dropdown-toggle" data-bs-toggle="dropdown" aria-label="Notifications">♢<?php if($unreadCount):?><span class="notification-count"><?=intval($unreadCount)?></span><?php endif;?></button><div class="dropdown-menu dropdown-menu-end notification-menu"><div class="notification-head"><strong>Notifications</strong><a href="notifications.php">View all</a></div><?php foreach($notifications as$n):?><a class="notification-item <?=$n['is_read']?'':'unread'?> <?=isSeriousNotification($n)?'serious-notification':''?>" href="notifications.php"><strong><?=h($n['title'])?></strong><span><?=h($n['message'])?></span></a><?php endforeach;if(!$notifications):?><div class="notification-empty">You're all caught up.</div><?php endif;?></div></div>
<div class="dropdown mobile-account-control"><button class="btn mobile-account-avatar dropdown-toggle" data-bs-toggle="dropdown" aria-label="Account menu for <?=h($u['name'])?>" title="<?=h($u['name'])?>"><?php if(!empty($u['profile_picture'])):?><img src="profile_picture.php?id=<?=intval($u['id'])?>" alt="" class="mobile-profile-picture"><?php else:?><span class="mobile-profile-fallback" aria-hidden="true"><?=h(substr($u['name'],0,1))?></span><?php endif;?></button><ul class="dropdown-menu dropdown-menu-end"><li><a class="dropdown-item" href="profile.php">My profile</a></li><li><form method="post" action="logout.php" class="m-0"><?=csrfField()?><button type="submit" class="dropdown-item">Log out</button></form></li></ul></div>
<?php endif; ?>
<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav"><span class="navbar-toggler-icon"></span></button>
</div>
<div class="collapse navbar-collapse" id="nav"><ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1 <?=$u?'authenticated-nav':'guest-nav'?>">
<li class="nav-item marketplace-nav-item"><a class="nav-link" href="index.php">Marketplace</a></li>
<li class="nav-item theme-nav-item"><button class="btn theme-toggle" id="themeToggle" type="button" aria-label="Switch to dark mode" title="Switch to dark mode"><span aria-hidden="true">☾</span></button></li>
<?php if($u): ?>
<?php if(($u['status'] ?? '')==='verified'): ?>
<?php if(isProvider()): ?><li class="nav-item listings-nav-item"><a class="nav-link" href="listings.php">Listings</a></li><?php endif; ?>
<?php if(isRequester()||isProvider()): ?><li class="nav-item requests-nav-item"><a class="nav-link" href="requests.php">Requests</a></li><?php endif; ?>
<?php if(!in_array($u['role'],['moderator','admin'],true)): ?><li class="nav-item report-nav-item"><a class="nav-link" href="report.php">Report</a></li><?php endif; ?>
<?php else:?><li class="nav-item verification-nav-item"><a class="nav-link" href="verification.php">Verification</a></li><?php endif; ?>
<?php if(in_array($u['role'],['moderator','admin'])):?><li class="nav-item dropdown moderation-nav-item"><button class="btn btn-outline-green dropdown-toggle ms-lg-1 moderation-menu-toggle" data-bs-toggle="dropdown" aria-label="Moderation<?= $moderationUnreadCount?' ('.$moderationUnreadCount.' unread)':''?>">Moderation<?php if($moderationUnreadCount):?><span class="notification-count moderation-count"><?=intval($moderationUnreadCount)?></span><?php endif;?></button><ul class="dropdown-menu dropdown-menu-end">
<li><a class="dropdown-item d-flex justify-content-between align-items-center" href="admin.php"><span>Listing review</span><?php if($moderationUnreadCounts['listing_review']):?><span class="badge rounded-pill text-bg-danger"><?=intval($moderationUnreadCounts['listing_review'])?><span class="visually-hidden"> unread</span></span><?php endif;?></a></li>
<li><a class="dropdown-item d-flex justify-content-between align-items-center" href="review_reports.php"><span>Report review</span><?php if($moderationUnreadCounts['report']):?><span class="badge rounded-pill text-bg-danger"><?=intval($moderationUnreadCounts['report'])?><span class="visually-hidden"> unread</span></span><?php endif;?></a></li>
<li><a class="dropdown-item d-flex justify-content-between align-items-center" href="account_review.php"><span>Account &amp; content review</span><?php if($moderationUnreadCounts['verification']):?><span class="badge rounded-pill text-bg-danger"><?=intval($moderationUnreadCounts['verification'])?><span class="visually-hidden"> unread</span></span><?php endif;?></a></li>
</ul></li><?php endif; ?>
<li class="nav-item dropdown notification-nav-item"><button class="btn bell-btn dropdown-toggle" data-bs-toggle="dropdown" aria-label="Notifications">♢<?php if($unreadCount):?><span class="notification-count"><?=intval($unreadCount)?></span><?php endif;?></button><div class="dropdown-menu dropdown-menu-end notification-menu"><div class="notification-head"><strong>Notifications</strong><a href="notifications.php">View all</a></div><?php foreach($notifications as$n):?><a class="notification-item <?=$n['is_read']?'':'unread'?> <?=isSeriousNotification($n)?'serious-notification':''?>" href="notifications.php"><strong><?=h($n['title'])?></strong><span><?=h($n['message'])?></span></a><?php endforeach;if(!$notifications):?><div class="notification-empty">You're all caught up.</div><?php endif;?></div></li>
<li class="nav-item dropdown ms-lg-2 account-nav-item"><button class="btn user-menu dropdown-toggle" data-bs-toggle="dropdown"><?php if(!empty($u['profile_picture'])):?><img src="profile_picture.php?id=<?=intval($u['id'])?>" alt="" class="nav-avatar"><?php endif;?><?=h($u['name'])?></button><ul class="dropdown-menu dropdown-menu-end"><li><a class="dropdown-item" href="profile.php">My profile</a></li><li><form method="post" action="logout.php" class="m-0"><?=csrfField()?><button type="submit" class="dropdown-item">Log out</button></form></li></ul></li>
<?php else:?><li class="nav-item ms-lg-2 login-nav-item"><a class="btn btn-outline-green" href="login.php">Log in</a></li><li class="nav-item register-nav-item"><a class="btn btn-green" href="register.php">Join AgriCycle</a></li><?php endif;?>
</ul></div></div></nav>
