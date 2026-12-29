<?php
// UC-10 وUC-11 • مسارات المندوب وطلبات تبديل الخطوط وموافقاتها.
if(!$sup): ?>
<div class="line"><h1><?=$pages[$p][0]?></h1>
<?php
    if($agents){
        $myPosition=position($uid);
        $debtIssue=routeDebtBlock($myPosition);
        $destinations=routeDestinations($uid,$team);
        modal('طلب تغيير مسار','request','arrow-left-right');form('request');
        if(count($agents)===1){
            hidden('assignment',$agents[0]['assignment_id']);
            echo '<p>المسار الحالي • '.h($agents[0]['route']).'</p>';
        }else{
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
    require __DIR__.'/../my_routes.php';
    return;
endif;
?>
<div class="line"><h1><?=$pages[$p][0]?></h1></div>
<section class="panel"><?php
tableStart('خط السير|المندوب|الدين الحالي|طلبات عملاء معلقة|تحصيلات معلقة|حالة التبديل',false);
$positions=[];
foreach($agents as $a){
    $pos=position($a['id']);
    $positions[$a['assignment_id']]=$pos;
    echo '<tr><td>'.h($a['route']).'</td><td>'.h($a['name']).'</td><td>'.money($pos['debt']).'</td><td>'.$pos['waiting'].'</td><td>'.$pos['collecting'].'</td><td>'.(!$a['active']?'الحساب معطل':(blocked($pos)?:'متاح')).'</td></tr>';
}tableEnd();
echo '</section><section class="panel"><div class="line"><h3>طلبات التبديل</h3>';
require __DIR__.'/../proposal.php';
echo '</div>';
tableStart('التاريخ|الطرف الأول|المسار الأصلي|المسار المطلوب|الطرف الثاني|المسار المعتمد|الحالة|السبب|القرار');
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
    echo '</div></td></tr>';
}tableEnd();
?></section>
