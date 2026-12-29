<?php
// شاشات الطلبات والفواتير والديون والتحصيلات والجداول المستخدمة في التقارير.
// UC-12 • يفتح نموذج تحصيل مرتبط بالفاتورة ويعرض المتبقي.
function collectBox($s){
    modal('تسجيل تحصيل','pay'.$s['id'],'wallet','soft');
    form('collect',$s['id'],'إرسال التحصيل للمراجعة؟');
    echo '<p>سجّل ما حصّلته من العميل بعد تسليم النقد أو الصك للخزينة وتسجيل المحاسب للمبلغ في منظومة المندوبين.</p>';
    echo '<p>'.h($s['customer']).' • المتبقي '.money($s['balance']).' د.ل</p>';
    fieldBox('المبلغ المحصل (د.ل)','amount','','number','min=".001" step=".001" max="'.rawMoney($s['balance']).'"');
    button('إرسال للمراجعة','send');echo '</form></dialog>';
}
// يعرض الطلبات أو الديون ويختار الإجراءات المناسبة للدور والحالة.
function orderTable($sales,$debt=false,$compact=false){
    global $sup;
    tableStart('رقم الطلب|العميل|'.($debt?'مسؤول الخط':'المندوب').'|التاريخ|القيمة (د.ل)|'.($debt?'المدفوع|المتبقي|العمر|':'').'الحالة|',$compact===false);
    foreach($sales as $s){
        $state=$debt?(!$s['balance']?'paid':($s['age']>=60?'late':'open')):$s['status'];
        echo '<tr><td>'.linkOrder($s['id']).'</td><td>'.h($s['customer']).'</td><td>'.h($debt?$s['agent']:$s['author']).'</td><td>'.substr($s['created_at'],0,10).'</td><td><b>'.money($s['total']).'</b></td>';
        if($debt)echo '<td>'.money($s['total']-$s['balance']).'</td><td>'.money($s['balance']).'</td><td>'.$s['age'].' يوم</td>';
        echo '<td>'.statusTag($state).'</td><td>';
        if(!$sup&&$debt&&$s['balance'])collectBox($s);
        else echo '<a class="soft" href="?p=detail&id='.$s['id'].'">'.($sup&&$state==='pending'?'مراجعة':'عرض').'</a>';
        echo '</td></tr>';
    }
    tableEnd();
}
// UC-13 • يعرض الدفعات ويتيح للمشرف المطابقة أو الرفض للدفعات المعلّقة.
function collectionTable($data,$search=true){
    global $sup;
    tableStart('التحصيل|الطلب|العميل|المندوب|تاريخ التسجيل|المبلغ|المتبقي الحالي|الحالة|سبب الرفض|الإجراء',$search);
    foreach($data as $k){
        echo '<tr><td>#'.$k['id'].'</td><td>'.linkOrder($k['order_id']).'</td><td>'.h($k['customer']).'</td><td>'.h($k['author']).'</td><td>'.$k['created_at'].'</td><td>'.money($k['amount']).'</td><td>'.money($k['balance']).'</td><td>'.statusTag($k['status']).'</td><td class="text-wrap text-break" style="min-width:12rem">'.h($k['reason']).'</td><td><div class="actions">';
        if($sup&&$k['status']==='pending'){
            if($k['amount']>$k['balance'])echo 'يتجاوز المتبقي';
            else{
                modal('تأكيد المطابقة','match'.$k['id'],'check','soft');
                form('confirm',$k['id'],'تأكيد مطابقة القيد الخارجي واعتماد التحصيل؟');
                echo '<p>الطلب رقم '.$k['order_id'].' • مبلغ التحصيل '.money($k['amount']).' د.ل</p>';
                fieldBox('المبلغ في منظومة المندوبين (د.ل)','external','','number','min=".001" step=".001"');
                echo '<p>طابق القيد يدوياً. عند الاختلاف ارجع وارفض مع السبب. عند تعذّر التحقق أغلق النافذة ليبقى التحصيل معلّقاً.</p>';
                button('اعتماد بعد المطابقة');echo '</form></dialog>';
            }
            reasonButton('decline',$k['id']);
        }
        echo '</div></td></tr>';
    }
    tableEnd();
}
if(!in_array($p,['orders','order','detail','debts','collections']))return;
// UC-04 • اختيار العميل والأصناف والكميات وإظهار الإجمالي قبل الإرسال.
if($p==='order'){
    $s=$id?one("SELECT * FROM sales WHERE $scope AND id=? AND rep_id=? AND status='pending'",$id,$uid):[];
    check(!$id||$s);
    if($id)check(!one('SELECT order_id FROM order_reviews WHERE order_id=?',$id),'بدأت مرحلة الاعتماد ولا يمكن تعديل الطلب');
    $pos=position($uid);
    $products=rows('SELECT * FROM products ORDER BY name');
    $items=$id?rows('SELECT * FROM items WHERE order_id=?',$id):[[]];
    $old=array_column($items,'price','product_id');
    $client=$s['customer_id']??($_GET['customer']??0);
    $clients=rows("SELECT * FROM active_clients WHERE $scope ORDER BY name");
    ?>
    <div class="line"><h1><?=$id?'تعديل الطلب #'.$id:'طلب جديد'?></h1><a href="?p=orders">العودة للطلبات</a></div>
    <section class="panel">
    <p>دين الخط الحالي <b><?=money($pos['debt'])?> د.ل</b> • السقف 200,000 د.ل • أقدم دين <?=$pos['oldest']?> يوم</p>
    <?php if(!$clients||!$products):?><div class="warning">يلزم تسجيل عميل وتوفّر دليل الأدوية أولاً.</div>
    <?php else: form('order',$id,'إرسال الطلب إلى المشرف؟');if($id)hidden('version',$s['version']);?>
    <label>العميل<select required name="customer"><option value="">اختر العميل</option>
    <?php foreach($clients as $c)if(!$id||$client==$c['id']):?><option value="<?=$c['id']?>" <?=$client==$c['id']?'selected':''?>><?=h($c['code'].' • '.$c['name'])?></option><?php endif?>
    </select></label>
    <div id="lines" data-credit="<?=LIMIT_AMOUNT-$pos['debt']?>" data-age="<?=$pos['oldest']?>">
    <?php foreach($items as $i):?>
    <div class="item">
    <label>الصنف<select required name="product[]"><option value="">اختر الدواء</option>
    <?php foreach($products as $drug):?><option value="<?=$drug['id']?>" data-price="<?=$old[$drug['id']]??$drug['price']?>" <?=($i['product_id']??0)==$drug['id']?'selected':''?>><?=h($drug['code'].' • '.$drug['name'])?></option><?php endforeach?>
    </select></label>
    <input type="hidden" name="quoted[]">
    <label>الكمية<input type="number" required min="1" max="999999999" name="qty[]" value="<?=$i['qty']??1?>"></label>
    <label>سعر الوحدة<output></output></label><label>القيمة<output></output></label>
    <button type="button" class="danger remove" aria-label="حذف الصنف"><?=icon('trash-2')?></button>
    </div><?php endforeach?></div>
    <button type="button" class="soft" id="add"><?=icon('plus')?>إضافة صنف</button>
    <div class="line checkout"><h3 id="total" aria-live="polite"></h3><?php button('إرسال للمراجعة','send')?></div></form>
    <?php endif?></section>
<?php
// UC-06 وUC-09 • تفاصيل الفاتورة وقرارات المراجعة وسجل التحصيل.
}elseif($p==='detail'){
    $s=one("SELECT * FROM sales WHERE id=? AND $orderScope",$id);
    check($s);
    $allow=true;
    $review=one('SELECT started_at FROM order_reviews WHERE order_id=?',$id);
    if($review&&$s['status']==='pending')echo '<div class="notice">بدأت مرحلة الاعتماد • '.$review['started_at'].' • أُوقف تعديل وحذف الطلب</div>';
    if($sup&&one('SELECT order_id FROM withdrawals WHERE order_id=?',$id))echo '<p class="warning">حذفه المندوب • نسخة الأرشيف</p>';
    if($sup&&$s['status']==='pending'){
        $pos=position($s['owner']);$allow=$pos['debt']+$s['total']<=LIMIT_AMOUNT;
        echo '<div class="'.($allow?'notice':'warning').'">دين الخط '.money($pos['debt']).' د.ل • بعد الاعتماد '.money($pos['debt']+$s['total']).' د.ل • أقدم دين '.$pos['oldest'].' يوم '.(!$allow?' • تجاوز السقف':($pos['oldest']>=60?' • سُجل الطلب قبل بلوغ الحد الزمني':'' )).'</div>';
    }?>
    <section class="panel">
    <div class="line"><h1>طلب رقم <?=$id?> <?=statusTag($s['status'])?></h1><a href="?p=orders">كل الطلبات</a></div>
    <h3><?=h($s['customer'])?></h3><p>سجّله <?=h($s['author'])?> • <?=$s['created_at']?> • الخط الحالي <?=h($s['route'])?></p>
    <?php if($s['reason'])echo '<div class="warning text-break">سبب الرفض • '.h($s['reason']).'</div>';
    tableStart('الرمز|الصنف|الكمية|سعر التسجيل|الإجمالي',false);
    foreach(rows('SELECT i.*,p.name,p.code FROM items i JOIN products p ON p.id=i.product_id WHERE order_id=?',$id) as $i)
        echo '<tr><td>'.h($i['code']).'</td><td>'.h($i['name']).'</td><td>'.$i['qty'].'</td><td>'.money($i['price']).'</td><td>'.money($i['price']*$i['qty']).'</td></tr>';
    tableEnd();?>
    <div class="line checkout"><h3>الإجمالي <?=money($s['total'])?> د.ل</h3>
    <?php if($s['status']==='approved'):?><b>المدفوع <?=money($s['total']-$s['balance'])?> • المتبقي <?=money($s['balance'])?> د.ل</b><?php endif?></div>
    <div class="actions"><?php
    if($sup){
        if($s['status']==='pending'){
            if(!$review)actionButton('start_review',$id,'بدء مرحلة الاعتماد','lock','soft',$s['version']);
            actionButton('approve',$id,'اعتماد الطلب','check','primary',$s['version'],!$allow);
            reasonButton('reject',$id,'رفض الطلب',$s['version']);
        }
        if($s['status']==='pending'){
            actionButton('cancel',$id,'إلغاء الطلب','ban','danger',$s['version'],$s['locked']);
        }
    }elseif($s['rep_id']===$uid&&in_array($s['status'],['pending','rejected'])){
        if($s['status']==='pending'&&!$review)echo '<a class="primary" href="?p=order&id='.$id.'">تعديل الطلب</a>';
        if($s['status']==='rejected'&&one('SELECT id FROM active_clients WHERE id=?',$s['customer_id']))echo '<a class="primary" href="?p=order&customer='.$s['customer_id'].'">تسجيل طلب جديد</a>';
        if($s['status']==='rejected'||!$review)actionButton('withdraw',$id,'حذف الطلب','trash-2','danger',$s['version']);
    }elseif($s['balance'])collectBox($s);
    ?></div></section>
    <?php if($s['status']==='approved'){
        echo '<section class="panel"><h3>سجل التحصيل</h3>';
        // The scoped order above already supplies the customer and live balance.
        collectionTable(rows("SELECT k.*,r.name author,? customer,? balance FROM collections k
            JOIN users r ON r.id=k.rep_id WHERE k.order_id=? ORDER BY k.id DESC",$s['customer'],$s['balance'],$s['id']));
        echo '</section>';
    }
}else{?>
<div class="line"><h1><?=$pages[$p][0]?></h1>
<?php if(!$sup&&$p==='orders'):?><a class="primary" href="?p=order"><?=icon('plus')?>طلب جديد</a><?php elseif(!$sup&&$p==='collections'):?><a class="primary" href="?p=debts"><?=icon('plus')?>تحصيل من فاتورة</a><?php endif?></div>
<section class="panel"><?php
// UC-05 وUC-07 وUC-13 • قائمة الطلبات أو الديون أو التحصيلات بحسب الصفحة والفلاتر.
$debt=$p==='debts';
$cashList=$p==='collections';
$source=$cashList?'receipts':'sales';
$where=$debt?"AND status='approved'":'';
$page=natural($_GET['page']??1);
$params=['p'=>$p];$bind=[];
if(isset($_GET['agent'])){
    $params['agent']=natural($_GET['agent']);
    $where.=' AND owner='.$params['agent'];
}
if(isset($_GET['author'])){
    $params['author']=natural($_GET['author']);
    $where.=' AND rep_id='.$params['author'];
}
$states=$debt?['open'=>'غير مسدد','late'=>'متأخر','paid'=>'مسدد']:['pending'=>'قيد المراجعة','approved'=>'معتمد','rejected'=>'مرفوض'];
if($p==='orders')$states['cancelled']='ملغى';
$state=$_GET['state']??'';
check(is_string($state)&&($state===''||isset($states[$state])));
if($state!==''){
    $params['state']=$state;
    $where.=' AND '.match($state){
        'open'=>'balance>0','paid'=>'balance=0','late'=>'balance>0 AND age>=60',default=>'status=?'
    };
    if(!$debt)$bind[]=$state;
}
$q=is_string($_GET['q']??null)?trim(mb_substr($_GET['q'],0,120)):'';
if($q!==''){
    $params['q']=$q;
    $where.=' AND (id=? OR customer LIKE ? OR author LIKE ?'.($cashList?' OR order_id=?':' OR agent LIKE ?').')';
    $number=(int)ltrim($q,'#');
    $like='%'.$q.'%';
    array_push($bind,$number,$like,$like,$cashList?$number:$like);
}
$sort=$cashList?"status='pending' DESC,created_at DESC,id DESC":($debt?'balance>0 DESC,age DESC,id DESC':'created_at DESC,id DESC');
$listScope=$cashList?$scope:$orderScope;
$data=rows("SELECT * FROM $source WHERE $listScope $where ORDER BY $sort LIMIT 16 OFFSET ".(($page-1)*15),...$bind);
$more=count($data)>15;
if($more)array_pop($data);
echo '<form class="toolbar">';
hidden('p',$p);
if(isset($params['agent']))hidden('agent',$params['agent']);
if(isset($params['author']))hidden('author',$params['author']);
echo '<label class="search">'.icon('search').'<input type="search" name="q" aria-label="بحث" placeholder="رقم أو اسم…" value="'.h($q).'"></label><select name="state" aria-label="الحالة"><option value="">كل الحالات</option>';
foreach($states as $value=>$title)echo '<option value="'.$value.'" '.($state===$value?'selected':'').'>'.$title.'</option>';
echo '</select>';button('بحث','search','soft');echo '</form>';
if($cashList)collectionTable($data,false);
else orderTable($data,$debt,true);
echo '<div class="pager actions">';
foreach([-1=>'السابق',1=>'التالي'] as $step=>$title){
    if($step===1?!$more:$page===1)continue;
    echo '<a class="soft" href="?'.h(http_build_query($params+['page'=>$page+$step])).'">'.$title.'</a>';
}
echo '</div>';
?></section><?php }
