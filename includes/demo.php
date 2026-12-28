<?php
// v10.2.3 Demo-Konten: Demo-Admin nur ansehen, Demo-Mitglied eingeschränkt.
declare(strict_types=1);
function isDemoAdmin(): bool { return !empty($_SESSION['demo_admin']); }
function isDemoMember(): bool { return !empty($_SESSION['demo_member']); }
function demoBlock(string $msg='Demo-Modus: nur ansehen, Änderungen sind deaktiviert.'): void {
    http_response_code(403);
    $accept=(string)($_SERVER['HTTP_ACCEPT']??'');
    if (str_contains($accept,'application/json') || str_ends_with(basename((string)($_SERVER['SCRIPT_NAME']??'')),'api.php')) {
        header('Content-Type: application/json; charset=UTF-8'); echo json_encode(['ok'=>false,'error'=>$msg],JSON_UNESCAPED_UNICODE); exit;
    }
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Demo-Modus</title><body style="font-family:system-ui;padding:24px"><h1>👀 Demo-Modus</h1><p>'.htmlspecialchars($msg,ENT_QUOTES,'UTF-8').'</p><p><a href="javascript:history.back()">← Zurück</a></p></body></html>'; exit;
}
function demoGuard(): void {
    $script=basename((string)($_SERVER['SCRIPT_NAME']??''));
    $method=strtoupper((string)($_SERVER['REQUEST_METHOD']??'GET'));
    $path=(string)($_SERVER['SCRIPT_NAME']??'');
    if (isDemoAdmin() && str_contains($path,'/admin/')) {
        if ($method!=='GET' && $script!=='logout.php') demoBlock();
        $q=strtolower((string)($_SERVER['QUERY_STRING']??''));
        if (in_array($script,['export.php'],true) || preg_match('/(download|backup|export|delete|loeschen|update_start|plugin_update)/',$q)) demoBlock('Demo-Modus: Export, Backup und Downloads sind deaktiviert.');
    }
    if (isDemoMember() && $method!=='GET') {
        $action=(string)($_POST['action']??'');
        $safe = ($script==='wall.php' && in_array($action,['posten','liken','reaktion','merken','kommentieren'],true))
            || in_array($script,['logout.php','farbe-modus.php','favoriten-toggle.php'],true);
        if (!$safe) demoBlock('Demo-Mitglied: Diese Aktion ist deaktiviert (keine Nachrichten, kein Passwort/E-Mail-Wechsel, keine Käufe/Uploads).');
        if ($script==='wall.php' && $action==='posten') {
            if (!empty($_FILES)) demoBlock('Demo-Mitglied: Uploads sind deaktiviert.');
            $now=time(); $hits=array_filter((array)($_SESSION['demo_post_times']??[]),static fn($t)=>$t>$now-3600);
            if (count($hits)>=3) demoBlock('Demo-Mitglied: Maximal 3 Test-Beiträge pro Stunde.');
            $hits[]=$now; $_SESSION['demo_post_times']=$hits;
            foreach (['text','content','body'] as $k) if (!empty($_POST[$k]) && !str_starts_with((string)$_POST[$k],'[Demo]')) $_POST[$k]='[Demo] '.(string)$_POST[$k];
        }
    }
}
function demoMaskHtml(string $html): string {
    if (!isDemoAdmin()) return $html;
    $html=preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/','•••@•••',$html) ?? $html;
    $html=preg_replace('/\b(?:\d{1,3}\.){3}\d{1,3}\b/','•••.•••.•••.•••',$html) ?? $html;
    $html=preg_replace('/(https?:\/\/[^\s"\'<>]*(?:webhook|token|secret)[^\s"\'<>]*)/i','••• (versteckt)',$html) ?? $html;
    $html=preg_replace_callback('/<input\b[^>]*>/i',static function($m){
        $tag=$m[0];
        if (preg_match('/(?:type\s*=\s*["\']password["\']|name\s*=\s*["\'][^"\']*(?:token|secret|password|passwort|api[_-]?key|webhook|smtp)[^"\']*["\'])/i',$tag)) {
            $tag=preg_replace('/\svalue\s*=\s*"[^"]*"/i',' value="••••••••"',$tag) ?? $tag;
            $tag=preg_replace("/\svalue\s*=\s*'[^']*'/i"," value='••••••••'",$tag) ?? $tag;
        }
        return $tag;
    },$html) ?? $html;
    return $html;
}
demoGuard();
