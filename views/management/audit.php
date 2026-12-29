<?php
// تتبّع الفاعل والعملية والسجل والتوقيت والتفاصيل مع تصفية حسب التاريخ والمستخدم ونوع العملية.
check($sup);
$labels=[
    'approve'=>'اعتماد طلب','cancel'=>'إلغاء طلب','reject'=>'رفض طلب','order'=>'حفظ طلب',
    'start_review'=>'بدء اعتماد طلب','withdraw'=>'حذف طلب',
    'collect'=>'تسجيل تحصيل','decline'=>'رفض تحصيل','confirm'=>'اعتماد تحصيل',
    'customer'=>'حفظ عميل','remove_customer'=>'طلب حذف عميل','allow_removal'=>'اعتماد حذف عميل','deny_removal'=>'رفض حذف عميل',
    'rep'=>'إنشاء مندوب','rename'=>'تعديل مندوب','reset'=>'تعيين كلمة المرور','disable'=>'تعطيل وتسليم الخطوط','enable'=>'تفعيل الحساب','toggle'=>'تغيير حالة الحساب',
    'request'=>'طلب تبديل','propose'=>'اقتراح تبديل','invite'=>'طلب موافقات','agree'=>'موافقة على التبديل','refuse'=>'رفض وإلغاء التبديل','swap'=>'اعتماد تبديل','defer'=>'تأجيل','deny'=>'رفض تبديل',
    'price'=>'تحديث سعر','blocked'=>'عملية ممنوعة',
];
$teamUsers=rows('SELECT id,name,role FROM users WHERE id=? OR supervisor_id=? ORDER BY role DESC,id',$uid,$uid);
$allowedActors=array_column($teamUsers,'name','id');

$page=natural($_GET['page']??1);
$actorFilter=$_GET['actor']??'';
$opFilter=$_GET['op']??'';
$from=$_GET['from']??'';
$to=$_GET['to']??'';
$q=is_string($_GET['q']??null)?trim(mb_substr($_GET['q'],0,120)):'';

check(is_string($actorFilter)&&($actorFilter===''||isset($allowedActors[(int)$actorFilter])),'المستخدم غير صالح');
check(is_string($opFilter)&&($opFilter===''||isset($labels[$opFilter])),'نوع العملية غير صالح');
foreach([$from,$to] as $date){
    check(is_string($date)&&($date===''||date('Y-m-d',strtotime($date))===$date),'التاريخ غير صالح');
}
if($from!==''&&$to!=='')check($from<=$to,'تحقق من ترتيب التاريخين');

$params=['p'=>'audit'];
$where='(u.id=? OR u.supervisor_id=?)';
$bind=[$uid,$uid];
if($actorFilter!==''){
    $actorId=(int)$actorFilter;
    $params['actor']=$actorId;
    $where.=' AND a.actor=?';
    $bind[]=$actorId;
}
if($opFilter!==''){
    $params['op']=$opFilter;
    $where.=' AND a.action=?';
    $bind[]=$opFilter;
}
if($from!==''){
    $params['from']=$from;
    $where.=' AND a.created_at>=?';
    $bind[]=$from;
}
if($to!==''){
    $params['to']=$to;
    $where.=' AND a.created_at<DATE_ADD(?,INTERVAL 1 DAY)';
    $bind[]=$to;
}
if($q!==''){
    $params['q']=$q;
    $number=(int)ltrim($q,'#');
    $like='%'.$q.'%';
    $where.=' AND (a.details LIKE ? OR u.name LIKE ? OR a.target=?)';
    array_push($bind,$like,$like,$number);
}

$perPage=25;
$entries=rows("SELECT a.*,u.name FROM audit a JOIN users u ON u.id=a.actor WHERE $where ORDER BY a.id DESC LIMIT ".($perPage+1).' OFFSET '.(($page-1)*$perPage),...$bind);
$more=count($entries)>$perPage;
if($more)array_pop($entries);
$hasFilters=count($params)>1;
?>
<div class="line"><h1><?=$pages[$p][0]?></h1></div>
<section class="panel">
<form class="toolbar">
    <?php hidden('p','audit'); ?>
    <label class="search"><?=icon('search')?><input type="search" name="q" aria-label="بحث في التفاصيل" placeholder="رقم السجل أو التفاصيل…" value="<?=h($q)?>"></label>
    <select name="actor" aria-label="المستخدم">
        <option value="">كل المستخدمين</option>
        <?php foreach($teamUsers as $member): ?>
        <option value="<?=$member['id']?>" <?=$actorFilter!==''&&(int)$actorFilter===(int)$member['id']?'selected':''?>><?=h($member['name'].($member['role']==='sup'?' (المشرف)':''))?></option>
        <?php endforeach ?>
    </select>
    <select name="op" aria-label="نوع العملية">
        <option value="">كل العمليات</option>
        <?php foreach($labels as $key=>$title): ?>
        <option value="<?=h($key)?>" <?=$opFilter===$key?'selected':''?>><?=h($title)?></option>
        <?php endforeach ?>
    </select>
    <label>من<input type="date" name="from" aria-label="من تاريخ" value="<?=h($from)?>"></label>
    <label>إلى<input type="date" name="to" aria-label="إلى تاريخ" value="<?=h($to)?>"></label>
    <?php button('تصفية','filter','soft'); ?>
    <?php if($hasFilters): ?><a class="soft" href="?p=audit"><?=icon('x')?>مسح</a><?php endif ?>
</form>
<?php
tableStart('الوقت|المستخدم|العملية|رقم السجل|التفاصيل',false);
foreach($entries as $a){
    echo '<tr><td>'.$a['created_at'].'</td><td>'.h($a['name']).'</td><td>'.h($labels[$a['action']]??$a['action']).'</td><td>'.$a['target'].'</td><td class="text-wrap text-break" style="min-width:15rem">'.h($a['details']).'</td></tr>';
}
tableEnd();
?>
<div class="pager actions"><?php
foreach([-1=>'السابق',1=>'التالي'] as $step=>$title){
    if($step===1?!$more:$page===1)continue;
    echo '<a class="soft" href="?'.h(http_build_query($params+['page'=>$page+$step])).'">'.$title.'</a>';
}
?></div>
</section>
