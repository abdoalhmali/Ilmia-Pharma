<?php
// مكوّن حذف العملاء داخل صفحة العملاء.
// يعرض إجراء طلب الحذف أو سبب منعه لكل عميل.
function removalControls($c,$balance){
    global $sup;
    if($c['removal_id']){
        echo '<span class="tag pending">حذف بانتظار المشرف</span>';
        if($sup){
            actionButton('allow_removal',$c['removal_id'],'اعتماد الحذف','archive','danger',null,$balance!=0||$c['waiting']);
            reasonButton('deny_removal',$c['removal_id'],'رفض الحذف');
            if($balance||$c['waiting'])echo '<small>يلزم تصفير الدين وحسم الطلبات المعلّقة</small>';
        }
    }elseif(!$sup){
        actionButton('remove_customer',$c['id'],'طلب حذف العميل','trash-2','danger',null,$balance!=0);
        if($balance!=0)echo '<small>يلزم سداد الدين أولاً</small>';
    }
}
// يعرض للمشرف قائمة طلبات الحذف وقرارات المراجعة.
function removalQueue($team){
    $requests=rows("SELECT d.id,c.id customer,c.name,u.name requester,d.created_at FROM customer_removals d
        JOIN clients c ON c.id=d.customer_id JOIN users u ON u.id=d.requested_by
        WHERE c.team=? AND d.status='pending' ORDER BY d.created_at",$team);
    if(!$requests)return;
    echo '<h3>طلبات حذف العملاء</h3>';
    foreach($requests as $r)echo '<div class="line"><p>'.h($r['name'].' • '.$r['requester'].' • '.$r['created_at']).'</p><a class="soft" href="?p=customers&id='.$r['customer'].'">مراجعة طلب الحذف</a></div>';
    echo '<h3>كل العملاء</h3>';
}
