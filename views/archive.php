<?php
// أرشيف المشرف للطلبات المسحوبة والملغاة والفواتير وسجلات العملاء المؤرشفين.
check($sup);
require 'sales.php';
?>
<div class="line"><h1>أرشيف الفريق</h1></div>
<section class="panel"><h3>الطلبات المحذوفة والملغاة</h3>
<?php
tableStart('الطلب|العميل|المندوب|المبلغ|حذف بواسطة|التاريخ|التفاصيل');
foreach(rows("SELECT s.*,w.removed_at FROM sales s LEFT JOIN withdrawals w ON w.order_id=s.id
    WHERE s.team=? AND (s.status='cancelled' OR w.order_id IS NOT NULL)
    ORDER BY COALESCE(w.removed_at,s.updated_at) DESC",$team) as $r)
    echo '<tr><td>'.linkOrder($r['id']).'</td><td>'.h($r['customer']).'</td><td>'.h($r['author']).'</td><td>'.money($r['total']).'</td><td>'.($r['removed_at']?'المندوب':'المشرف').'</td><td>'.($r['removed_at']??$r['updated_at']).'</td><td><a href="?p=detail&id='.$r['id'].'">عرض الأصناف</a></td></tr>';
tableEnd();?>
</section>
<section class="panel"><h3>الفواتير</h3><p>اختر رقم الفاتورة لعرض الأصناف وسجل التحصيل. تبقى الفواتير محفوظة بعد السداد أو حذف العميل.</p>
<?php orderTable(rows("SELECT * FROM sales WHERE team=? AND status='approved' ORDER BY reviewed_at DESC,id DESC",$team),true);?>
</section>
<section class="panel"><h3>العملاء المحذوفون</h3>
<?php tableStart('الرمز|العميل|خط السير|الهاتف|العنوان|طلب الحذف|تاريخ الاعتماد');
foreach(rows("SELECT c.*,d.reviewed_at,u.name requester FROM customer_removals d JOIN clients c ON c.id=d.customer_id
    JOIN users u ON u.id=d.requested_by WHERE c.team=? AND d.status='approved' ORDER BY d.reviewed_at DESC",$team) as $c)
    echo '<tr><td>'.h($c['code']).'</td><td><a href="?p=customers&id='.$c['id'].'">'.h($c['name']).'</a></td><td>'.h($c['route']).'</td><td>'.h($c['phone']).'</td><td>'.h($c['area'].' • '.$c['street']).'</td><td>'.h($c['requester']).'</td><td>'.$c['reviewed_at'].'</td></tr>';
tableEnd();?>
</section>
