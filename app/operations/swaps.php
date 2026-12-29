<?php
// عمليات طلب تبديل خطوط السير واعتمادها وتأجيلها ورفضها.

// UC-10 • يحدد المندوب الوجهة المطلوبة ويترك اختيار الطرف الثاني للمشرف.
function requestSwap($actor,$team,$id){
    check(!$id&&!isset($_POST['other'])&&!isset($_POST['second_assignment']),'يختار المشرف الطرف الثاني');
    $a=assignment($actor,natural(field('assignment')));
    check($a&&$a['id']===natural(field('assignment')),'تغير خط السير، حدّث الصفحة');
    $debtIssue=routeDebtBlock(position($actor));
    check(!$debtIssue,'تعذّر إرسال طلب التبديل • '.$debtIssue);
    check(!one("SELECT id FROM swaps WHERE status IN ('pending','deferred') AND ? IN (first_id,second_id)",$a['id']),'يوجد طلب تبديل قائم');
    $destination=natural(field('destination'));
    $choices=routeDestinations($actor,$team);
    check(isset($choices[$destination]),'المسار المطلوب غير متاح. حدّث الصفحة واختر مساراً آخر');
    $swapId=insert('INSERT INTO swaps(first_id,requested_route_id) VALUES(?,?)',$a['id'],$destination);
    $details=$a['name'].' ← '.$choices[$destination];
    notifyUser($team,"طلب تغيير مسار رقم $swapId • ".$details);
    return [$swapId,$details];
}
// UC-11 • يعيد فحص الطرفين والموافقات ويغلق الإسنادين السابقين عند التبديل.
function decideSwap($actor,$action,$id){
    $swap=one("SELECT * FROM swaps WHERE id=? FOR UPDATE",$id);
    check($swap&&in_array($swap['status'],['pending','deferred']),'الطلب غير متاح للمراجعة');
    $first=$swap['first_id'];
    $inviting=in_array($action,['propose','invite']);
    $second=$inviting?natural(field('second_assignment')):$swap['second_id'];
    if($inviting)check(!$swap['second_id'],'سبق تحديد الطرف الثاني');
    if($action==='swap'){
        $votes=one('SELECT * FROM swap_consents WHERE swap_id=? AND proposer=? FOR UPDATE',$id,$actor);
        check($second&&swapReady($votes),!empty($votes['initiated'])?'يلزم موافقة المندوبين أولاً':'يلزم موافقة الطرف الثاني أولاً');
        if(isset($_POST['second_assignment']))check($second===natural(field('second_assignment')),'لا يمكن تغيير الطرف الثاني بعد الموافقات');
    }
    check($second!==$first,'اختر مندوباً آخر');
    $pair=rows("SELECT a.*,u.name,u.active FROM assignments a JOIN users u ON u.id=a.rep_id
        WHERE a.id IN (?,?) AND u.supervisor_id=? AND u.role='rep' ORDER BY a.id FOR UPDATE",$first,$second,$actor);
    $byId=array_column($pair,null,'id');
    check(isset($byId[$first]));
    $a=$byId[$first];
    if(!$inviting&&$action!=='swap'){
        $reason=field('reason',255);
        $state=$action==='deny'?'rejected':'deferred';
        check($state!==$swap['status'],'سبق تأجيل الطلب');
        query("UPDATE swaps SET status=?,reason=? WHERE id=?",$state,$reason,$id);
        foreach($pair as $line)notifyUser($line['rep_id'],($state==='deferred'?'تأجيل':'رفض')." طلب التبديل رقم $id • $reason");
        return $reason;
    }
    check(isset($byId[$second]));
    $b=$byId[$second];
    check($a['rep_id']!==$b['rep_id']&&$a['route_id']!==$b['route_id']);
    foreach($pair as $line){
        check($line['active']&&!$line['ended'],'تغير الإسناد أو حالة الحساب. أعد المعاينة');
        $issue=blocked(position($line['rep_id']));
        check(!$issue,$line['name'].' • '.$issue);
    }
    if($inviting)return invitePair($actor,$id,$a,$b,$action==='propose');
    check(query('UPDATE assignments SET ended=NOW() WHERE id IN (?,?) AND ended IS NULL',$first,$second)->rowCount()===2);
    query('INSERT INTO assignments(rep_id,route_id) VALUES(?,?),(?,?)',$a['rep_id'],$b['route_id'],$b['rep_id'],$a['route_id']);
    query("UPDATE swaps SET second_id=?,status='approved',reason=NULL WHERE id=?",$second,$id);
    foreach($pair as $line)notifyUser($line['rep_id'],"اعتُمد تبديل الخط رقم $id");
    foreach(rows("SELECT id FROM swaps WHERE first_id IN (?,?) AND status IN ('pending','deferred') FOR UPDATE",$first,$second) as $old){
        query("UPDATE swaps SET status='rejected',reason='تغير الإسناد' WHERE id=?",$old['id']);
        audit($actor,'deny',$old['id'],'تغير الإسناد');
    }
    return "$first ↔ $second";
}
