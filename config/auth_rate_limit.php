<?php
require_once __DIR__.'/runtime.php';

function erp_rate_limit_client_ip(): string {
 $remote = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
 $isTrustedProxy = filter_var($remote, FILTER_VALIDATE_IP) !== false
  && filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
 if ($isTrustedProxy && !empty($_SERVER['HTTP_X_REAL_IP']) && filter_var((string)$_SERVER['HTTP_X_REAL_IP'], FILTER_VALIDATE_IP)) {
  return (string)$_SERVER['HTTP_X_REAL_IP'];
 }
 return $remote;
}

function erp_login_limit(PDO $pdo,string $scope,?string $account=null): void {
 if(erp_is_demo()||($_SERVER['REQUEST_METHOD']??'GET')!=='POST')return;
 if(erp_once_per_pdo($pdo,'auth_limits')){
  $pdo->exec("CREATE TABLE IF NOT EXISTS auth_limits(bucket CHAR(64) PRIMARY KEY,window_start BIGINT NOT NULL,attempts INT NOT NULL DEFAULT 0) ENGINE=InnoDB");
  try {
   if(random_int(1,50)===1){
    $pdo->prepare('DELETE FROM auth_limits WHERE window_start < ?')->execute([time()-3600]);
   }
  } catch (Throwable $e) {}
 }
 $secret = erp_env_nonempty('AUTH_RATE_SECRET',
  erp_env_nonempty('LEAD_REQUEST_SALT',
   erp_env_nonempty('TENANT_DB_PASS',
    erp_env_nonempty('MASTER_DB_PASS', '')
   )
  )
 );
 if (strlen($secret) < 32) {
  $secret = hash('sha256', __DIR__ . '|' . erp_host() . '|' . $secret);
 }
 $ip = erp_rate_limit_client_ip();
 $window = intdiv(time(), 900) * 900;
 $buckets = [
  [hash_hmac('sha256', $scope . '|ip|' . $ip, $secret), 60],
 ];
 $acct = strtolower(trim((string)($account ?? '')));
 if ($acct !== '') {
  $buckets[] = [hash_hmac('sha256', $scope . '|acct|' . $ip . '|' . $acct, $secret), 15];
 }
 $pdo->beginTransaction();
 try{
  foreach($buckets as [$bucket, $limit]){
   $pdo->prepare('INSERT IGNORE INTO auth_limits(bucket,window_start,attempts) VALUES(?,?,0)')->execute([$bucket,$window]);
   $q=$pdo->prepare('SELECT window_start,attempts FROM auth_limits WHERE bucket=? FOR UPDATE');$q->execute([$bucket]);$row=$q->fetch(PDO::FETCH_ASSOC);
   $attempts=(int)$row['window_start']===$window?(int)$row['attempts']:0;
   if($attempts>=$limit){$pdo->commit();header('Retry-After: '.($window+900-time()));erp_stop(429,'Too many login attempts. Try again in a few minutes.');}
   $pdo->prepare('UPDATE auth_limits SET window_start=?,attempts=? WHERE bucket=?')->execute([$window,$attempts+1,$bucket]);
  }
  $pdo->commit();
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
