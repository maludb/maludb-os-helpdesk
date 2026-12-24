// The new-request form's "Who is it for" in a headless browser (tests/crp/run.sh): the person picker shows only for "Someone else here", the name and
// email only for "A customer or outside person", and what is hidden is not sent. Signs in through hand-off URLs signed like the kernel's.
import { chromium } from '/var/www/web/node_modules/playwright/index.mjs';
import { execSync } from 'node:child_process';
const B = 'http://127.0.0.1:8291';
const handoff = (m) => execSync(`php bin/dev_handoff.php ${m}`).toString().trim();
let failed = 0, passed = 0; const ok = (c, n) => { c ? passed++ : failed++; console.log((c ? '  ok   ' : '  FAIL ') + n); };
const browser = await chromium.launch();
const errors = [];
for (const width of [1280, 375]) {
  const page = await browser.newPage({ viewport: { width, height: 800 } });
  page.on('pageerror', e => errors.push(e.message));
  await page.goto(handoff(27)); await page.goto(B + '/tickets/new');
  const who = await page.locator('#ticket-form-who').boundingBox(), ctx = await page.locator('#ticket-form-context').boundingBox();
  if (width >= 992) { ok(Math.abs(who.y - ctx.y) < 2 && ctx.x >= who.x + who.width && Math.abs(who.width - ctx.width) < 4 && Math.abs(who.height - ctx.height) < 2, `${width}: Who is it for on the left half, Context on the right half, the same height`); }
  else { ok(ctx.y >= who.y + who.height && ctx.x + ctx.width <= width, `${width}: on a phone Context is under Who is it for, inside the screen`); }
  if (process.env.SHOTS) { await page.screenshot({ path: `${process.env.SHOTS}/form-${width}.png` }); }
  const vis = async () => [await page.isVisible('#ticket-form-field-on-behalf-of-open'), await page.isVisible('#ticket-form-field-requester-name'), await page.isVisible('#ticket-form-field-requester-email')].join();
  ok(await vis() === 'false,false,false', `${width}: Me is chosen: no person picker, no name, no email`);
  await page.check('#ticket-form-for-member');
  ok(await vis() === 'true,false,false', `${width}: Someone else here: the person picker alone`);
  await page.check('#ticket-form-for-customer');
  ok(await vis() === 'false,true,true', `${width}: A customer or outside person: the name and the email alone`);
  if (width === 1280 && process.env.SHOTS) { await page.screenshot({ path: process.env.SHOTS + '/who-customer.png' }); }
  await page.fill('#ticket-form-field-requester-name', 'SMOKE Left Behind'); await page.fill('#ticket-form-field-requester-email', 'left-behind@customer.invalid');
  await page.check('#ticket-form-for-me');
  ok(await vis() === 'false,false,false', `${width}: back to Me: both hidden again`);
  await page.check('#ticket-form-for-member'); await page.check('#ticket-form-for-backlog');
  ok(await vis() === 'false,false,false' && await page.isVisible('#ticket-form-for-backlog-hint'), `${width}: Backlog: nothing more to fill in`);
  { const me = await page.locator('label[for=ticket-form-for-me]').boundingBox(), bl = await page.locator('label[for=ticket-form-for-backlog]').boundingBox(), ot = await page.locator('label[for=ticket-form-for-member]').boundingBox();
    ok(bl.y >= me.y + me.height && ot.y >= bl.y + bl.height && bl.x + bl.width <= width, `${width}: Backlog sits right below Me, above Someone else here, inside the screen`); }
  if (process.env.SHOTS) { await page.screenshot({ path: `${process.env.SHOTS}/who-backlog-${width}.png` }); }
  await page.check('#ticket-form-for-me');
  await page.fill('#ticket-form-field-subject', `SMOKE who is it for ${width}`); await page.fill('#ticket-form-field-body', 'For me, after typing a customer.');
  await Promise.all([page.waitForURL(/\/tickets\/\d+/), page.click('#ticket-form button[type=submit]')]);
  const filed = await (await page.request.get(page.url(), { headers: { Accept: 'application/json' } })).json();
  ok((filed.data?.requester?.display_name ?? '') !== 'SMOKE Left Behind' && !JSON.stringify(filed.data?.requester ?? {}).includes('left-behind'), `${width}: the ticket is mine: the hidden name and email were not sent`);
  await page.goto(B + '/tickets/new?on_behalf_of=26');
  ok(await vis() === 'true,false,false', `${width}: opened for a named person: the picker shows from the start`);
  await page.close();
}
const p = await browser.newPage(); await p.goto(handoff(26)); await p.goto(B + '/tickets/new');
ok(await p.locator('#ticket-form-for-member, #ticket-form-field-requester-email').count() === 0 && await p.isVisible('#ticket-form-for-me') && await p.isVisible('#ticket-form-for-backlog'), 'a requester sees Me and Backlog, no one else');
await p.check('#ticket-form-for-backlog'); await p.fill('#ticket-form-field-subject', 'SMOKE backlog from the browser'); await p.fill('#ticket-form-field-body', 'For the sprint.');
await Promise.all([p.waitForURL(/\/tickets\/\d+/), p.click('#ticket-form button[type=submit]')]);
ok(await p.isVisible('#ticket-head-backlog'), 'filed from the form with Backlog chosen: the ticket shows the Backlog badge');
ok(errors.length === 0, 'no script errors' + (errors.length ? ': ' + errors[0] : ''));
await browser.close();
console.log(failed ? `${failed} FAILED (${passed} passed)` : `all ${passed} passed`); process.exit(failed ? 1 : 0);
