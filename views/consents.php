<?php
// دعوات تبديل المسارات الموجّهة للمندوب مع خيارات الموافقة والرفض.
$offers=rows("SELECT s.id,a.rep_id,r.name origin,t.name destination,v.initiated,v.first_yes,v.second_yes
    FROM swaps s JOIN swap_consents v ON v.swap_id=s.id
    JOIN assignments a ON a.id=s.first_id JOIN assignments b ON b.id=s.second_id
    JOIN routes r ON r.id=a.route_id JOIN routes t ON t.id=b.route_id
    WHERE s.status IN ('pending','deferred') AND v.proposer=?
        AND (b.current_rep=? OR (v.initiated=1 AND a.current_rep=?))
    ORDER BY s.id DESC",$team,$uid,$uid);
foreach($offers as $offer):
    $first=$offer['rep_id']===$uid;
    $own=$first?'origin':'destination';
    $other=$first?'destination':'origin';
?>
<section class="panel">
    <h3>موافقتي على تبديل رقم <?=$offer['id']?></h3>
    <p>مساري • <?=h($offer[$own])?> <?=icon('arrow-left')?> المسار المقترح • <?=h($offer[$other])?></p>
    <?php if($offer[$first?'first_yes':'second_yes']):?>
        <span class="tag approved">سجّلت موافقتك</span>
        <?=!$offer['initiated']||($offer['first_yes']&&$offer['second_yes'])?'بانتظار اعتماد المشرف':'بانتظار موافقة المندوب الآخر'?>
    <?php else:?>
        <p>رفضك يلغي التبديل. يتأكد المشرف من الشروط مرة أخرى قبل التنفيذ.</p>
        <div class="actions"><?php
        actionButton('agree',$offer['id'],'الموافقة على التبديل','check');
        actionButton('refuse',$offer['id'],'رفض التبديل وإلغاؤه','x','danger');
        ?></div>
    <?php endif?>
</section>
<?php endforeach?>
