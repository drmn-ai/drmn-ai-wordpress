// Only the disposable runner's synthetic site. Never record keys, visitors or browser chrome.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const browser = await chromium.launch({executablePath: '/usr/bin/google-chrome'});
try {
  const page = await browser.newPage({viewport:{width:1380,height:930},ignoreHTTPSErrors:true});
  page.setDefaultTimeout(10000);
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  const origin = 'https://shop.example.test';
  await page.goto(origin+'/wp-login.php');
  await page.fill('#user_login','demo');
  await page.fill('#user_pass',process.env.QA_PASSWORD);
  await page.click('#wp-submit');
  await page.waitForLoadState('domcontentloaded');
  await page.goto(origin+'/wp-admin/options-general.php?page=doorman-ai');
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
  for(const [tab,id] of [['chat',2],['requests'],['integrations',3],['alerts'],['shopper',4],['assistant']]){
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
