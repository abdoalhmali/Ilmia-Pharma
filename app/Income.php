<?php
// حساب العمولات وتنبيهات اقتراب مهلة السداد.
// يقرّب العمولة مرة واحدة بعد ضرب الإجمالي في النسبة.
function commission($amount,$rate){
    // Monetary units are dirhams. Round once over the month's total.
    return intdiv((int)$amount*$rate+50,100);
}
// يجمع المبيعات والتحصيلات المعتمدة في الشهر ويحسب ٢٪ للمشرف أو ٤٪ للمندوب من التحصيل.
function monthlyIncome($user,$month){
    check(is_string($month)&&preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D',$month),'اختر شهراً صالحاً');
    $start=$month.'-01';
    $end=date('Y-m-d',strtotime($start.' +1 month'));
    $sup=$user['role']==='sup';
    $filter=$sup?'u.supervisor_id=?':'u.id=?';
    $rows=rows("SELECT u.id,u.name,COALESCE(s.sales,0) sales,COALESCE(k.cash,0) cash
        FROM users u
        LEFT JOIN (SELECT rep_id,SUM(total) sales FROM orders WHERE status='approved'
            AND reviewed_at>=? AND reviewed_at<? GROUP BY rep_id) s ON s.rep_id=u.id
        LEFT JOIN (SELECT rep_id,SUM(amount) cash FROM collections WHERE status='approved'
            AND reviewed_at>=? AND reviewed_at<? GROUP BY rep_id) k ON k.rep_id=u.id
        WHERE $filter AND u.role='rep' ORDER BY u.id",$start,$end,$start,$end,$user['id']);
    $cash=array_sum(array_column($rows,'cash'));
    $rate=$sup?2:4;
    return ['rows'=>$rows,'sales'=>array_sum(array_column($rows,'sales')),'cash'=>$cash,'rate'=>$rate,
        'commission'=>commission($cash,$rate),'due'=>date('Y-m-t',strtotime($start))];
}
// يجلب الديون المفتوحة بعمر أربعين يوماً فأكثر ضمن نطاق الحساب.
function debtAlerts($user){
    return rows('SELECT id,customer,age,balance FROM sales WHERE '.scopeOf($user)."
        AND status='approved' AND balance>0 AND age>=40 ORDER BY age DESC,id DESC");
}
// يصيغ عمر الدين والمدة الباقية حتى اليوم الستين.
function ageMessage($days){
    return "مرّ $days يوماً على الطلب • أقصى مدة 60 يوماً • ".($days>=60?'بلغ الدين حدّ الأجل':'المتبقي '.(60-$days).' يوم');
}
