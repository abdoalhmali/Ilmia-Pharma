<?php
// عرض أسعار الأصناف وتحديث سعر الطلبات الجديدة.
?>
<div class="line"><h1><?=$pages[$p][0]?></h1></div>
<section class="panel">
<p>تسري الأسعار الجديدة على الطلبات الجديدة فقط. الأسعار بالدينار الليبي.</p>
<?php
tableStart('الرمز|اسم الدواء|سعر الوحدة|آخر تحديث|');
foreach(rows('SELECT * FROM products ORDER BY code') as $r){
    echo '<tr><td>'.h($r['code']).'</td><td>'.h($r['name']).'</td><td>'.money($r['price']).'</td><td>'.$r['updated_at'].'</td><td>';
    modal('تحديث السعر','price'.$r['id'],'pencil','soft');form('price',$r['id'],'تأكيد السعر الجديد؟');
    fieldBox($r['name'],'price',rawMoney($r['price']),'number','min=".001" step=".001"');button('حفظ السعر');echo '</form></dialog></td></tr>';
}tableEnd();
?></section>
