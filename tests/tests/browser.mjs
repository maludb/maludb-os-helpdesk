// Test cases in a headless browser (tests/tests/run.sh), after cases.php has run: a lead adds a business process, writes a test case with the choosers, adds steps, makes it
// ready and files a ticket about it at 1280 px; a requester writes a draft on a phone at 375 px. Signs in through hand-off URLs signed like the kernel's.
import { chromium } from '/var/www/web/node_modules/playwright/index.mjs';
import { execSync } from 'node:child_process';
const B = 'http://127.0.0.1:8291', SHOTS = process.env.SHOTS || '';
const handoff = (m) => execSync(`php bin/dev_handoff.php ${m}`).toString().trim();
let failed = 0, passed = 0; const ok = (c, n) => { c ? passed++ : failed++; console.log((c ? '  ok   ' : '  FAIL ') + n); };
const browser = await chromium.launch(); const errors = [];
const fits = async (p) => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
const shot = async (p, name) => { if (SHOTS) { await p.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: true }); } };
const pick = async (p, field, words) => {
  await p.click(`#${field}-open`); await p.waitForSelector('#record-picker.show'); await p.waitForSelector('#record-picker .record-picker-row');
  await p.fill('#record-picker-search', words); await p.waitForTimeout(700);
  await p.locator('#record-picker .record-picker-row').first().click(); await p.waitForSelector('#record-picker', { state: 'hidden' });
};

// ---- the lead, on a desktop
const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
page.on('pageerror', e => errors.push(e.message)); page.on('dialog', d => d.accept());
await page.goto(handoff(28));
await page.goto(B + '/settings/processes/');
await page.fill('#business-process-form-field-name', 'SMOKE Record to report'); await page.click('#business-process-form-save-btn');
await page.waitForSelector('#business-processes-list span >> text=SMOKE Record to report');
ok(await page.locator('#business-processes-list span >> text=SMOKE Record to report').count() === 1 && await fits(page), 'the lead adds a business process and it is in the list');
await shot(page, 'processes-1280');
ok(await page.locator('#nav-tests, a[href="/tests/"]').count() > 0 && await page.locator('a[href="/projects/structure/"]').count() > 0, 'the menu has Test cases, and Projects (where the business processes are kept)');
await page.goto(B + '/tests/new');
await page.fill('#test-case-form-field-title', 'SMOKE Month end closes the books');
await page.fill('#test-case-form-field-module', 'cidery');
await pick(page, 'test-case-form-field-process', 'record to');
ok((await page.textContent('#test-case-form-field-process-open')).includes('SMOKE Record to report'), 'the business process is chosen from the list');
const who = await page.locator('#test-case-form-what').boundingBox(), ctx = await page.locator('#test-case-form-context').boundingBox();
ok(Math.abs(who.y - ctx.y) < 2 && ctx.x >= who.x + who.width, 'the test case on the left, its Context on the right');
await shot(page, 'test-case-form-1280');
await Promise.all([page.waitForURL(/\/tests\/\d+/), page.click('#test-case-form-save-btn')]);
await page.waitForSelector('#test-step-add-form');
ok((await page.textContent('#test-case-state')).trim() === 'Draft' && (await page.textContent('#test-case-module')).trim() === 'Cidery' && await page.isDisabled('#test-case-ready-btn'), 'saved as a draft; Make it ready waits for a step');
for (const [a, e] of [['Open the ledger and press Close month', 'A confirmation is asked'], ['Confirm', 'The month is closed']]) {
  await page.fill('#test-step-add-field-action', 'SMOKE ' + a); await page.fill('#test-step-add-field-expected', e);
  await page.click('#test-step-add-btn'); await page.waitForSelector(`#test-case-steps div.fw-semibold >> text=SMOKE ${a}`);
}
ok(await page.locator('#test-case-steps div.fw-semibold[id$="-action"]').count() === 2, 'two steps added, one after the other');
await page.locator('[id^="test-step-"][id$="-down"]').first().click();
await page.waitForFunction(() => document.querySelector('#test-case-steps div.fw-semibold[id$="-action"]')?.textContent.includes('SMOKE Confirm'), null, { timeout: 5000 }).catch(() => {});
ok((await page.locator('#test-case-steps div.fw-semibold[id$="-action"]').first().textContent()).includes('SMOKE Confirm'), 'the first step moved down: Confirm is first now');
await page.click('#test-case-ready-btn'); await page.waitForSelector('#test-case-ticket-btn');
ok((await page.textContent('#test-case-state')).trim() === 'Ready' && await fits(page), 'made ready: a ticket can be filed about it');
await shot(page, 'test-case-1280');
await page.click('#test-case-ticket-btn'); await page.waitForSelector('#ticket-form-context');
ok((await page.textContent('#ticket-form-field-test-case-open')).includes('SMOKE Month end closes the books') && (await page.textContent('#ticket-form-field-business-process-open')).includes('SMOKE Record to report')
   && (await page.textContent('#ticket-form-context-module')).trim() === 'Cidery', 'File a ticket about it: the ticket form has the test case, its process and its module');
await page.goto(B + '/tickets/new');
await pick(page, 'ticket-form-field-test-case', 'month end');
ok((await page.textContent('#ticket-form-field-test-case-open')).includes('SMOKE Month end closes the books'), 'on a plain new request the test case is chosen from the list, not typed');
await page.fill('#ticket-form-field-subject', 'SMOKE month end did not close'); await page.fill('#ticket-form-field-body', 'Step 2 failed.');
await Promise.all([page.waitForURL(/\/tickets\/\d+/), page.click('#ticket-form-save-btn')]);
await page.waitForSelector('#ticket-context');
ok((await page.textContent('#ticket-context-test-case')).includes('SMOKE Month end closes the books') && (await page.textContent('#ticket-context-business-process')).includes('SMOKE Record to report'), 'the filed ticket names the test case and took its business process');
await page.click('#ticket-context-test-case'); await page.waitForSelector('#test-case-tickets');
ok(await page.locator('#test-case-tickets >> text=SMOKE month end did not close').count() === 1, 'and the test case lists the ticket');
await page.close();

// ---- a requester, on a phone
const phone = await browser.newPage({ viewport: { width: 375, height: 740 } });
phone.on('pageerror', e => errors.push(e.message));
await phone.goto(handoff(26)); await phone.goto(B + '/tests/');
ok(await fits(phone) && await phone.isVisible('#test-cases-new-btn'), '375: the list fits, with New test case');
await shot(phone, 'test-cases-375');
await phone.click('#test-cases-new-btn'); await phone.waitForSelector('#test-case-form');
await phone.fill('#test-case-form-field-title', 'SMOKE A sale prints a receipt');
ok(await fits(phone), '375: the form fits');
await Promise.all([phone.waitForURL(/\/tests\/\d+/), phone.click('#test-case-form-save-btn')]);
await phone.waitForSelector('#test-step-add-form');
await phone.fill('#test-step-add-field-action', 'SMOKE Ring up one bottle'); await phone.click('#test-step-add-btn'); await phone.waitForSelector('#test-case-steps div.fw-semibold >> text=SMOKE Ring up one bottle');
ok(await fits(phone) && await phone.locator('#test-case-ready-btn').count() === 0 && await phone.isVisible('#test-case-draft-words'), '375: her draft with its step fits; she is told a lead makes it ready');
await shot(phone, 'test-case-375');
await phone.close();
ok(errors.length === 0, 'no script errors' + (errors.length ? ': ' + errors[0] : ''));
await browser.close();
console.log(failed ? `${failed} FAILED (${passed} passed)` : `all ${passed} passed`); process.exit(failed ? 1 : 0);
