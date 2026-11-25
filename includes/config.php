<?php
$privateConfigPath = __DIR__ . DIRECTORY_SEPARATOR . 'agricycle-secrets.php';
$privateConfig = [];
if (is_file($privateConfigPath)) {
  $privateConfig = require $privateConfigPath;
  if (!is_array($privateConfig)) {
    throw new RuntimeException('The private AgriCycle configuration must return an array.');
  }
  foreach ($privateConfig as $name => $value) {
    if (!is_string($name) || !preg_match('/^AGRICYCLE_[A-Z0-9_]+$/D', $name) || !is_string($value)) {
      throw new RuntimeException('Invalid entry in the private AgriCycle configuration.');
    }
    putenv($name . '=' . $value);
  }
}
$getConfigValue = static function (string $name) use ($privateConfig) {
  if (array_key_exists($name, $privateConfig)) {
    if (!is_string($privateConfig[$name])) {
      throw new RuntimeException('Invalid value for private configuration key: ' . $name);
    }
    return $privateConfig[$name];
  }
  return getenv($name);
};

$configuredEnvironment = $getConfigValue('AGRICYCLE_ENV');
define('AGRICYCLE_ENV', strtolower($configuredEnvironment !== false && $configuredEnvironment !== ''
  ? $configuredEnvironment
  : (PHP_SAPI === 'cli-server' ? 'development' : 'production')));

$databaseDsn = $getConfigValue('AGRICYCLE_DB_DSN');
if (AGRICYCLE_ENV === 'production' && ($databaseDsn === false || $databaseDsn === '')) {
  throw new RuntimeException('Production requires AGRICYCLE_DB_DSN in the private AgriCycle configuration.');
}
if ($databaseDsn !== false && $databaseDsn !== '') {
  define('DB_DSN', $databaseDsn);
  define('DB_USER', (string)($getConfigValue('AGRICYCLE_DB_USER') ?: ''));
  define('DB_PASS', (string)($getConfigValue('AGRICYCLE_DB_PASS') ?: ''));
}

define('SMTP_HOST', (string)($getConfigValue('AGRICYCLE_SMTP_HOST') ?: 'smtp.gmail.com'));
define('SMTP_PORT', (int)($getConfigValue('AGRICYCLE_SMTP_PORT') ?: 587));
$smtpUser = $getConfigValue('AGRICYCLE_SMTP_USER') ?: 'agricycleofficial2026@gmail.com';
$smtpPassword = $getConfigValue('AGRICYCLE_SMTP_PASS');
define('SMTP_USER', $smtpUser);
if ($smtpPassword !== false && $smtpPassword !== '') {
  define('SMTP_PASS', $smtpPassword);
}
$smtpFrom = $getConfigValue('AGRICYCLE_SMTP_FROM') ?: $smtpUser;
define('SMTP_FROM', $smtpFrom);
define('SMTP_FROM_NAME', (string)($getConfigValue('AGRICYCLE_SMTP_FROM_NAME') ?: 'AgriCycle'));
