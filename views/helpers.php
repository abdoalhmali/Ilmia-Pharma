<?php
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function icon($name){return $name?'<i data-lucide="'.$name.'"></i>':'';}
function hidden($name,$value){echo '<input type="hidden" name="'.$name.'" value="'.h($value).'">';}
function form($action,$id=0,$confirm=''){
    echo '<form method="post" data-confirm="'.h($confirm).'">';
    hidden('csrf',$_SESSION['csrf']);hidden('action',$action);hidden('id',$id);
}
function button($label,$icon='check',$class='primary',$disabled=false){
    echo '<button class="'.h($class).'" '.($disabled?'disabled':'').'>'.icon($icon).h($label).'</button>';
}
function fieldBox($label,$key,$value='',$type='text',$attrs=''){
    echo '<label>'.h($label).'<input required type="'.$type.'" name="'.$key.'" value="'.h($value).'" '.$attrs.'></label>';
}
function modal($title,$key,$icon='plus',$class='primary'){
    echo '<button type="button" class="'.$class.'" data-open="'.$key.'">'.icon($icon).h($title).'</button><dialog id="'.$key.'"><div class="line"><h3>'.h($title).'</h3><button type="button" class="plain close" aria-label="إغلاق">'.icon('x').'</button></div>';
}
function statusTag($s){
    $labels=['approved'=>'معتمد','pending'=>'قيد المراجعة','cancelled'=>'ملغى','rejected'=>'مرفوض','deferred'=>'مؤجل','paid'=>'مسدد','open'=>'غير مسدد','late'=>'متأخر'];
    return '<span class="tag '.$s.'">'.$labels[$s].'</span>';
}
function tableStart($headers,$search=true){
    if($search)echo '<div class="toolbar"><label class="search">'.icon('search').'<input type="search" placeholder="بحث في السجلات…" aria-label="بحث"></label><select aria-label="تصفية حسب الحالة" class="filter" hidden><option value="">كل الحالات</option></select></div>';
    echo '<div class="scroll"><table><thead><tr>';
    foreach(explode('|',$headers) as $v)echo '<th>'.$v.'</th>';
    echo '</tr></thead><tbody>';
}
function tableEnd(){echo '</tbody></table><div class="empty" hidden>لا توجد سجلات مطابقة</div></div>';}
function linkOrder($id){return '<a href="?p=detail&amp;id='.$id.'"><bdi>#'.str_pad($id,5,'0',STR_PAD_LEFT).'</bdi></a>';}
function actionButton($action,$id,$label,$icon,$style='primary',$version=null,$disabled=false){
    form($action,$id,'تأكيد عملية «'.$label.'»؟');
    if($version)hidden('version',$version);
    button($label,$icon,$style,$disabled);echo '</form>';
}
function routeSummary($pos){
    return 'الرصيد '.money($pos['debt']).' د.ل • طلبات معلقة '.$pos['waiting'].' • تحصيلات معلقة '.$pos['collecting'];
}
function reasonButton($action,$id,$label='رفض',$version=null){
    modal($label,$action.$id,'x','danger');form($action,$id);
    if($version)hidden('version',$version);
    echo '<label>السبب<textarea required name="reason" rows="3" maxlength="255"></textarea></label>';
    button('تأكيد القرار','check','danger');echo '</form></dialog>';
}
