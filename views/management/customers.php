<?php
// UC-02 وUC-03 وUC-08 • عرض العملاء وتعديلهم ومراجعة طلبات الحذف.
require __DIR__.'/../removals.php';
// يبني نموذج إضافة العميل أو تعديله ويستعيد القيم بعد خطأ التحقق.
function customerForm($c=[]){
    global $agents,$sup,$draft,$error;
    $id=$c['id']??0;
    modal($id?'تعديل':'إضافة عميل','client'.$id,$id?'pencil':'plus',$id?'soft':'primary');
    if($draft&&$draft['id']===$id){
        $c=$draft['values']+$c;
        echo '<p class="warning" data-correction>'.h($error).'</p>';
    }
    form('customer',$id);
    if(!$id){
        echo '<label>الخط<select required name="assignment">';
        foreach($agents as $a)if($a['active'])echo '<option value="'.$a['assignment_id'].'" '.(($c['assignment']??0)==$a['assignment_id']?'selected':'').'>'.h($a['route'].' • '.$a['name']).'</option>';
        echo '</select></label>';
    }
    foreach(['code'=>'رمز العميل','name'=>'اسم العميل','category'=>'التصنيف','area'=>'المنطقة','street'=>'الشارع','phone'=>'الهاتف'] as $key=>$label)
        fieldBox($label,$key,$c[$key]??'',$key==='phone'?'tel':'text',match($key){'phone'=>'pattern="[+]?[0-9]{7,20}"','code'=>'maxlength="40"',default=>'maxlength="120"'});
    button('حفظ العميل');echo '</form></dialog>';
}
?>
<div class="line"><h1><?=$pages[$p][0]?></h1><?php customerForm();?></div>
<section class="panel"><?php
if($id){
    $c=one("SELECT c.*,d.id removal_id,d.status removal_status FROM clients c LEFT JOIN customer_removals d ON d.active_customer=c.id WHERE c.id=? AND $scope",$id);
    check($c&&($sup||$c['removal_status']!=='approved'));
    $archived=$c['removal_status']==='approved';
    echo '<div class="line"><h3>'.h($c['name']).'</h3>';
    if($archived)echo '<a href="?p=archive">عميل مؤرشف • العودة إلى الأرشيف</a>';
    else customerForm($c);
    echo '</div><p>'.h(implode(' • ',[$c['code'],$c['category'],$c['area'],$c['street'],$c['phone'],$c['agent']])).'</p>';
    $orders=rows("SELECT * FROM sales WHERE customer_id=? AND $orderScope ORDER BY created_at DESC",$id);
    $balance=array_sum(array_column($orders,'balance'));
    $c['waiting']=in_array('pending',array_column($orders,'status'));
    echo '<div class="line"><h3>الدين الحالي '.money($balance).' د.ل</h3><div class="actions">';
    if(!$archived)removalControls($c,$balance);
    echo '</div></div>';
    orderTable($orders);
}else{
    if($sup)removalQueue($team);
    tableStart('الرمز|العميل|التصنيف|الهاتف|العنوان|الخط|المندوب|الدين (د.ل)|');
    foreach(rows("SELECT c.*,(SELECT SUM(balance) FROM sales WHERE customer_id=c.id) debt FROM active_clients c WHERE $scope ORDER BY id DESC") as $c){
        echo '<tr><td>'.h($c['code']).'</td><td><a href="?p=customers&id='.$c['id'].'">'.h($c['name']).'</a></td>';
        foreach(['category','phone','street','route','agent'] as $key)echo '<td>'.h(($key==='street'?$c['area'].' • ':'').$c[$key]).'</td>';
        echo '<td>'.money($c['debt']??0).'</td><td><div class="actions">';
        customerForm($c);
        if($c['removal_id'])echo '<a class="tag pending" href="?p=customers&id='.$c['id'].'">حذف بانتظار المشرف</a>';
        elseif(!$sup)actionButton('remove_customer',$c['id'],'طلب حذف العميل','trash-2','danger',null,($c['debt']??0)!=0);
        if(!$sup)echo '<a href="?p=order&customer='.$c['id'].'">طلب جديد</a>';
        echo '</div></td></tr>';
    }tableEnd();
}
?></section>
