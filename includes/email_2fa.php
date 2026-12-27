<?php
declare(strict_types=1);
require_once __DIR__ . '/email_confirmation.php';
/** v10.0.0 E-Mail-2FA: nur SHA-256-Hash, 10 Min, max 5 Versuche, einmalig. */
function email2faEnabled(array $member): bool { return !empty($member['email_2fa_enabled']); }
function email2faSend(array $member, string $purpose='login'): bool {
    $purpose=in_array($purpose,['login','setup'],true)?$purpose:'login';
    try{$pdo=getPDO();$id=(int)$member['id'];
      $st=$pdo->prepare("SELECT COUNT(*) FROM {member_email_2fa_codes} WHERE member_id=:m AND created_at>DATE_SUB(NOW(),INTERVAL 1 HOUR)");$st->execute([':m'=>$id]);if((int)$st->fetchColumn()>=6)return false;
      $st=$pdo->prepare("SELECT COUNT(*) FROM {member_email_2fa_codes} WHERE member_id=:m AND purpose=:p AND created_at>DATE_SUB(NOW(),INTERVAL 60 SECOND)");$st->execute([':m'=>$id,':p'=>$purpose]);if((int)$st->fetchColumn()>0)return false;
      $code=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
      $pdo->prepare("UPDATE {member_email_2fa_codes} SET used_at=NOW() WHERE member_id=:m AND purpose=:p AND used_at IS NULL")->execute([':m'=>$id,':p'=>$purpose]);
      $pdo->prepare("INSERT INTO {member_email_2fa_codes} (member_id,code_hash,purpose,attempts,expires_at) VALUES (:m,:h,:p,0,DATE_ADD(NOW(),INTERVAL 10 MINUTE))")->execute([':m'=>$id,':h'=>hash('sha256',$id.':'.$code),':p'=>$purpose]);
      $ok=sendSystemMail((string)$member['email'],'Dein Sicherheitscode','Hallo '.(string)($member['username']??'').",\n\ndein 6-stelliger Sicherheitscode lautet: ".$code."\nEr ist 10 Minuten gültig. Wenn du das nicht warst, ignoriere diese Mail und ändere dein Passwort.\n");
      if(!$ok)$pdo->prepare("UPDATE {member_email_2fa_codes} SET used_at=NOW() WHERE member_id=:m AND purpose=:p AND used_at IS NULL")->execute([':m'=>$id,':p'=>$purpose]);
      return $ok;
    }catch(Throwable $ex){return false;}
}
function email2faVerify(int $memberId,string $code,string $purpose='login'): bool {
    $code=preg_replace('/\D/','',$code);if(strlen($code)!==6)return false;
    try{$pdo=getPDO();$st=$pdo->prepare("SELECT * FROM {member_email_2fa_codes} WHERE member_id=:m AND purpose=:p AND used_at IS NULL AND expires_at>NOW() ORDER BY id DESC LIMIT 1");$st->execute([':m'=>$memberId,':p'=>$purpose]);$r=$st->fetch();if(!$r)return false;
      if((int)$r['attempts']>=5)return false;
      $pdo->prepare('UPDATE {member_email_2fa_codes} SET attempts=attempts+1 WHERE id=:id')->execute([':id'=>(int)$r['id']]);
      if(!hash_equals((string)$r['code_hash'],hash('sha256',$memberId.':'.$code)))return false;
      $pdo->prepare('UPDATE {member_email_2fa_codes} SET used_at=NOW() WHERE id=:id AND used_at IS NULL')->execute([':id'=>(int)$r['id']]);return true;
    }catch(Throwable $ex){return false;}
}
function email2faMask(string $email): string {$p=explode('@',$email);if(count($p)!==2)return '***';return substr($p[0],0,1).'***@'.$p[1];}
