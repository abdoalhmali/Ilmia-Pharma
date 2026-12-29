<?php
// UC-14 • إدارة حسابات الفريق وأرصدته ونقل الخطوط عند التعطيل.
// يعرض حقل كلمة مرور عند إنشاء الحساب أو إعادة تعيينها.
function passwordBox(){fieldBox('كلمة المرور الجديدة','password','','password','minlength="8" autocomplete="new-password"');}
?>
<div class="line"><h1><?=$pages[$p][0]?></h1><?php
modal('إضافة مندوب','newRep');
form('rep');fieldBox('الاسم','name');fieldBox('اسم المستخدم','username','','text','pattern="[a-zA-Z0-9_.\\-]+" maxlength="50"');fieldBox('اسم خط السير الجديد','route');passwordBox();button('إنشاء الحساب');echo '</form></dialog>';
?></div>
<section class="panel"><?php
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
}tableEnd();
?></section>
