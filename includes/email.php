<?php
function smtpReadResponse($socket){
  $response='';
  while($line=fgets($socket,515)){
    $response.=$line;
    if(strlen($line)<4||substr($line,3,1)!=='-') break;
  }
  return $response;
}

function smtpCommand($socket,$command,$expected){
  if($command!=='')fwrite($socket,$command."\r\n");
  $response=smtpReadResponse($socket);
  $code=(int)substr($response,0,3);
  if(!in_array($code,(array)$expected,true)) throw new RuntimeException('SMTP error: '.trim($response));
  return $response;
}

function sendVerificationEmail($to,$name,$pin,$purpose='email verification'){
  if(!defined('SMTP_HOST')||!defined('SMTP_USER')||!defined('SMTP_PASS')) return false;
  $host=SMTP_HOST;$port=defined('SMTP_PORT')?SMTP_PORT:587;
  $socket=@stream_socket_client('tcp://'.$host.':'.$port,$errno,$error,15);
  if(!$socket) throw new RuntimeException('Could not connect to Gmail SMTP');
  stream_set_timeout($socket,20);
  smtpCommand($socket,'',220);
  smtpCommand($socket,'EHLO agricycle.local',[250]);
  smtpCommand($socket,'STARTTLS',[220]);
  if(!stream_socket_enable_crypto($socket,true,STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('Could not enable SMTP TLS');
  smtpCommand($socket,'EHLO agricycle.local',[250]);
  smtpCommand($socket,'AUTH LOGIN',[334]);
  smtpCommand($socket,base64_encode(SMTP_USER),[334]);
  smtpCommand($socket,base64_encode(SMTP_PASS),[235]);
  smtpCommand($socket,'MAIL FROM:<'.(defined('SMTP_FROM')?SMTP_FROM:SMTP_USER).'>' ,[250]);
  smtpCommand($socket,'RCPT TO:<'.$to.'>' ,[250,251]);
  smtpCommand($socket,'DATA',[354]);
  $from=defined('SMTP_FROM')?SMTP_FROM:SMTP_USER;
  $fromName=defined('SMTP_FROM_NAME')?SMTP_FROM_NAME:'AgriCycle';
  $subject='AgriCycle '.trim($purpose).' PIN';
  $body="Hello ".trim($name).",\n\nYour AgriCycle PIN for ".trim($purpose)." is: ".$pin."\n\nThis PIN expires in 10 minutes. If you did not request it, you can ignore this email.\n";
  $headers="From: ".$fromName." <".$from.">\r\n";
  $headers.="To: <".$to.">\r\n";
  $headers.="Subject: ".$subject."\r\n";
  $headers.="MIME-Version: 1.0\r\n";
  $headers.="Content-Type: text/plain; charset=UTF-8\r\n";
  fwrite($socket,$headers."\r\n".$body."\r\n.\r\n");
  smtpCommand($socket,'',[250]);
  smtpCommand($socket,'QUIT',[221]);
  fclose($socket);
  return true;
}
