// اختبار مسار البيع والتحصيل عبر المتصفح على بيانات العرض.
const {chromium}=require('playwright');
const assert=require('assert/strict');
const url=process.env.TEST_URL;
assert(url&&url.startsWith('http://127.0.0.1:'),'Set TEST_URL to a local disposable demo');
(async()=>{
const browser=await chromium.launch({channel:'chrome'});
try{
// يفتح جلسة متصفح ويسجل دخول المستخدم التجريبي.
async function login(name){
 const page=await browser.newPage();
 page.setDefaultTimeout(5000);
 await page.goto(url);
 await page.fill('[name=username]',name);
 await page.fill('[name=password]','Demo#2026');
 await page.click('.enter');
 await page.waitForSelector('.shell');
 return page;
}
// ينفذ الإجراء ويؤكد القرار ويتحقق من رسالة النجاح.
async function submit(page,selector){
 await page.click(selector);
 await page.click('#yes');
 await page.waitForSelector('.success');
}
const rep=await login('rep01'),sup=await login('sup01');
await rep.goto(url+'?p=order');
await rep.selectOption('[name=customer]',{index:1});
await rep.selectOption('#lines select',{index:1});
await rep.fill('.item input[type=number]','5');
await submit(rep,'.checkout button');
await rep.locator('tbody tr:visible a').first().click();
const detail=rep.url();
console.log('registered',detail);
await sup.goto(detail);
await submit(sup,'main form:has(input[value=approve]) button');
await rep.goto(detail);
await rep.click('[data-open^=pay]');
await rep.fill('dialog[open] input[name=amount]','2.325');
await submit(rep,'dialog[open] button.primary');
await sup.goto(url+'?p=collections');
await sup.locator('tbody tr:visible:first-child button[data-open^="match"]').click();
await sup.fill('dialog[open] input[name=external]','2.325');
await submit(sup,'dialog[open] button.primary');
await rep.goto(detail);
assert((await rep.innerText('.checkout')).includes('2.325'));
console.log('approved and collected');
await rep.goto(url+'?p=routes');
await rep.click('[data-open=request]');
assert(await rep.isDisabled('#request button.primary'));
assert((await rep.innerText('#request .warning')).includes('المتبقي'));
console.log('outstanding debt blocks swap request');
await rep.goto(url+'?p=account');
await rep.click('main button.danger');
await rep.waitForSelector('.enter');
assert(!await rep.locator('.shell').count());
console.log('logout');
}finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1})
