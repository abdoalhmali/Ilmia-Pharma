// اختبار استعادة نسخة على قاعدة مؤقتة وقياس زمن الاستجابة أو تشغيل مسار المتصفح.
// Isolated XAMPP/MariaDB test against the seeded development database.
const {spawn,execFileSync}=require('child_process');
const assert=require('assert/strict');
const port=process.env.DB_PORT||3338;
const args=['-h','127.0.0.1','-P',String(port),'-u','root','--default-character-set=utf8mb4'];
const db='restore_'+Date.now();
const bin='C:/xampp/mysql/bin/';
// ينفذ استعلاماً على القاعدة المحددة ويعيد النص.
const sql=(s,base=db)=>execFileSync(bin+'mysql.exe',[...args,base,'-N','-B','-e',s],{encoding:'utf8'}).trim();
const compare="select count(*),sum(total),sum(balance),max(id) from sales;select count(*),sum(amount),max(id) from receipts;select count(*),sum(amount),max(id) from ledger;select count(*) from clients";
const url='http://127.0.0.1:8095/?p=';
const times=[];
// يستخرج رمز حماية النماذج.
const csrf=t=>t.match(/name="csrf" value="(.*?)"/)[1];
// ينشئ جلسة مشرف مستقلة لاختبار الحمل.
async function login(){
 let cookie='';
 // يرسل طلباً ضمن الجلسة ويتحقق من رمز الرد.
 async function get(p,data){
 const r=await fetch(url+p,{headers:{cookie},redirect:'manual',...(data?{method:'POST',body:new URLSearchParams(data)}:{})});
 cookie=r.headers.getSetCookie().at(-1)?.split(';')[0]||cookie;
 const text=await r.text();
 assert.equal(r.status,data?303:200,text.slice(0,150));
 return text;
 }
 const token=csrf(await get('home'));
 await get('home',{action:'login',csrf:token,username:'sup01',password:'Demo#2026'});
 return get;
}
(async()=>{
 const dump=execFileSync(bin+'mysqldump.exe',[...args,'--single-transaction','ilmia'],{maxBuffer:30e6});
 const start=Date.now();
 sql('CREATE DATABASE '+db+' CHARACTER SET utf8mb4','ilmia');
 let server;
 try{
 execFileSync(bin+'mysql.exe',[...args,db],{input:dump});
 assert.equal(sql(compare),sql(compare,'ilmia'));
 console.log('restore ms',Date.now()-start,sql(compare));
 const n=process.env.WORKFLOW?1:10000-Number(sql('select count(*) from orders'));
 sql("insert into orders(customer_id,rep_id,total,status) select 1,2,50000,'approved' from seq_1_to_"+n+"; insert into items select id,1,50000,1 from orders where id not in(select order_id from items);insert into ledger(order_id,kind,amount) select id,'sale',total from orders where status='approved' and id not in(select order_id from ledger)");
 const debt=Number(sql('select sum(balance) from sales where owner=2'))/1000;
 const formatted=debt.toLocaleString('en-US',{minimumFractionDigits:debt%1?3:0});
 const root=process.cwd().replaceAll('\\','/');
 require('fs').writeFileSync('.tests/httpd.conf',`ServerRoot "C:/xampp/apache"
Listen 127.0.0.1:8095
ServerName localhost
ThreadsPerChild 48
KeepAlive On
KeepAliveTimeout 1
AcceptFilter http none
PidFile "${root}/.tests/httpd.pid"
ErrorLog "${root}/.tests/httpd.log"
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule dir_module modules/mod_dir.so
LoadFile "C:/xampp/php/php8ts.dll"
LoadFile "C:/xampp/php/libpq.dll"
LoadFile "C:/xampp/php/libsqlite3.dll"
LoadModule php_module "C:/xampp/php/php8apache2_4.dll"
PHPINIDir "C:/xampp/php"
DocumentRoot "${root}/public"
DirectoryIndex index.php
<Directory />
 AllowOverride None
 Require all denied
</Directory>
<Directory "${root}/public">
 Require all granted
</Directory>
<FilesMatch "[.]php$">
 SetHandler application/x-httpd-php
</FilesMatch>
`);
 require('fs').mkdirSync('.tests/php',{recursive:true});
 require('fs').writeFileSync('.tests/php/opcache.ini','zend_extension=C:/xampp/php/ext/php_opcache.dll\nopcache.enable=1\nopcache.jit=off\nopcache.jit_buffer_size=0\nopcache.revalidate_freq=2\n');
 server=spawn('C:/xampp/apache/bin/httpd.exe',['-X','-f',root+'/.tests/httpd.conf'],{env:{...process.env,PHP_INI_SCAN_DIR:root+'/.tests/php',DB_NAME:db,DB_PORT:port},stdio:'inherit',windowsHide:true});
 for(let tries=0;tries<60;tries++){
    await new Promise(r=>setTimeout(r,500));
    if(server.exitCode!==null)break;
    try{const warm=await fetch(url+'home');await warm.text();if(warm.ok)break;}catch{}
 }
 assert.equal(server.exitCode,null);
 if(process.env.WORKFLOW){
    execFileSync('node',['tests/workflow.cjs'],{env:{...process.env,TEST_URL:'http://127.0.0.1:8095/'},stdio:'inherit',windowsHide:true});
    return;
 }
 const sessions=await Promise.all(Array.from({length:20},login));
 const get=sessions[0];
 let t=Date.now();
 const agents=await get('agents');assert(agents.includes(formatted));
 console.log('open ms',Date.now()-t);
 t=Date.now();
 await get('agents',{csrf:csrf(agents),action:'rename',id:2,name:'مندوب اختبار79'});
 assert((await get('agents')).includes('مندوب اختبار79'));
 console.log('edit ms',Date.now()-t);
 await Promise.all(sessions.map(async read=>{
 for(let i=0;i<10;i++){
 const t=Date.now();
 const page=await read(i%2?'agents':'detail&id=10000');
 times.push(Date.now()-t);
 assert(page.includes(i%2?formatted:'طلب رقم 10000'));
 }
 }));
 times.sort((a,b)=>a-b);
 console.log('requests',times.length,'p95',times[189],'max',times.at(-1),'within 2s',times.filter(n=>n<=2000).length);
 require('fs').writeFileSync('.tests/durations.json',JSON.stringify(times));
 }finally{server?.kill();sql('DROP DATABASE '+db,'ilmia')}
})().catch(e=>{console.error(e.message.slice(0,500),e.cause);process.exitCode=1});
