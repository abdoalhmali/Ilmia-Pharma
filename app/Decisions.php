<?php
// قرارات حذف العملاء والطلبات وموافقات تبديل الخطوط.
// Called inside transact() with the team's supervisor row locked.
// يتحقق من تصفير دين العميل ومن غياب الطلبات المعلّقة عند الحذف النهائي.
function removalCheck($customer,$final=false){
    $balance=one("SELECT COALESCE(SUM(balance),0) debt, SUM(status='pending') waiting FROM sales WHERE customer_id=?",$customer);
    check($balance['debt']==0,'لا يمكن حذف العميل قبل سداد كامل ديونه');
    if($final)check(!$balance['waiting'],'احسم طلبات العميل المعلّقة أولاً حتى لا يبقى طلب بلا عميل نشط');
}
// ينشئ طلب حذف للعميل ضمن خط المندوب وينبه المشرف.
function requestRemoval($user,$customer){
    $c=one('SELECT * FROM active_clients WHERE id=? AND owner=?',$customer,$user['id']);
    check($c);
    check(!$c['removal_id'],'طلب الحذف بانتظار المشرف');
    removalCheck($customer);
    $id=insert('INSERT INTO customer_removals(customer_id,requested_by) VALUES(?,?)',$customer,$user['id']);
    notifyUser($user['supervisor_id'],"طلب حذف العميل ".$c['name']." رقم $id بانتظار قرارك في صفحة العملاء");
    return [$id,$c['name'].' #'.$customer];
}
// يتحقق من التبعية ويسجل قبول الحذف أو رفضه مع إخطار المعنيين.
function decideRemoval($actor,$id,$approve){
    $c=one("SELECT d.*,c.name,c.owner FROM customer_removals d JOIN clients c ON c.id=d.customer_id
        WHERE d.id=? AND c.team=? AND d.status='pending' FOR UPDATE",$id,$actor);
    check($c,'طلب الحذف غير متاح');
    $reason=null;
    if($approve)removalCheck($c['customer_id'],true);
    else $reason=field('reason',255);
    query('UPDATE customer_removals SET status=?,reviewer=?,reviewed_at=NOW(),reason=? WHERE id=?',
        $approve?'approved':'rejected',$actor,$reason,$id);
    $message=($approve?'اعتُمد':'رُفض').' حذف العميل '.$c['name'].' #'.$c['customer_id'].' '.$reason;
    foreach(array_unique([$c['requested_by'],$c['owner']]) as $rep)notifyUser($rep,$message);
    return $message;
}
// يثبت بدء مراجعة الطلب لمنع تعديله من المندوب.
function beginReview($actor,$id){
    $s=one("SELECT version FROM sales WHERE team=? AND id=? AND status='pending'",$actor,$id);
    check($s&&$s['version']===natural(field('version')),'تغيّر الطلب. راجع النسخة الحالية');
    check(!one('SELECT order_id FROM order_reviews WHERE order_id=?',$id),'الطلب قيد الاعتماد بالفعل');
    query('INSERT INTO order_reviews(order_id,supervisor_id) VALUES(?,?)',$id,$actor);
    query('UPDATE orders SET version=version+1 WHERE id=?',$id);
}
// يحفظ عملية سحب الطلب للأرشيف ويصون سبب الرفض السابق.
function withdrawOrder($u,$id){
    $s=one("SELECT * FROM sales WHERE id=? AND owner=? AND rep_id=?",$id,$u['id'],$u['id']);
    check($s&&in_array($s['status'],['pending','rejected'])&&!$s['locked'],'لا يمكن حذف هذا الطلب');
    if($s['status']==='pending')check(!one('SELECT order_id FROM order_reviews WHERE order_id=?',$id),'بدأت مرحلة الاعتماد ولا يمكن حذف الطلب');
    check($s['version']===natural(field('version'))&&!one('SELECT order_id FROM withdrawals WHERE order_id=?',$id),'تغير الطلب، حدّث الصفحة');
    query('INSERT INTO withdrawals(order_id,rep_id) VALUES(?,?)',$id,$u['id']);
    // Preserve rejection decisions, including the original reason.
    if($s['status']==='pending')query("UPDATE orders SET status='cancelled',version=version+1 WHERE id=?",$id);
    notifyUser($u['supervisor_id'],"حذف المندوب الطلب رقم $id • التفاصيل في الأرشيف");
    return $s['customer'].' • '.money($s['total']).' د.ل';
}
// ينشئ مقترح تبديل يبدأه المشرف ويطلب مراجعة الطرفين.
function proposeSwap($actor){
    $first=natural(field('first_assignment'));
    $id=insert('INSERT INTO swaps(first_id) SELECT id FROM assignments WHERE id=? AND current_rep IS NOT NULL',$first);
    check($id,'تغير إسناد المسار');
    return [$id,decideSwap($actor,'propose',$id)];
}
// يربط الإسناد الثاني بالطلب ويحدد من يجب أن يوافق.
function invitePair($actor,$id,$a,$b,$direct){
    check(!one("SELECT id FROM swaps WHERE id<>? AND status IN ('pending','deferred')
        AND (first_id IN (?,?) OR second_id IN (?,?))",$id,$a['id'],$b['id'],$a['id'],$b['id']),'أحد المسارين مرتبط بطلب مفتوح. احسمه أولاً');
    query("UPDATE swaps SET second_id=?,status='pending',reason=NULL WHERE id=?",$b['id'],$id);
    query('INSERT INTO swap_consents(swap_id,proposer,initiated) VALUES(?,?,?)',$id,$actor,(int)$direct);
    foreach(($direct?[$a,$b]:[$b]) as $line)notifyUser($line['rep_id'],"تبديل رقم $id بانتظار موافقتك في صفحة خطوط السير");
    return $a['id'].' ↔ '.$b['id'];
}
// يتحقق من اكتمال الموافقات بحسب صاحب المبادرة وعدم وجود رفض.
function swapReady($votes){
    // The request itself expresses consent. Only a supervisor proposal needs both votes.
    return isset($votes['initiated'])&&($votes['initiated']===0||$votes['first_yes'])
        &&$votes['second_yes']&&!$votes['declined_by'];
}
// يسجل رد المندوب المخوّل ويلغي طلب التبديل عند الرفض.
function respondSwap($u,$id,$agree){
    $s=one("SELECT v.*,a.current_rep rep1,b.current_rep rep2 FROM swap_consents v JOIN swaps s ON s.id=v.swap_id
        JOIN assignments a ON a.id=s.first_id JOIN assignments b ON b.id=s.second_id
        WHERE s.id=? AND s.status IN ('pending','deferred') AND v.proposer=? FOR UPDATE",$id,$u['supervisor_id']);
    check($s&&$s['rep1']&&$s['rep2']&&in_array($u['id'],[$s['rep1'],$s['rep2']],true));
    $key=$s['rep1']===$u['id']?'first_yes':'second_yes';
    check($key==='second_yes'||$s['initiated']===1,'أنت مقدّم الطلب. قرار الموافقة أو الرفض للطرف الثاني فقط');
    check(!$s[$key]&&!$s['declined_by'],'سبق تسجيل القرار');
    if($agree){
        query("UPDATE swap_consents SET $key=NOW() WHERE swap_id=?",$id);
        notifyUser($s['proposer'],'وافق '.$u['name']." على التبديل رقم $id");
    }else{
        $reason=$s['initiated']?'أُلغي لرفض أحد المندوبين':'أُلغي لرفض الطرف الثاني';
        query('UPDATE swap_consents SET declined_by=? WHERE swap_id=?',$u['id'],$id);
        query("UPDATE swaps SET status='rejected',reason=? WHERE id=?",$reason,$id);
        foreach([$s['proposer'],$s['rep1'],$s['rep2']] as $recipient)notifyUser($recipient,"التبديل رقم $id • $reason");
    }
}
