<?php
// شاشات العملاء والمندوبين والأسعار والخطوط والحساب والإشعارات والتدقيق.
require 'sales.php';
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
// يعرض حقل كلمة مرور عند إنشاء الحساب أو إعادة تعيينها.
function passwordBox(){fieldBox('كلمة المرور الجديدة','password','','password','minlength="8" autocomplete="new-password"');}
?>
<div class="line"><h1><?=$pages[$p][0]?></h1>
<?php if($p==='customers')customerForm();
if($p==='agents'){
    modal('إضافة مندوب','newRep');
    form('rep');fieldBox('الاسم','name');fieldBox('اسم المستخدم','username','','text','pattern="[a-zA-Z0-9_.\\-]+" maxlength="50"');fieldBox('اسم خط السير الجديد','route');passwordBox();button('إنشاء الحساب');echo '</form></dialog>';
}
// UC-10 • عرض مسارات المندوب وطلباته والدعوات الموجّهة إليه.
if($p==='routes'&&!$sup){
    if($agents){
        $myPosition=position($uid);
        $debtIssue=routeDebtBlock($myPosition);
        $destinations=routeDestinations($uid,$team);
        modal('طلب تغيير مسار','request','arrow-left-right');form('request');
        if(count($agents)===1){
            hidden('assignment',$agents[0]['assignment_id']);
            echo '<p>المسار الحالي • '.h($agents[0]['route']).'</p>';
        }
        else{
            echo '<label>خطك المطلوب تبديله<select required name="assignment">';
            foreach($agents as $line)echo '<option value="'.$line['assignment_id'].'">'.h($line['route']).'</option>';
            echo '</select></label>';
        }
        echo '<label>المسار المطلوب الانتقال إليه<select required name="destination"><option value="">اختر المسار المطلوب</option>';
        foreach($destinations as $routeId=>$routeName)echo '<option value="'.$routeId.'">'.h($routeName).'</option>';
        echo '</select></label><p>تقديم الطلب يُعدّ موافقة منك. يختار المشرف الطرف الثاني ويرسل إليه طلب الموافقة. إذا رفض، يُلغى التبديل.</p>';
        if(!$destinations)echo '<p class="warning">لا توجد مسارات أخرى متاحة ضمن فريقك.</p>';
        if($debtIssue)echo '<p class="warning" role="alert">'.h($debtIssue).'</p>';
        button('إرسال للمشرف','send','primary',$debtIssue||!$destinations);echo '</form></dialog>';
    }else echo '<p>يلزم إسناد مسار لك أولاً قبل طلب تغييره.</p>';
    echo '</div>';
    require __DIR__.'/my_routes.php';
    return;
}
?></div><section class="panel"><?php
switch($p){
// UC-02 وUC-03 وUC-08 • عرض العملاء وتعديلهم ومراجعة طلبات الحذف.
case 'customers':
    require 'removals.php';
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
    }break;
// UC-14 • إدارة حسابات الفريق وأرصدته ونقل الخطوط عند التعطيل.
case 'agents':
    $balances=teamBalances($team);
    tableStart('رمز الدخول|المندوب|الخط|الدين (د.ل)|الحالة|إدارة الحساب');
    foreach($agents as $a){
        $k=$a['id'];$pos=['debt'=>$balances[$k]??0];
        echo '<tr><td>'.h($a['username']).'</td><td><a href="?p=orders&agent='.$k.'">'.h($a['name']).'</a></td><td>'.h($a['route']).'</td><td>'.money($pos['debt']).'</td><td>'.($a['active']?'نشط':'معطل').'</td><td><div class="actions">';
        modal('تعديل','rename'.$k,'pencil','soft');form('rename',$k);fieldBox('اسم المندوب','name',$a['name']);button('حفظ');echo '</form></dialog>';
        modal('تعيين كلمة المرور','reset'.$k,'key-round','soft');form('reset',$k);passwordBox();button('تعيين');echo '</form></dialog>';
        if($a['active']){
            modal('تعطيل','disable'.$k,'power','danger');
            echo '<p class="text-wrap">'.h($a['name'].' • '.$a['route']).'</p>';
            $issue=disableBlock($k);
            // استبعاد الحساب المعطّل والمندوب نفسه من قائمة البدلاء.
            $choices=array_filter($agents,fn($u)=>$u['active']&&$u['id']!==$k);
            if($issue||!$choices){
                echo '<p class="warning text-wrap">تعذّر التعطيل • '.h($issue?:'لا يوجد مندوب بديل نشط في فريقك').'</p>';
            }else{
                form('disable',$k,'تأكيد نقل الخطوط والعملاء وتعطيل الحساب؟');
                hidden('version',$a['version']);
                hidden('assignments',$a['assignment_id']);
                echo '<label>المندوب البديل<select required name="replacement"><option value="">اختر المندوب</option>';
                foreach($choices as $choice)echo '<option value="'.$choice['id'].'">'.h($choice['name'].' • '.$choice['username']).'</option>';
                echo '</select></label>';
                fieldBox('سبب التعطيل','reason','','text','maxlength="255"');
                echo '<p class="text-wrap">تُنقل مسؤولية جميع الخطوط والعملاء إلى البديل وتبقى السجلات المالية محفوظة.</p>';
                button('نقل وتعطيل','power','danger');echo '</form>';
            }
            echo '</dialog>';
        }else actionButton('enable',$k,'تفعيل','power','soft',$a['version']);
        echo '</div></td></tr>';
    }tableEnd();break;
// عرض أسعار الأصناف وتحديث سعر الطلبات الجديدة.
case 'products':
    echo '<p>تسري الأسعار الجديدة على الطلبات الجديدة فقط. الأسعار بالدينار الليبي.</p>';
    tableStart('الرمز|اسم الدواء|سعر الوحدة|آخر تحديث|');
    foreach(rows('SELECT * FROM products ORDER BY code') as $r){
        echo '<tr><td>'.h($r['code']).'</td><td>'.h($r['name']).'</td><td>'.money($r['price']).'</td><td>'.$r['updated_at'].'</td><td>';
        modal('تحديث السعر','price'.$r['id'],'pencil','soft');form('price',$r['id'],'تأكيد السعر الجديد؟');
        fieldBox($r['name'],'price',rawMoney($r['price']),'number','min=".001" step=".001"');button('حفظ السعر');echo '</form></dialog></td></tr>';
    }tableEnd();break;
// UC-11 • مقارنة الخطوط وإرسال الدعوات ثم الاعتماد أو التأجيل أو الرفض.
case 'routes':
    check($sup);
    tableStart('خط السير|المندوب|الدين الحالي|طلبات عملاء معلقة|تحصيلات معلقة|حالة التبديل',false);
    $positions=[];
    foreach($agents as $a){
        $pos=position($a['id']);
        $positions[$a['assignment_id']]=$pos;
        echo '<tr><td>'.h($a['route']).'</td><td>'.h($a['name']).'</td><td>'.money($pos['debt']).'</td><td>'.$pos['waiting'].'</td><td>'.$pos['collecting'].'</td><td>'.(!$a['active']?'الحساب معطل':(blocked($pos)?:'متاح')).'</td></tr>';
    } tableEnd();
    echo '</section><section class="panel"><div class="line"><h3>طلبات التبديل</h3>';
    require 'proposal.php';
    echo '</div>';
    tableStart('التاريخ|الطرف الأول|المسار الأصلي|المسار المطلوب|الطرف الثاني|المسار المعتمد|الحالة|السبب'.($sup?'|القرار':''));
    $requests=rows("SELECT s.*,a.rep_id,u.name n,v.name m,u.active,r.name r,t.name t,votes.initiated,votes.first_yes,votes.second_yes,votes.declined_by,d.name destination
        FROM swaps s JOIN assignments a ON a.id=s.first_id
        LEFT JOIN swap_consents votes ON votes.swap_id=s.id
        LEFT JOIN routes d ON d.id=s.requested_route_id
        JOIN users u ON u.id=a.rep_id JOIN routes r ON r.id=a.route_id
        LEFT JOIN assignments b ON b.id=s.second_id LEFT JOIN users v ON v.id=b.rep_id
        LEFT JOIN routes t ON t.id=b.route_id
        WHERE u.supervisor_id=? AND (b.id IS NULL OR v.supervisor_id=?)
        ORDER BY s.id DESC",$team,$team);
    foreach($requests as $s){
        $rid=$s['id'];
        $open=in_array($s['status'],['pending','deferred']);
        $partner=$s['m'];
        if($s['initiated'])$s['destination']=$s['t'].' • اقتراح المشرف';
        if($partner&&$open)$partner.=' • '.$s['t'];
        echo '<tr><td>'.$s['created_at'].'</td><td>'.h($s['n']).'</td><td>'.h($s['r']).'</td><td>'.h($s['destination']??'—').'</td><td>'.h($partner??'—').'</td><td>'.h($s['status']==='approved'?$s['t']:'—').'</td><td>'.statusTag($s['status']).'</td><td class="text-wrap text-break" style="min-width:12rem">'.h($s['reason']).'</td>';
        if($sup){
            echo '<td><div class="actions">';
            if($open){
                $first=$positions[$s['first_id']]??null;
                $issue=$first&&$s['active']?blocked($first):'الإسناد أو الحساب غير نشط';
                if($s['second_id']){
                    $partnerPos=$positions[$s['second_id']]??null;
                    $issue=$issue?:($partnerPos?blocked($partnerPos):'تغيّر الإسناد');
                    $firstState=$s['initiated']?($s['first_yes']?'وافق':'بانتظار الرد'):'مقدّم الطلب';
                    echo '<div>الأول • '.$firstState.'<br>الثاني • '.($s['second_yes']?'وافق':'بانتظار الرد').'</div>';
                    if($issue)echo '<small class="warning">'.h($issue).'</small>';
                    actionButton('swap',$rid,'اعتماد التبديل','check','primary',null,$issue||!swapReady($s));
                }else{
                modal('اختيار الطرف الثاني','swap'.$rid,'arrow-left-right','soft');
                form('invite',$rid,'إرسال طلب الموافقة إلى المندوب الثاني؟');
                echo '<p>'.h($s['n'].' • '.$s['r']).'</p>';
                if($s['destination'])echo '<p>المسار المطلوب • '.h($s['destination']).'</p>';
                if($first)echo '<p>'.routeSummary($first).'</p>';
                if($issue)echo '<p class="warning">'.$issue.'</p>';
                echo '<label>الطرف الثاني<select name="second_assignment" required><option value="">اختر مندوباً</option>';
                foreach($agents as $candidate){
                    $aid=$candidate['assignment_id'];
                    if(!$candidate['active']||$candidate['id']===$s['rep_id'])continue;
                    $pos=$positions[$aid];
                    echo '<option value="'.$aid.'" data-summary="'.h(routeSummary($pos)).'" data-block="'.h(blocked($pos)).'">'.h($candidate['name'].' • '.$candidate['route']).'</option>';
                }
                echo '</select></label><p aria-live="polite" data-comparison></p>';
                if(!$issue)button('إرسال للموافقة','send','primary',true);
                echo '</form></dialog>';
                }
                if($s['status']==='pending')reasonButton('defer',$rid,'تأجيل');
                reasonButton('deny',$rid);
            }
            echo '</div></td>';
        }
        echo '</tr>';
    }tableEnd();break;
// عرض بيانات الحساب والدور وإتاحة الخروج.
case 'account':
    echo '<h2>'.h($u['name']).'</h2><p>'.$role.' • '.h($u['username']).'</p>';
    if(!$sup)echo '<p>مشرف المبيعات • '.h(one('SELECT name FROM users WHERE id=?',$team)['name']).'</p>';
    if(!$sup)echo '<p>خط السير • '.h(routeNames($uid)).'</p><p>دين الخط • '.money(position($uid)['debt']).' د.ل</p>';
    echo '<p>تاريخ إنشاء الحساب • '.$u['created_at'].'</p>';form('logout');button('تسجيل الخروج','log-out','danger');echo '</form>';break;
// عرض مدد السداد المتبقية ورسائل العمليات وتحديث آخر إشعار مقروء.
case 'notifications':
    foreach(rows("SELECT * FROM sales WHERE $scope AND balance>0 ORDER BY age DESC") as $s)
        echo '<div class="'.($s['age']>=40?'warning':'event').'">'.icon('clock').' '.linkOrder($s['id']).' '.h($s['customer']).' • '.money($s['balance']).' د.ل • '.($s['age']>=40?ageMessage($s['age']):'متبقي '.(60-$s['age']).' يوم').'</div>';
    $notes=rows('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC',$uid);
    $_SESSION['seen']=$notes[0]['id']??0;
    // Keep legacy notifications intact but do not ask the requester to vote.
    if(!$sup){
        $ownInvites=rows("SELECT v.swap_id FROM swap_consents v JOIN swaps s ON s.id=v.swap_id
            JOIN assignments a ON a.id=s.first_id WHERE v.initiated=0 AND a.rep_id=?",$uid);
        $legacy=[];
        foreach($ownInvites as $invite){
            $number=$invite['swap_id'];
            $legacy["تبديل رقم $number بانتظار موافقتك في صفحة خطوط السير"]="أُرسل طلبك رقم $number إلى الطرف الثاني";
        }
        foreach($notes as $i=>$note)$notes[$i]['body']=$legacy[$note['body']]??$note['body'];
    }
    foreach($notes as $note)echo '<div class="event text-break">'.icon('bell').h($note['body']).'<small>'.$note['created_at'].'</small></div>';
    if(!$notes)echo '<p>لا توجد رسائل جديدة</p>';break;
// تتبّع الفاعل والعملية والسجل والتوقيت والتفاصيل.
case 'audit':
    $labels=['approve'=>'اعتماد طلب','cancel'=>'إلغاء طلب','reject'=>'رفض طلب','order'=>'حفظ طلب','collect'=>'تسجيل تحصيل','decline'=>'رفض تحصيل','confirm'=>'اعتماد تحصيل','blocked'=>'عملية ممنوعة','reset'=>'تعيين كلمة المرور','rep'=>'إنشاء مندوب','rename'=>'تعديل مندوب','disable'=>'تعطيل وتسليم الخطوط','enable'=>'تفعيل الحساب','toggle'=>'تغيير حالة الحساب','swap'=>'اعتماد تبديل','request'=>'طلب تبديل','defer'=>'تأجيل','deny'=>'رفض تبديل','price'=>'تحديث سعر','customer'=>'حفظ عميل'];
    $labels+=['remove_customer'=>'طلب حذف عميل','allow_removal'=>'اعتماد حذف عميل','deny_removal'=>'رفض حذف عميل','start_review'=>'بدء اعتماد طلب','withdraw'=>'حذف طلب','propose'=>'اقتراح تبديل','invite'=>'طلب موافقات','agree'=>'موافقة على التبديل','refuse'=>'رفض وإلغاء التبديل'];
    tableStart('الوقت|المستخدم|العملية|رقم السجل|التفاصيل');
    foreach(rows("SELECT a.*,u.name FROM audit a JOIN users u ON u.id=a.actor WHERE u.id=? OR u.supervisor_id=? ORDER BY a.id DESC",$uid,$uid) as $a)
        echo '<tr><td>'.$a['created_at'].'</td><td>'.h($a['name']).'</td><td>'.h($labels[$a['action']]??$a['action']).'</td><td>'.$a['target'].'</td><td class="text-wrap text-break" style="min-width:15rem">'.h($a['details']).'</td></tr>';
    tableEnd();break;
}?></section>
