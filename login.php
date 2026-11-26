<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = normalizeEmail($_POST['email'] ?? '');
  $password = (string)($_POST['password'] ?? '');
  $emailHash = hash('sha256', $email);
  $ipHash = hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
  $now = time();
  $cutoff = date('Y-m-d H:i:s', $now - 900);
  $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < ?')->execute([date('Y-m-d H:i:s', $now - 86400)]);

  $pairLimit = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE email_hash=? AND ip_hash=? AND attempted_at>=?');
  $pairLimit->execute([$emailHash, $ipHash, $cutoff]);
  $emailLimit = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE email_hash=? AND attempted_at>=?');
  $emailLimit->execute([$emailHash, $cutoff]);
  $ipLimit = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_hash=? AND attempted_at>=?');
  $ipLimit->execute([$ipHash, $cutoff]);
  if ((int)$pairLimit->fetchColumn() >= 5 || (int)$emailLimit->fetchColumn() >= 20 || (int)$ipLimit->fetchColumn() >= 30) {
    flash('error', 'Too many login attempts. Please wait 15 minutes before trying again.');
  } else {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE lower(email)=? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user && password_verify($password, $user['password'])) {
      if (($user['status'] ?? '') === 'suspended') {
        flash('error', 'This account has been suspended. Contact a barangay moderator.');
      } else {
        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
          $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), (int)$user['id']]);
        }
        $pdo->prepare('DELETE FROM login_attempts WHERE email_hash=? AND ip_hash=?')->execute([$emailHash, $ipHash]);
        regenerateSession();
        rotateCsrfToken();
        unset($user['password']);
        $_SESSION['user'] = $user;
        $_SESSION['_last_activity'] = $now;
        if ((int)($user['email_verified'] ?? 1) !== 1) {
          header('Location: verification.php');
        } else {
          header('Location: index.php');
        }
        exit;
      }
    } else {
      $pdo->prepare('INSERT INTO login_attempts(email_hash,ip_hash,attempted_at) VALUES(?,?,?)')
        ->execute([$emailHash, $ipHash, date('Y-m-d H:i:s', $now)]);
      flash('error', 'Invalid email or password.');
    }
  }
}

$pageTitle = 'Log in | AgriCycle';
require 'includes/header.php';
?>
<main class="auth-page"><section class="auth-card"><div class="auth-brand"><span class="brand-mark">A</span><strong>AgriCycle</strong></div><h1>Welcome back</h1><p>Log in to manage your crop waste activity.</p><?php if($m=flash('success')):?><div class="alert alert-success"><?=h($m)?></div><?php endif;?><?php if($e=flash('error')):?><div class="alert alert-danger"><?=h($e)?></div><?php endif;?>
<form method="post"><?=csrfField()?><label>Email address</label><input class="form-control" type="email" name="email" required placeholder="name@example.com"><label>Password</label><div class="input-group"><input class="form-control" id="loginPassword" type="password" name="password" autocomplete="current-password" required placeholder="Your password"><button class="btn btn-outline-green" type="button" data-password-toggle="loginPassword" aria-label="Show password" aria-pressed="false">Show</button></div><button class="btn btn-green w-100 mt-3">Log in</button></form><div class="auth-switch"><a href="forgot_password.php">Forgot password?</a></div><div class="auth-switch">New to AgriCycle? <a href="register.php">Create an account</a></div></section></main><?php require 'includes/footer.php'; ?>
