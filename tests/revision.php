<?php
// اختبارات الحدود والتزامن والاستعادة ضمن مجموعة التكامل.
// Additional version 1.6 cases, called from integration.php on its disposable DB.
if(!isset($admin,$db,$sup)||!preg_match('/^ilmia_test_[a-f0-9]{8}$/D',getenv('DB_NAME')?:''))exit(1);
// يجهز مندوباً وخطاً وبيانات مرتبطة للاختبار.
function createLine($supervisor,$tag){
    global $client;
    runOp($supervisor,'rep',0,['username'=>$tag,'name'=>$tag,'password'=>'Test#1234','route'=>$tag]);
    $user=one('SELECT * FROM users WHERE username=?',$tag);
    runOp($user,'customer',0,['code'=>$tag]+$client);
    $user['customer']=one('SELECT id FROM clients WHERE owner=?',$user['id'])['id'];
    return $user;
}
// يسجل طلب اختبار مع خيار اعتماده.
function testLineOrder($user,$value,$approve=true){
    global $sup;
    runOp($user,'order',0,['customer'=>$user['customer'],'qty'=>[$value],'product'=>[2],'quoted'=>[1000]]);
    $id=one('SELECT MAX(id) id FROM orders')['id'];
    if($approve)runOp($sup,'approve',$id);
    return $id;
}
// يسجل دفعة مع خيار اعتمادها.
function payment($user,$order,$value,$approve=true){
    global $sup;
    runOp($user,'collect',$order,['amount'=>$value]);
    $id=one('SELECT MAX(id) id FROM collections')['id'];
    if($approve)runOp($sup,'confirm',$id);
    return $id;
}
// يشغل محاولات متنافسة لاختبار اتساق القرار.
function competition($action,$ids){
    global $db;
    $db->beginTransaction();
    query('SELECT id FROM users WHERE id=1 FOR UPDATE');
    foreach($ids as $id){
        $handle=proc_open([PHP_BINARY,__DIR__.'/integration.php',$id,$action],[1=>['pipe','w']],$pipes);
        $workers[]=[$handle,$pipes[1]];
    }
    usleep(400000);
    $db->commit();
    foreach($workers as [$proc,$pipe]){
        $out[]=stream_get_contents($pipe);fclose($pipe);proc_close($proc);
    }
    sort($out);
    expect($out===['blocked','ok'],"$action one winner");
}
query("INSERT INTO products(code,name,price) VALUES('T','test',1000)");
$x=createLine($sup,'lineX');$y=createLine($sup,'lineY');$z=createLine($other,'outside');
refuse($sup,'rename',$z['id'],['name'=>'no']);
expect(one('SELECT name FROM users WHERE id=?',$z['id'])['name']==='outside','TC-24');
$first=assignment($x['id'])['id'];$second=assignment($y['id'])['id'];
$pair=['second_assignment'=>$second];
$targetRoute=assignment($y['id'])['route_id'];
refuse($x,'request',0,['assignment'=>$first]);
refuse($x,'request',0,['assignment'=>$first,'destination'=>assignment($x['id'])['route_id']]);
refuse($x,'request',0,['assignment'=>$first,'destination'=>assignment($z['id'])['route_id']]);
runOp($x,'request',0,['assignment'=>$first,'destination'=>$targetRoute]);
$requestId=one('SELECT MAX(id) id FROM swaps')['id'];
expect(one('SELECT requested_route_id FROM swaps WHERE id=?',$requestId)['requested_route_id']===$targetRoute,'destination saved');
refuse($x,'request',0,['assignment'=>$first]);
refuse($sup,'invite',$requestId,['second_assignment'=>$first]);
refuse($sup,'invite',$requestId,['second_assignment'=>assignment($z['id'])['id']]);
refuse($other,'invite',$requestId,$pair);
expect(one('SELECT * FROM swaps WHERE id=?',$requestId)['second_id']===null,'TC-36');
expect(!blocked(position($x['id']))&&!blocked(position($y['id'])),'precheck');
$pending=testLineOrder($x,200,false);
refuse($sup,'invite',$requestId,$pair);
expect(position($x['id'])['debt']==0&&position($x['id'])['waiting']==1,'TC-08');
refuse($sup,'defer',$requestId,['reason'=>" \t "]);
runOp($sup,'defer',$requestId,['reason'=>'طلب مستجد']);
expect(one('SELECT reason FROM swaps WHERE id=?',$requestId)['reason']==='طلب مستجد','TC-21');
foreach(['  ',"\u{00a0}\u{200b}",'...'] as $blank)refuse($sup,'reject',$pending,['reason'=>$blank]);
runOp($sup,'reject',$pending,['reason'=>'كمية غير متاحة']);
refuse($sup,'approve',$pending,['version'=>2]);
refuse($x,'reject',$pending,['reason'=>'تعديل']);
expect(sale($pending)['reason']==='كمية غير متاحة'&&sale($pending)['balance']==0,'TC-07 TC-28');
$due=testLineOrder($x,1);
query("UPDATE orders SET created_at=NOW()-INTERVAL 1 DAY WHERE id=?",$due);
refuse($sup,'invite',$requestId,$pair);
expect(position($x['id'])['debt']==1000&&position($x['id'])['oldest']==1,'TC-20');
$pendingPayment=payment($x,$due,1,false);
payment($x,$due,1);
refuse($sup,'invite',$requestId,$pair);
expect(position($x['id'])['debt']==0&&position($x['id'])['collecting']==1,'TC-09');
runOp($sup,'decline',$pendingPayment,['reason'=>'سددت بالكامل']);
$due=testLineOrder($y,500);
foreach([-1,0,501] as $n)refuse($y,'collect',$due,['amount'=>$n]);
foreach([1,500] as $n)runOp($sup,'decline',payment($y,$due,$n,false),['reason'=>'قيد غير مطابق']);
payment($y,$due,499);
refuse($sup,'invite',$requestId,$pair);
expect(position($y['id'])['debt']==1000,'TC-17 TC-27');
payment($y,$due,1);
$last=testLineOrder($x,500);
payment($x,$last,500);
refuse($x,'collect',$last,['amount'=>1]);
runOp($sup,'invite',$requestId,$pair);
refuse($x,'agree',$requestId);
runOp($y,'agree',$requestId);
query("CREATE TRIGGER fail_assignment BEFORE INSERT ON assignments FOR EACH ROW
    BEGIN IF NEW.rep_id=".$y['id']." THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='second'; END IF; END");
try{runOp($sup,'swap',$requestId,$pair);throw new Exception('missing assignment fault');}
catch(PDOException $e){expect($e->getCode()==='45000','second insert failed');}
query('DROP TRIGGER fail_assignment');
expect(assignment($x['id'])['id']==$first&&assignment($y['id'])['id']==$second&&
    one('SELECT status FROM swaps WHERE id=?',$requestId)['status']==='pending'&&
    !one("SELECT id FROM audit WHERE action='swap' AND target=?",$requestId),'TC-35');
runOp($sup,'swap',$requestId,$pair);
refuse($sup,'swap',$requestId,$pair);
refuse($x,'request',0,['assignment'=>$first]);
expect(!one('SELECT id FROM clients WHERE id=? AND '.scopeOf($x),$x['customer'])&&
    one('SELECT id FROM clients WHERE id=? AND '.scopeOf($y),$x['customer'])&&
    one('SELECT id FROM clients WHERE id=? AND '.scopeOf($x),$y['customer'])&&sale($last)['rep_id']==$x['id'],'TC-19');
$w=createLine($sup,'limits');
$big=testLineOrder($w,199900);
testLineOrder($w,100,false);
refuse($w,'order',0,['customer'=>$w['customer'],'qty'=>[101],'product'=>[2],'quoted'=>[1000]]);
expect(position($w['id'])['debt']==199900000,'TC-10');
payment($w,$big,99);
$blockedOrder=testLineOrder($w,199,false);
testLineOrder($w,1,false);
$ceiling=createLine($sup,'ceiling');
$stale=testLineOrder($ceiling,200,false);
testLineOrder($ceiling,199801);
refuse($sup,'approve',$stale);
expect(sale($stale)['status']==='pending'&&sale($stale)['balance']==0,'TC-13');
$race=createLine($sup,'ordersRace');
testLineOrder($race,190000);
competition('approve',[testLineOrder($race,8000,false),testLineOrder($race,8000,false)]);
expect(position($race['id'])['debt']==198000000,'TC-14');
$c=createLine($sup,'receiptsRace');
$due=testLineOrder($c,5000);
competition('confirm',[payment($c,$due,4000,false),payment($c,$due,4000,false)]);
expect(sale($due)['balance']==1000000,'TC-18');
$partial=testLineOrder($c,1000);
payment($c,$partial,300);
payment($c,$partial,200,false);
expect(sale($partial)['balance']==700000,'TC-15');
$ex=createLine($sup,'faults');
$due=testLineOrder($ex,9000);
$wrong=payment($ex,$due,2000,false);
refuse($sup,'confirm',$wrong,['external'=>1800]);
refuse($sup,'confirm',$wrong,['external'=>'']);
refuse($sup,'decline',$wrong,['reason'=>'  ']);
expect(one('SELECT status FROM collections WHERE id=?',$wrong)['status']==='pending','unverified pending');
runOp($sup,'decline',$wrong,['reason'=>'السجل الخارجي 1800 مقابل 2000']);
expect(sale($due)['balance']==9000000,'TC-16');
$new=testLineOrder($ex,100,false);
injectFailure('approve',$new);
expect(sale($new)['status']==='pending'&&position($ex['id'])['debt']==9000000,'TC-29');
$pay=payment($ex,$due,200,false);
injectFailure('confirm',$pay);
expect(one('SELECT status FROM collections WHERE id=?',$pay)['status']==='pending'&&position($ex['id'])['debt']==9000000,'TC-30');
runOp($sup,'rename',$ex['id'],['name'=>'اسم جديد']);
expect(position($ex['id'])['debt']==9000000&&one('SELECT COUNT(*) n FROM ledger WHERE order_id=?',$due)['n']==1,'TC-25');
runOp($sup,'confirm',$pay);
expect(runOp($sup,'confirm',$pay)!==null&&one('SELECT COUNT(*) n FROM ledger WHERE collection_id=?',$pay)['n']==1,'TC-31');

// Disabling a representative transfers responsibility, never financial history.
$source=createLine($sup,'leaving');
$dest=createLine($sup,'successor');
$line=assignment($source['id'])['id'];
$disable=['replacement'=>$dest['id'],'version'=>1,'assignments'=>$line,'reason'=>'انتهاء الخدمة'];
$deactivate=function($overrides=[])use($sup,$source,$disable){
    refuse($sup,'disable',$source['id'],$overrides+$disable);
};
$deactivate(['reason'=>'  ']);
$deactivate(['replacement'=>$source['id']]);
$deactivate(['replacement'=>$z['id']]);
$deactivate(['replacement'=>$b['id']]);
$deactivate(['assignments'=>0]);
refuse($source,'disable',$source['id'],$disable);
refuse($other,'disable',$source['id'],$disable);
$unpaid=testLineOrder($source,1);
$before=one('SELECT COUNT(*) n FROM swaps');
$requestData=['assignment'=>$line,'destination'=>assignment($dest['id'])['route_id']];
refuse($source,'request',0,$requestData);
$deactivate();
expect(one('SELECT COUNT(*) n FROM swaps')===$before&&assignment($source['id'])['id']===$line&&one('SELECT active FROM users WHERE id=?',$source['id'])['active']==1,'1 LYD blocks both request and disable with no changes');
$held=payment($source,$unpaid,1,false);
payment($source,$unpaid,1);
$deactivate();
runOp($sup,'decline',$held,['reason'=>'سبق تسديد الطلب']);
runOp($source,'request',0,$requestData);
$sid=one('SELECT MAX(id) id FROM swaps')['id'];
$deactivate();
runOp($sup,'defer',$sid,['reason'=>'مراجعة']);
$deactivate();
runOp($sup,'deny',$sid,['reason'=>'انتهاء الخدمة']);
$ledger=rows('SELECT * FROM ledger ORDER BY id');
query("CREATE TRIGGER fail_disable BEFORE INSERT ON audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fault'");
try{runOp($sup,'disable',$source['id'],$disable);throw new Exception('missing fault');}
catch(PDOException $e){expect($e->getCode()==='45000','disable interrupted');}
query('DROP TRIGGER fail_disable');
expect(assignment($source['id'])['id']==$line&&one('SELECT active FROM users WHERE id=?',$source['id'])['active']==1,'disable rolled back');
runOp($sup,'disable',$source['id'],$disable);
$deactivate();
$event=one("SELECT * FROM audit WHERE target=? AND action='disable'",$source['id']);
expect($event['actor']==$sup['id']&&$event['created_at']&&str_contains($event['details'],$disable['reason']),'reason supervisor timestamp');
expect(sale($unpaid)['rep_id']==$source['id']&&sale($unpaid)['owner']==$dest['id']&&count(assignedRoutes($dest['id']))===2&&rows('SELECT * FROM ledger ORDER BY id')===$ledger,'ownership changes without rewriting history');
refuse($source,'customer',0,['code'=>'after']+$client);
runOp($sup,'enable',$source['id'],['version'=>2]);
expect(!assignedRoutes($source['id'])&&count(assignedRoutes($dest['id']))===2,'reactivation does not reclaim routes');
$ownDebt=testLineOrder($dest,1);
$otherLine=one('SELECT a.id FROM assignments a JOIN customers c ON c.route_id=a.current_route WHERE c.id=?',$source['customer'])['id'];
$multipleRequest=['assignment'=>$otherLine,'destination'=>assignment($x['id'])['route_id']];
refuse($dest,'request',0,$multipleRequest);
payment($dest,$ownDebt,1);
runOp($dest,'request',0,$multipleRequest);
expect(one("SELECT id FROM swaps WHERE first_id=? AND status='pending'",$otherLine),'zero across all routes allows request');
