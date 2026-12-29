<?php
// عرض بيانات الحساب والدور وإتاحة الخروج.
?>
<div class="line"><h1><?=$pages[$p][0]?></h1></div>
<section class="panel">
<h2><?=h($u['name'])?></h2>
<p><?=$role?> • <?=h($u['username'])?></p>
<?php if(!$sup): ?>
<p>مشرف المبيعات • <?=h(one('SELECT name FROM users WHERE id=?',$team)['name'])?></p>
<p>خط السير • <?=h(routeNames($uid))?></p>
<p>دين الخط • <?=money(position($uid)['debt'])?> د.ل</p>
<?php endif ?>
<p>تاريخ إنشاء الحساب • <?=$u['created_at']?></p>
<?php form('logout');button('تسجيل الخروج','log-out','danger');?></form>
</section>
