<?php
// عمليات العملاء والمندوبين وأسعار الأدوية.

// UC-03 • التحقق من الخط وبيانات العميل عند الإضافة أو التعديل.
function saveCustomer($actor,$team,$sup,$scope,$id){
    $phone=field('phone',24);
    check(preg_match('/^\+?[0-9]{7,20}$/D',$phone),'تحقق من رقم الهاتف');
    $values=[field('code',40),field('name'),field('category'),field('area'),field('street'),$phone];
    if($id){
        check(one("SELECT id FROM active_clients WHERE id=? AND $scope",$id));
        query('UPDATE customers SET code=?,name=?,category=?,area=?,street=?,phone=? WHERE id=?',...array_merge($values,[$id]));
        return $id;
    }
    $selected=isset($_POST['assignment'])?natural(field('assignment')):null;
    if($sup){
        $line=one('SELECT a.route_id FROM assignments a JOIN users u ON u.id=a.current_rep WHERE a.id=? AND u.supervisor_id=? AND u.active=1',$selected,$team);
    }else $line=assignment($actor,$selected);
    check($line,'اختر خطاً مسنداً حالياً');
    $values[]=$line['route_id'];
    return insert('INSERT INTO customers(code,name,category,area,street,phone,route_id) VALUES(?,?,?,?,?,?,?)',...$values);
}
// UC-14 • إنشاء المندوب وخط جديد وإسناده إليه.
function createRepresentative($actor){
    $username=field('username',50);
    check(preg_match('/^[a-zA-Z0-9_.-]+$/D',$username),'تحقق من اسم المستخدم');
    $id=insert("INSERT INTO users(username,name,password_hash,role,supervisor_id) VALUES(?,?,?,'rep',?)",$username,field('name'),newPassword(),$actor);
    $route=insert('INSERT INTO routes(name) VALUES(?)',field('route'));
    query('INSERT INTO assignments(route_id,rep_id) VALUES(?,?)',$route,$id);
    return $id;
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
// إعادة تعيين كلمة المرور أو التفعيل أو تعديل الاسم لمندوب ضمن الفريق.
function manageRepresentative($actor,$action,$id){
    check(one('SELECT id FROM users WHERE id=? AND supervisor_id=?',$id,$actor));
    if($action==='reset')query('UPDATE users SET password_hash=?,version=version+1 WHERE id=?',newPassword(),$id);
    if($action==='enable')check(query('UPDATE users SET active=1,version=version+1 WHERE id=? AND active=0 AND version=?',$id,natural(field('version')))->rowCount()===1,'تغيرت حالة الحساب');
    if($action==='rename')query('UPDATE users SET name=? WHERE id=?',field('name'),$id);
}
// تحديث سعر صنف دواء للطلبات الجديدة فقط.
function updateProductPrice($id){
    $p=one('SELECT price FROM products WHERE id=? FOR UPDATE',$id);
    check($p);
    $price=amount('price');
    $details=money($p['price']).' → '.money($price);
    query('UPDATE products SET price=? WHERE id=?',$price,$id);
    return $details;
}
