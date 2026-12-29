// تفاعلات المتصفح وحساب الطلب قبل الإرسال. يعيد الخادم فحص القيم عند الحفظ.
lucide.createIcons();
// يحدد أول عنصر مطابق داخل النطاق.
const $=(s,root=document)=>root.querySelector(s);
// يعيد العناصر المطابقة كمصفوفة.
const all=(s,root=document)=>[...root.querySelectorAll(s)];
const confirmBox=$('#confirm');
$('[data-correction]')?.closest('dialog').showModal();
for(const select of all('select[name=second_assignment]')){
    const comparison=$('[data-comparison]',select.form);
    const submit=$('button.primary',select.form);
    const first=$('select[name=first_assignment]',select.form);
    // يستبعد المندوب الأول من بدائل الطرف الثاني.
    if(first)first.onchange=()=>{
        const rep=first.selectedOptions[0].dataset.rep;
        for(const option of select.options){
            if(option.value)option.hidden=option.dataset.rep===rep;
        }
        if(select.selectedOptions[0]?.hidden)select.value='';
        select.onchange();
    };
    // يعرض مقارنة الطرف الثاني وموانع الاختيار.
    select.onchange=()=>{
        const {summary,block}=select.selectedOptions[0].dataset;
        comparison.textContent=[summary,block].filter(Boolean).join(' • ');
        comparison.classList.toggle('warning',!!block);
        if(submit)submit.disabled=!select.value||!!block;
    };
    select.onchange();
}
for(const reason of all('input[name=reason],textarea[name=reason]')){
    if(reason.tagName==='TEXTAREA'){
        // يتحقق من وجود حرف أو رقم في السبب.
        const checkReason=()=>reason.setCustomValidity(/[\p{L}\p{N}]/u.test(reason.value)?'':'اكتب سبباً واضحاً للقرار');
        reason.addEventListener('input',checkReason);
        checkReason();
    }else{
        reason.pattern='.*[\\p{L}\\p{N}].*';
        reason.title='اكتب سبباً واضحاً للقرار';
    }
}
let pending;
// يدير أزرار النوافذ والتأكيد والتفاعل مع الصفحة.
document.addEventListener('click',event=>{
    const button=event.target.closest('button');
    if(event.target.id==='shade'||button?.id==='menu')document.body.classList.toggle('expanded');
    if(!button)return;
    if(button.dataset.open)document.getElementById(button.dataset.open).showModal();
    if(button.classList.contains('close')){
        button.closest('dialog')?.close();
        button.closest('.toastbox')?.remove();
    }
    if(button.id==='yes'){
        confirmBox.close();
        pending.dataset.confirm='';
        pending.requestSubmit();
    }
    if(button.id==='eye'){
        const input=$('input',button.parentNode);
        input.type=input.type==='password'?'text':'password';
        button.setAttribute('aria-label',input.type==='text'?'إخفاء كلمة المرور':'إظهار كلمة المرور');
        button.innerHTML='<i data-lucide="'+(input.type==='text'?'eye-off':'eye')+'"></i>';
        lucide.createIcons();
    }
});
// يعرض التأكيد المطلوب ويحد من تكرار الإرسال.
document.addEventListener('submit',event=>{
    const form=event.target;
    if(form.dataset.confirm){
        event.preventDefault();
        pending=form;
        $('h3',confirmBox).textContent=form.dataset.confirm;
        confirmBox.showModal();
    }else{
        form.querySelectorAll('button:not([type="button"])').forEach(b=>b.disabled=true);
        document.body.classList.add('loading');
    }
});
// يعيد تحميل الصفحة عند رجوعها من ذاكرة المتصفح.
window.addEventListener('pageshow',event=>{if(event.persisted)location.reload()});
for(const scroll of all('.scroll')){
    const toolbar=scroll.previousElementSibling;
    const rows=all('tbody tr',scroll);
    $('.empty',scroll).hidden=rows.length>0;
    if(!toolbar?.classList.contains('toolbar')||toolbar.tagName==='FORM')continue;
    const input=$('input',toolbar),select=$('select',toolbar);
    const tags=new Set(all('.tag',scroll).map(e=>e.textContent));
    for(const tag of tags)select.add(new Option(tag,tag));
    select.hidden=!tags.size;
    const pages=document.createElement('div');
    pages.className='pager actions';
    scroll.after(pages);
    const records=rows.map(row=>[row,row.textContent.toLowerCase(),$('.tag',row)?.textContent]);
    // يعرض نتائج البحث والتصفية ويحدّث أزرار الصفحات.
    function show(page=0){
        let count=0;
        const q=input.value.trim().toLowerCase();
        for(const [row,text,tag] of records){
            const match=(!select.value||select.value===tag)&&text.includes(q);
            row.hidden=!match||Math.floor(count/15)!==page;
            if(match)count++;
        }
        $('.empty',scroll).hidden=count>0;
        pages.replaceChildren();
        if(count>15){
            const last=Math.ceil(count/15);
            for(const [title,step,disabled] of [['السابق',-1,!page],[(page+1)+' / '+last,0,true],['التالي',1,page+1===last]]){
                const b=document.createElement('button');
                b.className='soft';b.disabled=disabled;b.textContent=title;
                b.onclick=()=>show(page+step);pages.append(b);
            }
        }
    }
    // يعيد تصفية الجدول عند تغيير البحث أو الحالة.
    input.oninput=select.onchange=()=>show();show();
}
const lines=$('#lines');
if(lines){
    const template=lines.firstElementChild.cloneNode(true);
    // يحوّل القيمة الداخلية إلى دنانير للعرض.
    const format=n=>(n/1000).toLocaleString('en-US',{maximumFractionDigits:3});
    // يحسب قيم البنود والإجمالي ويبيّن موانع الطلب.
    function calculate(){
        let total=0;
        const ids=new Set();
        for(const row of all('.item',lines)){
            const select=$('select',row);
            const price=Number(select.selectedOptions[0]?.dataset.price||0);
            const qty=$('input[type=number]',row).valueAsNumber||0;
            select.setCustomValidity(ids.has(select.value)?'الصنف مكرر':'');
            ids.add(select.value);
            $('input[type=hidden]',row).value=price;
            const outputs=all('output',row);
            outputs[0].value=format(price);outputs[1].value=format(price*qty);
            total+=price*qty;
            $('.remove',row).disabled=lines.children.length===1;
        }
        const error=lines.dataset.age>=60?'بلغ أقدم دين 60 يوماً':total>Number(lines.dataset.credit)?'تجاوز سقف الدين':'';
        $('#total').textContent='الإجمالي '+format(total)+' د.ل '+error;
        $('.checkout button').disabled=!!error;
    }
    // يضيف بنداً جديداً بالقيم الابتدائية ويحسب الإجمالي.
    $('#add').onclick=()=>{lines.append(template.cloneNode(true));const row=lines.lastElementChild;$('select',row).value='';$('input[type=number]',row).value=1;calculate()};
    // يحذف البند المختار ويحدث الحساب.
    lines.onclick=e=>{if(e.target.closest('.remove')){e.target.closest('.item').remove();calculate()}};
    lines.oninput=calculate;calculate();
}
