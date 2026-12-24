<?php
/** Proof — where a ticket was reported from (db/017): the form opened from another application's page, the ticket keeping the page, the tickets of one page, the refusals, and the page a person was on their way to when the kernel signs them in. */
require dirname(__DIR__) . '/phase3/slice3/lib.php';
$W = world();
$priya = as_member(26); $marco = as_member(27); $owner = as_member(1); $ext = as_member(31);
act($owner, '/settings/queues/member.php', ['queue' => general_queue(), 'member' => 27]);                 // Marco works General
$url = 'http://127.0.0.1:9000/batches/view.php?id=14';
$src = ['source_app' => 'cidery', 'source_url' => $url . '#notes', 'source_title' => "  Batch   2026-014 "];
$qs = http_build_query($src);

echo "1. the form opens on the page\n";
$r = page($priya, '/tickets/new?' . $qs);
ok($r['code'] === 200 && str_contains($r['body'], 'id="ticket-form-context-module">Cidery<') && str_contains($r['body'], 'id="ticket-form-context-screen">Batch 2026-014<'), 'New request: the Context card names the module Cidery and the screen Batch 2026-014');
ok(str_contains($r['body'], 'name="source_app" value="cidery"') && str_contains($r['body'], 'name="source_url" value="' . htmlspecialchars($url) . '"'), 'the form carries the application and the address, the fragment dropped');
ok(str_contains($r['body'], 'id="ticket-form-source-back"') && str_contains($r['body'], 'href="' . htmlspecialchars($url) . '"'), 'a link back to the page');
[$c, $b] = screen($priya, '/tickets/new?' . $qs);
ok($c === 200 && ($b['source']['application'] ?? '') === 'cidery' && ($b['source']['path'] ?? '') === '/batches/view.php?id=14' && ($b['source']['title'] ?? '') === 'Batch 2026-014', 'the same in JSON: application, path, title');
$r = page($priya, '/tickets/new');
ok($r['code'] === 200 && !str_contains($r['body'], 'ticket-form-source') && str_contains($r['body'], 'id="ticket-form-context-none"') && str_contains($r['body'], 'id="ticket-form-field-test-case"') && str_contains($r['body'], 'id="ticket-form-field-business-process"'), 'the plain New request: Context with no module or screen, and the test case and business process to choose');

echo "2. the ticket keeps the page\n";
$since = last_activity_id();
[$c, $b] = act($priya, '/tickets/save.php', ['subject' => 'SMOKE the batch total is wrong', 'body' => 'It adds the shipping twice.'] + $src);
$t1 = (int) ($b['record_id'] ?? 0);
$row = $t1 > 0 ? ticket_row($t1) : [];
ok($c === 200 && $t1 > 0, 'ticket_create with a source: 200');
ok(($row['source_app'] ?? '') === 'cidery' && ($row['source_path'] ?? '') === '/batches/view.php?id=14' && ($row['source_title'] ?? '') === 'Batch 2026-014' && ($row['source_url'] ?? '') === $url, 'the row holds the application, the path, the title and the address');
$log = activity('ticket.create', $since);
$after = json_decode((string) ($log[0]['after'] ?? '{}'), true);
ok(count($log) === 1 && ($after['source_app'] ?? '') === 'cidery' && ($after['source_path'] ?? '') === '/batches/view.php?id=14', 'ticket.create logs the application and the path');
[$c, $b] = act($priya, '/tickets/save.php', ['subject' => 'SMOKE another page', 'body' => 'x', 'source_app' => 'cidery', 'source_url' => 'http://127.0.0.1:9000/batches/view.php?id=15']);
$t2 = (int) ($b['record_id'] ?? 0);
[$c, $b] = act($priya, '/tickets/save.php', ['subject' => 'SMOKE no page at all', 'body' => 'x']);
$t3 = (int) ($b['record_id'] ?? 0);
ok($t3 > 0 && ticket_row($t3)['source_app'] === null, 'a ticket filed with no source has none');
$r = page($priya, '/tickets/' . $t1);
ok($r['code'] === 200 && str_contains($r['body'], 'id="ticket-source"') && str_contains($r['body'], 'Cidery · Batch 2026-014') && str_contains($r['body'], 'href="' . htmlspecialchars($url) . '"'), 'the ticket says where it was reported from, with a link');
[$c, $b] = screen($priya, '/tickets/' . $t1);
ok(($b['ticket']['source']['path'] ?? '') === '/batches/view.php?id=14', 'and in JSON');
$r = page($priya, '/tickets/' . $t3);
ok($r['code'] === 200 && !str_contains($r['body'], 'id="ticket-source"'), 'a ticket with no source shows none');

echo "3. the tickets of one page\n";
$n1 = (string) ticket_row($t1)['number']; $n2 = (string) ticket_row($t2)['number'];
$r = page($priya, '/tickets/page?' . $qs);
ok($r['code'] === 200 && str_contains($r['body'], $n1) && !str_contains($r['body'], $n2), "Priya sees $n1 for the page, not $n2 of the other page");
ok(str_contains($r['body'], 'id="tickets-for-page-new-btn"') && str_contains($r['body'], 'Cidery · Batch 2026-014'), 'with New ticket and the page named');
[$c, $b] = screen($priya, '/tickets/page?' . $qs);
ok($c === 200 && count($b['tickets'] ?? []) === 1 && ($b['tickets'][0]['number'] ?? '') === $n1, 'the same one ticket in JSON');
[$c, $b] = screen($marco, '/tickets/page?' . $qs);
ok($c === 200 && count($b['tickets'] ?? []) === 1, 'Marco, who works the queue, sees it');
[$c, $b] = screen($ext, '/tickets/page?' . $qs);
ok($c === 200 && ($b['tickets'] ?? null) === [], 'the invited external, who may not see it, sees an empty list');
$r = page($ext, '/tickets/page?' . $qs);
ok(str_contains($r['body'], 'id="tickets-for-page-empty"') && !str_contains($r['body'], $n1), 'and the page says there are none');
[$c, $b] = screen($priya, '/tickets/page?' . http_build_query(['source_app' => 'cidery', 'source_url' => 'http://127.0.0.1:9000/batches/view.php?id=99']));
ok($c === 200 && ($b['tickets'] ?? null) === [], 'a page with no tickets: none');

echo "4. what is refused\n";
$count = (int) one('SELECT count(*) FROM tickets');
foreach (['another domain' => ['source_app' => 'cidery', 'source_url' => 'http://evil.example/batches'], 'a javascript address' => ['source_app' => 'cidery', 'source_url' => 'javascript:alert(1)'],
          'a name ending like ours' => ['source_app' => 'cidery', 'source_url' => 'http://x127.0.0.1.evil.example/'], 'a bad application key' => ['source_app' => 'Cidery!', 'source_url' => $url],
          'an address with no application' => ['source_url' => $url], 'an address with a user' => ['source_app' => 'cidery', 'source_url' => 'http://u@127.0.0.1/x']] as $what => $bad) {
    $r = page($priya, '/tickets/new?' . http_build_query($bad));
    $p = page($priya, '/tickets/page?' . http_build_query($bad));
    [$c, $b] = act($priya, '/tickets/save.php', ['subject' => 'SMOKE refused', 'body' => 'x'] + $bad);
    ok($r['code'] === 422 && $p['code'] === 422 && $c === 422 && isset(fields($b)['source_url']), "$what: the form, the list and the filing all answer 422");
}
ok((int) one('SELECT count(*) FROM tickets') === $count, 'none of them filed a ticket');
$r = page($priya, '/tickets/page');
ok($r['code'] === 422, '/tickets/page with no page named: 422');
$r = req('GET', '/tickets/page?' . $qs);
ok($r['code'] === 302, 'nobody signed in: sent to sign in');

echo "5. the page a person was on their way to\n";
$j = jar();
$r = req('GET', '/tickets/new?' . $qs, ['jar' => $j]);
ok($r['code'] === 302 && str_contains($r['headers'], 'hd_next=') && stripos($r['headers'], 'HttpOnly') !== false, 'no session: sent to the launcher, the destination kept in an HttpOnly cookie');
$r = req('GET', handoff(26), ['jar' => $j]);
ok($r['code'] === 302 && ($r['location'] ?? '') === '/tickets/new?' . $qs, 'the kernel signs them in and they land on the new ticket for that page');
$r = req('GET', ($r['location'] ?? '/'), ['jar' => $j]);
ok($r['code'] === 200 && str_contains($r['body'], 'Cidery · Batch 2026-014'), 'which opens, signed in');
$r = req('GET', handoff(26), ['jar' => $j]);
ok($r['code'] === 302 && ($r['location'] ?? '') === '/', 'the destination is used once: the next sign-on lands on home');
foreach (['//evil.example/x', 'https://evil.example/', '/\\evil.example', "/a\r\nSet-Cookie: x=1"] as $evil) {
    $r = req('GET', handoff(26), ['headers' => ['Cookie: hd_next=' . rawurlencode($evil)]]);
    ok($r['code'] === 302 && ($r['location'] ?? '') === '/', 'a destination of ' . json_encode($evil) . ' is ignored: home');
}
$j2 = jar();
req('POST', '/tickets/save.php', ['jar' => $j2, 'form' => ['subject' => 'x']]);
req('GET', '/', ['jar' => $j2]);
$r = req('GET', handoff(26), ['jar' => $j2]);
ok(($r['location'] ?? '') === '/', 'a POST or the bare home page with no session keeps no destination');

echo "6. the way back to the screen they came from\n";
[$jb] = sign_on(26);
$r = page($jb, '/');
ok($r['code'] === 200 && !str_contains($r['body'], 'id="header-return-btn"'), 'opened from the launcher: no way back in the header');
$r = page($jb, '/tickets/new?' . $qs);
ok(str_contains($r['body'], 'id="header-return-btn"') && str_contains($r['body'], 'href="' . htmlspecialchars($url) . '" class="nxl-head-link me-0 header-helpdesk header-return"') && str_contains($r['body'], 'Back to Cidery'), 'opened from the page: the header says Back to Cidery, linked to that page');
foreach (['/', '/my-tickets', '/tickets/' . $t1, '/tickets/new', '/kb/'] as $path) {
    $r = page($jb, $path);
    ok($r['code'] === 200 && str_contains($r['body'], 'id="header-return-btn"') && str_contains($r['body'], 'href="' . htmlspecialchars($url) . '" class="nxl-head-link'), "it is still there on $path");
}
$url2 = 'http://127.0.0.1:9000/purchase-orders/view.php?id=7';
$r = page($jb, '/?' . http_build_query(['source_app' => 'cidery', 'source_url' => $url2, 'source_title' => 'PO 7']));
ok($r['code'] === 200 && str_contains($r['body'], 'href="' . htmlspecialchars($url2) . '" class="nxl-head-link') && str_contains($r['body'], 'Cidery · PO 7'), 'the Dashboard opened from another page: the way back is that page now');
$r = page($jb, '/?' . http_build_query(['source_app' => 'cidery', 'source_url' => 'http://evil.example/x']));
ok($r['code'] === 200 && str_contains($r['body'], 'href="' . htmlspecialchars($url2) . '" class="nxl-head-link') && !str_contains($r['body'], 'evil.example'), 'an address on another domain never becomes the way back');
$jn = jar();
req('GET', '/?' . http_build_query(['source_app' => 'cidery', 'source_url' => $url2]), ['jar' => $jn]);
$r = req('GET', handoff(26), ['jar' => $jn]);
$r = req('GET', $r['location'] ?: '/', ['jar' => $jn]);
ok($r['code'] === 200 && str_contains($r['body'], 'id="header-return-btn"') && str_contains($r['body'], 'href="' . htmlspecialchars($url2) . '" class="nxl-head-link'), 'not signed in, the Dashboard from a page: after the kernel signs them in, the way back is there');

echo "6b. a ticket for the backlog (db/021)\n";
$r = page($priya, '/tickets/new');
ok($r['code'] === 200 && preg_match('/id="ticket-form-for-me"[^>]*checked.*id="ticket-form-for-backlog" >/s', $r['body']) === 1 && !str_contains($r['body'], 'id="ticket-form-for-member"'), 'a requester sees Me (chosen) and Backlog under it');
$r = page($marco, '/tickets/new');
ok($r['code'] === 200 && ($pm = strpos($r['body'], 'id="ticket-form-for-me"')) < ($pb = strpos($r['body'], 'id="ticket-form-for-backlog"')) && $pb < strpos($r['body'], 'id="ticket-form-for-member"'), 'support sees Backlog between Me and Someone else here');
$r = page($priya, '/tickets/new?for=backlog');
ok(preg_match('/id="ticket-form-for-backlog" checked/', $r['body']) === 1 && preg_match('/id="ticket-form-for-me" >/', $r['body']) === 1, 'opened with for=backlog: Backlog is chosen');
$since = last_activity_id();
[$c, $b] = act($priya, '/tickets/save.php', ['for' => 'backlog', 'subject' => 'SMOKE receiving needs a lot number', 'body' => 'Found in the pilot.']);
$kb = (int) ($b['record_id'] ?? 0);
$row = $kb > 0 ? ticket_row($kb) : [];
$mine = (int) q('SELECT hd_requester_for_member(26) AS r')[0]['r'];
ok($c === 200 && ($row['backlog'] ?? false) === true && (int) $row['requester_id'] === $mine && $row['submitter_member_id'] === null, 'filed for the backlog by a requester: marked, and the requester is the person who entered it');
$after = json_decode((string) (activity('ticket.create', $since)[0]['after'] ?? '{}'), true);
ok(($after['backlog'] ?? null) === true, 'ticket.create logs it');
$since = last_activity_id();
[$c, $b] = act($priya, '/tickets/save.php', ['for' => 'me', 'subject' => 'SMOKE my own request', 'body' => 'x']);
ok($c === 200 && ticket_row((int) $b['record_id'])['backlog'] === false && !array_key_exists('backlog', json_decode((string) activity('ticket.create', $since)[0]['after'], true)), 'a ticket for Me is not marked, and its log does not mention it');
[$c, $b] = act($marco, '/tickets/save.php', ['for' => 'backlog', 'on_behalf_of' => 26, 'requester_email' => 'left@customer.invalid', 'subject' => 'SMOKE backlog by support', 'body' => 'x', 'queue' => general_queue()]);
$ks = (int) ($b['record_id'] ?? 0);
ok($c === 200 && ticket_row($ks)['backlog'] === true && (int) ticket_row($ks)['requester_id'] === (int) q('SELECT hd_requester_for_member(27) AS r')[0]['r'], 'Backlog wins over a person or an email left in the form: the requester is the filer');
$r = page($marco, '/tickets/' . $ks);
ok($r['code'] === 200 && str_contains($r['body'], 'id="ticket-head-backlog"'), 'the ticket shows a Backlog badge');
[$c, $b] = screen($marco, '/tickets/' . $ks);
ok(($b['ticket']['backlog'] ?? null) === true, 'and backlog: true in JSON');
$r = page($marco, '/tickets/' . $t1);
ok(!str_contains($r['body'], 'id="ticket-head-backlog"'), 'a ticket that is not for the backlog has no badge');
$r = page($marco, '/tickets/' . $ks . '/edit');
ok($r['code'] === 200 && preg_match('/id="ticket-form-field-backlog" checked/', $r['body']) === 1, 'the change form has the Backlog box, ticked');
$since = last_activity_id();
[$c, $b] = act($marco, '/tickets/save.php', ['ticket' => $ks, 'backlog' => 'no']);
$log = activity('ticket.update', $since);
ok($c === 200 && ticket_row($ks)['backlog'] === false && json_decode((string) $log[0]['after'], true) === ['backlog' => false], 'ticket_update takes it off the backlog; logged');
[$c, $b] = act($marco, '/tickets/save.php', ['ticket' => $ks, 'subject' => 'SMOKE backlog by support, renamed']);
ok($c === 200 && ticket_row($ks)['backlog'] === false, 'a change that does not mention it leaves it alone');
[$c, $b] = act($marco, '/tickets/save.php', ['ticket' => $t1, 'backlog' => 'yes']);
ok($c === 200 && ticket_row($t1)['backlog'] === true, 'and an existing ticket can be put on the backlog');

echo "7. the rule for the installation's domain\n";
$check = static function (string $appUrl, string $src): string {
    $code = 'require "app/bootstrap.php"; $s = ticket_source_from_request(["source_app" => "cidery", "source_url" => $argv[1]]); echo $s === false ? "refused" : $s["url"];';
    return trim((string) shell_exec('APP_URL=' . escapeshellarg($appUrl) . ' php -r ' . escapeshellarg($code) . ' ' . escapeshellarg($src) . ' 2>&1'));
};
ok($check('https://helpdesk.example.com', 'https://cidery.example.com/batches/?q=1') === 'https://cidery.example.com/batches/?q=1', 'helpdesk.example.com accepts cidery.example.com');
ok($check('https://helpdesk.example.com', 'https://cidery.other.com/batches') === 'refused', 'and refuses cidery.other.com');
ok($check('https://helpdesk.example.com', 'https://evilexample.com/') === 'refused', 'and evilexample.com');
ok($check('https://helpdesk.example.com', 'https://CIDERY.Example.com') === 'https://cidery.example.com/', 'the host is lowered and an empty path is /');
finish();
