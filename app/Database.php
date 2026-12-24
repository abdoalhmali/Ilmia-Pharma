<?php
date_default_timezone_set('Africa/Tripoli');
function connect():PDO {
    $file=__DIR__.'/database.local.php';
    $local=is_file($file) ? require $file : [];
    $host=getenv('DB_HOST') ?: ($local['host'] ?? '127.0.0.1');
    $port=getenv('DB_PORT') ?: ($local['port'] ?? 3306);
    $name=getenv('DB_NAME') ?: ($local['name'] ?? 'ilmia');
    $user=getenv('DB_USER') ?: ($local['user'] ?? 'root');
    $pass=getenv('DB_PASS');
    if($pass===false) $pass=getenv('DB_USER') ? '' : ($local['password'] ?? '');
    $db=new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",
        $user,$pass,[
        PDO::ATTR_PERSISTENT=>PHP_SAPI==='apache2handler',
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec("SET time_zone='+02:00'");
    return $db;
}
function query($sql,...$args){
    global $db;
    $s=$db->prepare($sql);
    $s->execute($args);
    return $s;
}
function rows($sql,...$args){return query($sql,...$args)->fetchAll();}
function one($sql,...$args){return query($sql,...$args)->fetch()?:[];}
function insert($sql,...$args){
    global $db;
    query($sql,...$args);
    return (int)$db->lastInsertId();
}
function audit($actor,$action,$target,$details=''){
    query('INSERT INTO audit(actor,action,target,details) VALUES(?,?,?,?)',$actor,$action,$target,$details);
}
function notifyUser($user,$message){
    query('INSERT INTO notifications(user_id,body) VALUES(?,?)',$user,$message);
}
function assignedRoutes($rep,$lock=false){
    return rows('SELECT a.*,r.name FROM assignments a JOIN routes r ON r.id=a.route_id WHERE current_rep=? ORDER BY a.id'.($lock?' FOR UPDATE':''),$rep);
}
function routeNames($rep){
    return implode('، ',array_column(assignedRoutes($rep),'name'))?:'دون خط';
}
function routeDestinations($rep,$team){
    return array_column(rows("SELECT r.id,r.name FROM routes r
        JOIN assignments a ON a.current_route=r.id JOIN users u ON u.id=a.current_rep
        WHERE u.supervisor_id=? AND u.active=1 AND u.role='rep' AND u.id<>?
        ORDER BY r.name",$team,$rep),'name','id');
}
function assignment($rep,$expected=null){
    $lines=assignedRoutes($rep);
    if($expected!==null)return array_column($lines,null,'id')[$expected]??[];
    return count($lines)===1?$lines[0]:[];
}
function disableBlock($rep){
    $issue=blocked(position($rep));
    $swap=one("SELECT s.id FROM swaps s JOIN assignments a ON a.id IN (s.first_id,s.second_id)
        WHERE a.current_rep=? AND s.status IN ('pending','deferred') LIMIT 1",$rep);
    return implode('، ',array_filter([$issue,$swap?'يوجد طلب تبديل معلق أو مؤجل':'']));
}
function teamBalances($team){
    // Transactional display projection. Financial decisions read the ledger.
    return array_column(rows("SELECT a.rep_id,SUM(b.balance) debt
        FROM assignments a JOIN users u ON u.id=a.current_rep
        JOIN customers c ON c.route_id=a.current_route
        JOIN customer_balances b ON b.customer_id=c.id
        WHERE u.supervisor_id=? GROUP BY a.rep_id",$team),'debt','rep_id');
}
function position($rep){
    return one("SELECT COALESCE(SUM(balance),0) debt,COALESCE(MAX(IF(balance>0,age,NULL)),0) oldest,
    COUNT(IF(status='pending',1,NULL)) waiting,
    (SELECT COUNT(*) FROM receipts WHERE owner=? AND status='pending') collecting FROM sales WHERE owner=?",$rep,$rep);
}
function routeDebtBlock($p){
    return $p['debt']==0?'':'يشترط أن يكون إجمالي ديون عملاء جميع خطوط المندوب صفراً. المتبقي '.money($p['debt']).' د.ل';
}
function blocked($p){
    $reasons=[];
    if($debtIssue=routeDebtBlock($p))$reasons[]=$debtIssue;
    if($p['waiting'])$reasons[]='توجد طلبات عملاء معلقة';
    if($p['collecting'])$reasons[]='توجد تحصيلات معلقة';
    return implode('، ',$reasons);
}
function money($n){return number_format($n/1000,($n%1000)?3:0,'.',',');}
function rawMoney($n){return number_format($n/1000,3,'.','');}
const LIMIT_AMOUNT=200000000;
