<?php /* هيكل الصفحات المشترك. يعرض الدخول أو القائمة والتنبيهات ومحتوى الصفحة حسب الدور. */ ?><!doctype html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=h($u?$pages[$p][0]:'تسجيل الدخول')?> | العلمية للأدوية</title>
<link rel="stylesheet" href="bootstrap.css"><link rel="stylesheet" href="style.css">
<?php if($u&&$p==='routes'&&!$sup):?><link rel="stylesheet" href="my-routes.css"><?php endif?>
<script defer src="icons.js"></script><script defer src="app.js"></script></head>
<body>
<?php
// يعرض شعار الشركة واسمها في الدخول والقائمة.
function brand(){ ?>
<div class="brand"><img src="logo.svg" alt=""><div>العلمية للأدوية<small>AL ILMIA PHARMA</small></div></div>
<?php }
// UC-01 • إظهار نموذج الدخول للزائر فقط.
if(!$u): ?>
<div class="login">
<section class="entry">
<div class="loginbox">
<?php brand() ?>
<h1>مرحباً بعودتك</h1>
<p>سجّل الدخول إلى حسابك لمتابعة أعمالك</p>
<?php if($error): ?><div class="warning" role="alert"><?=h($error)?></div><?php endif;
form('login') ?>
<label>اسم المستخدم<span class="control"><?=icon('user-round')?><input required name="username" autocomplete="username" maxlength="50" placeholder="أدخل اسم المستخدم"></span></label>
<label>كلمة المرور<span class="control"><?=icon('lock-keyhole')?><input required type="password" name="password" autocomplete="current-password" placeholder="أدخل كلمة المرور"><button type="button" class="plain" id="eye" aria-label="إظهار كلمة المرور"><?=icon('eye')?></button></span></label>
<div class="help"><?php modal('نسيت كلمة المرور؟','forgot','','plain') ?><p>تواصل مع مشرف المبيعات لإعادة تعيين كلمة المرور بعد التحقق من هويتك.</p></dialog></div>
<button class="primary enter">تسجيل الدخول <?=icon('arrow-left')?></button>
</form>
<div class="secure"><?=icon('shield-check')?> اتصال داخلي مخصّص لموظفي الشركة</div>
</div></section>
<section class="art"><img src="capsule.svg" alt=""><div><h2>نظام إدارة المبيعات والإيرادات</h2><p>منصّة موحّدة لمتابعة الطلبات والديون والتحصيلات</p></div></section>
</div>
<?php else: ?>
<div class="shell">
<aside><?php brand() ?><small>القائمة الرئيسية</small>
<nav><?php foreach($nav as $key=>[$label,$ico]): ?>
<a href="?p=<?=$key?>" class="<?=($p===$key||($key==='orders'&&in_array($p,['order','detail'])))?'active':''?>"><?=icon($ico).$label?><?php if($sup&&($badge=['orders'=>$pending,'collections'=>$pendingCash][$key]??0)): ?><b><?=$badge?></b><?php endif?></a>
<?php endforeach?></nav>
<div class="foot"><a href="?p=account"><?=icon('circle-user-round')?>حسابي</a><?php form('logout');button('تسجيل الخروج','log-out','plain')?></form></div></aside>
<div id="shade"></div>
<div class="workspace"><header><button class="plain" id="menu" aria-label="القائمة"><?=icon('menu')?></button><strong><?=$pages[$p][0]?></strong><span class="spacer"></span>
<span class="today"><?=icon('calendar-days')?> <?=date('Y/m/d')?></span>
<a class="bell" href="?p=notifications" aria-label="الإشعارات"><?=icon('bell')?><?php if($u['unseen']):?><em></em><?php endif?></a>
<a class="profile" href="?p=account"><b><?=h(mb_substr($u['name'],0,1))?></b><div><?=h($u['name'])?><small><?=$role?></small></div></a></header>
<main>
<?php if($error||$message):?><div role="alert" class="toastbox <?=$error?'warning':'success'?>"><?=h($error?:$message)?><button type="button" class="plain close" aria-label="إغلاق"><?=icon('x')?></button></div><?php endif;
// اختيار ملف العرض بعد التحقق من الدور واسم الصفحة في نقطة الدخول.
require match($p){
    'home','reports'=>'../views/dashboard.php',
    'earnings'=>'../views/earnings.php',
    'archive'=>'../views/archive.php',
    'orders','detail','debts','collections','order'=>'../views/sales.php',
    default=>'../views/management.php'
};?>
</main></div></div>
<?php endif ?>
<dialog id="confirm"><h3></h3><div class="actions"><button class="primary" id="yes">تأكيد</button><button class="soft close">رجوع</button></div></dialog>
</body></html>
