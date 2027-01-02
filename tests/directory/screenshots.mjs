// Only the disposable runner's synthetic site. Never record keys, visitors or browser chrome.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {pathToFileURL} from 'node:url';
const browser = await chromium.launch({executablePath: '/usr/bin/google-chrome'});
try {
  const page = await browser.newPage({viewport:{width:1190,height:2360},ignoreHTTPSErrors:true,reducedMotion:'reduce'});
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
  // Walk the toolbar from both wp-admin and a front-end page with the toolbar visible.
  const root = page.locator('#wpadminbar:not(.nojs) #wp-admin-bar-drmn-ai');
  const submenu = root.locator('.ab-sub-wrapper').first();
  async function checkBrand() {
    const image = root.locator('img');
    await image.evaluate(el=>el.decode());
    const mark = await image.boundingBox();
    const item = await root.locator(':scope > a').boundingBox();
    assert.equal(mark.width,22);
    assert.equal(mark.height,22);
    assert.ok(Math.abs(mark.y+mark.height/2-item.y-item.height/2)<=1);
  }
  const shortcut = async (name) => {
    // WordPress installs hover handlers at DOMContentLoaded and delays closing on mouseout.
    // Finish the prior transition before re-entering the menu, including after a page load.
    await page.waitForLoadState('domcontentloaded');
    await root.waitFor({state:'visible'});
    await page.mouse.move(2,490);
    await submenu.waitFor({state:'hidden'});
    await root.hover();
    await submenu.waitFor({state:'visible'});
    await page.locator('#wp-admin-bar-drmn-ai-' + name + ' > a').click();
    await page.waitForLoadState('domcontentloaded');
    await page.mouse.move(2,490);
  };
  await page.setViewportSize({width:1250,height:860});
  await page.goto(origin+'/wp-admin/plugins.php');
  const sidebar = page.locator('#toplevel_page_drmn-ai');
  await sidebar.locator(':scope > a').hover();
  await page.locator('#toplevel_page_drmn-ai.opensub').waitFor();
  const menu = sidebar.locator('.wp-submenu');
  await menu.waitFor({state:'visible'});
  assert.equal(await menu.locator('a').count(),13);
  assert.equal(await sidebar.locator('.wp-menu-image img').evaluate(el=>el.width),20);
  for (const id of ['overview','inbox','assistant','voice','requests','rules','integrations','knowledge','chat','alerts','playground','privacy','installation']) {
    const href = await page.locator('#wp-admin-bar-drmn-ai-'+id+' > a').evaluate(el=>el.href);
    assert.ok(await menu.locator('a').evaluateAll((links,href)=>links.some(a=>a.href===href),href),id);
  }
  await menu.getByRole('link',{name:'Playground'}).click();
  await page.waitForLoadState('domcontentloaded');
  await page.locator('.drmn-play-tabs [data-tab=shopper]').click();
  await page.locator('html[data-doorman-tab="shopper"] #dai-shop').waitFor({state:'visible'});
  await page.goto(origin+'/wp-admin/plugins.php');
  await root.hover();
  await submenu.waitFor({state:'visible'});
  await checkBrand();
  const toolbarRect = await root.boundingBox();
  const x = Math.max(0, Math.min(1250-840, toolbarRect.x-310));
  await page.screenshot({path:'screenshots/toolbar.png',clip:{x,y:0,width:840,height:615}});
  await shortcut('chat');
  await page.locator('html[data-doorman-tab="chat"] #fd-chat_provider').waitFor({state:'visible'});
  await page.waitForFunction(()=>document.getElementById('doorman-ai-tabs').getBoundingClientRect().top < innerHeight);
  await shortcut('knowledge');
  const nameField = page.locator('#fd-assistant_name');
  const original = await nameField.inputValue();
  await nameField.fill('Local unsaved draft');
  await sidebar.locator(':scope > a').hover();
  await page.locator('#toplevel_page_drmn-ai.opensub').waitFor();
  await menu.getByRole('link',{name:'Playground'}).click();
  await page.locator('.drmn-play-tabs [data-tab=shopper]').click();
  await page.locator('#dai-shop').waitFor({state:'visible'});
  assert.equal(await nameField.inputValue(),'Local unsaved draft');
  for (const id of ['voice','requests','rules','knowledge','alerts','integrations','playground','chat','assistant']) {
    await shortcut(id);
    const tab = id;
    assert.equal(await page.locator('html').getAttribute('data-doorman-tab'),tab);
    assert.equal(await page.locator('#doorman-ai-tab-input').inputValue(),tab);
    assert.equal(await nameField.inputValue(),'Local unsaved draft');
  }
  // The native toolbar opens with Enter. A same-page jump must close it again.
  await submenu.waitFor({state:'hidden'});
  await root.locator(':scope > a').focus();
  await page.keyboard.press('Enter');
  await submenu.waitFor({state:'visible'});
  for (let i=0;i<4;i++) await page.keyboard.press('Tab');
  await page.keyboard.press('Enter');
  await submenu.waitFor({state:'hidden'});
  assert.equal(await page.evaluate(()=>document.activeElement.id),'doorman-voice-calls');
  await shortcut('playground');
  assert.ok(await page.locator('.drmn-play-tabs [data-tab=playground]').isVisible());
  assert.equal(await nameField.inputValue(),'Local unsaved draft');
  // A local jump must close the mobile drawer so it cannot obscure the new panel.
  await page.setViewportSize({width:390,height:844});
  // WordPress installs its responsive navigation after the resize event.
  await page.waitForFunction(()=>window.jQuery('#adminmenu').data('wp-responsive')===1);
  await page.locator('#wp-admin-bar-menu-toggle a').click();
  await sidebar.locator(':scope > a').click();
  await menu.getByRole('link',{name:'Playground'}).click();
  await page.locator('.drmn-play-tabs [data-tab=shopper]').click();
  await page.locator('#dai-shop').waitFor({state:'visible'});
  assert.equal(await page.locator('#wpwrap.wp-responsive-open').count(),0);
  assert.equal(await page.locator('#wp-admin-bar-menu-toggle a').getAttribute('aria-expanded'),'false');
  assert.equal(await nameField.inputValue(),'Local unsaved draft');
  await page.setViewportSize({width:1250,height:860});
  // Leave the page without saving. The next visit must read the original name.
  await page.goto(origin+'/');
  await checkBrand();
  await shortcut('voice');
  await page.locator('html[data-doorman-tab="voice"] #doorman-voice-calls').waitFor({state:'visible'});
  await page.waitForFunction(()=>document.getElementById('doorman-voice-calls').getBoundingClientRect().top < innerHeight);
  assert.equal(await nameField.inputValue(),original);
  await page.goto(settings+'&tab=chat#doorman-voice-calls');
  await page.locator('html[data-doorman-tab="voice"] #fd-voice_enabled').waitFor({state:'visible'});
  await shortcut('inbox');
  assert.equal(new URL(page.url()).searchParams.get('view'),'inbox');
  await shortcut('privacy');
  assert.equal(new URL(page.url()).searchParams.get('view'),'privacy');
  await page.setViewportSize({width:1190,height:2360});
  console.log('PASS toolbar navigation, front-end shortcuts and unsaved tab edits');
  await page.goto(settings);
  for (const view of ['inbox','privacy']) {
    await page.locator('#doorman-ai-tabs .drmn-'+view).click();
    assert.equal(new URL(page.url()).searchParams.get('view'),view);
    assert.equal(await page.locator('.drmn-heading a').getAttribute('href'),'https://app.drmn.ai/account');
    await page.goto(settings);
  }
  await page.locator('#doorman-ai-tabs .drmn-installation').click();
  await page.locator('.plugins tr[data-plugin="drmn-ai/drmn-ai.php"]').first().waitFor({state:'visible'});
  const response = await page.goto(settings);
  assert.equal(response.status(),200);
  await page.locator('#doorman-connected').waitFor();
  const tabs = page.locator('#doorman-ai-tabs');
  const toggle = tabs.locator('.drmn-nav-toggle');
  assert.deepEqual(await tabs.locator('h3').allTextContents(),['Daily operations','Your doorman','Insights & tools','Administration']);
  assert.deepEqual(await tabs.locator('.drmn-nav-label').allTextContents(),[
    'Overview','Inbox','Chat widget','Voice','Personal agents','House rules','Integrations','Knowledge',
    'Models','Usage & limits','Playground','Data & privacy','Installation'
  ]);
  assert.deepEqual(await menu.locator('a').allTextContents(), await tabs.locator('.drmn-nav-label').allTextContents());
  const capture = async (id, start, end, includeEnd = false) => {
    await page.evaluate(()=> {
      document.activeElement?.blur();
      window.scrollTo(0,0);
    });
    await page.mouse.move(1,1);
    const rect = await start.boundingBox();
    const last = await end.boundingBox();
    assert.ok(rect && last && rect.width > 800);
    const clip = {
      x:rect.x-16, y:rect.y-8, width:rect.width+32,
      height:last.y-rect.y+(includeEnd ? last.height+28 : 10)
    };
    assert.ok(clip.x+clip.width<=page.viewportSize().width && clip.y+clip.height<=page.viewportSize().height);
    await page.screenshot({path:'screenshots/screenshot-'+id+'.png', clip, animations:'disabled'});
  };
  const preview = page.locator('#doorman-connected');
  assert.equal(await preview.locator('h2').innerText(), 'Connected Admin');
  assert.equal(await preview.locator('[data-launch]').innerText(), 'Open preview on drmn.ai');
  assert.equal(await preview.locator('[data-end]').isVisible(), false);
  await preview.locator('summary').click();
  assert.match(await preview.locator('details p').innerText(), /API keys and visitor records/);
  await preview.locator('summary').click();
  const editor = page.locator('.drmn-editor');
  const health = page.locator('.drmn-health');
  const details = health.locator('summary');
  assert.equal(await page.locator('.drmn-alerts').count(), 0);
  const accountLink = page.locator('.drmn-heading a');
  assert.equal(await accountLink.count(),1);
  assert.equal(await accountLink.getAttribute('href'),'https://app.drmn.ai/account');
  assert.equal(await accountLink.getAttribute('target'),'_blank');
  assert.match(await accountLink.getAttribute('rel'),/noreferrer/);
  assert.match(await accountLink.innerText(),/My account/);
  assert.ok(await tabs.locator('.drmn-inbox .drmn-count').isVisible());
  assert.ok(await tabs.locator('a[href*="view=privacy"]').isVisible());
  assert.equal(await health.locator('table').isVisible(), false);
  for (const width of [1440, 972, 390]) {
    await page.setViewportSize({width,height:844});
    await page.evaluate(()=>window.scrollTo(0,0));
    assert.ok(await page.locator('#drmn-overview-heading').isVisible());
    if (await toggle.isVisible()) await toggle.click();
    for (const link of await tabs.locator('a').all()) {
      assert.ok(await link.evaluate(el=>{
        const center = node => {const r=node.getBoundingClientRect();return r.y+r.height/2};
        return Math.abs(center(el.querySelector('svg'))-center(el.querySelector('.drmn-nav-label')))<=1;
      }), 'Navigation icon and label should align at ' + width + 'px');
    }
    if (await toggle.isVisible()) {
      await toggle.press('Escape');
      assert.equal(await toggle.getAttribute('aria-expanded'),'false');
      await toggle.click();
      await tabs.locator('[data-tab="overview"]').click();
      assert.equal(await toggle.getAttribute('aria-expanded'),'false');
      await page.evaluate(()=>window.scrollTo(0,0));
    }
    const statusBox = await health.boundingBox(), previewBox = await preview.boundingBox();
    if(width > 390) assert.equal(statusBox.y, previewBox.y);
    else assert.ok(statusBox.y + statusBox.height <= previewBox.y);
    assert.ok(await preview.evaluate(el => el.scrollWidth <= el.clientWidth && el.getBoundingClientRect().right <= innerWidth));
    assert.ok(await page.locator('#drmn-overview-heading').isVisible());
    assert.ok(await page.locator('.doorman-ai-settings').evaluate(el => el.scrollWidth <= el.clientWidth + 1));
  }
  await details.click();
  assert.ok(await health.locator('table').isVisible());
  assert.ok(await health.locator('td').first().evaluate(el => el.clientWidth > 160));
  await details.click();
  await page.setViewportSize({width:1190,height:2360});
  await capture(2,page.locator('.doorman-ai-settings'),page.locator('#doorman-ai-tabs'),true);
  for(const tab of ['integrations','alerts','shopper','assistant','requests','rules','knowledge','chat','voice']){
    if (tab==='shopper') {
      await tabs.locator('[data-tab=playground]').click();
      assert.deepEqual(await page.locator('.drmn-play-tabs a').allTextContents(),['Conversations','Voice','Mystery shopper','Compare models']);
      await page.locator('.drmn-play-tabs [data-tab=shopper]').click();
      assert.ok(await tabs.locator('[data-tab=playground].nav-tab-active').isVisible());
    } else await tabs.locator('[data-tab="'+tab+'"]').click();
    await page.locator('html[data-doorman-tab="'+tab+'"]').waitFor();
    if(tab==='integrations') {
      const inventory=page.locator('.doorman-inventory');
      await capture(4,editor,inventory,true);
      for(const [field,section] of Object.entries({booking_url:'requests',requests_enabled:'requests',agents_enabled:'requests',chat_provider:'chat',voice_provider:'voice'})){
        await inventory.locator('[data-field="'+field+'"]').click();
        assert.equal(await page.locator('html').getAttribute('data-doorman-tab'),section);
        assert.equal(await page.evaluate(()=>document.activeElement.id),'fd-'+field);
        await page.goBack();
        await inventory.waitFor();
      }
      for(const [key,group] of Object.entries({'lead-capture':'CRM & leads','calendar-booking':'Bookings',woocommerce:'Website & commerce','woocommerce-orders':'Website & commerce'})){
        const card=inventory.locator('.drmn-integration-group').filter({hasText:group});
        const details=card.locator('#drmn-cap-'+key);
        assert.ok(!await details.locator('table').isVisible());
        await details.locator('summary').click();
        assert.ok(await details.locator('table').isVisible());
        await details.locator('summary').click();
      }
      await page.selectOption('#drmn-filter','planned');
      assert.equal(await inventory.locator('[data-state]:not([data-state=planned]):visible').count(),0);
      await page.selectOption('#drmn-filter','all');
    }
    if(tab==='shopper') await capture(5,editor,page.locator('#dai-shop .dai-card').last(),true);
    if(tab==='rules') assert.ok(await page.locator('#fd-instructions').isVisible());
    if(tab==='knowledge') assert.ok(await page.locator('#fd-business').isVisible());
    if(tab==='chat') await capture(3,editor,page.locator('#doorman-panel-chat'),true);
    if(tab==='voice') {
      const voice = page.locator('#fd-voice_enabled');
      await voice.check();
      await page.selectOption('#fd-voice_provider','vapi');
      await page.locator('#fd-vapi-key').waitFor({state:'visible'});
      await page.selectOption('#fd-voice_provider','xai');
      await page.locator('#fd-vapi-key').waitFor({state:'hidden'});
    }
  }
  // Provider history belongs in Status. A past failure alone must never mark a site as down.
  const alerts = health.locator('.drmn-alerts');
  const summary = alerts.locator('summary');
  for (const [mode,label] of [['active','Active issue'],['past','Last alert'],['recovered','Recovered']]) {
    await page.goto(settings+'&qa_alerts='+mode);
    assert.equal(await page.locator('.drmn-alerts').count(), 1);
    assert.ok((await summary.innerText()).includes(label));
    assert.equal(await health.locator('.is-warning').count(), mode === 'active' ? 1 : 0);
    assert.equal(await alerts.locator('ol').isVisible(), false);
  }
  for (const width of [1440, 972, 390, 320]) {
    await page.setViewportSize({width,height:844});
    await summary.focus();
    await page.keyboard.press('Enter');
    assert.equal(await alerts.locator('li').count(), 2);
    assert.match(await alerts.locator('li').first().innerText(), /Email sent[\s\S]*3 minutes/);
    assert.match(await alerts.locator('li').last().innerText(), /Email failed[\s\S]*403[\s\S]*<code>/);
    assert.equal(await alerts.locator('code').count(), 0);
    assert.ok(await alerts.locator('ol').evaluate(el => el.scrollWidth <= el.clientWidth + 1));
    await summary.click();
    assert.equal(await alerts.locator('ol').isVisible(), false);
  }
  // A real, signed-out widget on the fixture site. The test brain supplies both replies.
  const visitor = await browser.newPage({viewport:{width:390,height:640},deviceScaleFactor:2,ignoreHTTPSErrors:true});
  visitor.setDefaultTimeout(10000);
  visitor.on('pageerror', error => errors.push(error.message));
  await visitor.goto(origin+'/');
  assert.equal(await visitor.locator('#wp-admin-bar-drmn-ai').count(),0);
  const widget = visitor.locator('doorman-ai-widget');
  await widget.locator('.launch').click();
  const ask = async (question, answer) => {
    await widget.locator('textarea').fill(question);
    await widget.locator('button[type=submit]').click();
    await widget.locator('.bot').filter({hasText:answer}).waitFor();
  };
  await ask('Do you offer gift wrapping?', 'wrap your gift');
  await ask('When can I pick it up?', '9 am to 6 pm');
  await visitor.mouse.move(1,1);
  await widget.locator('.panel').screenshot({path:'screenshots/screenshot-1.png', animations:'disabled'});
  await visitor.close();
  assert.deepEqual(errors,[]);
  const source = pathToFileURL('listing/banner.html').href;
  for (const scale of [1,2]) {
    const banner = await browser.newPage({viewport:{width:772,height:250},deviceScaleFactor:scale});
    await banner.goto(source);
    await banner.locator('img').evaluate(img => img.decode());
    await banner.screenshot({path:`screenshots/banner-${772*scale}x${250*scale}.png`});
    await banner.close();
  }
  const icon = readFileSync('listing/assets/icon.svg').toString('base64');
  const blank = await browser.newPage();
  for (const size of [128, 256]) {
    await blank.setContent(`<body style="margin:0"><img width="${size}" height="${size}" src="data:image/svg+xml;base64,${icon}">`);
    await blank.locator('img').screenshot({path:`screenshots/icon-${size}x${size}.png`, omitBackground:true});
  }
} finally {
  await browser.close();
}
