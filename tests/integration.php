<?php
// اختبارات التكامل على قاعدة مؤقتة للتحقق من الصلاحيات والقيود والتراجع.
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../app/Database.php';
require __DIR__.'/../app/Operations.php';
if(isset($argv[1])){
    $db=connect();
    $u=one('SELECT * FROM users WHERE id=1');
    $_POST=['version'=>'1'];
    if(!preg_match('/^ilmia_test_[a-f0-9]{8}$/D',getenv('DB_NAME')?:''))exit(1);
    $operation=$argv[2]??'approve';
    if($operation==='confirm')$_POST['external']='4000';
    try{transact($u,$operation,(int)$argv[1]);echo 'ok';}catch(DomainException){echo 'blocked';}
    exit;
}
$name='ilmia_test_'.bin2hex(random_bytes(4));
$admin=connect();
putenv("DB_NAME=$name");
$schema=str_replace('ilmia',$name,file_get_contents(__DIR__.'/../database/schema.sql'));
foreach(explode(';',$schema) as $sql)if(trim($sql))$admin->exec($sql);
$admin->exec(file_get_contents(__DIR__.'/../database/20261224_swaps_up.sql'));
$admin->exec(file_get_contents(__DIR__.'/../database/20261224_handover_up.sql'));
$admin->exec(file_get_contents(__DIR__.'/../database/20261224_destination_up.sql'));
$admin->exec(file_get_contents(__DIR__.'/../database/20261224_operations_up.sql'));
$db=connect();
$count=0;
// يفحص النتيجة ويسجل نجاح التحقق أو يوقف الاختبار.
function expect($yes,$msg){
    global $count;
    if(!$yes)throw new Exception("FAILED: $msg");
    echo ++$count." PASS $msg\n";
}
// يشغّل إجراء المستخدم بمدخلات الاختبار.
function runOp($user,$action,$id=0,$post=[]){
    if($action==='confirm'&&!isset($post['external']))$post['external']=rawMoney(one('SELECT amount FROM collections WHERE id=?',$id)['amount']);
    $_POST=$post+['version'=>1];
    array_walk_recursive($_POST,function(&$v){$v=(string)$v;});
    return transact($user,$action,$id);
}
// يتحقق من منع إجراء غير مسموح به.
function refuse($user,$action,$id=0,$post=[]){
    try{runOp($user,$action,$id,$post);}catch(DomainException|PDOException $e){
        if($e instanceof PDOException&&$e->errorInfo[1]!==1062)throw $e;
        expect(true,"blocked $action $id");return;
    }
    throw new Exception("Unexpected acceptance $action $id");
}
// يقرأ حالة الطلب ورصيده بعد العملية.
function sale($id){return one('SELECT * FROM sales WHERE id=?',$id);}
// يحاكي فشل الحفظ لاختبار التراجع.
function injectFailure($action,$id){
    global $sup;
    query("CREATE TRIGGER test_fault BEFORE INSERT ON audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fault'");
    try{runOp($sup,$action,$id);}catch(PDOException $e){expect($e->getCode()==='45000','injected transaction fault');}
    query('DROP TRIGGER test_fault');
}
try{
foreach([[199999000,59,1000,true],[200000000,0,1000,false],[200001000,0,1000,false],[199999000,1,2000,false],[0,60,1000,false],[0,61,1000,false]] as [$balance,$days,$value,$allowed]){
    $accepted=true;
    try{canRegister(['debt'=>$balance,'oldest'=>$days],$value);}catch(DomainException){$accepted=false;}
    expect($accepted===$allowed,"debt $balance age $days increment $value");
}
query("INSERT INTO users(username,name,role,password_hash) VALUES('sup','S','sup','x'),('other','O','sup','x')");
$sup=one('SELECT * FROM users WHERE id=1');
$other=one('SELECT * FROM users WHERE id=2');
foreach(['a','b'] as $nameTag){
    $data=['username'=>$nameTag,'name'=>$nameTag,'route'=>$nameTag,'password'=>'Test#123'];
    runOp($sup,'rep',0,$data);
}
refuse($sup,'rep',0,$data);
$a=one("SELECT * FROM users WHERE username='a'");
$b=one("SELECT * FROM users WHERE username='b'");
$client=['name'=>'صيدلية','category'=>'صيدلية','street'=>'شارع','area'=>'حي','phone'=>'0911234567'];
runOp($a,'customer',0,$client+['code'=>'c1']);
runOp($b,'customer',0,$client+['code'=>'c2']);
refuse($b,'customer',1,$client+['code'=>'c3']);
refuse($a,'customer',0,['code'=>'c4']);
query("INSERT INTO products(name,code,price) VALUES('drug','p1',1000)");
$order=['customer'=>1,'product'=>[1],'qty'=>[199900],'quoted'=>[1000]];
$small=['qty'=>[60]]+$order;
refuse($a,'order',0,['customer'=>2]+$order);
refuse($a,'order',0,['qty'=>[-1]]+$order);
refuse($a,'order',0,['qty'=>[0]]+$order);
refuse($a,'order',0,['product'=>[]]+$order);
refuse($a,'order',0,['quoted'=>[10]]+$order);
refuse($a,'order',0,['qty'=>[200001]]+$order);
runOp($a,'order',0,['qty'=>[200000]]+$order);
expect(sale(1)['balance']==0,'pending no debt at cap');
runOp($a,'order',1,$order);
refuse($a,'approve',1);
refuse($other,'approve',1,['version'=>2]);
refuse($sup,'approve',1);
runOp($sup,'approve',1,['version'=>2]);
refuse($a,'order',1,$small);
expect(runOp($sup,'approve',1,['version'=>2])!==null,'approval replay');
runOp($a,'order',0,$small);
runOp($a,'order',0,$small);
$jobs=[];
foreach([2,3] as $id){
    $proc=proc_open([PHP_BINARY,__FILE__,$id],[1=>['pipe','w']],$pipes);
    $jobs[]=[$proc,$pipes[1]];
}
$out=[];
foreach($jobs as [$proc,$pipe]){$out[]=stream_get_contents($pipe);fclose($pipe);proc_close($proc);}
sort($out);
expect($out===['blocked','ok']&&position($a['id'])['debt']==199960000,'competing approvals');
$pending=one("SELECT id FROM orders WHERE status='pending'")['id'];
refuse($sup,'reject',$pending);
runOp($sup,'reject',$pending,['reason'=>'غير متاح']);
query('UPDATE orders SET created_at=NOW()-INTERVAL 59 DAY WHERE id=1');
runOp($a,'order',0,['qty'=>[40]]+$order);
query('UPDATE orders SET created_at=NOW()-INTERVAL 60 DAY WHERE id=1');
refuse($a,'order',0,['qty'=>[1]]+$order);
injectFailure('approve',4);
expect(!sale(4)['balance']&&sale(4)['status']==='pending','rollback approval');
runOp($sup,'approve',4);
expect(position($a['id'])['debt']==200000000,'age exception and exact cap');
refuse($a,'collect',4,['amount'=>41]);
refuse($a,'collect',4,['amount'=>0]);
runOp($a,'collect',4,['amount'=>30]);
runOp($a,'collect',4,['amount'=>20]);
refuse($sup,'cancel',4,['version'=>2]);
refuse($a,'confirm',1);
injectFailure('confirm',1);
expect(sale(4)['balance']==40000,'rollback payment');
runOp($sup,'confirm',1);
expect(runOp($sup,'confirm',1)!==null,'confirmation replay');
refuse($sup,'confirm',2);
runOp($sup,'decline',2,['reason'=>'لا يطابق']);
expect(sale(4)['balance']==10000,'partial and rejected');
refuse($sup,'cancel',4,['version'=>2]);
runOp($a,'collect',4,['amount'=>10]);
runOp($sup,'confirm',3);
refuse($sup,'cancel',4,['version'=>2]);
expect(!sale(4)['balance'],'fully paid');
expect(teamBalances(1)[$a['id']]==position($a['id'])['debt'],'projection after partial and full payments');
$request=['assignment'=>assignment($a['id'])['id'],'destination'=>assignment($b['id'])['route_id']];
$swap=['second_assignment'=>assignment($b['id'])['id']];
refuse($a,'request',0,['other'=>$b['id']]+$request);
refuse($a,'request',0,$request);
refuse($sup,'cancel',1,['version'=>3]);
runOp($a,'collect',1,['amount'=>199900]);
runOp($sup,'confirm',4);
expect(position($a['id'])['oldest']<60,'settled debt releases age block');
$open=one('SELECT id FROM sales WHERE balance>0')['id'];
runOp($a,'collect',$open,['amount'=>60]);
refuse($a,'request',0,$request);
runOp($sup,'confirm',5);
runOp($a,'request',0,$request);
runOp($a,'order',0,$small);
refuse($sup,'invite',1,$swap);
runOp($sup,'defer',1,['reason'=>'طلب معلق']);
runOp($sup,'cancel',5);
runOp($sup,'invite',1,$swap);
refuse($a,'agree',1);
refuse($a,'refuse',1);
refuse($sup,'swap',1,$swap);
$invited=array_column(rows("SELECT user_id FROM notifications WHERE body LIKE 'تبديل رقم 1 %'"),'user_id');
expect($invited===[$b['id']],'only the selected representative receives an invitation');
runOp($b,'agree',1);
expect(swapReady(one('SELECT * FROM swap_consents WHERE swap_id=1 AND first_yes IS NULL')),'partner alone unlocks approval');
runOp($sup,'swap',1,$swap);
expect(sale(1)['owner']==$b['id']&&sale(1)['rep_id']==$a['id']&&position($b['id'])['debt']==0,'swap preserves history');
expect(teamBalances(1)[$b['id']]==0,'projection follows route');
refuse($a,'price',1,['price'=>'2.345']);
runOp($sup,'price',1,['price'=>'2.345']);
runOp($b,'order',0,['quoted'=>[2345]]+$small);
expect(sale(6)['total']==140700&&sale($open)['total']==60000,'historical prices');
runOp($sup,'rename',$b['id'],['name'=>'New']);
runOp($sup,'reset',$b['id'],['password'=>'Changed#123']);
$fresh=one('SELECT * FROM users WHERE id=?',$b['id']);
expect(password_verify('Changed#123',$fresh['password_hash'])&&!password_verify('Test#123',$fresh['password_hash']),'reset');
refuse($b,'order',0,['quoted'=>[2345]]+$small);
refuse($sup,'toggle',$b['id']);
$handover=['reason'=>'انتهاء الخدمة','replacement'=>$a['id'],'version'=>$fresh['version'],'assignments'=>assignment($b['id'])['id']];
refuse($sup,'disable',$b['id'],$handover);
runOp($sup,'reject',6,['reason'=>'الكميات غير متاحة']);
runOp($sup,'disable',$b['id'],$handover);
refuse($fresh,'order',0,['quoted'=>[2345]]+$small);
expect(one("SELECT COUNT(*) n FROM audit WHERE action='confirm'")['n']==4,'single audit per confirmed payment');
require __DIR__.'/revision.php';
require __DIR__.'/operations.php';
}finally{
    $admin->exec("DROP DATABASE `$name`");
}
