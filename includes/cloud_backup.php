<?php
// v10.2.4 Cloud-Backup: Dropbox, Google Drive, WebDAV/Nextcloud, SFTP (PHP/cURL only).
declare(strict_types=1);
require_once __DIR__ . '/update.php';

function cloudBackupSettings(): array {
    return [
        'provider' => in_array(setting('cloud_backup_provider','none'),['none','dropbox','gdrive','webdav','sftp'],true) ? setting('cloud_backup_provider','none') : 'none',
        'enabled' => settingBool('cloud_backup_enabled', false),
        'folder' => trim(setting('cloud_backup_folder','Rusher-Backups'),'/ '),
        'retention' => max(1,min(60,(int)setting('cloud_backup_retention','7'))),
        'last_status' => setting('cloud_backup_last_status',''),
        'log' => setting('cloud_backup_log',''),
    ];
}
function cloudBackupLog(string $line): void {
    $lines = array_filter(explode("\n", setting('cloud_backup_log','')));
    $lines[] = date('d.m.Y H:i') . ' ' . $line;
    setSetting('cloud_backup_log', implode("\n", array_slice($lines,-20)));
    setSetting('cloud_backup_last_status', $line);
}
function cloudHttp(string $method,string $url,array $headers=[],$body=null,?string $file=null,int $timeout=120): array {
    if (!function_exists('curl_init')) return ['ok'=>false,'code'=>0,'body'=>'','error'=>'PHP-cURL fehlt auf dem Webspace.'];
    $ch=curl_init($url); $opts=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>$timeout,CURLOPT_CONNECTTIMEOUT=>15];
    if ($file!==null) { $fh=fopen($file,'rb'); $opts[CURLOPT_UPLOAD]=true; $opts[CURLOPT_INFILE]=$fh; $opts[CURLOPT_INFILESIZE]=filesize($file); }
    elseif ($body!==null) $opts[CURLOPT_POSTFIELDS]=$body;
    curl_setopt_array($ch,$opts); $res=curl_exec($ch); $code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE); $err=curl_error($ch); curl_close($ch);
    if (isset($fh)&&is_resource($fh)) fclose($fh);
    return ['ok'=>$res!==false && $code>=200 && $code<300,'code'=>$code,'body'=>(string)$res,'error'=>$err];
}
function cloudDropboxToken(): array {
    $token=trim(setting('cloud_dropbox_access_token',''));
    $refresh=trim(setting('cloud_dropbox_refresh_token','')); $key=trim(setting('cloud_dropbox_app_key','')); $secret=trim(setting('cloud_dropbox_app_secret',''));
    if ($refresh!=='' && $key!=='' && $secret!=='') {
        $r=cloudHttp('POST','https://api.dropboxapi.com/oauth2/token',['Content-Type: application/x-www-form-urlencoded'],http_build_query(['grant_type'=>'refresh_token','refresh_token'=>$refresh,'client_id'=>$key,'client_secret'=>$secret]));
        $j=json_decode($r['body'],true);
        if (!empty($j['access_token'])) return ['ok'=>true,'token'=>(string)$j['access_token']];
        return ['ok'=>false,'error'=>'Dropbox Token-Refresh fehlgeschlagen (HTTP '.$r['code'].').'];
    }
    return $token!=='' ? ['ok'=>true,'token'=>$token] : ['ok'=>false,'error'=>'Dropbox Access-Token oder Refresh-Token + App-Key/Secret fehlt.'];
}
function cloudGdriveToken(): array {
    $refresh=trim(setting('cloud_gdrive_refresh_token','')); $id=trim(setting('cloud_gdrive_client_id','')); $secret=trim(setting('cloud_gdrive_client_secret',''));
    if ($refresh===''||$id===''||$secret==='') return ['ok'=>false,'error'=>'Google Drive Client-ID, Client-Secret und Refresh-Token fehlen.'];
    $r=cloudHttp('POST','https://oauth2.googleapis.com/token',['Content-Type: application/x-www-form-urlencoded'],http_build_query(['grant_type'=>'refresh_token','refresh_token'=>$refresh,'client_id'=>$id,'client_secret'=>$secret]));
    $j=json_decode($r['body'],true);
    return !empty($j['access_token']) ? ['ok'=>true,'token'=>(string)$j['access_token']] : ['ok'=>false,'error'=>'Google Token-Refresh fehlgeschlagen (HTTP '.$r['code'].').'];
}
function cloudWebdavBase(): string { return rtrim(trim(setting('cloud_webdav_url','')),'/'); }
function cloudWebdavAuth(): string { return 'Authorization: Basic '.base64_encode(setting('cloud_webdav_user','').':'.setting('cloud_webdav_pass','')); }
function cloudSftpUrl(string $name=''): string {
    $host=trim(setting('cloud_sftp_host','')); $port=max(1,(int)setting('cloud_sftp_port','22')); $user=rawurlencode(setting('cloud_sftp_user',''));
    $folder=trim(cloudBackupSettings()['folder'],'/');
    return 'sftp://'.$user.'@'.$host.':'.$port.'/'.($folder!==''?implode('/',array_map('rawurlencode',explode('/',$folder))).'/':'').rawurlencode($name);
}
function cloudSftpCurl(string $url,$file=null,bool $list=false,bool $delete=false): array {
    if (!function_exists('curl_init')) return ['ok'=>false,'code'=>0,'body'=>'','error'=>'PHP-cURL fehlt.'];
    if (!in_array('sftp',curl_version()['protocols']??[],true)) return ['ok'=>false,'code'=>0,'body'=>'','error'=>'SFTP wird von cURL auf diesem Webspace nicht unterstützt (kein libssh). Bitte WebDAV/Dropbox/Drive nutzen.'];
    $ch=curl_init($url); $opts=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>120,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_USERPWD=>setting('cloud_sftp_user','').':'.setting('cloud_sftp_pass',''),CURLOPT_SSH_AUTH_TYPES=>CURLSSH_AUTH_PASSWORD|CURLSSH_AUTH_PUBLICKEY];
    $key=trim(setting('cloud_sftp_key_path','')); if($key!==''&&is_file($key)) $opts[CURLOPT_SSH_PRIVATE_KEYFILE]=$key;
    if($file!==null){$fh=fopen($file,'rb');$opts[CURLOPT_UPLOAD]=true;$opts[CURLOPT_INFILE]=$fh;$opts[CURLOPT_INFILESIZE]=filesize($file);}
    if($list) $opts[CURLOPT_DIRLISTONLY]=true;
    if($delete) $opts[CURLOPT_QUOTE]=['rm '.basename((string)parse_url($url,PHP_URL_PATH))];
    curl_setopt_array($ch,$opts);$res=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=curl_error($ch);curl_close($ch);
    if(isset($fh)&&is_resource($fh))fclose($fh);
    return ['ok'=>$res!==false&&$err==='','code'=>$code,'body'=>(string)$res,'error'=>$err];
}
function cloudBackupTest(): array {
    $s=cloudBackupSettings(); $p=$s['provider'];
    try {
        if($p==='dropbox'){ $t=cloudDropboxToken(); if(!$t['ok'])return $t; $r=cloudHttp('POST','https://api.dropboxapi.com/2/users/get_current_account',['Authorization: Bearer '.$t['token'],'Content-Type: application/json'],'null'); return $r['ok']?['ok'=>true,'error'=>'']:['ok'=>false,'error'=>'Dropbox HTTP '.$r['code']]; }
        if($p==='gdrive'){ $t=cloudGdriveToken(); if(!$t['ok'])return $t; $r=cloudHttp('GET','https://www.googleapis.com/drive/v3/about?fields=user',['Authorization: Bearer '.$t['token']]); return $r['ok']?['ok'=>true,'error'=>'']:['ok'=>false,'error'=>'Google Drive HTTP '.$r['code']]; }
        if($p==='webdav'){ if(cloudWebdavBase()==='')return['ok'=>false,'error'=>'WebDAV-URL fehlt.']; $r=cloudHttp('PROPFIND',cloudWebdavBase().'/',[cloudWebdavAuth(),'Depth: 0']); return in_array($r['code'],[200,207],true)?['ok'=>true,'error'=>'']:['ok'=>false,'error'=>'WebDAV HTTP '.$r['code'].' '.$r['error']]; }
        if($p==='sftp'){ $r=cloudSftpCurl(cloudSftpUrl(''),null,true); return $r['ok']?['ok'=>true,'error'=>'']:['ok'=>false,'error'=>'SFTP: '.$r['error']]; }
        return ['ok'=>false,'error'=>'Kein Cloud-Anbieter ausgewählt.'];
    } catch(Throwable $e){ return ['ok'=>false,'error'=>$e->getMessage()]; }
}
function cloudGdriveFolderId(string $token): string {
    $configured=trim(setting('cloud_gdrive_folder_id','')); if($configured!=='')return $configured;
    $name=cloudBackupSettings()['folder']!==''?cloudBackupSettings()['folder']:'Rusher-Backups';
    $q=urlencode("name='".str_replace("'","\\'",$name)."' and mimeType='application/vnd.google-apps.folder' and trashed=false");
    $r=cloudHttp('GET','https://www.googleapis.com/drive/v3/files?q='.$q.'&fields=files(id,name)',['Authorization: Bearer '.$token]);
    $j=json_decode($r['body'],true); if(!empty($j['files'][0]['id']))return (string)$j['files'][0]['id'];
    $r=cloudHttp('POST','https://www.googleapis.com/drive/v3/files',['Authorization: Bearer '.$token,'Content-Type: application/json'],json_encode(['name'=>$name,'mimeType'=>'application/vnd.google-apps.folder']));
    $j=json_decode($r['body'],true); return (string)($j['id']??'');
}
function cloudBackupUploadFile(string $path): array {
    $s=cloudBackupSettings(); $p=$s['provider']; $name=basename($path);
    if(!is_file($path))return['ok'=>false,'error'=>'Datei fehlt: '.$name];
    if($p==='dropbox'){ $t=cloudDropboxToken(); if(!$t['ok'])return $t; $dest='/'.($s['folder']!==''?$s['folder'].'/':'').$name;
        $r=cloudHttp('POST','https://content.dropboxapi.com/2/files/upload',['Authorization: Bearer '.$t['token'],'Dropbox-API-Arg: '.json_encode(['path'=>$dest,'mode'=>'overwrite','autorename'=>false]),'Content-Type: application/octet-stream'],null,$path,300);
        return $r['ok']?['ok'=>true,'error'=>'']:['ok'=>false,'error'=>'Dropbox Upload HTTP '.$r['code'].' '.substr($r['body'],0,160)]; }
    if($p==='gdrive'){ $t=cloudGdriveToken(); if(!$t['ok'])return $t; $folder=cloudGdriveFolderId($t['token']); if($folder==='')return['ok'=>false,'error'=>'Google Drive Ordner konnte nicht erstellt/gefunden werden.'];
        $boundary='r2510'.bin2hex(random_bytes(8)); $meta=json_encode(['name'=>$name,'parents'=>[$folder]]);
        $body="--$boundary\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n$meta\r\n--$boundary\r\nContent-Type: application/octet-stream\r\n\r\n".file_get_contents($path)."\r\n--$boundary--";
        $r=cloudHttp('POST','https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart',['Authorization: Bearer '.$t['token'],'Content-Type: multipart/related; boundary='.$boundary],$body,null,300);
        return $r['ok']?['ok'=>true,'error'=>'']:['ok'=>false,'error'=>'Google Drive Upload HTTP '.$r['code'].' '.substr($r['body'],0,160)]; }
    if($p==='webdav'){ $base=cloudWebdavBase(); if($base==='')return['ok'=>false,'error'=>'WebDAV-URL fehlt.'];
        if($s['folder']!=='') cloudHttp('MKCOL',$base.'/'.implode('/',array_map('rawurlencode',explode('/',$s['folder']))),[cloudWebdavAuth()]);
        $url=$base.'/'.($s['folder']!==''?implode('/',array_map('rawurlencode',explode('/',$s['folder']))).'/':'').rawurlencode($name);
        $r=cloudHttp('PUT',$url,[cloudWebdavAuth(),'Content-Type: application/octet-stream'],null,$path,300);
        return in_array($r['code'],[200,201,204],true)?['ok'=>true,'error'=>'']:['ok'=>false,'error'=>'WebDAV Upload HTTP '.$r['code'].' '.$r['error']]; }
    if($p==='sftp'){ $r=cloudSftpCurl(cloudSftpUrl($name),$path); return $r['ok']?['ok'=>true,'error'=>'']:['ok'=>false,'error'=>'SFTP Upload: '.$r['error']]; }
    return ['ok'=>false,'error'=>'Kein Cloud-Anbieter ausgewählt.'];
}
function cloudBackupList(): array {
    $s=cloudBackupSettings(); $p=$s['provider']; $out=[];
    if($p==='dropbox'){ $t=cloudDropboxToken(); if(!$t['ok'])return[]; $r=cloudHttp('POST','https://api.dropboxapi.com/2/files/list_folder',['Authorization: Bearer '.$t['token'],'Content-Type: application/json'],json_encode(['path'=>$s['folder']!==''?'/'.$s['folder']:'']));
        foreach((json_decode($r['body'],true)['entries']??[]) as $e) if(preg_match('/^backup-.*\.(sql|zip)$/',(string)$e['name']))$out[]=['name'=>(string)$e['name'],'id'=>(string)($e['path_lower']??$e['name']),'time'=>(string)($e['server_modified']??'')]; }
    elseif($p==='gdrive'){ $t=cloudGdriveToken(); if(!$t['ok'])return[]; $folder=cloudGdriveFolderId($t['token']); $q=urlencode("'$folder' in parents and trashed=false");
        $r=cloudHttp('GET','https://www.googleapis.com/drive/v3/files?q='.$q.'&fields=files(id,name,modifiedTime)&pageSize=100',['Authorization: Bearer '.$t['token']]);
        foreach((json_decode($r['body'],true)['files']??[]) as $e) if(preg_match('/^backup-.*\.(sql|zip)$/',(string)$e['name']))$out[]=['name'=>(string)$e['name'],'id'=>(string)$e['id'],'time'=>(string)($e['modifiedTime']??'')]; }
    elseif($p==='webdav'){ $url=cloudWebdavBase().'/'.($s['folder']!==''?implode('/',array_map('rawurlencode',explode('/',$s['folder']))).'/':'');
        $r=cloudHttp('PROPFIND',$url,[cloudWebdavAuth(),'Depth: 1']); preg_match_all('/(backup-[A-Za-z0-9.\-]+\.(?:sql|zip))/',$r['body'],$m); foreach(array_unique($m[1]??[]) as $n)$out[]=['name'=>$n,'id'=>$n,'time'=>'']; }
    elseif($p==='sftp'){ $r=cloudSftpCurl(cloudSftpUrl(''),null,true); foreach(preg_split('/\R/',$r['body'])?:[] as $n){$n=trim($n); if(preg_match('/^backup-.*\.(sql|zip)$/',$n))$out[]=['name'=>$n,'id'=>$n,'time'=>''];} }
    usort($out,static fn($a,$b)=>strcmp($b['name'],$a['name'])); return $out;
}
function cloudBackupDelete(array $item): bool {
    $s=cloudBackupSettings(); $p=$s['provider'];
    if($p==='dropbox'){ $t=cloudDropboxToken(); if(!$t['ok'])return false; $r=cloudHttp('POST','https://api.dropboxapi.com/2/files/delete_v2',['Authorization: Bearer '.$t['token'],'Content-Type: application/json'],json_encode(['path'=>$item['id']])); return $r['ok']; }
    if($p==='gdrive'){ $t=cloudGdriveToken(); if(!$t['ok'])return false; $r=cloudHttp('DELETE','https://www.googleapis.com/drive/v3/files/'.rawurlencode($item['id']),['Authorization: Bearer '.$t['token']]); return in_array($r['code'],[200,204],true); }
    if($p==='webdav'){ $url=cloudWebdavBase().'/'.($s['folder']!==''?implode('/',array_map('rawurlencode',explode('/',$s['folder']))).'/':'').rawurlencode($item['name']); $r=cloudHttp('DELETE',$url,[cloudWebdavAuth()]); return in_array($r['code'],[200,204],true); }
    if($p==='sftp'){ $r=cloudSftpCurl(cloudSftpUrl($item['name']),null,false,true); return $r['ok']; }
    return false;
}
function cloudBackupRetention(): int {
    $ret=cloudBackupSettings()['retention']; $pairs=[];
    foreach(cloudBackupList() as $i){$base=preg_replace('/\.(sql|zip)$/','',$i['name']);$pairs[$base][]=$i;}
    krsort($pairs); $deleted=0;
    foreach(array_slice($pairs,$ret,null,true) as $items) foreach($items as $i) if(cloudBackupDelete($i))$deleted++;
    return $deleted;
}
function cloudBackupUploadBase(string $base,string $trigger='manuell'): array {
    $s=cloudBackupSettings(); if($s['provider']==='none')return['ok'=>false,'error'=>'Kein Cloud-Anbieter ausgewählt.'];
    $files=[]; foreach(['sql','zip'] as $ext){$f=updateBackupsDir().'/'.$base.'.'.$ext; if(is_file($f))$files[]=$f;}
    if($files===[])return['ok'=>false,'error'=>'Lokales Backup nicht gefunden: '.$base];
    foreach($files as $f){$r=cloudBackupUploadFile($f); if(!$r['ok']){cloudBackupLog('❌ '.$s['provider'].' '.$base.': '.$r['error']); return $r;}}
    $deleted=cloudBackupRetention();
    cloudBackupLog('✅ '.$s['provider'].' '.$base.' hochgeladen ('.$trigger.'), '.$deleted.' alte Cloud-Datei(en) entfernt.');
    auditLog('cloud_backup','Cloud-Backup '.$base.' zu '.$s['provider'].' ('.$trigger.').');
    return ['ok'=>true,'error'=>'','deleted'=>$deleted];
}
function cloudBackupDownload(string $name): array {
    if(!preg_match('/^backup-[A-Za-z0-9.\-]+\.(sql|zip)$/',$name))return['ok'=>false,'error'=>'Ungültiger Dateiname.'];
    $s=cloudBackupSettings(); $dest=updateBackupsDir().'/'.$name; $body=null;
    if($s['provider']==='dropbox'){ $t=cloudDropboxToken(); if(!$t['ok'])return $t; $r=cloudHttp('POST','https://content.dropboxapi.com/2/files/download',['Authorization: Bearer '.$t['token'],'Dropbox-API-Arg: '.json_encode(['path'=>'/'.($s['folder']!==''?$s['folder'].'/':'').$name])]); if(!$r['ok'])return['ok'=>false,'error'=>'Dropbox Download HTTP '.$r['code']]; $body=$r['body']; }
    elseif($s['provider']==='gdrive'){ $t=cloudGdriveToken(); if(!$t['ok'])return $t; $id=''; foreach(cloudBackupList() as $i)if($i['name']===$name)$id=$i['id']; if($id==='')return['ok'=>false,'error'=>'Datei in Drive nicht gefunden.'];
        $r=cloudHttp('GET','https://www.googleapis.com/drive/v3/files/'.rawurlencode($id).'?alt=media',['Authorization: Bearer '.$t['token']]); if(!$r['ok'])return['ok'=>false,'error'=>'Drive Download HTTP '.$r['code']]; $body=$r['body']; }
    elseif($s['provider']==='webdav'){ $url=cloudWebdavBase().'/'.($s['folder']!==''?implode('/',array_map('rawurlencode',explode('/',$s['folder']))).'/':'').rawurlencode($name);
        $r=cloudHttp('GET',$url,[cloudWebdavAuth()]); if(!$r['ok'])return['ok'=>false,'error'=>'WebDAV Download HTTP '.$r['code']]; $body=$r['body']; }
    elseif($s['provider']==='sftp'){ $r=cloudSftpCurl(cloudSftpUrl($name)); if(!$r['ok'])return['ok'=>false,'error'=>'SFTP Download: '.$r['error']]; $body=$r['body']; }
    else return['ok'=>false,'error'=>'Kein Cloud-Anbieter ausgewählt.'];
    if($body===null||$body===''||file_put_contents($dest,$body)===false)return['ok'=>false,'error'=>'Download leer/konnte nicht gespeichert werden.'];
    cloudBackupLog('⬇️ '.$name.' aus Cloud nach storage/backups/ geladen.');
    return ['ok'=>true,'error'=>''];
}
