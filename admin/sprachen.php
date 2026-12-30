<?php
// v10.3.6 Admin: Sprachen & Übersetzungen.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo=getPDO(); $msg=''; $err='';
function i18nAdminEnsureTable(): void { try{getPDO()->exec("CREATE TABLE IF NOT EXISTS {i18n_translations} (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, lang VARCHAR(10) NOT NULL, source_text TEXT NOT NULL, source_hash CHAR(64) NOT NULL, translation TEXT NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_i18n_lang_source (lang,source_hash), INDEX idx_i18n_lang (lang)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");}catch(Throwable $e){} }
i18nAdminEnsureTable();
function i18nSaveLanguages(array $langs): void { setSetting('i18n_languages',json_encode(array_values($langs),JSON_UNESCAPED_UNICODE)); }
if(($_GET['export']??'')!==''){
 $lang=i18nNormalize((string)$_GET['export']); $data=['language'=>$lang,'translations'=>i18nPhrases($lang)];
 header('Content-Type: application/json; charset=utf-8'); header('Content-Disposition: attachment; filename="rusher-i18n-'.$lang.'.json"');
 echo json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check(); $action=(string)($_POST['action']??''); $langs=i18nAllLanguages();
 try{
  if($action==='config'){
   setSetting('i18n_enabled',!empty($_POST['i18n_enabled'])?'1':'0');
   $default=i18nNormalize((string)($_POST['i18n_default']??'de')); if(empty($langs[$default]['active']))$langs[$default]['active']=1;
   setSetting('i18n_default',$default); i18nSaveLanguages($langs); $msg='Sprach-Einstellungen gespeichert.';
  } elseif($action==='language_save'){
   $oldRaw=trim((string)($_POST['old_code']??'')); $old=$oldRaw===''?'':i18nNormalize($oldRaw); $code=i18nNormalize((string)($_POST['code']??''));
   $name=trim((string)($_POST['name']??'')); $flag=trim((string)($_POST['flag']??'🌐'))?:'🌐';
   if($name===''||!preg_match('/^[a-z]{2}(-[a-z]{2})?$/',$code))throw new RuntimeException('Code (z. B. fr oder pt-br) und Name sind Pflicht.');
   if($old!==''&&$old!==$code&&isset($langs[$old]['builtin']))throw new RuntimeException('Code einer eingebauten Sprache kann nicht geändert werden.');
   if($old!==''&&$old!==$code){unset($langs[$old]); $pdo->prepare('UPDATE {i18n_translations} SET lang=:n WHERE lang=:o')->execute([':n'=>$code,':o'=>$old]);}
   $langs[$code]=['code'=>$code,'name'=>mb_substr($name,0,80),'flag'=>mb_substr($flag,0,16),'active'=>!empty($_POST['active'])?1:0,'builtin'=>isset(i18nBuiltinLanguages()[$code])?1:0];
   if($code==='de')$langs[$code]['active']=1;
   i18nSaveLanguages($langs); $msg='Sprache gespeichert: '.$name.' ('.$code.').';
  } elseif($action==='language_delete'){
   $code=i18nNormalize((string)($_POST['code']??''));
   if(isset(i18nBuiltinLanguages()[$code]))throw new RuntimeException('Eingebaute Sprachen können deaktiviert, aber nicht gelöscht werden.');
   unset($langs[$code]); i18nSaveLanguages($langs);
   $pdo->prepare('DELETE FROM {i18n_translations} WHERE lang=:l')->execute([':l'=>$code]); $msg='Sprache gelöscht: '.$code;
  } elseif($action==='translation_save'){
   $lang=i18nNormalize((string)($_POST['lang']??'en')); $src=trim((string)($_POST['source_text']??'')); $dst=trim((string)($_POST['translation']??''));
   if($lang==='de'||$src===''||$dst==='')throw new RuntimeException('Zielsprache, deutscher Ausgangstext und Übersetzung sind Pflicht.');
   $pdo->prepare('INSERT INTO {i18n_translations}(lang,source_text,source_hash,translation) VALUES(:l,:s,:h,:t) ON DUPLICATE KEY UPDATE source_text=VALUES(source_text),translation=VALUES(translation)')
     ->execute([':l'=>$lang,':s'=>$src,':h'=>hash('sha256',$src),':t'=>$dst]); $msg='Übersetzung gespeichert.';
  } elseif($action==='translation_delete'){
   $pdo->prepare('DELETE FROM {i18n_translations} WHERE id=:id')->execute([':id'=>(int)($_POST['id']??0)]); $msg='Eigene Übersetzung gelöscht.';
  } elseif($action==='import'){
   $json=trim((string)($_POST['import_json']??''));
   if(!empty($_FILES['import_file']['tmp_name'])&&is_uploaded_file($_FILES['import_file']['tmp_name']))$json=(string)file_get_contents($_FILES['import_file']['tmp_name']);
   $data=json_decode($json,true); if(!is_array($data))throw new RuntimeException('Ungültiges JSON.');
   $lang=i18nNormalize((string)($_POST['lang']??($data['language']??'en'))); $map=is_array($data['translations']??null)?$data['translations']:$data;
   if($lang==='de')throw new RuntimeException('Import-Ziel darf nicht Deutsch sein.');
   $st=$pdo->prepare('INSERT INTO {i18n_translations}(lang,source_text,source_hash,translation) VALUES(:l,:s,:h,:t) ON DUPLICATE KEY UPDATE source_text=VALUES(source_text),translation=VALUES(translation)');
   $n=0; foreach($map as $src=>$dst){ if(!is_string($src)||!is_string($dst)||trim($src)===''||trim($dst)==='')continue; $st->execute([':l'=>$lang,':s'=>trim($src),':h'=>hash('sha256',trim($src)),':t'=>trim($dst)]); $n++; }
   if(!isset($langs[$lang])){$langs[$lang]=['code'=>$lang,'name'=>strtoupper($lang),'flag'=>'🌐','active'=>1,'builtin'=>0]; i18nSaveLanguages($langs);}
   $msg=$n.' Übersetzungen für '.$lang.' importiert.';
  }
  if($msg!=='')auditLog('i18n_admin',$msg);
 }catch(Throwable $e){$err=$e->getMessage();}
}
$langs=i18nAllLanguages(); $filter=i18nNormalize((string)($_GET['lang']??'en')); if($filter==='de')$filter='en';
$q=trim((string)($_GET['q']??'')); $builtin=i18nPhrases($filter); $overrides=[];
try{$st=$pdo->prepare('SELECT * FROM {i18n_translations} WHERE lang=:l ORDER BY source_text LIMIT 500');$st->execute([':l'=>$filter]);$overrides=$st->fetchAll();}catch(Throwable $e){}
admin_page_start('Sprachen','sprachen',['subtitle'=>'Mehrsprachigkeit ein/aus, Standardsprache, Sprachen und Übersetzungs-Wörterbuch. Inhalte von Mitgliedern werden nicht übersetzt.']);
?>
<?php if($msg!==''):?><p class="alert"><?=e($msg)?></p><?php endif;?><?php if($err!==''):?><p class="alert" style="border-color:#ef4444"><?=e($err)?></p><?php endif;?>
<div class="card"><h2>🌐 Mehrsprachigkeit</h2>
<form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="config">
<label><input type="checkbox" name="i18n_enabled" value="1" <?=i18nEnabled()?'checked':''?>> Mehrsprachigkeit & Sprach-Umschalter aktiv</label>
<p class="muted small">Aus = Umschalter wird überall versteckt und alle sehen die Standardsprache.</p>
<label>Standardsprache<select name="i18n_default"><?php foreach($langs as $code=>$r):?><option value="<?=e($code)?>" <?=i18nDefaultLang()===$code?'selected':''?>><?=e($r['flag'].' '.$r['name'].' ('.$code.')')?></option><?php endforeach;?></select></label>
<button class="btn">Speichern</button></form></div>

<div class="card"><h2>Sprachen</h2><div class="table-wrap"><table class="admin-table"><thead><tr><th>Flagge</th><th>Code</th><th>Name</th><th>Aktiv</th><th>Typ</th><th>Wörterbuch</th><th>Aktionen</th></tr></thead><tbody>
<?php foreach($langs as $code=>$r):?><tr><td><?=e($r['flag'])?></td><td><code><?=e($code)?></code></td><td><?=e($r['name'])?></td><td><?=!empty($r['active'])?'✅':'—'?></td><td><?=!empty($r['builtin'])?'eingebaut':'eigen'?></td><td><?=count(i18nPhrases($code))?> Einträge</td>
<td><a class="btn btn-small btn-ghost" href="sprachen.php?lang=<?=e($code)?>">Wörterbuch</a> <a class="btn btn-small btn-ghost" href="sprachen.php?export=<?=e($code)?>">JSON Export</a>
<form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="language_save"><input type="hidden" name="old_code" value="<?=e($code)?>"><input type="hidden" name="code" value="<?=e($code)?>"><input type="hidden" name="name" value="<?=e($r['name'])?>"><input type="hidden" name="flag" value="<?=e($r['flag'])?>"><input type="hidden" name="active" value="<?=!empty($r['active'])?'0':'1'?>"><button class="btn btn-small"><?=!empty($r['active'])?'Deaktivieren':'Aktivieren'?></button></form>
<?php if(empty($r['builtin'])):?><form method="post" style="display:inline" onsubmit="return confirm('Sprache und eigene Übersetzungen löschen?')"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="language_delete"><input type="hidden" name="code" value="<?=e($code)?>"><button class="btn btn-small btn-ghost">Löschen</button></form><?php endif;?></td></tr><?php endforeach;?>
</tbody></table></div>
<h3>Sprache hinzufügen / bearbeiten</h3>
<form method="post" class="settings-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="language_save">
<label>Alter Code (nur bei Umbenennen eigener Sprache)<input name="old_code" placeholder="leer = neu"></label>
<label>Code<input name="code" required placeholder="fr, es, pt-br"></label>
<label>Name<input name="name" required placeholder="Français"></label>
<label>Flagge / Icon<input name="flag" placeholder="🇫🇷"></label>
<label><input type="checkbox" name="active" value="1" checked> Aktiv</label>
<button class="btn">Sprache speichern</button></form>
<p class="muted small">Eingebaut: Deutsch, English, Français, Español, Nederlands, Polski, Türkçe. Fehlende Texte fallen auf Englisch, danach Deutsch zurück.</p></div>

<div class="card"><h2>Wörterbuch: <?=e($langs[$filter]['flag']??'🌐')?> <?=e($langs[$filter]['name']??strtoupper($filter))?> (<?=e($filter)?>)</h2>
<form method="get"><label>Sprache<select name="lang"><?php foreach($langs as $code=>$r):if($code==='de')continue;?><option value="<?=e($code)?>" <?=$filter===$code?'selected':''?>><?=e($r['flag'].' '.$r['name'])?></option><?php endforeach;?></select></label>
<label>Suche im Wörterbuch<input name="q" value="<?=e($q)?>" placeholder="Deutsch oder Übersetzung"></label><button class="btn">Anzeigen</button>
<a class="btn btn-ghost" href="sprachen.php?export=<?=e($filter)?>">JSON exportieren</a></form>
<p class="muted"><?=count($builtin)?> aktive Einträge inkl. eigener Overrides · <?=count($overrides)?> eigene Einträge</p>
<h3>Übersetzung hinzufügen / ändern</h3>
<form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="translation_save"><input type="hidden" name="lang" value="<?=e($filter)?>">
<label>Deutscher UI-Text<input name="source_text" required placeholder="z. B. Mitglieder"></label>
<label>Übersetzung<input name="translation" required></label><button class="btn">Übersetzung speichern</button></form>
<h3>Eigene Übersetzungen</h3>
<?php if($overrides===[]):?><p class="muted">Noch keine eigenen Einträge.</p><?php else:?><div class="table-wrap"><table class="admin-table"><thead><tr><th>Deutsch</th><th>Übersetzung</th><th></th></tr></thead><tbody>
<?php foreach($overrides as $r):if($q!==''&&stripos($r['source_text'],$q)===false&&stripos($r['translation'],$q)===false)continue;?><tr><td><?=e($r['source_text'])?></td><td><?=e($r['translation'])?></td><td><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="translation_delete"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="btn btn-small btn-ghost">Löschen</button></form></td></tr><?php endforeach;?>
</tbody></table></div><?php endif;?>
<h3>Eingebaute Einträge (Auszug / Suche)</h3><div class="table-wrap"><table class="admin-table"><thead><tr><th>Deutsch</th><th>Übersetzung</th></tr></thead><tbody>
<?php $shown=0;foreach($builtin as $src=>$dst){if($q!==''&&stripos($src,$q)===false&&stripos($dst,$q)===false)continue;if(++$shown>200)break;echo '<tr><td>'.e($src).'</td><td>'.e($dst).'</td></tr>';}?>
</tbody></table></div><?php if($shown>200):?><p class="muted small">Nur erste 200 Treffer — Suche benutzen oder JSON exportieren.</p><?php endif;?>
<h3>JSON importieren</h3>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="import"><input type="hidden" name="lang" value="<?=e($filter)?>">
<label>JSON-Datei<input type="file" name="import_file" accept=".json,application/json"></label>
<label>oder JSON einfügen<textarea name="import_json" rows="8" placeholder='{"language":"fr","translations":{"Mitglieder":"Membres"}}'></textarea></label>
<button class="btn">Importieren</button></form></div>
<?php admin_page_end(); ?>
