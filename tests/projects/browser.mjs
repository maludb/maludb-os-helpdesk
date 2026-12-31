// Projects in a headless browser (tests/projects/run.sh), after flow.php has run: support files a ticket for the backlog, makes the backlog item from it, writes the story and
// the build prompt and submits it at 1280 px; a lead sends it back from Approvals, then approves it on the item — on a phone at 375 px. Signs in through hand-off URLs signed like the kernel's.
import { chromium } from '/var/www/web/node_modules/playwright/index.mjs';
import { execSync } from 'node:child_process';
const B = 'http://127.0.0.1:8291', SHOTS = process.env.SHOTS || '';
const handoff = (m) => execSync(`php bin/dev_handoff.php ${m}`).toString().trim();
let failed = 0, passed = 0; const ok = (c, n) => { c ? passed++ : failed++; console.log((c ? '  ok   ' : '  FAIL ') + n); };
const browser = await chromium.launch(); const errors = [];
const fits = async (p) => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
const shot = async (p, name) => { if (SHOTS) { await p.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: true }); } };
const PROMPT = 'SMOKE In Cidery, on Purchase orders > Receive, add a required Lot number field and refuse an empty one.';

// ---- support, on a desktop
const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
page.on('pageerror', e => errors.push(e.message)); page.on('dialog', d => d.accept());
await page.goto(handoff(27));
await page.goto(B + '/');
const captions = await page.locator('.nxl-navbar .nxl-caption label').allTextContents();
ok(captions.indexOf('Projects') === captions.indexOf('Work') + 1 && captions.indexOf('Settings') === captions.indexOf('Projects') + 1, 'the menu sections read Help, Work, Projects, Settings: ' + captions.join(', '));
await page.goto(B + '/tickets/new');
await page.check('#ticket-form-for-backlog'); await page.fill('#ticket-form-field-subject', 'SMOKE browser: the lot number is not asked'); await page.fill('#ticket-form-field-body', 'Seen in the pilot on PO 7.');
await Promise.all([page.waitForURL(/\/tickets\/\d+/), page.click('#ticket-form button[type=submit]')]);
ok(await page.isVisible('#ticket-head-backlog') && await page.isVisible('#ticket-backlog-create-btn'), 'a ticket filed for the backlog shows Create backlog item');
await Promise.all([page.waitForURL(/\/projects\/backlog\/new\?ticket=\d+/), page.click('#ticket-backlog-create-btn')]);
ok(await page.inputValue('#backlog-item-form-field-title') === 'SMOKE browser: the lot number is not asked' && (await page.inputValue('#backlog-item-form-field-description')).includes('Seen in the pilot') && (await page.textContent('#backlog-item-form-ticket')).includes('SMOKE browser'),
  'the new backlog item opens with the ticket\'s subject, its words and its number');
{ const a = await page.locator('#backlog-item-form-what').boundingBox(), b = await page.locator('#backlog-item-form-plan').boundingBox();
  ok(Math.abs(a.y - b.y) < 2 && b.x >= a.x + a.width && Math.abs(a.height - b.height) < 2, 'the item and its planning sit side by side, the same height'); }
await page.selectOption('#backlog-item-form-field-kind', 'defect');
await Promise.all([page.waitForURL(/\/projects\/backlog\/\d+(\?|$)/), page.click('#backlog-item-form-save-btn')]);
const itemUrl = page.url().split('?')[0];
ok((await page.textContent('#backlog-item-state')).trim() === 'Draft' && await page.isVisible('#backlog-item-prompt-empty') && await page.isVisible('#backlog-item-submit-needs') && await page.locator('#backlog-item-submit-btn').count() === 0, 'saved as a draft: no build prompt yet, nothing to submit');
ok((await page.textContent('#backlog-item-step-draft')).includes('1. Write the artifacts') && await page.locator('#backlog-item-step-draft.bg-primary').count() === 1, 'the steps strip marks step 1');
await page.selectOption('#backlog-artifact-add-field-kind', 'story'); await page.fill('#backlog-artifact-add-field-title', 'The clerk records the lot');
await page.fill('#backlog-artifact-add-field-body', 'As a receiving clerk I want to record the lot number.');
await Promise.all([page.waitForURL(/notice=artifact/), page.click('#backlog-artifact-add-btn')]);
ok(await page.locator('#backlog-item-artifacts .card:has-text("As a receiving clerk")').count() === 1 && (await page.locator('#backlog-item-artifacts .badge:has-text("User story")').count()) === 1, 'the user story is added and shown with its kind');
await page.fill('#backlog-item-prompt-field-body', PROMPT);
await Promise.all([page.waitForURL(/notice=artifact/), page.click('#backlog-item-prompt-save-btn')]);
ok((await page.textContent('#backlog-item-prompt pre')).trim() === PROMPT && await page.isVisible('#backlog-item-submit-btn'), 'the build prompt is saved; Submit for approval appears');
await shot(page, 'item-draft-1280');
await page.fill('#backlog-item-submit-note', 'Please look.');
await Promise.all([page.waitForURL(/notice=submitted/), page.click('#backlog-item-submit-btn')]);
ok((await page.textContent('#backlog-item-state')).trim() === 'Awaiting approval' && await page.locator('#backlog-artifact-add-form, #backlog-item-prompt-edit, #backlog-item-edit-btn').count() === 0 && await page.isVisible('#backlog-item-prompt-waiting'),
  'submitted: Awaiting approval, and nothing left to change');
ok(await page.locator('#backlog-item-approve-btn').count() === 0 && (await page.textContent('#backlog-item-send-back-btn')).includes('Take it back'), 'support sees Take it back, not Approve');
await page.goto(B + '/projects/backlog/');
ok(await page.locator('#backlog-list .card-body > div:has-text("SMOKE browser")').count() === 1 && await fits(page), 'the backlog lists it');
await shot(page, 'backlog-1280');
await page.close();

// ---- the lead, on a phone
const phone = await browser.newPage({ viewport: { width: 375, height: 800 } });
phone.on('pageerror', e => errors.push(e.message)); phone.on('dialog', d => d.accept());
await phone.goto(handoff(28));
await phone.goto(B + '/projects/approvals');
const card = phone.locator('[id^=project-approval-]:has-text("SMOKE browser")').first();
ok(await card.count() === 1 && (await card.locator('pre').textContent()).trim() === PROMPT && await fits(phone), 'on a phone the lead sees the item in Approvals with its build prompt, inside the screen');
await shot(phone, 'approvals-375');
await card.locator('textarea').fill('Say which roles may leave it empty.');
await Promise.all([phone.waitForURL(/\/projects\/approvals\?notice=sent_back/), card.locator('button:has-text("Send it back")').click()]);
ok(await phone.locator('[id^=project-approval-]:has-text("SMOKE browser")').count() === 0 && (await phone.textContent('#project-approvals-recent')).includes('Say which roles may leave it empty.'), 'sent back from Approvals: gone from the waiting list, under Decided lately with the reason');
await phone.goto(itemUrl);
ok((await phone.textContent('#backlog-item-state')).trim() === 'Draft' && (await phone.textContent('#backlog-item-decisions')).includes('sent it back'), 'the item is a draft again and its record says who sent it back');
await phone.click('#backlog-item-prompt-edit summary'); await phone.fill('#backlog-item-prompt-field-body', PROMPT + ' Nobody may leave it empty.');
await Promise.all([phone.waitForURL(/notice=artifact/), phone.click('#backlog-item-prompt-save-btn')]);
await Promise.all([phone.waitForURL(/notice=submitted/), phone.click('#backlog-item-submit-btn')]);
ok(await phone.isVisible('#backlog-item-approve-btn') && await fits(phone), 'the lead changes the prompt, submits, and has Approve the build prompt');
await shot(phone, 'item-waiting-375');
await Promise.all([phone.waitForURL(/notice=approved/), phone.click('#backlog-item-approve-btn')]);
ok((await phone.textContent('#backlog-item-state')).trim() === 'Approved' && await phone.isVisible('#backlog-item-prompt-approved') && (await phone.textContent('#backlog-item-prompt pre')).includes('Nobody may leave it empty.') && await phone.locator('#backlog-item-prompt-edit').count() === 0,
  'approved: the item says Approved, shows the prompt that was approved, and offers no way to change it');
ok(await phone.locator('#backlog-item-step-approved.bg-primary').count() === 1 && (await phone.textContent('#backlog-item-decisions')).includes('approved the build prompt') && await fits(phone), 'the steps strip is on Approved and the record has the approval');
await shot(phone, 'item-approved-375');
await phone.goto(B + '/projects/sprints/');
await phone.fill('#sprint-add-field-name', 'SMOKE browser sprint'); await phone.fill('#sprint-add-field-starts', '2027-03-01'); await phone.fill('#sprint-add-field-ends', '2027-03-12');
await Promise.all([phone.waitForURL(/notice=saved/), phone.click('#sprint-add-btn')]);
ok(await phone.locator('#sprints-list [id^=sprint-]:has-text("SMOKE browser sprint")').count() >= 1 && await fits(phone), 'the lead adds a sprint on the phone');
await phone.goto(itemUrl);
await phone.selectOption('#backlog-item-plan-sprint', { label: 'SMOKE browser sprint' });
await Promise.all([phone.waitForURL(/notice=saved/), phone.click('#backlog-item-plan-btn')]);
ok((await phone.textContent('#backlog-item-sprint')).trim() === 'SMOKE browser sprint' && (await phone.textContent('#backlog-item-state')).trim() === 'Approved', 'an approved item is planned into the sprint and stays approved');
// ---- the lead builds the tree on the phone: a project, a module, a business process
await phone.goto(B + '/projects/structure/');
await phone.fill('#project-add-field-name', 'SMOKE browser project');
await Promise.all([phone.waitForURL(/notice=saved/), phone.click('#project-add-btn')]);
const nodeOf = (name) => phone.locator(`details.tree-node:has(> summary .tree-name:text-is("${name}"))`).first();
const proj = nodeOf('SMOKE browser project');
ok(await proj.count() === 1, 'the lead adds a project: a node of the tree');
await proj.locator('> summary [data-tree-reveal$="-module-form"]').click();
await proj.locator('input[placeholder^="A module"]').fill('SMOKE browser module');
await proj.locator('button:has-text("Add module")').click();
await phone.waitForSelector('.tree-name:text-is("SMOKE browser module")');
const mod = nodeOf('SMOKE browser module');
ok(await mod.count() === 1 && (await mod.textContent()).includes('No business processes yet.'), 'the + on the project shows the form: a module under it');
await mod.locator('> summary [data-tree-reveal$="-process-form"]').click();
await mod.locator('input[placeholder^="A business process"]').fill('SMOKE browser process');
await mod.locator('button:has-text("Add business process")').click();
await phone.waitForSelector('.tree-name:text-is("SMOKE browser process")');
ok(await phone.locator('.tree-name:text-is("SMOKE browser process")').isVisible() && await fits(phone), 'the + on the module: a business process under it — all inside the phone\'s screen');
// the tree opens and closes, and remembers
await nodeOf('SMOKE browser module').locator('> summary .tree-chevron').click();
ok(!(await phone.locator('.tree-name:text-is("SMOKE browser process")').isVisible()), 'closing the module hides its processes');
await phone.reload();
ok(!(await phone.locator('.tree-name:text-is("SMOKE browser process")').isVisible()) && await phone.locator('.tree-name:text-is("SMOKE browser module")').isVisible(), 'and it is still closed after the page is loaded again');
await phone.click('#project-structure-close-all');
ok(!(await phone.locator('.tree-name:text-is("SMOKE browser module")').isVisible()), 'Close all leaves only the projects');
await phone.click('#project-structure-open-all');
ok(await phone.locator('.tree-name:text-is("SMOKE browser process")').isVisible(), 'Open all shows everything');
await phone.click('#project-structure-close-all');
await phone.fill('#project-structure-find', 'browser proc');
ok(await phone.locator('.tree-name:text-is("SMOKE browser process")').isVisible() && await phone.locator('#project-structure-tree > .tree-node:visible').count() === 1, 'Find opens the way to what matches and hides the other projects');
await phone.fill('#project-structure-find', 'zzz no such');
ok(await phone.locator('#project-structure-none').isVisible(), 'and says so when nothing matches');
await phone.fill('#project-structure-find', '');
await phone.click('#project-structure-open-all');
await shot(phone, 'structure-375');
// ---- the dashboard of the business process
await Promise.all([phone.waitForURL(/\/projects\/processes\/\d+/), phone.click('.tree-name:text-is("SMOKE browser process")')]);
await phone.waitForSelector('#business-process-name');
ok((await phone.textContent('#business-process-name')).trim() === 'SMOKE browser process' && (await phone.textContent('#business-process-path')).includes('SMOKE browser module') && await phone.locator('#business-process-description-empty').count() === 1,
    'a process\'s name opens its dashboard: its project and module, and no description yet');
await phone.fill('#business-process-field-description', 'How the cellar keeps what it needs.');
await Promise.all([phone.waitForURL(/notice=saved/), phone.click('#business-process-describe-btn')]);
await phone.waitForSelector('#business-process-description-words');
ok((await phone.textContent('#business-process-description-words')).includes('How the cellar keeps') && (await phone.textContent('#business-process-history')).includes('Description written'), 'the lead writes its description; the history says so');
await phone.fill('#business-process-child-field-name', 'SMOKE browser step');
await phone.click('#business-process-child-add-btn');
await phone.waitForSelector('[id^=business-process-child-]:has-text("SMOKE browser step")');
ok(await fits(phone), 'a process is added under it from the dashboard — all inside the phone\'s screen');
await shot(phone, 'process-375');
const wide = await browser.newPage({ viewport: { width: 1280, height: 900 } }); await wide.goto(handoff(28)); await wide.goto(phone.url().split('?')[0]);
ok(await wide.locator('#business-process-tiles .card').count() === 6 && await wide.locator('#business-process-history').isVisible(), 'at 1280: six tiles (documents among them, db/028) and the history beside the tickets');
{ const ys = await wide.locator('#business-process-tiles .card').evaluateAll(els => els.map(e => Math.round(e.getBoundingClientRect().y)));
  ok(new Set(ys).size === 1 && await fits(wide), 'the six tiles sit in one row'); }

// ---- stakeholder questions (db/026): a lead asks from the dashboard with one field and lands back on it; answers on a phone; the lists
const dash = wide.url().split('?')[0];
await Promise.all([wide.waitForURL(/\/projects\/questions\/new\?process=\d+/), wide.click('#business-process-question-ask')]);
ok(await wide.locator('#stakeholder-question-form-more[open]').count() === 1 && (await wide.inputValue('#stakeholder-question-form-field-process')) !== '', 'Ask on the dashboard opens the form with the process chosen');
await wide.fill('#stakeholder-question-form-field-question', 'SMOKE browser: what is dunnage, and where does it go?');
await Promise.all([wide.waitForURL(u => u.toString().split('?')[0] === dash), wide.click('#stakeholder-question-form-save-btn')]);
ok((await wide.textContent('#business-process-tile-questions-n')).trim() === '1' && await wide.locator('#business-process-questions [id^=business-process-question-]:has-text("SMOKE browser: what is dunnage")').count() === 1,
  'one field, and the lead is back on the dashboard: 1 open question, listed');
await shot(wide, 'process-questions-1280');
await wide.goto(B + '/projects/questions/');
ok(await wide.locator('#stakeholder-questions-tab-open.active').count() === 1 && await wide.locator('#stakeholder-questions-list :text("SMOKE browser: what is dunnage")').count() === 1 && await fits(wide), 'the list opens on Open and holds it');
await shot(wide, 'questions-1280');
await phone.goto(B + '/projects/questions/');
await Promise.all([phone.waitForURL(/\/projects\/questions\/\d+/), phone.click('#stakeholder-questions-list a:has-text("SMOKE browser: what is dunnage")')]);
ok(await phone.isVisible('#stakeholder-question-answer-btn') && await fits(phone), 'on a phone: the question with Answer it, inside the screen');
await phone.fill('#stakeholder-question-field-answer', 'SMOKE Packing material that protects the load. It is an expense, not inventory.');
await phone.check('#stakeholder-question-field-settles');
await Promise.all([phone.waitForURL(/notice=answered/), phone.click('#stakeholder-question-answer-btn')]);
ok((await phone.textContent('#stakeholder-question-state')).trim() === 'Answered' && (await phone.textContent('#stakeholder-question-answer-words')).includes('Packing material') && await phone.isVisible('#stakeholder-question-reopen-btn') && await fits(phone),
  'answered: the answer stands above the thread, with Ask again');
await shot(phone, 'question-375');
await wide.goto(B + '/projects/questions/?state=answered');
ok(await wide.locator('#stakeholder-questions-list [id$=-answer]:has-text("Packing material")').count() === 1 && (await wide.textContent('#stakeholder-questions-count-open')).trim() !== '', 'Answered lists it with the start of its answer');
await wide.selectOption('#stakeholder-questions-filter-process', 'none');
await wide.waitForURL(/process=none/);
ok(await wide.locator('#stakeholder-questions-list :text("SMOKE browser: what is dunnage")').count() === 0, 'the process filter narrows the list without a button');
await shot(wide, 'process-1280');
await wide.goto(B + '/projects/structure/'); await wide.click('#project-structure-open-all');
ok(await wide.locator('.tree-name:text-is("SMOKE browser step")').isVisible(), 'back in the tree the new step sits under its process');
await shot(wide, 'structure-1280');
await wide.close();
await phone.close();

// ---- a requester has no Projects
const p = await browser.newPage(); await p.goto(handoff(26)); await p.goto(B + '/');
ok(!(await p.locator('.nxl-navbar .nxl-caption label').allTextContents()).includes('Projects'), 'a requester\'s menu has no Projects section');
ok(errors.length === 0, 'no script errors' + (errors.length ? ': ' + errors[0] : ''));
await browser.close();
console.log(failed ? `${failed} FAILED (${passed} passed)` : `all ${passed} passed`); process.exit(failed ? 1 : 0);
