<?php
// شاشة عمولتي أو تقاريري. تعرض نتائج الشهر والتحصيل والعمولة وتنبيهات الديون.
$month=$_GET['month']??date('Y-m');
$summary=monthlyIncome($u,$month);
$debt=one("SELECT SUM(balance) total,SUM(IF(age>=60,balance,0)) late FROM sales WHERE $scope AND status='approved'");
?>
<div class="line welcome">
    <div><h1><?=$sup?'عمولتي من الفريق':'تقاريري الشهرية'?></h1>
    <p>المبيعات والتحصيلات بحسب تاريخ الاعتماد • المبالغ بالدينار الليبي</p></div>
    <form class="actions"><input type="hidden" name="p" value="earnings">
        <?php fieldBox('شهر التقرير','month',$month,'month');button('عرض','calendar-days')?>
    </form>
</div>
<div class="stats">
<?php foreach([
    ['عمولتي • '.$summary['rate'].'%',$summary['commission'],'wallet','green','تُستحق مع راتب الشهر'],
    ['التحصيل المعتمد',$summary['cash'],'banknote','blue','أساس احتساب العمولة'],
    ['المبيعات المعتمدة',$summary['sales'],'shopping-bag','purple','خلال الشهر المحدد'],
    ['الديون الحالية',$debt['total']??0,'clock-3','orange','منها '.money($debt['late']??0).' د.ل بلغت الأجل']
] as [$label,$value,$ico,$tone,$hint]):?>
    <div class="panel stat <?=$tone?>"><div><span><?=icon($ico)?></span><?=h($label)?></div>
        <strong><bdi><?=money($value)?></bdi> <small>د.ل</small></strong><small><?=h($hint)?><?php if($tone==='green'):?> <bdi class="text-nowrap"><?=$summary['due']?></bdi><?php endif?></small>
    </div>
<?php endforeach?>
</div>
<?php if($sup):?>
<section class="panel"><h3>إيرادات المندوبين</h3>
<p>عمولتك 2% من مجموع التحصيلات المعتمدة للفريق. تُحسب عمولة كل مندوب بشكل مستقل.</p>
<?php tableStart('المندوب|المبيعات|التحصيل المعتمد|عمولة المندوب 4%');
foreach($summary['rows'] as $r)
    echo '<tr><td>'.h($r['name']).'</td><td>'.money($r['sales']).'</td><td>'.money($r['cash']).'</td><td>'.money(commission($r['cash'],4)).'</td></tr>';
tableEnd();?>
</section>
<?php endif?>
<section class="panel">
<div class="line"><h3>عملاء بلغوا الأجل أو اقتربوا منه</h3><a href="?p=debts">كل الديون <?=icon('arrow-left')?></a></div>
<p>الأرصدة الحالية لجميع الأشهر. يبدأ التنبيه بعد 40 يوماً من تسجيل الطلب، ويبلغ الأجل عند 60 يوماً.</p>
<?php tableStart('العميل|الفاتورة|المتبقي|العمر بالأيام|الأيام المتبقية|الحالة');
foreach($alerts as $s)
    echo '<tr><td>'.h($s['customer']).'</td><td>'.linkOrder($s['id']).'</td><td>'.money($s['balance']).'</td><td>'.$s['age'].'</td><td>'.max(0,60-$s['age']).'</td><td>'.($s['age']>=60?statusTag('late'):'<span class="tag pending">تنبيه مبكر</span>').'</td></tr>';
tableEnd();?>
</section>
