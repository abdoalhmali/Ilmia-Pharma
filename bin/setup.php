<?php
// تهيئة قاعدة خالية بحساب مشرف وإضافة بيانات العرض اختيارياً من سطر الأوامر.
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../app/Database.php';
$db=connect();
$demo=in_array('--demo',$argv,true);
if(one('SELECT id FROM users LIMIT 1'))exit("Requires empty database\n");
$db->beginTransaction();
// ينشئ حساباً بكلمة مرور مجزأة ويحدد الدور حسب وجود المشرف.
function account($username,$name,$pass,$team=null){
    return insert("INSERT INTO users(username,name,password_hash,role,supervisor_id) VALUES(?,?,?,?,?)",$username,$name,password_hash($pass,PASSWORD_DEFAULT),$team?'rep':'sup',$team);
}
$password=$demo?'Demo#2026':bin2hex(random_bytes(10));
$team=account('sup01',$demo?'أحمد المنصوري':'مشرف المبيعات',$password);
if($demo){
    foreach(['Paracetamol 500 mg','Amoxicillin 250 mg','Vitamin D3','Ibuprofen 400 mg','Zinc 25 mg'] as $i=>$drug)
        $products[]=insert('INSERT INTO products(code,name,price) VALUES(?,?,?)','P0'.($i+1),$drug,[50000,27500,13000,18250,8000][$i]);
    mt_srand(52);
    foreach(['محمد الترهوني','سارة سالم','خالد علي','مريم السنوسي'] as $j=>$name){
        $rep=account('rep0'.($j+1),$name,$password,$team);
        $area=['سوق الجمعة','حي الأندلس','تاجوراء','أبو سليم'][$j];
        $route=insert('INSERT INTO routes(name) VALUES(?)',$area);
        query('INSERT INTO assignments(route_id,rep_id) VALUES(?,?)',$route,$rep);
        foreach(['النور','الشفاء','الحياة','الأمل'] as $i=>$ph){
            $clients[$i]=insert('INSERT INTO customers(code,name,category,area,street,phone,route_id) VALUES(?,?,?,?,?,?,?)',"C$j$i","صيدلية $ph - $area",'صيدلية',$area,'الشارع الرئيسي',"09120000$j$i",$route);
        }
        for($d=90;$d>=0;$d--){
            if($d>1&&mt_rand(0,3)===0)continue;
            $p=mt_rand(0,4);$qty=mt_rand(5,48);
            $price=one('SELECT price FROM products WHERE id=?',$products[$p])['price'];
            $total=$qty*$price;
            $time=date('Y-m-d H:i:s',strtotime("-$d days")-$j*100-$d*30);
            $state=$d<2?'pending':($d%11===0?'rejected':'approved');
            $id=insert('INSERT INTO orders(rep_id,customer_id,status,total,created_at,updated_at,reviewer,reviewed_at,reason) VALUES(?,?,?,?,?,?,?,?,?)',$rep,$clients[$d%4],$state,$total,$time,$time,$d<2?null:$team,$d<2?null:$time,$state==='rejected'?'الكمية غير متاحة':null);
            query('INSERT INTO items VALUES(?,?,?,?)',$id,$products[$p],$price,$qty);
            if($state!=='approved')continue;
            query("INSERT INTO ledger(order_id,kind,amount,created_at) VALUES(?,'sale',?,?)",$id,$total,$time);
            if($d<=4||($j===3&&$d>65&&$d%5===0))continue;
            $paid=$d>38?$total:intdiv($total,2);
            $approved=$d>7;
            $k=insert('INSERT INTO collections(order_id,rep_id,amount,status,created_at,reviewer,reviewed_at) VALUES(?,?,?,?,?,?,?)',$id,$rep,$paid,$approved?'approved':'pending',$time,$approved?$team:null,$approved?$time:null);
            if($approved)query("INSERT INTO ledger(order_id,collection_id,kind,amount,created_at) VALUES(?,?,'payment',?,?)",$id,$k,-$paid,$time);
        }
        notifyUser($rep,'حساب تجريبي • راجع طلباتك والتحصيلات المعلقة');
    }
    notifyUser($team,'بيانات تجريبية • راجع الطلبات والتحصيلات المعلقة');
}
$db->commit();
echo "sup01 / $password\n";
