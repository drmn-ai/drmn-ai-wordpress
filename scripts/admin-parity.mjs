// This test reads the source of each UI. Never execute a checkout from the other repo.
import { readFileSync, existsSync } from 'node:fs';
import { resolve } from 'node:path';
import assert from 'node:assert/strict';

const contractPath = 'scripts/admin-parity.json';
const contract = JSON.parse(readFileSync(new URL('./admin-parity.json', import.meta.url)));
const matches = (text, pattern) => [...text.matchAll(pattern)].map(m => m[1]);
const labels = text => Object.fromEntries([...text.matchAll(/'([\w-]+)'\s*=> __\( '([^']+)'/g)].map(m => [m[1], m[2]]));
const unique = keys => [...new Set(keys)].sort();

function check(root) {
  const read = path => readFileSync(resolve(root, path), 'utf8');
  assert.deepEqual(JSON.parse(read(contractPath)), contract, 'Review differences between the two UI contracts');
  const wp = existsSync(resolve(root, 'src/WordPress/Admin.php'));
  const side = wp ? 'WordPress' : 'Admin';
  const sections = {};
  let tabs, settings, expected;
  if (wp) {
    const php = read('src/WordPress/Admin.php');
    assert.ok(php.includes('href="https://app.drmn.ai'+contract.account+'"'), 'Missing WordPress My account link');
    assert.ok(!php.includes('app.drmn.ai/users'), 'The WordPress role does not confer Admin owner access');
    const preview = read('src/WordPress/ConnectedAdmin.php');
    const bridge = read('assets/connected-admin.js');
    const caps = contract.connected.capabilities;
    const registered = matches(read('src/WordPress/Plugin.php'), /registry->register\( new (\w+)\(/g);
    assert.deepEqual(unique(registered), Object.keys(caps).sort(), 'Map new plugin capabilities to Integrations and connected Admin');
    for (const key of Object.values(caps))
      assert.ok(read('src/WordPress/Integrations.php').includes(", '" + key + "' )"), 'Integration missing: ' + key);
    assert.match(preview, /'integrations' => Integrations::groups/);
    const fields = matches(bridge.split('const labels = {')[1].split('};')[0], /^\s*(\w+): __/gm);
    assert.deepEqual(unique(fields), contract.connected.draftFields, 'WordPress preview fields changed');
    const allowed = matches(php.split('const TAB_IDS = array(')[1].split(');')[0], /'([\w-]+)'/g);
    if (bridge.includes("routes.set('skip_pages'")) allowed.push('skip_pages');
    for (const route of Object.values(contract.connected.localRoutes).flat())
      assert.ok(allowed.includes(route), 'Missing WordPress destination: ' + route);
    const panel = read('src/WordPress/playground-panel.php');
    const headings = labels(php.split('$headings = array(')[1].split(');')[0]);
    const titles = labels(php.split('function tabLabel(')[1].split('};')[0]);
    const menu = php.split('function shortcuts()')[1].split('$links =')[0];
    for (const [,key,items] of menu.matchAll(/'(\w+)'\s*=> array\( ([^)]+) \)/g))
      sections[headings[key]] = matches(items, /'(\w+)'/g).map(id => titles[id]);
    if (menu.includes("$groups['admin'][] = 'installation'")) sections[headings.admin].push(titles.installation);
    const play = labels(panel.split('$tabs = array(')[1].split(');')[0]);
    tabs = Object.values(play);
    for (const key of Object.keys(play)) {
      assert.ok((key === 'shopper' ? read('src/WordPress/shopper-panel.php') : panel).includes('doorman-ai-panel-'+key+'"'), 'Missing Playground panel '+key);
      assert.ok(read('assets/admin.css').includes('[data-doorman-tab="'+key+'"] .doorman-ai-panel-'+key), 'Missing Playground route '+key);
    }
    const form = php.split('function settingsForm(')[1].split('submit_button()')[0];
    settings = matches(form, /\$this->(?:checkbox|textarea|text|number|select|preset)\(\s*'(\w+)'/g);
    expected = [...Object.values(contract.settings), ...contract.wpFieldsOutsideHostedLabels];
    assert.match(php, /'assistant_name', __\( 'Doorman name'/);
    assert.match(read('assets/admin.css'), /\[data-doorman-tab="chat"\] \.doorman-ai-panel-voice/);
    assert.match(read('src/WordPress/overview-panel.php'), /usageSummary\(\)/);
  } else {
    const workspace = read('workspace.js').replaceAll('&amp;', '&');
    const connected = read('public/connected.js');
    const menu = workspace.split('const menuGroups = [')[1].split('];')[0];
    const grouped = {};
    let items;
    for (const [,label,kind] of menu.matchAll(/^\s*\["([^"]+)", (\[|")/gm)) {
      if (kind === '[') items = grouped[label] = [];
      else items.push(menu.split('["'+label+'", "')[1].split('"')[0]);
    }
    assert.deepEqual(Object.entries(grouped), Object.entries(contract.sections), 'Connected dashboard sidebar changed');
    const buttons = workspace.split('aria-label="Playground tests">')[1].split('</nav>')[0];
    const names = [...buttons.matchAll(/>([^<>\n]+?)\s*(?:↗)?<\/(?:button|a)>|local\("[\w-]+", "([^"]+)"/g)]
      .map(([,name,local]) => (name || local).trim());
    assert.deepEqual(names, contract.playground, 'Connected Playground tabs changed');
    const fields = matches(connected.split('const labels = {')[1].split('};')[0], /^\s*(\w+): "/gm);
    assert.deepEqual(unique(fields), contract.connected.draftFields, 'Connected draft fields changed');
    for (const name of fields) assert.ok(workspace.includes('id="'+name+'"'), 'Missing preview field '+name);
    const routes = {};
    for (const [,id,body] of workspace.matchAll(/<section data-pane="(\w+)"[^>]*>([\s\S]*?)<\/section>/g)) {
      const keys = [...body.matchAll(/local\("([\w-]+)"|data-wp-shopper/g)].map(([,key]) => key || 'shopper');
      if (keys.length) routes[id] = keys;
    }
    assert.deepEqual(routes, contract.connected.localRoutes, 'Connected dashboard handoffs changed');
    assert.match(connected, /Object.entries\(data.integrations\)/);
    console.log('Connected Admin: 13 menu items, four Playground destinations, '+fields.length+' draft fields and local routes checked');
    const live = read('src/Live.tsx');
    const link = 'href="'+contract.account+'"';
    assert.ok(read('connect.js').includes(link), 'Missing connected My account link');
    assert.ok(read('src/AccountLinks.tsx').includes(link), 'Missing hosted My account link');
    for (const source of [live, read('src/main.tsx')]) assert.ok(source.includes('<AccountLinks'), 'Missing hosted account navigation');
    const nav = live.split('const pages = [')[1].split('] as const')[0];
    const headings = Object.fromEntries([...live.split('const groups:')[1].split('};')[0].matchAll(/(\w+): "([^"]+)"/g)].map(m=>[m[1],m[2]]));
    let section;
    for (const [,id,name] of nav.matchAll(/\["([^"]+)", "([^"]+)"/g)) {
      if (headings[id]) section = sections[headings[id]] = [];
      section.push(name);
    }
    const play = read('src/LivePlayground.tsx').split('aria-label="Playground tests"')[1].split('</div>')[0];
    tabs = matches(play, /\/>\s*([^<\n]+?)\s*<\/button>/g);
    settings = matches(live.split('const labels:')[1].split('};')[0], /^\s*(\w+): "/gm);
    expected = [...Object.keys(contract.settings), ...contract.hostedFieldsOutsideWpForm];
    assert.match(live.split('page[0] === "voice" ? (')[1].split('page[0] === "agents"')[0], /<ModelChoice/);
    assert.match(live, /assistant_name: "Doorman name"/);
    assert.match(read('src/Models.tsx'), /<ModelChoice/);
  }
  assert.deepEqual(Object.entries(sections), Object.entries(contract.sections), side+' sidebar order, sections or wording changed');
  assert.deepEqual(tabs, contract.playground, side+' Playground tabs changed');
  assert.deepEqual(unique(settings), unique(expected), side+' settings changed. Map the control or document why it differs in admin-parity.json');
  console.log(side+': 13 menu items, four test tabs, '+unique(settings).length+' settings checked');
  return side;
}
const local = check('.');
if (process.argv[2]) assert.notEqual(check(process.argv[2]), local, 'Expected a checkout of the other UI');
else console.log('Checked this checkout against the contract only. Pass a peer checkout for a paired check.');
