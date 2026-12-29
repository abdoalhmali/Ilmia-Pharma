<?php
// تنفيذ إجراءات النماذج على الخادم والتحقق من الدور والقيود المالية قبل التثبيت.
require_once __DIR__.'/Decisions.php';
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
// UC-11 • يعيد فحص الطرفين والموافقات ويغلق الإسنادين السابقين عند التبديل.
function decideSwap($actor,$action,$id){
    $swap=one("SELECT * FROM swaps WHERE id=? FOR UPDATE",$id);
    check($swap&&in_array($swap['status'],['pending','deferred']),'الطلب غير متاح للمراجعة');
    $first=$swap['first_id'];
    $inviting=in_array($action,['propose','invite']);
    $second=$inviting?natural(field('second_assignment')):$swap['second_id'];
    if($inviting)check(!$swap['second_id'],'سبق تحديد الطرف الثاني');
    if($action==='swap'){
        $votes=one('SELECT * FROM swap_consents WHERE swap_id=? AND proposer=? FOR UPDATE',$id,$actor);
        check($second&&swapReady($votes),!empty($votes['initiated'])?'يلزم موافقة المندوبين أولاً':'يلزم موافقة الطرف الثاني أولاً');
        if(isset($_POST['second_assignment']))check($second===natural(field('second_assignment')),'لا يمكن تغيير الطرف الثاني بعد الموافقات');
    }
    check($second!==$first,'اختر مندوباً آخر');
    $pair=rows("SELECT a.*,u.name,u.active FROM assignments a JOIN users u ON u.id=a.rep_id
        WHERE a.id IN (?,?) AND u.supervisor_id=? AND u.role='rep' ORDER BY a.id FOR UPDATE",$first,$second,$actor);
    $byId=array_column($pair,null,'id');
    check(isset($byId[$first]));
    $a=$byId[$first];
    if(!$inviting&&$action!=='swap'){
        $reason=field('reason',255);
        $state=$action==='deny'?'rejected':'deferred';
        check($state!==$swap['status'],'سبق تأجيل الطلب');
        query("UPDATE swaps SET status=?,reason=? WHERE id=?",$state,$reason,$id);
        foreach($pair as $line)notifyUser($line['rep_id'],($state==='deferred'?'تأجيل':'رفض')." طلب التبديل رقم $id • $reason");
        return $reason;
    }
    check(isset($byId[$second]));
    $b=$byId[$second];
    check($a['rep_id']!==$b['rep_id']&&$a['route_id']!==$b['route_id']);
    foreach($pair as $line){
        check($line['active']&&!$line['ended'],'تغير الإسناد أو حالة الحساب. أعد المعاينة');
        $issue=blocked(position($line['rep_id']));
        check(!$issue,$line['name'].' • '.$issue);
    }
    if($inviting)return invitePair($actor,$id,$a,$b,$action==='propose');
    check(query('UPDATE assignments SET ended=NOW() WHERE id IN (?,?) AND ended IS NULL',$first,$second)->rowCount()===2);
    query('INSERT INTO assignments(rep_id,route_id) VALUES(?,?),(?,?)',$a['rep_id'],$b['route_id'],$b['rep_id'],$a['route_id']);
    query("UPDATE swaps SET second_id=?,status='approved',reason=NULL WHERE id=?",$second,$id);
    foreach($pair as $line)notifyUser($line['rep_id'],"اعتُمد تبديل الخط رقم $id");
    foreach(rows("SELECT id FROM swaps WHERE first_id IN (?,?) AND status IN ('pending','deferred') FOR UPDATE",$first,$second) as $old){
        query("UPDATE swaps SET status='rejected',reason='تغير الإسناد' WHERE id=?",$old['id']);
        audit($actor,'deny',$old['id'],'تغير الإسناد');
    }
    return "$first ↔ $second";
}
// ينقل الخطوط إلى بديل مؤهل ثم يعطّل الحساب مع حفظ سبب النقل.
function disableRepresentative($team,$id){
    $replacement=natural(field('replacement'));
    check($replacement!==$id,'اختر مندوباً آخر');
    $reps=array_column(rows("SELECT id,name,version FROM users WHERE id IN (?,?) AND supervisor_id=?
        AND role='rep' AND active=1 ORDER BY id FOR UPDATE",$id,$replacement,$team),null,'id');
    check(count($reps)===2,'يلزم اختيار مندوب نشط من فريقك');
    check($reps[$id]['version']===natural(field('version')),'تغير الحساب، حدّث الصفحة');
    $reason=field('reason',255);
    $lines=assignedRoutes($id,true);
    $snapshot=implode(',',array_column($lines,'id'));
    check($snapshot===($_POST['assignments']??null),'تغير إسناد الخطوط، أعد المراجعة');
    $issue=disableBlock($id);
    check(!$issue,'تعذّر تعطيل المندوب • '.$issue);
    foreach($lines as $line){
        check(query('UPDATE assignments SET ended=NOW() WHERE id=? AND current_rep=?',$line['id'],$id)->rowCount()===1);
        query('INSERT INTO assignments(route_id,rep_id) VALUES(?,?)',$line['route_id'],$replacement);
    }
    query('UPDATE users SET active=0,version=version+1 WHERE id=?',$id);
    $names=implode('، ',array_column($lines,'name'));
    if($lines)notifyUser($replacement,'أُسندت إليك خطوط المندوب رقم '.$id.' • '.mb_substr($names,0,400));
    return 'السبب • '.$reason.' | البديل • '.$reps[$replacement]['name'].' #'.$replacement.' | الإسنادات السابقة • '.$snapshot.' | الخطوط • '.$names;
}
// يوزّع الإجراءات حسب الدور وقيمة action ويسجل القرار ويرسل الإشعارات.
function perform($u,$action,$id){
    $actor=$u['id'];$sup=$u['role']==='sup';$scope=scopeOf($u);
    $team=$sup?$actor:$u['supervisor_id'];
    $details='';
    // UC-03 • التحقق من الخط وبيانات العميل عند الإضافة أو التعديل.
    if($action==='customer'){
        $phone=field('phone',24);
        check(preg_match('/^\+?[0-9]{7,20}$/D',$phone),'تحقق من رقم الهاتف');
        $values=[field('code',40),field('name'),field('category'),field('area'),field('street'),$phone];
        if($id){
            check(one("SELECT id FROM active_clients WHERE id=? AND $scope",$id));
            query('UPDATE customers SET code=?,name=?,category=?,area=?,street=?,phone=? WHERE id=?',...array_merge($values,[$id]));
        }else{
            $selected=isset($_POST['assignment'])?natural(field('assignment')):null;
            if($sup){
                $line=one('SELECT a.route_id FROM assignments a JOIN users u ON u.id=a.current_rep WHERE a.id=? AND u.supervisor_id=? AND u.active=1',$selected,$team);
            }else $line=assignment($actor,$selected);
            check($line,'اختر خطاً مسنداً حالياً');
            $values[]=$line['route_id'];
            $id=insert('INSERT INTO customers(code,name,category,area,street,phone,route_id) VALUES(?,?,?,?,?,?,?)',...$values);
        }
    }elseif(!$sup){
        switch($action){
            case 'order': [$id,$details]=saveOrder($u,$id);break;
            case 'withdraw': $details=withdrawOrder($u,$id);break;
            case 'remove_customer': [$id,$details]=requestRemoval($u,$id);break;
            case 'agree':case 'refuse': respondSwap($u,$id,$action==='agree');break;
            // UC-12 • تسجيل دفعة معلّقة ضمن المتبقي دون الخصم الآن.
            case 'collect':
                $s=one("SELECT * FROM sales WHERE $scope AND id=? AND status='approved'",$id);
                check($s);
                $n=amount('amount');
                check($n<=$s['balance'],'المبلغ يتجاوز المتبقي');
                $id=insert('INSERT INTO collections(order_id,rep_id,amount) VALUES(?,?,?)',$id,$actor,$n);
                notifyUser($team,"تحصيل رقم $id بانتظار المطابقة");
                $details=money($n);break;
            // UC-10 • يحدد المندوب الوجهة المطلوبة ويترك اختيار الطرف الثاني للمشرف.
            case 'request':
                check(!$id&&!isset($_POST['other'])&&!isset($_POST['second_assignment']),'يختار المشرف الطرف الثاني');
                $a=assignment($actor,natural(field('assignment')));
                check($a&&$a['id']===natural(field('assignment')),'تغير خط السير، حدّث الصفحة');
                $debtIssue=routeDebtBlock(position($actor));
                check(!$debtIssue,'تعذّر إرسال طلب التبديل • '.$debtIssue);
                check(!one("SELECT id FROM swaps WHERE status IN ('pending','deferred') AND ? IN (first_id,second_id)",$a['id']),'يوجد طلب تبديل قائم');
                $destination=natural(field('destination'));
                $choices=routeDestinations($actor,$team);
                check(isset($choices[$destination]),'المسار المطلوب غير متاح. حدّث الصفحة واختر مساراً آخر');
                $id=insert('INSERT INTO swaps(first_id,requested_route_id) VALUES(?,?)',$a['id'],$destination);
                $details=$a['name'].' ← '.$choices[$destination];
                notifyUser($team,"طلب تغيير مسار رقم $id • ".$details);break;
            default:check(false);
        }
    }else switch($action){
        case 'start_review': beginReview($actor,$id);break;
        case 'allow_removal':case 'deny_removal':
            $details=decideRemoval($actor,$id,$action==='allow_removal');break;
        case 'propose': [$id,$details]=proposeSwap($actor);break;
        case 'approve':case 'reject':case 'cancel':
            $details=reviewOrder($actor,$action,$id,$scope);
            if($details===null)return 'سبق اعتماد الطلب رقم '.$id.' بنجاح';
            break;
        // UC-13 وUC-15 • مطابقة المبلغ قبل الخصم أو تسجيل سبب الرفض.
        case 'confirm':case 'decline':
            $k=one("SELECT * FROM receipts WHERE id=? AND $scope",$id);
            check($k);
            $ok=$action==='confirm';
            if($ok){
                $external=amount('external');
                check($external==$k['amount'],'المبلغ لا يطابق القيد الخارجي. ارفض التحصيل مع توضيح السبب');
                if($k['status']==='approved'&&$k['reviewer']===$actor)return 'سبق اعتماد التحصيل رقم '.$id.' بنجاح';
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
            $details=$ok?'مطابقة يدوية • '.money($external).' د.ل':"معلّق ← مرفوض • $details";
            break;
        // UC-14 • إنشاء المندوب وخط جديد وإسناده إليه.
        case 'rep':
            $username=field('username',50);
            check(preg_match('/^[a-zA-Z0-9_.-]+$/D',$username),'تحقق من اسم المستخدم');
            $id=insert("INSERT INTO users(username,name,password_hash,role,supervisor_id) VALUES(?,?,?,'rep',?)",$username,field('name'),newPassword(),$actor);
            $route=insert('INSERT INTO routes(name) VALUES(?)',field('route'));
            query('INSERT INTO assignments(route_id,rep_id) VALUES(?,?)',$route,$id);break;
        case 'disable':
            $details=disableRepresentative($actor,$id);
            break;
        case 'reset':case 'enable':case 'rename':
            check(one('SELECT id FROM users WHERE id=? AND supervisor_id=?',$id,$actor));
            if($action==='reset')query('UPDATE users SET password_hash=?,version=version+1 WHERE id=?',newPassword(),$id);
            if($action==='enable')check(query('UPDATE users SET active=1,version=version+1 WHERE id=? AND active=0 AND version=?',$id,natural(field('version')))->rowCount()===1,'تغيرت حالة الحساب');
            if($action==='rename')query('UPDATE users SET name=? WHERE id=?',field('name'),$id);
            break;
        case 'price':
            $p=one('SELECT price FROM products WHERE id=? FOR UPDATE',$id);
            check($p);
            $price=amount('price');
            $details=money($p['price']).' → '.money($price);
            query('UPDATE products SET price=? WHERE id=?',$price,$id);break;
        case 'invite':case 'swap':case 'defer':case 'deny':
            $details=decideSwap($actor,$action,$id);
            break;
        default:check(false);
    }
    audit($actor,$action,$id,$details);
    return match($action){
        'withdraw'=>'حُذف الطلب وحُفظت تفاصيله في أرشيف المشرف',
        'remove_customer'=>'أُرسل طلب الحذف إلى المشرف. يبقى العميل نشطاً حتى الموافقة',
        'allow_removal'=>'اعتُمد حذف العميل وحُفظ سجله في الأرشيف',
        'start_review'=>'بدأت مرحلة الاعتماد وتوقّف تعديل الطلب',
        'invite'=>'أُرسل طلب التبديل إلى المندوب الثاني للموافقة',
        'propose'=>'أُرسل التبديل إلى المندوبين للموافقة',
        'agree'=>'سُجّلت موافقتك. يكتمل التبديل عند اعتماد المشرف بعد التحقق من الشروط',
        'refuse'=>'أُلغي التبديل وبقي المساران دون تغيير',
        'swap'=>'اعتُمد التبديل ونُقلت مسؤولية المسارين',
        default=>null
    };
}
// يقفل سجل المشرف لتسلسل قرارات الفريق ويتراجع عن المعاملة كلها عند الفشل.
function transact($user,$action,$id){
    global $db;
    $db->beginTransaction();
    try{
        // A single team lock serializes approvals, edits, payments and assignment changes.
        query('SELECT id FROM users WHERE id=? FOR UPDATE',$user['supervisor_id']??$user['id']);
        $fresh=one('SELECT * FROM users WHERE id=? AND active=1 AND version=? FOR UPDATE',$user['id'],$user['version']);
        check($fresh&&$fresh['supervisor_id']===$user['supervisor_id']&&$fresh['role']===$user['role']);
        $message=perform($fresh,$action,$id);
        $db->commit();
        return $message;
    }catch(Throwable $e){
        if($db->inTransaction())$db->rollBack();
        throw $e;
    }
}
