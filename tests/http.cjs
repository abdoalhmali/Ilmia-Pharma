// اختبارات وصول المستخدمين وسلوك الجلسات عبر HTTP.
const assert=require('assert/strict');
const base=process.env.TEST_URL||'http://127.0.0.1:8094/';
(async()=>{
for(const username of ['sup01','rep01']){
 let cookie='';
 // ينفذ طلباً ويحفظ ملف الجلسة ويتحقق من رمز الاستجابة.
 const read=async(p='',fields=null,status=200)=>{
 const response=await fetch(base+p,{redirect:'manual',headers:{cookie},...(fields?{method:'POST',body:new URLSearchParams(fields)}:{})});
 cookie=response.headers.getSetCookie().at(-1)?.split(';')[0]||cookie;
 assert.equal(response.status,status,p);
 return response.text();
 };
 // يستخرج رمز حماية النموذج من الصفحة.
 const token=t=>t.match(/name="csrf" value="(.*?)"/)[1];
 let html=await read('?p=reports');
 assert(html.includes('class="login"'));
 await read('',{action:'login',username,password:'Demo#2026',csrf:'bad'},303);
 html=await read();
 assert(html.includes('انتهت صلاحية'));
 await read('',{action:'login',username,password:'INVALID',csrf:token(html)},303);
 html=await read();
 assert(html.includes('بيانات الدخول غير صحيحة'));
 await read('',{action:'login',username,password:'Demo#2026',csrf:token(html)},303);
 html=await read();
 assert(html.includes('class="shell"'));
 const csrf=token(html);
 for(const p of ['home','customers','orders','debts','collections','account','routes','notifications',...(username==='sup01'?['agents','reports','products','audit']:['order'])])await read('?p='+p);
 if(username==='rep01'){
    await read('?p=agents',null,403);
    await read('?p=customers&id=5',null,403);
    await read('',{action:'price',id:1,price:'3.75',csrf},303);
    assert((await read()).includes('لا تملك صلاحية'));
 }
 await read('',{action:'logout',csrf},303);
 assert((await read()).includes('class="login"'));
 console.log(username,'HTTP checks passed');
}
})().catch(e=>{console.error(e);process.exitCode=1})
