<?php
/**
 * Proof — test cases and business processes (db/019, db/020; docs/build-specs/test-cases.md, slice 1): the list Leads keep, drafts any member writes and only they and
 * a Lead see, steps and their order, ready and its versions, retire, the choosers on a ticket, the tickets of a test case, and what each role is refused.
 * The cast: the owner (1, admin), Priya (26, requester), Marco (27, support), Lena (28, lead), Ext (31, an invited external).
 */
require dirname(__DIR__) . '/phase3/slice3/lib.php';
$W = world();
$priya = as_member(26); $marco = as_member(27); $lena = as_member(28); $owner = as_member(1); $ext = as_member(31);
$tc = static fn (int $id): array => q('SELECT * FROM test_cases WHERE id = :id', ['id' => $id])[0];
$steps = static fn (int $id): array => array_column(q('SELECT position, action FROM test_case_steps WHERE test_case_id = :id ORDER BY position', ['id' => $id]), 'action', 'position');
$url = 'http://127.0.0.1:9000/purchase-orders/view.php?id=7';
$src = ['source_app' => 'cidery', 'source_url' => $url, 'source_title' => 'PO 7'];

echo "1. the list of business processes is the Leads'\n";
ok(page($priya, '/settings/processes/')['code'] === 403 && page($marco, '/settings/processes/')['code'] === 403, 'a requester and support staff may not open the list');
[$c, $b] = act($priya, '/settings/processes/save.php', ['name' => 'SMOKE mine']);
ok($c === 403, 'nor add to it: 403');
$since = last_activity_id();
[$c, $b] = act($lena, '/settings/processes/save.php', ['name' => '  SMOKE Purchase   to pay ']);
$p2p = (int) ($b['record_id'] ?? 0);
ok($c === 200 && $p2p > 0 && one('SELECT name FROM business_processes WHERE id = :id', ['id' => $p2p]) === 'SMOKE Purchase to pay', 'Lena, a lead, adds "SMOKE Purchase to pay" (the spaces tidied)');
ok(count(activity('business_process.save', $since)) === 1, 'business_process.save logged');
[$c, $b] = act($lena, '/settings/processes/save.php', ['name' => 'SMOKE Receiving', 'parent' => $p2p]);
$recv = (int) ($b['record_id'] ?? 0);
ok($c === 200 && (int) one('SELECT parent_id FROM business_processes WHERE id = :id', ['id' => $recv]) === $p2p, 'and "SMOKE Receiving" under it');
[$c, $b] = act($lena, '/settings/processes/save.php', ['name' => 'SMOKE Too deep', 'parent' => $recv]);
$deep = (int) ($b['record_id'] ?? 0);
ok($c === 200 && (int) one('SELECT parent_id FROM business_processes WHERE id = :id', ['id' => $deep]) === $recv, 'a third level is accepted (db/024: any depth)');
act($lena, '/settings/processes/archive.php', ['business_process' => $deep]);
[$c, $b] = act($lena, '/settings/processes/save.php', ['name' => 'smoke purchase to pay']);
ok($c === 422 && str_contains(msg($b), 'already a process called'), 'the same name again (any capitals): 422');
[$c, $b] = act($lena, '/settings/processes/save.php', ['business_process' => $p2p, 'parent' => $recv]);
ok($c === 422 && str_contains(msg($b), 'is under this process'), 'a process cannot be put under one that is under it');
[$c, $b] = act($lena, '/settings/processes/save.php', ['name' => 'SMOKE Order to cash']);
$o2c = (int) ($b['record_id'] ?? 0);
[$c, $b] = act($lena, '/settings/processes/save.php', ['business_process' => $o2c, 'name' => 'SMOKE Order to cash (sales)']);
ok($c === 200 && one('SELECT name FROM business_processes WHERE id = :id', ['id' => $o2c]) === 'SMOKE Order to cash (sales)', 'a rename');
$r = page($lena, '/settings/processes/');
ok($r['code'] === 200 && str_contains($r['body'], 'SMOKE Receiving') && str_contains($r['body'], 'id="business-process-' . $recv . '"') && page($owner, '/settings/processes/')['code'] === 200, 'the page lists them, for the lead and the admin');

echo "2. any member writes a draft\n";
$since = last_activity_id();
[$c, $b] = act($priya, '/tests/save.php', ['title' => ' SMOKE Receiving a PO   creates a lot ', 'business_process' => $recv, 'objective' => 'Stock goes up.', 'preconditions' => 'An approved PO.'] + $src);
$t1 = (int) ($b['record_id'] ?? 0);
$row = $t1 > 0 ? $tc($t1) : [];
ok($c === 200 && $t1 > 0 && preg_match('/^TC-\d{4}$/', (string) ($b['number'] ?? '')) && ($b['location'] ?? '') === '/tests/' . $t1 . '?notice=saved', "test_case_create: 200, {$b['number']}, lands on it");
ok(($row['state'] ?? '') === 'draft' && (int) $row['owner_member_id'] === 26 && (int) $row['version'] === 1 && $row['title'] === 'SMOKE Receiving a PO creates a lot', 'a draft, hers, version 1, the title tidied');
ok($row['source_app'] === 'cidery' && $row['source_path'] === '/purchase-orders/view.php?id=7' && $row['source_title'] === 'PO 7' && (int) $row['business_process_id'] === $recv, 'it keeps the module, the screen and the business process');
$log = activity('test_case.create', $since);
ok(count($log) === 1 && json_decode((string) $log[0]['after'], true)['module'] === 'cidery' && !str_contains((string) $log[0]['after'], 'Stock goes up'), 'test_case.create logged, without the words of the objective');
[$c, $b] = act($priya, '/tests/save.php', ['title' => 'SMOKE The whole of Cidery signs in', 'module' => 'cidery']);
$t2 = (int) ($b['record_id'] ?? 0);
ok($c === 200 && $tc($t2)['source_app'] === 'cidery' && $tc($t2)['source_path'] === null, 'a module alone, with no screen');
[$c, $b] = act($priya, '/tests/save.php', ['title' => 'SMOKE no module yet']);
$t3 = (int) ($b['record_id'] ?? 0);
ok($c === 200 && $tc($t3)['source_app'] === null, 'or no module at all');
foreach (['no title' => [['title' => '  '], 'title'], 'a bad module key' => [['title' => 'x', 'module' => 'Bad!'], 'module'], 'a screen on another domain' => [['title' => 'x', 'source_app' => 'cidery', 'source_url' => 'http://evil.example/x'], 'source_url'],
          'a process that is not in the list' => [['title' => 'x', 'business_process' => 999999], 'business_process'], 'an objective of 4,001 characters' => [['title' => 'x', 'objective' => str_repeat('y', 4001)], 'objective']] as $what => [$form, $field]) {
    [$c, $b] = act($priya, '/tests/save.php', $form);
    ok($c === 422 && isset(fields($b)[$field]), "$what: 422 on $field");
}

echo "3. a draft is its owner's and the leads'\n";
ok(page($marco, '/tests/' . $t1)['code'] === 404 && page($ext, '/tests/' . $t1)['code'] === 404, 'support staff and the external do not see her draft: not found');
ok(page($lena, '/tests/' . $t1)['code'] === 200 && page($priya, '/tests/' . $t1)['code'] === 200, 'she and the lead do');
[$c, $b] = screen($marco, '/tests/');
ok($c === 200 && ($b['test_cases'] ?? null) === [], 'his list has none of them');
[$c, $b] = screen($priya, '/tests/');
ok(count($b['test_cases'] ?? []) === 3, 'hers has the three');
[$c, $b] = act($marco, '/tests/step.php', ['test_case' => $t1, 'action' => 'SMOKE not mine']);
ok($c === 404, 'he cannot add a step to it: not found');
[$c, $b] = act($marco, '/tests/save.php', ['test_case' => $t1, 'title' => 'SMOKE taken']);
ok($c === 404 && $tc($t1)['title'] === 'SMOKE Receiving a PO creates a lot', 'nor change it');

echo "4. the steps\n";
foreach ([['Open PO 7 and press Receive', 'The receive form opens'], ['Enter 10 and save', 'A lot is created'], ['Open Stock', 'Stock is up by 10']] as [$a, $e]) {
    [$c, $b] = act($priya, '/tests/step.php', ['test_case' => $t1, 'action' => 'SMOKE ' . $a, 'expected' => $e]);
}
ok($c === 200 && ($b['position'] ?? 0) === 3 && $steps($t1) === [1 => 'SMOKE Open PO 7 and press Receive', 2 => 'SMOKE Enter 10 and save', 3 => 'SMOKE Open Stock'], 'three steps, numbered 1 to 3 in the order added');
$ids = array_column(q('SELECT id, position FROM test_case_steps WHERE test_case_id = :t ORDER BY position', ['t' => $t1]), 'id', 'position');
[$c, $b] = act($priya, '/tests/step.php', ['test_case' => $t1, 'step' => $ids[2], 'action' => 'SMOKE Enter 12 and save', 'expected' => '']);
ok($c === 200 && $steps($t1)[2] === 'SMOKE Enter 12 and save' && one('SELECT expected FROM test_case_steps WHERE id = :s', ['s' => $ids[2]]) === null, 'step 2 changed, its "should happen" emptied');
[$c, $b] = act($priya, '/tests/step-move.php', ['test_case' => $t1, 'step' => $ids[3], 'direction' => 'up']);
ok($c === 200 && array_values($steps($t1)) === ['SMOKE Open PO 7 and press Receive', 'SMOKE Open Stock', 'SMOKE Enter 12 and save'], 'step 3 moved up: it is step 2 now');
[$c, $b] = act($priya, '/tests/step-move.php', ['test_case' => $t1, 'step' => $ids[1], 'direction' => 'up']);
ok($c === 200 && str_contains((string) ($b['did'] ?? ''), 'already at the top') && $steps($t1)[1] === 'SMOKE Open PO 7 and press Receive', 'the first step moved up: said to be at the top already, nothing changed');
[$c, $b] = act($priya, '/tests/step-remove.php', ['test_case' => $t1, 'step' => $ids[1]]);
ok($c === 200 && $steps($t1) === [1 => 'SMOKE Open Stock', 2 => 'SMOKE Enter 12 and save'], 'step 1 removed: the others move up to 1 and 2');
[$c, $b] = act($priya, '/tests/step-move.php', ['test_case' => $t1, 'step' => $ids[3], 'direction' => 'down']);
ok($steps($t1) === [1 => 'SMOKE Enter 12 and save', 2 => 'SMOKE Open Stock'], 'and moved back down');
[$c, $b] = act($priya, '/tests/step.php', ['test_case' => $t2, 'step' => $ids[2], 'action' => 'SMOKE wrong case']);
ok($c === 422 && str_contains(msg($b), 'not in this test case'), 'a step of another test case: 422');
[$c, $b] = act($priya, '/tests/step.php', ['test_case' => $t1, 'action' => '  ']);
ok($c === 422 && isset(fields($b)['action']), 'a step with nothing to do: 422');
ok((int) $tc($t1)['version'] === 1, 'a draft stays version 1 through all of it');
$r = page($priya, '/tests/' . $t1);
ok($r['code'] === 200 && str_contains($r['body'], 'SMOKE Enter 12 and save') && str_contains($r['body'], 'id="test-step-add-form"') && str_contains($r['body'], 'id="test-case-module">Cidery<') && str_contains($r['body'], 'SMOKE Purchase to pay › SMOKE Receiving')
    && !str_contains($r['body'], 'id="test-case-ready-btn"'), 'her page: the steps, the add form, the module, the process with its parent — and no Make it ready');

echo "5. ready, and its versions\n";
[$c, $b] = act($priya, '/tests/ready.php', ['test_case' => $t1]);
ok($c === 403 && $tc($t1)['state'] === 'draft', 'the owner cannot make her own draft ready: 403');
[$c, $b] = act($lena, '/tests/ready.php', ['test_case' => $t2]);
ok($c === 422 && str_contains(msg($b), 'at least one step'), 'the lead, on a draft with no steps: 422 in words');
$since = last_activity_id();
[$c, $b] = act($lena, '/tests/ready.php', ['test_case' => $t1]);
ok($c === 200 && $tc($t1)['state'] === 'ready' && (int) $tc($t1)['ready_by'] === 28 && count(activity('test_case.ready', $since)) === 1, 'the lead makes it ready; logged');
[$c, $b] = act($lena, '/tests/ready.php', ['test_case' => $t1]);
ok($c === 422, 'ready twice: 422');
ok(page($marco, '/tests/' . $t1)['code'] === 200 && page($ext, '/tests/' . $t1)['code'] === 200, 'now everyone sees it');
[$c, $b] = act($priya, '/tests/step.php', ['test_case' => $t1, 'action' => 'SMOKE one more']);
ok($c === 403 && str_contains(msg($b), 'changed by a lead'), 'its owner can no longer change a ready test case: 403 in words');
[$c, $b] = act($lena, '/tests/step.php', ['test_case' => $t1, 'action' => 'SMOKE Check the ledger', 'expected' => 'A draft bill exists']);
ok($c === 200 && (int) $tc($t1)['version'] === 2 && ($b['version'] ?? 0) === 2 && count($steps($t1)) === 3, 'the lead adds a step: version 2');
[$c, $b] = act($lena, '/tests/save.php', ['test_case' => $t1, 'objective' => 'Stock and the ledger agree.']);
ok($c === 200 && (int) $tc($t1)['version'] === 2 && $tc($t1)['objective'] === 'Stock and the ledger agree.' && $tc($t1)['source_app'] === 'cidery' && $tc($t1)['title'] === 'SMOKE Receiving a PO creates a lot', 'changing the objective alone: the version, the module and the title stay');

echo "6. a ticket points at a test case\n";
[$c, $b] = act($priya, '/tickets/save.php', ['subject' => 'SMOKE receiving fails at step 2', 'body' => 'No lot was created.', 'test_case' => $t1]);
$k1 = (int) ($b['record_id'] ?? 0);
$row = $k1 > 0 ? ticket_row($k1) : [];
ok($c === 200 && (int) ($row['test_case_id'] ?? 0) === $t1 && (int) ($row['business_process_id'] ?? 0) === $recv, 'filed with the test case: the ticket takes its business process too');
[$c, $b] = act($priya, '/tickets/save.php', ['subject' => 'SMOKE with its own process', 'body' => 'x', 'test_case' => $t1, 'business_process' => $o2c]);
$k2 = (int) ($b['record_id'] ?? 0);
ok($c === 200 && (int) ticket_row($k2)['business_process_id'] === $o2c, 'a business process chosen on the ticket wins');
[$c, $b] = act($priya, '/tickets/save.php', ['subject' => 'SMOKE only a process', 'body' => 'x', 'business_process' => $p2p]);
$k3 = (int) ($b['record_id'] ?? 0);
ok($c === 200 && ticket_row($k3)['test_case_id'] === null && (int) ticket_row($k3)['business_process_id'] === $p2p, 'or a business process alone');
[$c, $b] = act($priya, '/tickets/save.php', ['subject' => 'SMOKE process left empty on the form', 'body' => 'x', 'test_case' => $t1, 'business_process' => '']);
ok($c === 200 && (int) ticket_row((int) $b['record_id'])['business_process_id'] === $recv, 'the process left empty on the form: the test case\'s is taken');
$count = (int) one('SELECT count(*) FROM tickets');
[$c, $b] = act($priya, '/tickets/save.php', ['subject' => 'SMOKE a draft', 'body' => 'x', 'test_case' => $t2]);
ok($c === 422 && isset(fields($b)['test_case']), 'a draft cannot be chosen on a ticket: 422');
[$c, $b] = act($priya, '/tickets/save.php', ['subject' => 'SMOKE words', 'body' => 'x', 'test_case' => 'TC free text']);
ok($c === 422 && (int) one('SELECT count(*) FROM tickets') === $count, 'typed words are refused: the test case is chosen from the list');
$r = page($priya, '/tickets/' . $k1);
ok(str_contains($r['body'], 'id="ticket-context-test-case"') && str_contains($r['body'], 'href="/tests/' . $t1) && str_contains($r['body'], 'SMOKE Purchase to pay › SMOKE Receiving'), 'the ticket names the test case, linked, and the business process');
[$c, $b] = screen($priya, '/tickets/' . $k1);
ok(($b['ticket']['test_case']['test_case_id'] ?? 0) === $t1 && ($b['ticket']['business_process']['business_process_id'] ?? 0) === $recv, 'and in JSON');
[$c, $b] = screen($priya, '/tests/' . $t1);
ok(count($b['tickets'] ?? []) === 3 && ($b['may']['file_ticket'] ?? false) === true && count($b['steps'] ?? []) === 3, 'the test case lists her three tickets, its three steps, and offers a ticket');
[$c, $b] = screen($ext, '/tests/' . $t1);
ok($c === 200 && ($b['tickets'] ?? null) === [], 'the external sees the test case and none of the tickets he may not see');
$r = page($priya, '/tickets/new?test_case=' . $t1);
ok($r['code'] === 200 && str_contains($r['body'], 'name="test_case" id="ticket-form-field-test-case" value="' . $t1 . '"') && str_contains($r['body'], 'id="ticket-form-context-module">Cidery<') && str_contains($r['body'], 'name="business_process" id="ticket-form-field-business-process" value="' . $recv . '"'), '"File a ticket about it": the form opens with the test case, its module and screen, and its process');
act($owner, '/settings/queues/member.php', ['queue' => general_queue(), 'member' => 27]);
$since = last_activity_id();
[$c, $b] = act($marco, '/tickets/save.php', ['ticket' => $k3, 'test_case' => $t1, 'business_process' => '']);
$log = activity('ticket.update', $since);
ok($c === 200 && (int) ticket_row($k3)['test_case_id'] === $t1 && ticket_row($k3)['business_process_id'] === null && json_decode((string) $log[0]['after'], true) === ['test_case_id' => $t1, 'business_process_id' => null], 'ticket_update sets the test case and clears the process; logged');
$r = page($priya, '/pick/?source=test_case&q=receiving');
ok($r['code'] === 200 && str_contains($r['body'], 'SMOKE Receiving a PO creates a lot') && !str_contains($r['body'], 'SMOKE The whole of Cidery'), 'the chooser lists ready test cases only');
$r = page($priya, '/pick/?source=business_process&q=receiv');
ok($r['code'] === 200 && str_contains($r['body'], 'SMOKE Purchase to pay › SMOKE Receiving'), 'and the business processes, with their parent');

echo "7. the lists\n";
[$c, $b] = screen($lena, '/tests/?module=cidery');
ok(count($b['test_cases'] ?? []) === 2, 'the lead, by module: the two of Cidery');
[$c, $b] = screen($lena, '/tests/?process=' . $p2p);
ok(count($b['test_cases'] ?? []) === 1 && $b['test_cases'][0]['test_case_id'] === $t1, 'by a top-level process: the one under its part "Receiving"');
[$c, $b] = screen($lena, '/tests/?state=ready');
ok(count($b['test_cases'] ?? []) === 1, 'by state');
[$c, $b] = screen($lena, '/tests/?mine=yes');
ok(($b['test_cases'] ?? null) === [], 'hers: none, she wrote none');
[$c, $b] = screen($lena, '/tests/?q=whole');
ok(count($b['test_cases'] ?? []) === 1 && $b['test_cases'][0]['test_case_id'] === $t2, 'by words in the title');
[$c, $b] = screen($marco, '/tests/?' . http_build_query($src));
ok(count($b['test_cases'] ?? []) === 1 && ($b['source']['path'] ?? '') === '/purchase-orders/view.php?id=7', 'the test cases of one screen, as an application\'s menu asks');
$r = page($marco, '/tests/?' . http_build_query($src));
ok(str_contains($r['body'], 'id="test-cases-source-back"') && str_contains($r['body'], 'href="/tests/new?' . htmlspecialchars(http_build_query($src))), 'that page links back to the screen and its New test case carries the screen');
$r = page($priya, '/tests/new?' . http_build_query($src));
ok($r['code'] === 200 && str_contains($r['body'], 'id="test-case-form-module">Cidery<') && str_contains($r['body'], 'id="test-case-form-screen">PO 7<'), 'New test case from a screen: the module and the screen filled in');
$r = page($priya, '/tests/new?from_ticket=' . $k1);
ok($r['code'] === 200 && str_contains($r['body'], 'value="SMOKE receiving fails at step 2"') && str_contains($r['body'], 'name="business_process" id="test-case-form-field-process" value="' . $recv . '"'), 'New test case from a ticket: its subject and its business process filled in');
ok(page($priya, '/tests/' . $t1 . '/edit')['code'] === 403 && page($lena, '/tests/' . $t1 . '/edit')['code'] === 200 && page($priya, '/tests/' . $t2 . '/edit')['code'] === 200, 'the edit form: a ready one for the lead only, a draft for its owner');

echo "8. retired, and a process taken out of the list\n";
ok(act($priya, '/tests/retire.php', ['test_case' => $t2])[0] === 403, 'a member cannot retire: 403');
$since = last_activity_id();
[$c, $b] = act($lena, '/tests/retire.php', ['test_case' => $t1]);
ok($c === 200 && $tc($t1)['state'] === 'retired' && count(activity('test_case.retire', $since)) === 1, 'the lead retires it; logged');
[$c, $b] = act($lena, '/tests/step.php', ['test_case' => $t1, 'action' => 'SMOKE after']);
ok($c === 422 && str_contains(msg($b), 'retired'), 'a retired test case takes no more changes: 422');
[$c, $b] = act($priya, '/tickets/save.php', ['subject' => 'SMOKE retired', 'body' => 'x', 'test_case' => $t1]);
ok($c === 422, 'nor a new ticket');
[$c, $b] = act($marco, '/tickets/save.php', ['ticket' => $k1, 'test_case' => $t1, 'subject' => 'SMOKE receiving fails at step 2 (again)']);
ok($c === 200 && (int) ticket_row($k1)['test_case_id'] === $t1, 'the ticket that has it keeps it through a change');
[$c, $b] = screen($marco, '/tests/');
ok(($b['test_cases'] ?? null) === [] && count(screen($marco, '/tests/?state=all')[1]['test_cases'] ?? []) === 1, 'it leaves the list, and "All" still shows it');
[$c, $b] = act($lena, '/settings/processes/archive.php', ['business_process' => $p2p]);
ok($c === 200 && (int) one('SELECT count(*) FROM business_processes WHERE archived_at IS NOT NULL AND id IN (:a, :b)', ['a' => $p2p, 'b' => $recv]) === 2, 'archiving "Purchase to pay" archives "Receiving" with it');
ok((int) ticket_row($k1)['business_process_id'] === $recv && str_contains(page($priya, '/tickets/' . $k1)['body'], 'SMOKE Purchase to pay › SMOKE Receiving'), 'the ticket that names it keeps it');
[$c, $b] = act($priya, '/tickets/save.php', ['subject' => 'SMOKE archived process', 'body' => 'x', 'business_process' => $recv]);
ok($c === 422 && isset(fields($b)['business_process']), 'a new ticket cannot choose it: 422');
[$c, $b] = act($lena, '/settings/processes/archive.php', ['business_process' => $p2p]);
ok($c === 422, 'archiving twice: 422');
[$c, $b] = act($lena, '/settings/processes/archive.php', ['business_process' => $p2p, 'restore' => 'yes']);
ok($c === 200 && one('SELECT archived_at FROM business_processes WHERE id = :id', ['id' => $p2p]) === null, 'and it is restored');
ok(req('GET', '/tests/')['code'] === 302 && req('POST', '/tests/save.php', ['form' => ['title' => 'x'], 'headers' => JSONH])['code'] === 401, 'nobody signed in: the list sends to sign in, a write is 401');
finish();
