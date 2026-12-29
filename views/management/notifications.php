<?php
// عرض مدد السداد المتبقية ورسائل العمليات وتحديث آخر إشعار مقروء.
?>
<div class="line"><h1><?=$pages[$p][0]?></h1></div>
<section class="panel"><?php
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
if(!$notes)echo '<p>لا توجد رسائل جديدة</p>';
?></section>
