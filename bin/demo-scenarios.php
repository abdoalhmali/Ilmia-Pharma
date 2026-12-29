<?php
// إنشاء فريق تجريبي وحالات متنوعة للديون والموافقات في معاملة واحدة.
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../app/Database.php';
require __DIR__.'/../app/Operations.php';
$db=connect();
$qa=in_array('--qa',$argv,true);

// ينشئ مستخدماً تجريبياً ويعيد سجله لتنفيذ السيناريوهات.
function demoUser($login,$name,$team=null){
    global $qa;
    $id=insert('INSERT INTO users(username,name,role,supervisor_id,password_hash,created_at)
        VALUES(?,?,?,?,?,NOW()-INTERVAL 100 DAY)', $login,$name,$team?'rep':'sup',$team,
        password_hash($qa && in_array($login,['sup01','rep01'],true) ? 'Test!4829' : 'Demo#2026',PASSWORD_DEFAULT));
    return one('SELECT * FROM users WHERE id=?',$id);
}
// يمرر بيانات تجريبية إلى منطق الإجراء داخل معاملة التهيئة.
function demoAction($actor,$action,$id=0,$fields=[]){
    $_POST=array_map('strval',$fields);
    perform($actor,$action,$id);
}
// ينشئ بيعاً بتاريخ محدد مع بنوده وقيوده ودفعة اختيارية.
function demoSale($i,$customer,$days,$quantity,$paid,$p=0){
    global $agents,$clients,$products,$sup;
    [$product,$price]=$products[$p];
    $date=date('Y-m-d H:i:s',strtotime("-$days days"));
    $value=$price*$quantity;
    $id=insert("INSERT INTO orders(rep_id,customer_id,status,total,reviewer,created_at,updated_at,reviewed_at,version)
        VALUES(?,?,'approved',?,?,?,?,?,2)",$agents[$i]['id'],$clients[$i][$customer],$value,$sup['id'],$date,$date,$date);
    query('INSERT INTO items VALUES(?,?,?,?)',$id,$product,$price,$quantity);
    query("INSERT INTO ledger(order_id,kind,amount,created_at) VALUES(?,'sale',?,?)",$id,$value,$date);
    $amount=$paid??$value;
    if($amount){
        $k=insert("INSERT INTO collections(order_id,rep_id,amount,status,reviewer,created_at,reviewed_at)
            VALUES(?,?,?,'approved',?,?,?)",$id,$agents[$i]['id'],$amount,$sup['id'],$date,$date);
        query("INSERT INTO ledger(order_id,collection_id,kind,amount,created_at) VALUES(?,?,'payment',?,?)",$id,$k,-$amount,$date);
    }
    return $id;
}

$db->beginTransaction();
try {
    if(one("SELECT id FROM users WHERE username='demoSup' FOR UPDATE"))
        throw new RuntimeException('Demo team already exists. No data changed.');
    if($qa && one('SELECT id FROM users LIMIT 1'))
        throw new RuntimeException('Use --qa only on a fresh database.');
    $sup=demoUser($qa?'sup01':'demoSup','مشرف الفريق التجريبي');
    $products=[];
    foreach(['Paracetamol 500 mg'=>50000,'Vitamin D3'=>13000,'Zinc 25 mg'=>8000,
        'Amoxicillin 250 mg'=>27500,'Ibuprofen 400 mg'=>18250,'Vitamin C'=>12000] as $name=>$price){
        $products[]=[insert('INSERT INTO products(code,name,price) VALUES(?,?,?)',
            sprintf('DEMO%02d',count($products)+1),$name,$price),$price];
    }
    $areas=[1=>'سوق الجمعة','حي الأندلس','تاجوراء','أبو سليم','الهضبة','جنزور','عين زارة','الظهرة','قرقارش','السراج','الفرناج','بن عاشور'];
    $names=[1=>'محمد الترهوني','سارة سالم','خالد علي','مريم السنوسي','عمر منصور','هبة موسى','علي الجبالي','نور إبراهيم','أنس محمود','سلمى أحمد','يوسف عادل','ريم ناصر'];
    foreach($areas as $i=>$area){
        $agents[$i]=demoUser(sprintf('rep%02d',$i),$names[$i],$sup['id']);
        $rep=$agents[$i]['id'];
        $routes[$i]=insert('INSERT INTO routes(name) VALUES(?)',$area);
        $lines[$i]=insert('INSERT INTO assignments(route_id,rep_id,started) VALUES(?,?,NOW()-INTERVAL 99 DAY)',$routes[$i],$rep);
        foreach(['النور','الشفاء','الحياة','الأمل'] as $j=>$ph){
            $clients[$i][$j]=insert('INSERT INTO customers(code,name,category,area,street,phone,route_id) VALUES(?,?,?,?,?,?,?)',
                sprintf('D%02d%d',$i,$j),"صيدلية $ph - $area",'صيدلية',$area,'شارع '.($j+1),sprintf('0000000%02d%d',$i,$j),$routes[$i]);
        }
        foreach([92,84,77,49,32,18,9,3] as $j=>$day){
            if($i===4 && $day<60) continue;
            demoSale($i,$j%4,$day,10+$i*3+$j,null,($i+$j)%count($products));
        }
    }
    $invoice=demoSale(2,0,12,100,1500000);
    demoAction($agents[2],'collect',$invoice,['amount'=>1000]);
    foreach(range(0,3) as $j) demoSale(3,$j,2,1000,0);
    demoSale(4,1,69,60,0);

    foreach([0,1,2,3] as $j){
        [$pid,$price]=$products[$j];
        $_POST=['customer'=>(string)$clients[11][$j],'product'=>[$pid],'qty'=>[15+$j],'quoted'=>[$price]];
        perform($agents[11],'order',0);
        $id=one('SELECT MAX(id) id FROM orders WHERE rep_id=?',$agents[11]['id'])['id'];
        if($j===1) demoAction($sup,'start_review',$id,['version'=>1]);
        if($j===2) demoAction($sup,'reject',$id,['version'=>1,'reason'=>'الكمية تتجاوز المخزون المتاح']);
        if($j===3) demoAction($agents[11],'withdraw',$id,['version'=>1]);
    }
    demoAction($agents[11],'remove_customer',$clients[11][2]);
    foreach([[12,1,'deny'],[10,12,'defer'],[5,12,null],[6,7,'invite'],[8,9,'invite']] as [$from,$to,$decision]){
        demoAction($agents[$from],'request',0,['assignment'=>$lines[$from],'destination'=>$routes[$to]]);
        $id=one('SELECT MAX(id) id FROM swaps WHERE first_id=?',$lines[$from])['id'];
        if($decision==='invite') demoAction($sup,'invite',$id,['second_assignment'=>$lines[$to]]);
        elseif($decision) demoAction($sup,$decision,$id,['reason'=>$decision==='deny'?'استمرار التغطية الحالية للمنطقة':'بانتظار اعتماد جدول الزيارات الجديد']);
        if($from===8) demoAction($agents[$to],'agree',$id);
    }
    if($qa){
        foreach([1=>'صيدلية الشفاء',2=>'صيدلية الأمل'] as $i=>$name){
            $customer[$i]=insert('INSERT INTO customers(code,name,category,area,street,phone,route_id) VALUES(?,?,?,?,?,?,?)',
                "C$i",$name,'صيدلية','طرابلس','شارع الاختبار',"091000000$i",$routes[$i]);
        }
        $pid=insert('INSERT INTO products(code,name,price) VALUES(?,?,?)','M1','دواء الاختبار',50000);
        $_POST=['customer'=>(string)$customer[1],'product'=>[$pid],'qty'=>[4],'quoted'=>[50000]];
        perform($agents[1],'order',0);
    }
    $db->commit();
    echo "Demo team created.\n";
} catch(Throwable $e){
    $db->rollBack();
    throw $e;
}
