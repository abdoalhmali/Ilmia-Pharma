<?php
// شاشة خطوط المندوب. تعرض الإسناد الحالي وطلبات التغيير التي قدمها وحالة كل طلب.
// Only requests authored by this representative, even after a change of ownership.
$mine=rows("SELECT s.id,s.created_at,s.status,s.reason,r.name AS origin,
        d.name AS destination,t.name AS approved_route,v.second_yes
    FROM swaps s JOIN assignments a ON a.id=s.first_id
    JOIN routes r ON r.id=a.route_id
    LEFT JOIN routes d ON d.id=s.requested_route_id
    LEFT JOIN assignments b ON b.id=s.second_id
    LEFT JOIN routes t ON t.id=b.route_id
    LEFT JOIN swap_consents v ON v.swap_id=s.id
    WHERE a.rep_id=? AND COALESCE(v.initiated,0)=0 ORDER BY s.id DESC",$uid);
require 'consents.php';
?>
<div class="my-routes">
<?php if($agents): ?>
<section class="panel route-card">
    <div class="route-banner">
        <div class="route-label"><?=icon('map-pinned')?> <?=count($agents)===1?'مساري الحالي':'مساراتي الحالية'?></div>
        <h2><?=h(implode('، ',array_column($agents,'route')))?></h2>
        <?php if($debtIssue): ?>
            <span class="route-state"><?=icon('lock-keyhole')?> يلزم سداد الديون قبل إرسال الطلب</span>
        <?php elseif(!$destinations): ?>
            <span class="route-state"><?=icon('info')?> لا توجد مسارات بديلة حالياً</span>
        <?php else: ?>
            <span class="route-state"><?=icon('circle-check')?> الرصيد يسمح بطلب تغيير المسار</span>
        <?php endif ?>
        <svg class="route-map" viewBox="0 0 440 180" aria-hidden="true">
            <g stroke="#b6dbff" fill="none" opacity=".2" stroke-width="5">
                <path d="M-10 120L140 -10M-10 164L188 -10M72 200L256 38L450 44M158 206L277 101L445 102M216 200L314 114L448 163M-10 30L151 169L375 167M55 -10L169 89L449 88M224 -10L191 193M301 -10L271 195M389 -10L351 193"/>
                <path stroke-width="13" d="M-12 45L112 45L249 164L350 201M26 191L224 19L451 20"/>
            </g>
            <path d="M92 129L136 91Q142 85 150 91L184 119Q190 124 197 120L266 61H322" fill="none" stroke="#a9f6ef" stroke-width="4" stroke-dasharray="7 7" stroke-linecap="round"/>
            <circle cx="92" cy="129" r="17" fill="#fff" opacity=".22"/>
            <circle cx="92" cy="129" r="8" fill="#23d6c2" stroke="white" stroke-width="4"/>
            <path d="M322 65C282 28 309 11 322 11S362 28 322 65" fill="#fff"/><circle cx="322" cy="31" r="8" fill="#2271eb"/>
        </svg>
    </div>
    <div class="route-metrics">
        <?php foreach([
            ['wallet','إجمالي الديون',money($myPosition['debt']).' د.ل','debts'],
            ['shopping-cart','طلبات عملاء معلّقة',$myPosition['waiting'],'orders&state=pending'],
            ['receipt-text','تحصيلات معلّقة',$myPosition['collecting'],'collections&state=pending']
        ] as [$ico,$label,$value,$link]): ?>
        <a href="?p=<?=h($link)?>"><span><?=icon($ico)?></span><div><small><?=$label?></small><strong><?=$value?></strong></div></a>
        <?php endforeach ?>
    </div>
</section>
<?php endif ?>
<section class="panel route-history">
    <h3><?=icon('history')?> طلباتي لتغيير المسار</h3>
    <?php if(!$mine): ?>
    <div class="route-empty"><span><?=icon('route')?></span><strong>لم تقدّم أي طلب تغيير مسار بعد</strong>
        <p>ستظهر هنا الطلبات التي ترسلها وحالة كل طلب.</p></div>
    <?php else: foreach($mine as $s): ?>
    <article>
        <div class="route-ref"><b>طلب رقم <?=$s['id']?></b><small><bdi><?=h(substr($s['created_at'],0,16))?></bdi></small></div>
        <div class="route-path"><?=h($s['origin'])?> <?=icon('arrow-left')?> <?=h($s['destination']??'لم يُحدّد')?></div>
        <?=statusTag($s['status'])?>
        <?php if($s['status']==='approved'): ?>
            <small>المسار المعتمد • <?=h($s['approved_route'])?></small>
        <?php elseif($s['status']==='pending'&&$s['approved_route']!==null): ?>
            <small><?=h($s['approved_route'])?> • <?=$s['second_yes']?'وافق الطرف الثاني، بانتظار اعتماد المشرف':'بانتظار رد الطرف الثاني'?></small>
        <?php elseif($s['reason']): ?>
            <small>السبب • <?=h($s['reason'])?></small>
        <?php endif ?>
    </article>
    <?php endforeach;endif ?>
</section>
</div>
