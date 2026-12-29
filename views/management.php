<?php
// موجه شاشات الإدارة: العملاء، المندوبون، الأسعار، الخطوط، الحساب، الإشعارات، وسجل التدقيق.
require __DIR__.'/sales.php';
require __DIR__.'/management/'.match($p){
    'customers'=>'customers.php',
    'agents'=>'agents.php',
    'products'=>'products.php',
    'routes'=>'routes.php',
    'account'=>'account.php',
    'notifications'=>'notifications.php',
    'audit'=>'audit.php',
};
