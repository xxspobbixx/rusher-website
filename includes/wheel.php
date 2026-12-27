<?php
// v10.2.0 Glücksrad: Punkte-, Item- und Secret-Geschenk-Segmente.
// Server entscheidet Segment + Preis; Animation landet exakt darauf.
declare(strict_types=1);
require_once __DIR__ . '/shop.php';

function wheelDefaultSegments(): array {
    return [
        ['segment_index'=>0,'label'=>'5 Punkte','icon'=>'🪙','color'=>'#2563eb','kind'=>'points','points'=>5,'weight'=>30,'fallback_points'=>5],
        ['segment_index'=>1,'label'=>'Shop-Item','icon'=>'🎁','color'=>'#7C3AED','kind'=>'random_item','points'=>0,'rarity'=>'rare','weight'=>18,'fallback_points'=>40],
        ['segment_index'=>2,'label'=>'10 Punkte','icon'=>'🪙','color'=>'#06b6d4','kind'=>'points','points'=>10,'weight'=>22,'fallback_points'=>10],
        ['segment_index'=>3,'label'=>'Secret Geschenk','icon'=>'🎁','color'=>'#ec4899','kind'=>'secret','points'=>0,'weight'=>8,'fallback_points'=>50],
        ['segment_index'=>4,'label'=>'25 Punkte','icon'=>'💰','color'=>'#22c55e','kind'=>'points','points'=>25,'weight'=>14,'fallback_points'=>25],
        ['segment_index'=>5,'label'=>'Limitiertes Item','icon'=>'✨','color'=>'#a855f7','kind'=>'random_item','points'=>0,'rarity'=>'epic','weight'=>5,'fallback_points'=>100],
        ['segment_index'=>6,'label'=>'50 Punkte','icon'=>'💎','color'=>'#f59e0b','kind'=>'points','points'=>50,'weight'=>7,'fallback_points'=>50],
        ['segment_index'=>7,'label'=>'JACKPOT 250','icon'=>'🏆','color'=>'#dc2626','kind'=>'points','points'=>250,'weight'=>2,'fallback_points'=>250],
    ];
}
function wheelSegments102(): array {
    $defaults=wheelDefaultSegments();
    if(!v70TableExists('wheel_prize_pool'))return $defaults;
    try{
        $rows=getPDO()->query("SELECT * FROM {wheel_prize_pool} WHERE segment_index>=0 AND active=1 ORDER BY segment_index")->fetchAll()?:[];
        foreach($rows as $r){$i=(int)$r['segment_index'];if($i>=0&&$i<8)$defaults[$i]=array_merge($defaults[$i],$r);}
    }catch(Throwable $e){}
    return $defaults;
}
function wheelSecretPool(): array {
    $fallback=[
        ['label'=>'Secret: 75 Punkte','kind'=>'points','points'=>75,'weight'=>30,'fallback_points'=>75],
        ['label'=>'Secret: Animiertes Item','kind'=>'random_item','rarity'=>'epic','weight'=>25,'fallback_points'=>100],
        ['label'=>'Secret: 15% Gutschein','kind'=>'voucher','voucher_percent'=>15,'weight'=>25,'fallback_points'=>50],
        ['label'=>'Secret: 100 Punkte Gutschein','kind'=>'voucher','voucher_fixed'=>100,'weight'=>12,'fallback_points'=>50],
        ['label'=>'Secret: Legendäres Item','kind'=>'random_item','rarity'=>'legendary','weight'=>8,'fallback_points'=>200],
    ];
    if(!v70TableExists('wheel_prize_pool'))return $fallback;
    try{$rows=getPDO()->query("SELECT * FROM {wheel_prize_pool} WHERE segment_index=-1 AND active=1 ORDER BY id")->fetchAll()?:[];return $rows?:$fallback;}catch(Throwable $e){return $fallback;}
}
function wheelWeightedPick(array $rows): array {
    $total=0;foreach($rows as $r)$total+=max(1,(int)($r['weight']??1));
    $roll=random_int(1,max(1,$total));
    foreach($rows as $r){$roll-=max(1,(int)($r['weight']??1));if($roll<=0)return $r;}
    return $rows[array_key_last($rows)];
}
function wheelPickItem(int $memberId,array $prize): ?array {
    $pdo=getPDO();
    if(!empty($prize['shop_item_id'])){
        $s=$pdo->prepare('SELECT * FROM {shop_items} WHERE id=:i AND active=1 LIMIT 1');$s->execute([':i'=>(int)$prize['shop_item_id']]);$item=$s->fetch();
        return $item&&shopItemAvailable($item)?$item:null;
    }
    $rarity=trim((string)($prize['rarity']??''));
    $sql="SELECT si.* FROM {shop_items} si WHERE si.active=1 AND si.type<>'bundle' AND (si.limited_until IS NULL OR si.limited_until>=NOW()) AND (si.starts_at IS NULL OR si.starts_at<=NOW()) AND (si.stock_total IS NULL OR si.stock_sold<si.stock_total)";
    $params=[];
    if($rarity!==''){$sql.=' AND si.rarity=:r';$params[':r']=$rarity;}
    // Prefer animated/limited, avoid already owned non-consumables.
    $sql.=" AND NOT EXISTS(SELECT 1 FROM {member_inventory} mi WHERE mi.member_id=:m AND mi.shop_item_id=si.id AND si.type NOT IN ('freezer','booster')) ORDER BY si.animated DESC,(si.limited_until IS NOT NULL) DESC,RAND() LIMIT 1";
    $params[':m']=$memberId;
    try{$s=$pdo->prepare($sql);$s->execute($params);$item=$s->fetch();if($item)return $item;}catch(Throwable $e){}
    // Fallback any animated item not owned.
    try{$s=$pdo->prepare("SELECT si.* FROM {shop_items} si WHERE si.active=1 AND si.animated=1 AND si.type<>'bundle' AND NOT EXISTS(SELECT 1 FROM {member_inventory} mi WHERE mi.member_id=:m AND mi.shop_item_id=si.id) ORDER BY RAND() LIMIT 1");$s->execute([':m'=>$memberId]);$item=$s->fetch();return $item?:null;}catch(Throwable $e){return null;}
}
function wheelGrantItem(PDO $pdo,int $memberId,array $item): bool {
    $consumable=in_array((string)$item['type'],['freezer','booster'],true);
    if(!$consumable){$s=$pdo->prepare('SELECT COUNT(*) FROM {member_inventory} WHERE member_id=:m AND shop_item_id=:i');$s->execute([':m'=>$memberId,':i'=>(int)$item['id']]);if((int)$s->fetchColumn()>0)return false;}
    if(isset($item['stock_total'])&&$item['stock_total']!==null&&$item['stock_total']!==''){
        $u=$pdo->prepare('UPDATE {shop_items} SET stock_sold=stock_sold+1 WHERE id=:i AND stock_sold<stock_total');$u->execute([':i'=>(int)$item['id']]);if($u->rowCount()!==1)return false;
    }
    if((string)$item['type']==='freezer')$pdo->prepare('UPDATE {members} SET streak_freezer=streak_freezer+1 WHERE id=:m')->execute([':m'=>$memberId]);
    if((string)$item['type']==='booster'&&v70ColumnExists('members','booster_until'))$pdo->prepare('UPDATE {members} SET booster_until=CASE WHEN booster_until IS NOT NULL AND booster_until>NOW() THEN booster_until+INTERVAL 24 HOUR ELSE NOW()+INTERVAL 24 HOUR END WHERE id=:m')->execute([':m'=>$memberId]);
    $pdo->prepare('INSERT INTO {member_inventory} (member_id,shop_item_id,gifted_by,is_active) VALUES (:m,:i,NULL,0)')->execute([':m'=>$memberId,':i'=>(int)$item['id']]);
    return true;
}
function wheelSpin102(int $memberId,?int $forceSegment=null): array {
    if(!v70CanSpinToday($memberId))return ['ok'=>false,'error'=>'Du hast heute schon gedreht — morgen gibt es den nächsten Dreh.'];
    $segments=wheelSegments102();
    $segment=$forceSegment!==null?$segments[max(0,min(7,$forceSegment))]:wheelWeightedPick($segments);
    $segmentIndex=(int)$segment['segment_index'];
    $isSecret=(string)$segment['kind']==='secret';
    $prize=$isSecret?wheelWeightedPick(wheelSecretPool()):$segment;
    $kind=(string)($prize['kind']??'points'); if($kind==='secret')$kind='points';
    $points=0;$item=null;$voucherCode='';$label=(string)($prize['label']??$segment['label']);
    $pdo=getPDO();
    try{
        $pdo->beginTransaction();
        $lock=$pdo->prepare('SELECT id FROM {members} WHERE id=:m FOR UPDATE');$lock->execute([':m'=>$memberId]);
        $chk=$pdo->prepare('SELECT COUNT(*) FROM {wheel_spins} WHERE member_id=:m AND DATE(created_at)=CURDATE()');$chk->execute([':m'=>$memberId]);
        if((int)$chk->fetchColumn()>0){$pdo->rollBack();return ['ok'=>false,'error'=>'Du hast heute schon gedreht — morgen gibt es den nächsten Dreh.'];}
        if($kind==='item'||$kind==='random_item'){
            $item=wheelPickItem($memberId,$prize);
            if($item!==null&&wheelGrantItem($pdo,$memberId,$item)){
                $kind='item';$label=($isSecret?'Secret Geschenk: ':'').'Shop-Item „'.(string)$item['name'].'“';
            }else{
                $item=null;$kind='points';$points=max(1,(int)($prize['fallback_points']??50));
                $label=($isSecret?'Secret Geschenk: ':'').$points.' Punkte (Item-Ersatz)';
            }
        }elseif($kind==='voucher'&&v70TableExists('shop_vouchers')){
            $percent=(int)($prize['voucher_percent']??0);$fixed=(int)($prize['voucher_fixed']??0);
            if($percent<=0&&$fixed<=0)$percent=15;
            $voucherCode='SECRET-'.strtoupper(bin2hex(random_bytes(4)));
            $pdo->prepare('INSERT INTO {shop_vouchers} (code,discount_type,discount_value,min_points,category,max_uses,max_per_user,expires_at,active) VALUES (:c,:t,:v,0,\'\',1,1,DATE_ADD(NOW(),INTERVAL 30 DAY),1)')
                ->execute([':c'=>$voucherCode,':t'=>$percent>0?'percent':'fixed',':v'=>$percent>0?$percent:$fixed]);
            $label='Secret Geschenk: Gutschein '.$voucherCode.' ('.($percent>0?$percent.'%':$fixed.' Punkte').' Rabatt, 30 Tage gültig)';
        }else{
            $kind='points';$points=max(1,(int)($prize['points']??$segment['points']??5));
            if($label===''||str_contains($label,'Secret:'))$label=($isSecret?'Secret Geschenk: ':'').$points.' Punkte';
            elseif($isSecret&&!str_starts_with($label,'Secret'))$label='Secret Geschenk: '.$label;
        }
        if($points>0){
            $pdo->prepare('UPDATE {members} SET points=points+:p WHERE id=:m')->execute([':p'=>$points,':m'=>$memberId]);
            $pdo->prepare('INSERT INTO {points_log} (member_id,action,points,ref_key) VALUES (:m,:a,:p,:r)')->execute([':m'=>$memberId,':a'=>'gluecksrad',':p'=>$points,':r'=>'wheel-'.date('Y-m-d').'-'.$memberId]);
        }
        $pdo->prepare('INSERT INTO {wheel_spins} (member_id,prize,segment,segment_index,prize_kind,shop_item_id,voucher_code,prize_label) VALUES (:m,:p,:s,:si,:k,:i,:v,:l)')
            ->execute([':m'=>$memberId,':p'=>$points,':s'=>(string)$segment['label'],':si'=>$segmentIndex,':k'=>$kind,':i'=>$item?(int)$item['id']:null,':v'=>$voucherCode,':l'=>$label]);
        if(v70TableExists('wheel_prize_history')){
            $pdo->prepare('INSERT INTO {wheel_prize_history} (member_id,segment_index,prize_kind,prize_label,points,shop_item_id,voucher_code,is_secret) VALUES (:m,:si,:k,:l,:p,:i,:v,:sec)')
                ->execute([':m'=>$memberId,':si'=>$segmentIndex,':k'=>$kind,':l'=>$label,':p'=>$points,':i'=>$item?(int)$item['id']:null,':v'=>$voucherCode,':sec'=>$isSecret?1:0]);
        }
        $pdo->commit();
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        return ['ok'=>false,'error'=>'Glücksrad fehlgeschlagen — bitte noch einmal versuchen.'];
    }
    if(function_exists('notifyMember'))notifyMember($memberId,'wheel',null,$item?(int)$item['id']:null,'🎡 Glücksrad: '.$label,'rad.php',true);
    v70CheckBadges($memberId);
    return ['ok'=>true,'prize'=>$points,'points'=>$points,'segment_index'=>$segmentIndex,'segment_label'=>(string)$segment['label'],'kind'=>$kind,'item'=>$item,'voucher_code'=>$voucherCode,'is_secret'=>$isSecret,'label'=>$label,'msg'=>'Das Rad stoppt bei: '.$label.'!'];
}
function wheelHistory102(int $memberId,int $limit=10): array {
    if(!v70TableExists('wheel_prize_history'))return [];
    try{$s=getPDO()->prepare('SELECT * FROM {wheel_prize_history} WHERE member_id=:m ORDER BY created_at DESC,id DESC LIMIT :l');$s->bindValue(':m',$memberId,PDO::PARAM_INT);$s->bindValue(':l',max(1,min(50,$limit)),PDO::PARAM_INT);$s->execute();return $s->fetchAll()?:[];}catch(Throwable $e){return [];}
}
