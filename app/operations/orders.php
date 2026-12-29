<?php
// عمليات الطلبات والتحصيلات: إنشاء/تعديل الطلب، مراجعة الطلب، تسجيل ومطابقة التحصيل.

// UC-04 • يتحقق من ملكية العميل والأسعار والكميات ويحفظ الطلب وبنوده.
function saveOrder($u,$id){
    $rep=$u['id'];
    $client=natural(field('customer'));
    check(one('SELECT id FROM active_clients WHERE id=? AND owner=?',$client,$rep));
    $old=[];
    if($id){
        $order=one("SELECT * FROM sales WHERE id=? AND owner=? AND rep_id=? AND customer_id=? AND status='pending'",$id,$rep,$rep,$client);
        check($order);
        check(!one('SELECT order_id FROM order_reviews WHERE order_id=?',$id),'بدأت مرحلة الاعتماد ولا يمكن تعديل الطلب');
        check($order['version']==natural(field('version')),'تغير الطلب، أعد تحميل الصفحة');
        $old=array_column(rows('SELECT * FROM items WHERE order_id=?',$id),'price','product_id');
    }
    $total=0;$items=[];
    $products=$_POST['product']??[];
    check(is_array($products)&&$products&&is_array($_POST['qty']??null),'حدد صنفاً واحداً على الأقل');
    foreach($products as $i=>$product){
        $pid=natural($product);
        $qty=natural($_POST['qty'][$i]??0);
        $price=$old[$pid]??one('SELECT price FROM products WHERE id=? FOR UPDATE',$pid)['price']??0;
        check($price&&!isset($items[$pid]),'الصنف غير صالح أو مكرر');
        check($price==($_POST['quoted'][$i]??null)&&is_scalar($_POST['quoted'][$i]),'تغير السعر، حدّث الصفحة وراجع الإجمالي');
        check($qty<=intdiv(LIMIT_AMOUNT,$price),'تجاوزت قيمة الطلب سقف الدين');
        $total+=$price*$qty;
        $items[$pid]=[$price,$qty];
    }
    canRegister(position($rep),$total);
    if($id){
        query('UPDATE orders SET total=?,version=version+1 WHERE id=?',$total,$id);
        query('DELETE FROM items WHERE order_id=?',$id);
    }else $id=insert('INSERT INTO orders(customer_id,rep_id,total) VALUES(?,?,?)',$client,$rep,$total);
    foreach($items as $pid=>[$price,$qty])query('INSERT INTO items VALUES(?,?,?,?)',$id,$pid,$price,$qty);
    notifyUser($u['supervisor_id'],"الطلب رقم $id بانتظار المراجعة");
    return [$id,json_encode($items)];
}
// UC-09 • يراجع الإصدار ويضيف قيد البيع عند الاعتماد أو يحفظ قرار الرفض أو الإلغاء.
function reviewOrder($actor,$action,$id,$scope){
    $s=one("SELECT * FROM sales WHERE id=? AND $scope",$id);
    check($s);
    $version=natural(field('version'));
    if($action==='approve'&&$s['status']==='approved'&&$s['reviewer']==$actor&&$s['version']===$version+1)return null;
    check($s['version']===$version,'تغير الطلب، راجع النسخة الحالية');
    $reason=null;
    if($action==='cancel'){
        check($s['status']==='pending'&&!$s['locked'],'لا يمكن إلغاء طلب معتمد أو تغيير قرار محفوظ');
        query("UPDATE orders SET status='cancelled',version=version+1 WHERE id=?",$id);
        $result='أُلغي';
    }else{
        check($s['status']==='pending','سبق اتخاذ القرار');
        if($action==='approve'){
            check(one('SELECT id FROM active_clients WHERE id=?',$s['customer_id']),'العميل مؤرشف');
            canRegister(position($s['owner']),$s['total'],true);
            query("INSERT INTO ledger(order_id,kind,amount) VALUES(?,'sale',?)",$id,$s['total']);
            $status='approved';$result='اعتُمد';
        }else{
            $reason=field('reason',255);
            $status='rejected';$result='رُفض';
        }
        query('UPDATE orders SET status=?,reason=?,reviewer=?,reviewed_at=NOW(),version=version+1 WHERE id=?',$status,$reason,$actor,$id);
    }
    notifyUser($s['owner'],"$result الطلب رقم $id $reason");
    return $action==='reject'?"معلّق ← مرفوض • $reason":($reason??money($s['total']));
}
// UC-12 • تسجيل دفعة معلّقة ضمن المتبقي دون الخصم الآن.
function collectPayment($actor,$team,$scope,$id){
    $s=one("SELECT * FROM sales WHERE $scope AND id=? AND status='approved'",$id);
    check($s);
    $n=amount('amount');
    check($n<=$s['balance'],'المبلغ يتجاوز المتبقي');
    $collectionId=insert('INSERT INTO collections(order_id,rep_id,amount) VALUES(?,?,?)',$id,$actor,$n);
    notifyUser($team,"تحصيل رقم $collectionId بانتظار المطابقة");
    return [$collectionId,money($n)];
}
// UC-13 وUC-15 • مطابقة المبلغ قبل الخصم أو تسجيل سبب الرفض.
function reviewCollection($actor,$action,$scope,$id){
    $k=one("SELECT * FROM receipts WHERE id=? AND $scope",$id);
    check($k);
    $ok=$action==='confirm';
    $details='';
    if($ok){
        $external=amount('external');
        check($external==$k['amount'],'المبلغ لا يطابق القيد الخارجي. ارفض التحصيل مع توضيح السبب');
        if($k['status']==='approved'&&$k['reviewer']===$actor)return [null,'سبق اعتماد التحصيل رقم '.$id.' بنجاح'];
    }
    check($k['status']==='pending','التحصيل غير متاح للمراجعة');
    if($ok){
        $sale=one("SELECT status,balance FROM sales WHERE id=? AND $scope",$k['order_id']);
        check($sale&&$sale['status']==='approved'&&$k['amount']>0);
        check($k['amount']<=$sale['balance'],'المبلغ يتجاوز المتبقي الحالي • '.money($sale['balance']).' د.ل');
        query("INSERT INTO ledger(order_id,collection_id,kind,amount) VALUES(?,?,'payment',?)",$k['order_id'],$id,-$k['amount']);
    }else $details=field('reason',255);
    query('UPDATE collections SET status=?,reason=?,reviewer=?,reviewed_at=NOW() WHERE id=?',$ok?'approved':'rejected',$details,$actor,$id);
    notifyUser($k['owner'],$ok?"اعتُمد التحصيل رقم $id • حُدّثت عمولتك في تقاريري":"رُفض التحصيل رقم $id $details");
    return [$ok?'مطابقة يدوية • '.money($external).' د.ل':"معلّق ← مرفوض • $details",null];
}
