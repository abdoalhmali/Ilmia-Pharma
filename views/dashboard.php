<?php
// لوحة التحكم home والتقارير reports. تحسب المؤشرات وتعرض الجداول وتطبّق نطاق التاريخ في التقارير.
require 'sales.php';
$report=$p==='reports';
$from=$report?($_GET['from']??date('Y-m-01')):date('Y-m-d',strtotime('-29 days'));
$to=$report?($_GET['to']??date('Y-m-d')):date('Y-m-d');
foreach([$from,$to] as $date)check(is_string($date)&&date('Y-m-d',strtotime($date))===$date,'التاريخ غير صالح');
check($from<=$to,'تحقق من ترتيب التاريخين');
$period="created_at>=? AND created_at<DATE_ADD(?,INTERVAL 1 DAY)";
$range=$report?" AND $period":'';
$args=$report?[$from,$to]:[];
$stats=one("SELECT COUNT(*) n,SUM(status='pending') waiting,SUM(status='rejected') refused,SUM(status='approved') ok,SUM(status='cancelled') cancelled,SUM(IF(status='approved',total,0)) total FROM sales WHERE $orderScope $range",...$args);
$debt=one("SELECT SUM(balance) amount,SUM(IF(age>=60,balance,0)) late,COUNT(IF(age>=60 AND balance>0,1,NULL)) overdue FROM sales WHERE $scope");
$cash=one("SELECT SUM(amount) amount,COUNT(*) n FROM receipts WHERE $scope AND status='approved' $range",...$args);
$days=(int)(new DateTime($from))->diff(new DateTime($to))->days+1;
$interval=max(1,(int)ceil($days/10));
$count=(int)ceil($days/$interval);
$series=[];
foreach(['sales'=>'total','receipts'=>'amount'] as $view=>$column){
    $series[$view]=array_fill(0,$count,0);
    foreach(rows("SELECT FLOOR(DATEDIFF(created_at,?)/$interval) i,SUM($column) n FROM $view WHERE $scope AND status='approved' AND $period GROUP BY i",$from,$from,$to) as $r)$series[$view][$r['i']]=(int)$r['n'];
}
$max=max(1,...$series['sales'],...$series['receipts']);
$segments=[['معتمد','ok','#2469ef'],['قيد المراجعة','waiting','#f7ae42'],['مرفوض','refused','#f36979'],['ملغى','cancelled','#aab7cb']];
$angle=0;$stops=[];
foreach($segments as [$label,$key,$color]){
    $next=$angle+360*($stats[$key]??0)/max(1,$stats['n']);
    $stops[]="$color {$angle}deg {$next}deg";$angle=$next;
}
?>
<div class="line welcome"><div><h1><?=$report?'التقارير التشغيلية':'مرحباً، '.h(explode(' ',$u['name'])[0])?></h1>
<p><?=$report?'بحسب تاريخ تسجيل الطلب أو التحصيل. الأرصدة المستحقة حالية.':($sup?'إليك نظرة عامة على مبيعات وإيرادات فريقك':'إليك ملخص أعمالك في خط '.h(routeNames($uid)))?></p></div>
<?php if($report):?><form class="actions"><input type="hidden" name="p" value="reports"><?php fieldBox('من','from',$from,'date');fieldBox('إلى','to',$to,'date');button('تطبيق','filter')?></form>
<?php elseif($sup):?><a class="primary" href="?p=orders"><?=icon('clipboard-check')?>مراجعة الطلبات (<?=$pending?>)</a>
<?php else:?><a href="?p=order" class="primary"><?=icon('plus')?>طلب جديد</a><a class="soft" href="?p=debts"><?=icon('wallet')?>تسجيل تحصيل</a><?php endif?></div>
<?php if(!$report):
    $income=monthlyIncome($u,date('Y-m'));?>
    <div class="panel line"><div><?=icon('wallet')?> عمولتي هذا الشهر • <?=$income['rate']?>% من التحصيل المعتمد
    <strong><?=money($income['commission'])?> د.ل</strong></div><a href="?p=earnings">تفاصيل العمولة <?=icon('arrow-left')?></a></div>
    <?php if(!$sup&&$alerts):?>
    <div class="warning"><?=icon('clock')?> <?=h($alerts[0]['customer'])?> • <?=h(ageMessage($alerts[0]['age']))?> <a href="?p=earnings">عرض التنبيهات (<?=count($alerts)?>)</a></div>
    <?php endif;endif?>
<div class="stats">
<?php foreach([
['المبيعات المعتمدة',$stats['total'],'shopping-bag','blue','orders',($stats['ok']?:0).' طلب معتمد'],
['التحصيلات المؤكدة',$cash['amount'],'wallet','green','collections',$cash['n'].' عملية تحصيل'],
['الديون القائمة',$debt['amount'],'receipt-text','purple','debts','الرصيد الحالي للطلبات'],
['الديون المتأخرة',$debt['late'],'clock-3','orange','debts',$debt['overdue'].' طلب بلغ 60 يوماً']
] as [$title,$amount,$ico,$tone,$url,$sub]):?>
<a class="panel stat <?=$tone?>" href="?p=<?=$url?>"><div><span><?=icon($ico)?></span><?=$title?></div><strong><bdi><?=money($amount??0)?></bdi> <small>د.ل</small></strong><small><?=$sub?></small></a>
<?php endforeach?></div>
<div class="charts">
<section class="panel"><div class="line"><h3>المبيعات والتحصيلات</h3><small><?=$report?$from.' — '.$to:'آخر 30 يوماً'?></small></div>
<div class="legend"><span>المبيعات</span><span>التحصيلات</span><small>بالدينار الليبي</small></div>
<div class="plot" dir="ltr">
<?php for($i=0;$i<$count;$i++):
    $day=date('d/m',strtotime($from.' +'.($interval*$i).' days'));
    $end=date('d/m',min(strtotime($to),strtotime($from.' +'.($interval*($i+1)-1).' days')));?>
    <div tabindex="0" class="bar"><div class="tip" dir="rtl"><?=$day?> – <?=$end?><br>مبيعات <?=money($series['sales'][$i])?><br>تحصيل <?=money($series['receipts'][$i])?></div>
    <?php foreach($series as $values):?><i style="height:<?=$values[$i]*100/$max?>%"></i><?php endforeach?><small><?=$day?></small></div>
<?php endfor?></div></section>
<section class="panel"><h3>حالات الطلبات</h3><div class="donut" style="background:<?=$stats['n']?'conic-gradient('.implode(',',$stops).')':'#edf2fa'?>"><div><strong><?=$stats['n']?></strong><small>إجمالي الطلبات</small></div></div>
<div class="keys"><?php foreach($segments as [$label,$key,$color]):?><div><i style="background:<?=$color?>"></i><?=$label?><b><?=$stats[$key]?:0?></b></div><?php endforeach?></div></section></div>
<?php if($report):?>
<section class="panel"><h3>أداء المندوبين وأرصدة الخطوط</h3>
<?php tableStart('المندوب|الخط الحالي|طلبات مسجلة|معتمدة|المبيعات|التحصيلات|الدين الحالي');
foreach($agents as $a){
    $v=one("SELECT COUNT(*) n,SUM(status='approved') ok,SUM(IF(status='approved',total,0)) amount FROM sales WHERE $scope AND rep_id=? AND $period",$a['id'],$from,$to);
    $r=one("SELECT SUM(amount) amount FROM receipts WHERE $scope AND rep_id=? AND status='approved' AND $period",$a['id'],$from,$to);
    echo '<tr><td><a href="?p=orders&author='.$a['id'].'">'.h($a['name']).'</a></td><td>'.h($a['route']).'</td><td>'.$v['n'].'</td><td>'.($v['ok']?:0).'</td><td>'.money($v['amount']??0).'</td><td>'.money($r['amount']??0).'</td><td>'.money(position($a['id'])['debt']).'</td></tr>';
}tableEnd();?></section>
<section class="panel"><h3>حسابات العملاء</h3>
<?php tableStart('العميل|المبيعات المعتمدة|المبالغ المحصلة|الدين الحالي|المتأخر');
foreach(rows("SELECT c.id,c.name,COALESCE(s.total,0) total,COALESCE(k.amount,0) amount,COALESCE(d.balance,0) debt,COALESCE(d.late,0) late FROM clients c
LEFT JOIN (SELECT customer_id,SUM(total) total FROM sales WHERE status='approved' AND $period GROUP BY customer_id) s ON s.customer_id=c.id
LEFT JOIN (SELECT customer_id,SUM(amount) amount FROM receipts WHERE status='approved' AND $period GROUP BY customer_id) k ON k.customer_id=c.id
LEFT JOIN (SELECT customer_id,SUM(balance) balance,SUM(IF(age>=60,balance,0)) late FROM sales GROUP BY customer_id) d ON d.customer_id=c.id WHERE c.team=?",$from,$to,$from,$to,$team) as $c)
echo '<tr><td><a href="?p=customers&id='.$c['id'].'">'.h($c['name']).'</a></td><td>'.money($c['total']).'</td><td>'.money($c['amount']).'</td><td>'.money($c['debt']).'</td><td>'.money($c['late']).'</td></tr>';
tableEnd();?></section>
<?php else:?>
<section class="panel"><div class="line"><h3>أحدث الطلبات</h3><a href="?p=orders">عرض الكل <?=icon('arrow-left')?></a></div>
<?php orderTable(rows("SELECT * FROM sales WHERE $orderScope ORDER BY created_at DESC,id DESC LIMIT 5"),false,true)?></section>
<?php endif?>
