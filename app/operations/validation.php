<?php
// دوال التحقق من المدخلات والنطاق والقيود المالية المشتركة بين العمليات.

// يوقف الإجراء برسالة مفهومة عند فشل الشرط.
function check($condition,$error='لا تملك صلاحية الوصول لهذا السجل'){
    if(!$condition) throw new DomainException($error);
}
// يقرأ حقلاً نصياً ويتحقق من الطول والمحتوى ووضوح السبب.
function field($key,$max=120){
    $v=$_POST[$key]??null;
    check(is_string($v)&&preg_match('/[^\s\p{Z}\p{Cf}]/u',$v)&&mb_strlen(trim($v))<=$max,'تحقق من الحقول المطلوبة وطول النص');
    if($key==='reason')check(preg_match('/[\p{L}\p{N}]/u',$v),'اكتب سبباً واضحاً للقرار');
    return trim($v);
}
// يقبل الأعداد الصحيحة الموجبة للمعرّفات والكميات.
function natural($v){
    check(is_scalar($v)&&preg_match('/^[1-9][0-9]{0,8}$/D',(string)$v),'أدخل عدداً صحيحاً موجباً');
    return (int)$v;
}
// يحوّل المبلغ الموجب إلى عدد صحيح بألف الدينار دون تقريب عائم.
function amount($key){
    $v=field($key);
    check(preg_match('/^([0-9]{1,9})(?:[.]([0-9]{1,3}))?$/D',$v,$m),'أدخل مبلغاً صالحاً حتى ثلاث منازل عشرية');
    $n=(int)$m[1]*1000+(int)str_pad($m[2]??'',3,'0');
    check($n>0,'يجب أن يزيد المبلغ عن صفر');
    return $n;
}
// يتحقق من طول كلمة المرور ويعيد بصمتها للتخزين.
function newPassword(){
    $p=$_POST['password']??null;
    check(is_string($p)&&mb_strlen(trim($p))>=8&&strlen($p)<=72&&!str_contains($p,"\0"),'كلمة المرور مطلوبة من 8 أحرف وحتى 72 بايت');
    return password_hash($p,PASSWORD_DEFAULT);
}
// يحصر البيانات في فريق المشرف أو سجلات المندوب الحالي.
function scopeOf($u){
    return $u['role']==='sup'?'team='.(int)$u['id']:'owner='.(int)$u['id'];
}
// UC-04 وUC-09 • يفحص عمر الدين عند التسجيل والسقف عند التسجيل والاعتماد.
function canRegister($pos,$value,$approval=false){
    check($approval||$pos['oldest']<60,'بلغ عمر أقدم دين 60 يوماً أو أكثر. يرجى تسديده أولاً');
    check($pos['debt']+$value<=LIMIT_AMOUNT,'يتجاوز إجمالي دين المندوب سقف 200,000 د.ل');
}
