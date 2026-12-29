// يشغّل فحص تنقل وملاءمة الواجهات عبر المتصفحات وأبعاد الشاشات.
const {chromium}=require("playwright");
const assert=require("node:assert/strict");
const url=process.env.TEST_URL||"http://127.0.0.1:8094/";
(async()=>{
for(const channel of ['chrome','msedge']){
 const browser=await chromium.launch({channel,headless:true});
 try{
 for(const user of ['sup01','rep01']){
 const page=await browser.newPage({viewport:{width:1366,height:768}});
 page.setDefaultTimeout(7000);
 page.on("pageerror",e=>console.error(e.message));
 await page.goto(url);
 await page.screenshot({path:'.tests/login.png'});
 await page.fill('[name=username]',user);
 await page.fill('[name=password]','Demo#2026');
 await page.click('.enter');
 await page.waitForLoadState();
 console.log(channel,user,await page.title());
 if(!await page.locator('.shell').count())throw Error(await page.innerText('body'));
 const links=await page.locator('nav a').evaluateAll(nodes=>nodes.map(n=>n.href));
 links.push(url+'?p=notifications',url+'?p=account');
 if(user==='rep01'){
    links.push(url+'?p=order');
    assert.equal((await page.goto(url+'?p=reports')).status(),403);
 }
 for(const width of [1366,390]){
 await page.setViewportSize({width,height:width===390?844:768});
 for(const href of links){
 const response=await page.goto(href);
 if(response.status()!==200)console.error(href,await page.innerText('body'));
 if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))console.error('overflow',href,width);
 if(href.endsWith('home'))await page.waitForTimeout(600);
 if(href.endsWith('home')||href.endsWith('order'))await page.screenshot({path:'.tests/'+user+width+href.split('=').pop()+'.png'});
 if(href.endsWith('orders')){
    await page.locator('tbody tr:visible a').first().click();
    await page.waitForSelector('.checkout');
 }
 if(href.endsWith('order')){
    await page.selectOption('[name=customer]',{index:1});
    await page.selectOption('#lines select',{index:1});
    await page.click('#add');
    assert.equal(await page.locator('.item').count(),2);
    await page.locator('.remove').last().click();
 }
 }
 }
 await page.close();
 }
 }finally{await browser.close()}
}
})().catch(e=>{console.error(e);process.exitCode=1});
