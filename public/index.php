<?php
// نقطة دخول الموقع. تدير الجلسة وتفحص طلبات النماذج وتجهّز بيانات الصفحة وصلاحياتها.
ini_set('display_errors','0');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
session_name('ilmia');
ini_set('session.use_strict_mode','1');
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','cookie_secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off']);
require '../app/Database.php';
require '../app/Operations.php';
require '../app/Income.php';
require '../views/helpers.php';
// يعيد توجيه المتصفح بعد المعالجة لمنع تكرار الإرسال عند التحديث.
function redirectTo($url='?p=home'){
    header('Location: '.$url,true,303);exit;
}
// يفرغ الجلسة ويحذف ملف تعريف الارتباط ويعيد الزائر إلى الدخول.
function signout(){
    $_SESSION=[];
    setcookie(session_name(),'',time()-3600,'/');
    session_destroy();
    redirectTo();
}
ob_start();
try{
    $db=connect();
    $_SESSION['csrf']??=bin2hex(random_bytes(32));
    $u=one("SELECT u.*,
        EXISTS(SELECT 1 FROM notifications n WHERE n.user_id=u.id AND n.id>?) unseen,
        (SELECT COUNT(*) FROM orders o FORCE INDEX(status) JOIN users r ON r.id=o.rep_id WHERE r.supervisor_id=u.id AND o.status='pending') waiting,
        (SELECT COUNT(*) FROM collections k FORCE INDEX(status) JOIN users r ON r.id=k.rep_id WHERE r.supervisor_id=u.id AND k.status='pending') cash_waiting
        FROM users u WHERE u.id=? AND u.version=? AND u.active=1",$_SESSION['seen']??0,$_SESSION['uid']??0,$_SESSION['version']??0);
    if(isset($_SESSION['uid'])&&(!$u||time()-$_SESSION['time']>1800))signout();
    $_SESSION['time']=time();
    $error=$_SESSION['error']??null;$message=$_SESSION['message']??null;
    unset($_SESSION['error'],$_SESSION['message']);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check(is_string($_POST['csrf']??null)&&hash_equals($_SESSION['csrf'],$_POST['csrf']),'انتهت صلاحية النموذج، حدّث الصفحة');
        $action=field('action',30);
        if($action==='logout')signout();
        if(!$u){
            check($action==='login','يرجى تسجيل الدخول');
            // Word may surround Latin credentials in Arabic tables with direction marks.
            $edgeMarks='/^[\x{200E}\x{200F}\x{061C}]+|[\x{200E}\x{200F}\x{061C}]+$/u';
            $username=preg_replace($edgeMarks,'',field('username',50));
            // UC-01 • البحث عن الحساب قبل فحص كلمة المرور وتجديد الجلسة.
            $account=one('SELECT * FROM users WHERE username=?',$username);
            $password=$_POST['password']??null;
            $valid=$account && is_string($password) && password_verify($password,$account['password_hash']);
            if(!$valid && $account && is_string($password)){
                $clean=preg_replace($edgeMarks,'',$password);
                $valid=$clean!==null && $clean!==$password && password_verify($clean,$account['password_hash']);
            }
            if(!$valid){
                audit(null,'failed',null);
                throw new DomainException('بيانات الدخول غير صحيحة');
            }
            check($account['active'],'الحساب غير فعال');
            session_regenerate_id(true);
            $_SESSION=['uid'=>$account['id'],'version'=>$account['version'],'time'=>time(),'csrf'=>bin2hex(random_bytes(32))];
            redirectTo();
        }
        $target=empty($_POST['id'])?0:natural($_POST['id']);
        $_SESSION['message']=transact($u,$action,$target)??'تم حفظ العملية بنجاح';
        if(in_array($action,['order','withdraw']))redirectTo('?p=orders');
        if($action==='collect')redirectTo('?p=collections');
        redirectTo('?'.http_build_query($_GET));
    }
    if($u){
        $sup=$u['role']==='sup';$uid=$u['id'];$team=$u['supervisor_id']??$uid;$scope=scopeOf($u);
        // القائمة تختلف حسب الدور، وتشمل الصفحات المسموحة روابط داخلية إضافية.
        $nav=['home'=>['لوحة التحكم','layout-dashboard'],'orders'=>['الطلبات','shopping-cart'],'customers'=>['العملاء','users'],'debts'=>['الديون والفواتير','receipt-text'],'collections'=>['التحصيلات','wallet']];
        if($sup)$nav+=['agents'=>['المندوبون','contact']];
        $nav+=['routes'=>['خطوط السير','map-pinned']];
        $nav+=['earnings'=>[$sup?'عمولتي':'تقاريري','badge-percent']];
        if($sup)$nav+=['archive'=>['الأرشيف','archive']];
        if($sup)$nav+=['products'=>['أسعار الأدوية','pill'],'reports'=>['التقارير','chart-no-axes-combined'],'audit'=>['سجل التدقيق','history']];
        $pages=$nav+['account'=>['حسابي','user'],'notifications'=>['الإشعارات','bell'],'detail'=>['تفاصيل الطلب','receipt']];
        if(!$sup)$pages+=['order'=>['تسجيل طلب','plus']];
        $p=$_GET['p']??'home';
        check(is_string($p)&&isset($pages[$p]));
        $id=isset($_GET['id'])?natural($_GET['id']):0;
        $alerts=(!$sup||$p==='earnings')?debtAlerts($u):[];
        if(!$sup&&$alerts){
            // تتغير بصمة التنبيهات عند تغيّر الطلبات أو بلوغ أحدها اليوم الستين.
            $signature=hash('sha256',json_encode(array_map(fn($r)=>[$r['id'],$r['age']>=60],$alerts)));
            if($p==='notifications')$_SESSION['age_seen']=$signature;
            elseif(($_SESSION['age_seen']??null)!==$signature)$u['unseen']=true;
        }
        $orderScope=$scope.($sup?'':" AND NOT EXISTS (SELECT 1 FROM withdrawals w WHERE w.order_id=sales.id)");
        
        $pending=$u['waiting'];
        $pendingCash=$u['cash_waiting'];
        $role=$sup?'مشرف المبيعات':'مندوب المبيعات';
        $agents=[];
        if(in_array($p,['agents','routes','customers','reports'])){
            $byRep=in_array($p,['agents','reports']);
            $lines=rows("SELECT u.id,u.username,u.name,u.active,u.version,r.name route,a.id assignment_id
                FROM users u LEFT JOIN assignments a ON a.current_rep=u.id LEFT JOIN routes r ON r.id=a.route_id
                WHERE u.supervisor_id=? ".($sup?'':'AND u.id='.$uid).' ORDER BY u.id,a.id',$team);
            foreach($lines as $line){
                $key=$line['id'];
                if(!$byRep){
                    if($line['assignment_id'])$agents[]=$line;
                }elseif(isset($agents[$key])){
                    $agents[$key]['route'].='، '.$line['route'];
                    $agents[$key]['assignment_id'].=','.$line['assignment_id'];
                }else{
                    $line['route']??='دون خط';
                    $agents[$key]=$line;
                }
            }
        }
        if($p==='agents'&&$id)check(in_array($id,array_column($agents,'id'),true));
        $draft=$_SESSION['clientDraft']??null;
        unset($_SESSION['clientDraft']);
    }
    require '../views/layout.php';
}catch(Throwable $e){
    ob_clean();
    $msg='تعذّر إتمام العملية. تحقق من الاتصال بقاعدة البيانات ثم أعد المحاولة';
    if($e instanceof DomainException){
        $msg=$e->getMessage();
        if(!empty($u))try{audit($u['id'],'blocked',$target??null,($action??'GET').' • '.$msg);}catch(Throwable){}
    }else{
        error_log((string)$e);
        if(($e->errorInfo[1]??0)==1062)$msg='الاسم أو الرمز مستخدم مسبقاً';
    }
    if($_SERVER['REQUEST_METHOD']==='POST'&&isset($db)){
        if(($action??'')==='customer'&&isset($target)&&!empty($u)){
            $values=[];
            foreach(['code','name','phone','street','area','category','assignment'] as $key)
                if(is_string($_POST[$key]??null))$values[$key]=mb_substr($_POST[$key],0,255);
            $_SESSION['clientDraft']=['id'=>$target,'values'=>$values];
        }
        $_SESSION['error']=$msg;
        redirectTo('?'.http_build_query($_GET));
    }
    http_response_code($e instanceof DomainException?403:503);
    echo '<html lang="ar" dir="rtl"><meta charset="utf-8"><link rel="stylesheet" href="style.css"><main><h2>'.h($msg).'</h2><a href="./">العودة للرئيسية</a></main></html>';
}
