<?php
// نموذج اقتراح المشرف لتبديل خطين وإرسال طلب الموافقة إلى المندوبين.
modal('اقتراح تبديل مسارين','propose','arrow-left-right');
form('propose',0,'إرسال المقترح إلى المندوبين للموافقة؟');
echo '<p>اختر مندوبين مختلفين بلا ديون أو طلبات أو تحصيلات معلّقة. لا تنتقل المسارات إلا بموافقتهما ثم اعتمادك.</p>';
foreach(['first_assignment'=>'المندوب الأول','second_assignment'=>'المندوب الثاني'] as $key=>$label){
    echo '<label>'.$label.'<select required name="'.$key.'"><option value="">اختر المندوب والخط</option>';
    foreach($agents as $line){
        if(!$line['active'])continue;
        $pos=$positions[$line['assignment_id']];
        $issue=blocked($pos);
        echo '<option value="'.$line['assignment_id'].'" data-rep="'.$line['id'].'" data-summary="'.h(routeSummary($pos)).'" '.($issue?'disabled':'').'>'.h($line['name'].' • '.$line['route'].($issue?' • غير متاح':'')).'</option>';
    }
    echo '</select></label>';
}
echo '<p data-comparison aria-live="polite"></p>';
button('إرسال للموافقة','send');
echo '</form></dialog>';
