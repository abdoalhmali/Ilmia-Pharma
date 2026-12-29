<?php
// نقطة توزيع عمليات النماذج وإدارة المعاملات التسلسلية للفريق.
require_once __DIR__.'/Decisions.php';
require_once __DIR__.'/operations/validation.php';
require_once __DIR__.'/operations/orders.php';
require_once __DIR__.'/operations/swaps.php';
require_once __DIR__.'/operations/team.php';

// يوزّع الإجراءات حسب الدور وقيمة action ويسجل القرار ويرسل الإشعارات.
function perform($u,$action,$id){
    $actor=$u['id'];$sup=$u['role']==='sup';$scope=scopeOf($u);
    $team=$sup?$actor:$u['supervisor_id'];
    $details='';
    if($action==='customer'){
        $id=saveCustomer($actor,$team,$sup,$scope,$id);
    }elseif(!$sup){
        switch($action){
            case 'order': [$id,$details]=saveOrder($u,$id);break;
            case 'withdraw': $details=withdrawOrder($u,$id);break;
            case 'remove_customer': [$id,$details]=requestRemoval($u,$id);break;
            case 'agree':case 'refuse': respondSwap($u,$id,$action==='agree');break;
            case 'collect': [$id,$details]=collectPayment($actor,$team,$scope,$id);break;
            case 'request': [$id,$details]=requestSwap($actor,$team,$id);break;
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
        case 'confirm':case 'decline':
            [$details,$replay]=reviewCollection($actor,$action,$scope,$id);
            if($replay!==null)return $replay;
            break;
        case 'rep': $id=createRepresentative($actor);break;
        case 'disable': $details=disableRepresentative($actor,$id);break;
        case 'reset':case 'enable':case 'rename': manageRepresentative($actor,$action,$id);break;
        case 'price': $details=updateProductPrice($id);break;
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
        'start_review'=>'بدأت مرحلة الاعتماد وتوقّف تعديل وحذف الطلب',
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
