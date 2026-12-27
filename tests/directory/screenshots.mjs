// Only the disposable runner's synthetic site. Never record keys, visitors or browser chrome.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const browser = await chromium.launch({executablePath: '/usr/bin/google-chrome'});
try {
  const page = await browser.newPage({viewport:{width:1380,height:2180},ignoreHTTPSErrors:true});
  page.setDefaultTimeout(10000);
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  const origin = 'https://shop.example.test';
  const settings = origin+'/wp-admin/options-general.php?page=doorman-ai';
  await page.request.get(origin+'/wp-login.php');
  const login = await page.request.post(origin+'/wp-login.php', {
    form: {log:'demo', pwd:process.env.QA_PASSWORD, redirect_to:settings, testcookie:'1'},
    maxRedirects:0
  });
  assert.equal(login.status(),302);
  assert.ok((await page.context().cookies()).some(c=>c.name.startsWith('wordpress_logged_in_')));
  const response = await page.goto(settings);
  assert.equal(response.status(),200);
  await page.locator('#doorman-connected').waitFor();
  const tabs = page.locator('#doorman-ai-tabs');
  const capture = async (id, locator) => {
    await page.evaluate(()=>window.scrollTo(0,0));
    const rect = await locator.boundingBox();
    assert.ok(rect && rect.width > 800);
    await page.screenshot({path:'screenshots/screenshot-'+id+'.png',
      clip:{x:rect.x-8, y:rect.y+await page.evaluate(()=>window.scrollY)-6,
        width:Math.min(1150,rect.width+16),height:755}, animations:'disabled'});
  };
  await capture(1,page.locator('.doorman-ai-settings'));
  for(const [tab,id] of [['integrations',3],['alerts'],['shopper',4],['assistant'],['requests'],['chat',2]]){
    await tabs.locator('[data-tab="'+tab+'"]').click();
    await page.locator('html[data-doorman-tab="'+tab+'"]').waitFor();
    if(id) await capture(id,tabs);
    if(tab==='chat') {
      const voice = page.locator('#fd-voice_enabled');
      await voice.check();
      await page.selectOption('#fd-voice_provider','vapi');
      await page.locator('#fd-vapi-key').waitFor({state:'visible'});
      await page.selectOption('#fd-voice_provider','xai');
      await page.locator('#fd-vapi-key').waitFor({state:'hidden'});
    }
  }
  assert.deepEqual(errors,[]);
  const icon = readFileSync('icon.svg').toString('base64');
  const blank = await browser.newPage();
  for (const size of [128, 256]) {
    await blank.setContent(`<body style="margin:0"><img width="${size}" height="${size}" src="data:image/svg+xml;base64,${icon}">`);
    await blank.locator('img').screenshot({path:`screenshots/icon-${size}x${size}.png`, omitBackground:true});
  }
} finally {
  await browser.close();
}
