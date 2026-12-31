<?php
/**
 * Proof — project documents (db/028; docs/build-specs/project-documents.md): anyone who signs in uploads a document that may help the project and may say which business
 * process it is about; everyone sees every document and downloads it; the list (all, by business process, mine, by words), the process's dashboard, the file through the gate,
 * what is refused (too large, the wrong kind, an invited external, someone else's document), changing and removing, and the day the right is narrowed to one role.
 * Runs after questions.php on the same database.
 * The cast: Priya (26, requester — the stakeholder), Marco (27, support — the developer), Lena (28, lead), Colin (29, collaborator), an invited external (31), Frontline (40, an agent).
 */
require dirname(__DIR__) . '/phase3/slice3/lib.php';
$W = world();
$priya = as_member(26); $marco = as_member(27); $lena = as_member(28); $colin = as_member(29); $ext = as_member(31);
$row = static fn (int $id): ?array => q('SELECT * FROM project_documents WHERE id = :id', ['id' => $id])[0] ?? null;
$store = rtrim(need('DOCUMENT_STORAGE_DIR'), '/') . '/';                          // the proof's own store (tests/setup_dev.sh), never the installed application's
$su = static function (string $sql): void { exec('sudo -n -u postgres psql -v ON_ERROR_STOP=1 -q -d ' . escapeshellarg(need('DB_NAME')) . ' -c ' . escapeshellarg($sql) . ' 2>&1', $o, $code); if ($code !== 0) { fwrite(STDERR, implode("\n", $o) . "\n"); } };   // the roles' rights are the owner's to change
$tmp = sys_get_temp_dir() . '/hd-documents-' . getmypid();
@mkdir($tmp);
$pdf = $tmp . '/SMOKE_Acme invoice.pdf'; file_put_contents($pdf, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
$txt = $tmp . '/smoke-procedure.txt'; file_put_contents($txt, "SMOKE How returns are received at the dock.\n");
$csv = $tmp . '/smoke-items.csv'; file_put_contents($csv, "item,qty\nSMOKE widget,4\n");
$exe = $tmp . '/smoke.exe'; file_put_contents($exe, 'MZ' . str_repeat("\0", 64));
$html = $tmp . '/smoke.html'; file_put_contents($html, 'SMOKE plain words in a file named like a page');
$empty = $tmp . '/smoke-empty.txt'; file_put_contents($empty, '');
$big = $tmp . '/smoke-big.txt'; file_put_contents($big, str_repeat("SMOKE too large\n", 20000));          // 320 KB; the dev environment pins DOCUMENT_MAX_BYTES=300000

echo "1. the menu and who may open it\n";
$r = page($priya, '/');
ok(preg_match('/id="nav-questions".*id="nav-documents"/s', $r['body']) === 1 && !str_contains($r['body'], '<label>Projects</label>'), 'a requester has Documents under Help, after Open questions, and still no Projects section');
ok(str_contains(page($marco, '/')['body'], 'id="nav-documents"') && str_contains(page($colin, '/')['body'], 'id="nav-documents"'), 'support and a collaborator have it too');
$r = page($priya, '/projects/documents/');
ok($r['code'] === 200 && str_contains($r['body'], 'id="project-documents-empty"') && str_contains($r['body'], 'id="project-documents-upload-btn"'), 'the empty list says what it is for; a requester has Upload a document');
$r = page($priya, '/projects/documents/new');
ok($r['code'] === 200 && str_contains($r['body'], 'id="project-document-form-field-file"') && str_contains($r['body'], 'multipart/form-data') && str_contains($r['body'], 'up to 293 KB'), 'the form takes one file and says how large it may be');
ok(!str_contains(page($ext, '/')['body'], 'nav-documents') && page($ext, '/projects/documents/')['code'] === 403 && page($ext, '/projects/documents/new')['code'] === 403
    && upload($ext, '/projects/documents/save.php', [], $txt)[0] === 403, 'an invited external has no documents: no menu item, 403 to list and to upload');

echo "2. uploading takes one file\n";
$since = last_activity_id();
[$c, $b] = upload($priya, '/projects/documents/save.php', [], $pdf);
$d1 = (int) ($b['record_id'] ?? 0);
$r1 = $d1 > 0 ? $row($d1) : [];
ok($c === 200 && preg_match('/^DOC-\d{4,}$/', (string) ($r1['number'] ?? '')) === 1 && $r1['title'] === 'SMOKE Acme invoice' && $r1['filename'] === 'SMOKE_Acme invoice.pdf' && $r1['mime_type'] === 'application/pdf'
    && (int) $r1['byte_size'] === filesize($pdf) && (int) $r1['uploaded_by'] === 26 && $r1['business_process_id'] === null && $r1['description'] === null,
    'project_document_add by a requester: ' . ($r1['number'] ?? '?') . ', titled from the file\'s name, with no process (' . $c . ' ' . msg($b) . ')');
ok(($r1['storage_path'] ?? '') === 'documents/' . $d1 . '-' . substr(hash_file('sha256', $pdf), 0, 12) && is_file($store . $r1['storage_path']) && $r1['sha256'] === hash_file('sha256', $pdf), 'the file is in storage/documents/, named by its id and hash');
$after = json_decode((string) (activity('project_document.add', $since)[0]['after'] ?? '{}'), true);
ok(($after['number'] ?? '') === $r1['number'] && ($after['filename'] ?? '') === 'SMOKE_Acme invoice.pdf' && ($after['byte_size'] ?? 0) === filesize($pdf) && !array_key_exists('description', $after), 'project_document.add logged with the file\'s name and size, without the words of the description');
[$c, $b] = act($lena, '/settings/processes/save.php', ['name' => 'SMOKE Receive goods']);
$bpTop = (int) $b['record_id'];
[$c, $b] = act($lena, '/settings/processes/save.php', ['name' => 'SMOKE Receive returns', 'parent' => $bpTop]);
$bpSub = (int) $b['record_id'];
[$c, $b] = upload($marco, '/projects/documents/save.php', ['title' => '  SMOKE Returns   procedure ', 'description' => "How the dock receives a return.\nFrom the warehouse lead.", 'business_process' => $bpSub], $txt);
$d2 = (int) ($b['record_id'] ?? 0);
$r2 = $row($d2);
ok($c === 200 && $r2['title'] === 'SMOKE Returns procedure' && (int) $r2['business_process_id'] === $bpSub && str_starts_with((string) $r2['description'], 'How the dock') && $r2['mime_type'] === 'text/plain' && (int) $r2['uploaded_by'] === 27,
    'a developer uploads one with its title, what it is, and its business process');
[$c, $b] = upload($colin, '/projects/documents/save.php', ['business_process' => $bpTop], $csv);
$d3 = (int) ($b['record_id'] ?? 0);
ok($c === 200 && (int) $row($d3)['business_process_id'] === $bpTop && $row($d3)['title'] === 'smoke-items', 'a collaborator uploads a spreadsheet for the process above');
$r = page($marco, '/projects/documents/new?process=' . $bpSub);
ok($r['code'] === 200 && preg_match('/<option value="' . $bpSub . '" selected>/', $r['body']) === 1, 'uploaded from a process: the form opens with it chosen');

echo "3. what is refused\n";
$n = (int) one('SELECT count(*) FROM project_documents');
$files = count(glob($store . 'documents/*') ?: []);
[$c, $b] = act($marco, '/projects/documents/save.php', ['title' => 'SMOKE no file']);
ok($c === 422 && (fields($b)['file'] ?? '') === 'Choose a file.', 'no file: 422 on the field');
[$c, $b] = upload($marco, '/projects/documents/save.php', [], $big);
ok($c === 422 && str_contains((string) (fields($b)['file'] ?? ''), 'at most 293 KB'), 'over the limit: 422 with the limit (' . $c . ' ' . (fields($b)['file'] ?? msg($b)) . ')');
[$c, $b] = upload($marco, '/projects/documents/save.php', [], $exe);
[$c2, $b2] = upload($marco, '/projects/documents/save.php', [], $html);
[$c3, $b3] = upload($marco, '/projects/documents/save.php', [], $empty);
ok($c === 422 && str_contains((string) (fields($b)['file'] ?? ''), 'not accepted') && $c2 === 422 && str_contains((string) (fields($b2)['file'] ?? ''), 'not accepted') && $c3 === 422, 'a program, a web page and an empty file: 422');
[$c, $b] = upload($marco, '/projects/documents/save.php', ['title' => str_repeat('x', 201), 'business_process' => 999999, 'description' => str_repeat('y', 4001)], $txt);
ok($c === 422 && isset(fields($b)['title'], fields($b)['business_process'], fields($b)['description']), 'a title too long, a process that is not there, a description too long: 422 on each field');
ok((int) one('SELECT count(*) FROM project_documents') === $n && count(glob($store . 'documents/*') ?: []) === $files, 'nothing was kept of any of them: no row, no file');
ok(req('POST', '/projects/documents/save.php', ['headers' => JSONH, 'form' => ['title' => 'x']])['code'] === 401, 'nobody signed in: 401');

echo "4. the list: everyone sees every document\n";
[$c, $d] = screen($priya, '/projects/documents/');
ok($c === 200 && array_column($d['documents'], 'document_id') === [$d3, $d2, $d1] && $d['total'] === 3 && $d['documents'][1]['business_process']['label'] === 'SMOKE Receive goods › SMOKE Receive returns'
    && $d['documents'][2]['file']['filename'] === 'SMOKE_Acme invoice.pdf' && $d['documents'][1]['uploaded']['by'] !== null, 'a requester sees all three, the newest first, each with its process, its file and who uploaded it');
[$c, $d] = screen($marco, '/projects/documents/?process=' . $bpTop);
[$c2, $d2s] = screen($marco, '/projects/documents/?process=' . $bpSub);
[$c3, $d3s] = screen($marco, '/projects/documents/?process=none');
ok(array_column($d['documents'], 'document_id') === [$d3, $d2] && array_column($d2s['documents'], 'document_id') === [$d2] && array_column($d3s['documents'], 'document_id') === [$d1], 'by a business process: it and what is under it; the one under it; no process');
[$c, $d] = screen($marco, '/projects/documents/?mine=yes');
[$c2, $d2s] = screen($lena, '/projects/documents/?q=invoice');
[$c3, $d3s] = screen($lena, '/projects/documents/?q=' . rawurlencode('smoke-procedure.txt'));
[$c4, $d4s] = screen($lena, '/projects/documents/?q=' . $r2['number']);
ok(array_column($d['documents'], 'document_id') === [$d2] && array_column($d2s['documents'], 'document_id') === [$d1] && array_column($d3s['documents'], 'document_id') === [$d2] && array_column($d4s['documents'], 'document_id') === [$d2],
    'uploaded by me; by words of the title; by the file\'s name; by the number');
$r = page($priya, '/projects/documents/');
ok(str_contains($r['body'], 'id="project-document-row-' . $d2 . '"') && str_contains($r['body'], 'SMOKE Returns procedure') && str_contains($r['body'], 'id="project-document-row-' . $d2 . '-download"') && str_contains($r['body'], '3 documents'), 'the page lists them with a download each');

echo "5. one document, and its file through the gate\n";
$r = page($priya, '/projects/documents/' . $d2);
ok($r['code'] === 200 && str_contains($r['body'], 'SMOKE Returns procedure') && str_contains($r['body'], 'How the dock receives a return.') && str_contains($r['body'], 'id="project-document-download-btn"')
    && !str_contains($r['body'], 'id="project-document-edit-btn"') && !str_contains($r['body'], 'id="project-document-delete-btn"') && !str_contains($r['body'], '/projects/processes/' . $bpSub), 'a requester reads a developer\'s document: no Edit, no Remove, the process named without a link');
$r = page($marco, '/projects/documents/' . $d2);
ok(str_contains($r['body'], 'id="project-document-edit-btn"') && str_contains($r['body'], 'id="project-document-delete-btn"') && str_contains($r['body'], '/projects/processes/' . $bpSub), 'its uploader has Edit and Remove, and the process is a link');
ok(str_contains(page($lena, '/projects/documents/' . $d1)['body'], 'id="project-document-delete-btn"') && str_contains(page($priya, '/projects/documents/' . $d1)['body'], 'id="project-document-open-btn"'), 'a lead may remove anyone\'s; a PDF has Open');
$since = last_activity_id();
$r = req('GET', '/projects/documents/get.php?id=' . $d1, ['jar' => $marco]);
ok($r['code'] === 200 && $r['body'] === file_get_contents($pdf) && preg_match('/^X-Content-Type-Options: nosniff/mi', $r['headers']) === 1 && preg_match('/^Content-Type: application\/pdf/mi', $r['headers']) === 1
    && preg_match('/^Content-Disposition: inline; filename="SMOKE_Acme invoice.pdf"/mi', $r['headers']) === 1, 'a developer opens the requester\'s PDF: the same bytes, inline, nosniff');
ok(count(activity('project_document.download', $since)) === 1, 'project_document.download logged');
$r = req('GET', '/projects/documents/get.php?id=' . $d1 . '&download=1', ['jar' => $priya]);
$r2g = req('GET', '/projects/documents/get.php?id=' . $d2, ['jar' => $priya]);
ok(preg_match('/^Content-Disposition: attachment/mi', $r['headers']) === 1 && preg_match('/^Content-Type: application\/octet-stream/mi', $r['headers']) === 1
    && $r2g['code'] === 200 && $r2g['body'] === file_get_contents($txt) && preg_match('/^Content-Disposition: attachment/mi', $r2g['headers']) === 1, 'download=1 saves the PDF; text is always a download');
ok(req('GET', '/projects/documents/get.php?id=' . $d1, ['jar' => $ext])['code'] === 403 && page($ext, '/projects/documents/' . $d1)['code'] === 403 && req('GET', '/projects/documents/get.php?id=' . $d1)['code'] !== 200
    && req('GET', '/projects/documents/get.php?id=999999', ['jar' => $marco])['code'] === 404, 'an invited external and nobody signed in get no file; one that is not there is 404');

echo "6. on the business process\n";
[$c, $d] = screen($marco, '/projects/processes/' . $bpTop);
[$c2, $d2s] = screen($marco, '/projects/processes/' . $bpSub);
ok($c === 200 && array_column($d['documents'], 'document_id') === [$d3, $d2] && array_column($d2s['documents'], 'document_id') === [$d2], 'the dashboard of a process lists its documents and those of the processes under it');
ok(count(array_filter($d['history'], static fn (array $e): bool => str_starts_with($e['what'], 'Document ' . $r2['number'] . ' uploaded'))) === 1, 'its history says a document was uploaded');
$r = page($marco, '/projects/processes/' . $bpTop);
ok(str_contains($r['body'], 'id="business-process-document-' . $d2 . '"') && str_contains($r['body'], 'id="business-process-tile-documents"') && str_contains($r['body'], '/projects/documents/new?process=' . $bpTop)
    && str_contains($r['body'], 'Documents (2)'), 'the page has the Documents card, its tile and Upload for this process');
ok(str_contains(page($marco, '/projects/processes/' . $bpSub)['body'], 'Documents (1)'), 'the process under it counts its own');

echo "7. changing what is said about one\n";
ok(page($priya, '/projects/documents/' . $d2 . '/edit')['code'] === 403 && act($priya, '/projects/documents/save.php', ['project_document' => $d2, 'title' => 'SMOKE mine now'])[0] === 403
    && act($colin, '/projects/documents/delete.php', ['project_document' => $d2])[0] === 403 && $row($d2)['title'] === 'SMOKE Returns procedure', 'someone else\'s document: 403 to change and to remove');
$since = last_activity_id();
[$c, $b] = act($marco, '/projects/documents/save.php', ['project_document' => $d2, 'title' => 'SMOKE Returns procedure (dock)']);
$x = $row($d2);
ok($c === 200 && $x['title'] === 'SMOKE Returns procedure (dock)' && (int) $x['business_process_id'] === $bpSub && str_starts_with((string) $x['description'], 'How the dock') && $x['storage_path'] === $r2['storage_path'],
    'project_document_update by its uploader: the title changes; the fields left out and the file stay');
$l = activity('project_document.update', $since)[0] ?? [];
ok(json_decode((string) ($l['before'] ?? '{}'), true) === ['title' => 'SMOKE Returns procedure'] && json_decode((string) ($l['after'] ?? '{}'), true) === ['title' => 'SMOKE Returns procedure (dock)'], 'project_document.update logged with only what changed');
[$c, $b] = act($lena, '/projects/documents/save.php', ['project_document' => $d1, 'business_process' => $bpTop, 'description' => 'The invoice with the dunnage line.']);
ok($c === 200 && (int) $row($d1)['business_process_id'] === $bpTop && $row($d1)['description'] === 'The invoice with the dunnage line.' && $row($d1)['title'] === 'SMOKE Acme invoice', 'a lead places a requester\'s document on a process');
[$c, $b] = act($lena, '/projects/documents/save.php', ['project_document' => $d1, 'business_process' => '', 'title' => ' ']);
ok($c === 422 && isset(fields($b)['title']) && (int) $row($d1)['business_process_id'] === $bpTop, 'a title emptied: 422, nothing changes');
[$c, $b] = act($lena, '/projects/documents/save.php', ['project_document' => $d1, 'business_process' => '']);
ok($c === 200 && $row($d1)['business_process_id'] === null, 'an empty process takes it off its process');
$r = page($marco, '/projects/documents/' . $d2 . '/edit');
ok($r['code'] === 200 && !str_contains($r['body'], 'id="project-document-form-field-file"') && str_contains($r['body'], 'smoke-procedure.txt') && str_contains($r['body'], 'value="SMOKE Returns procedure (dock)"'), 'the edit form shows the file and does not take another');

echo "8. an agent uploads; removing is a person's\n";
kernel_state(function ($s) { $s['facts']['903'] = ['valid' => true, 'is_agent' => true, 'member_id' => 40, 'run_id' => 903, 'request_id' => 'req-run-903', 'trigger' => 'duty', 'endpoints' => [['name' => 'Records MCP']]]; return $s; });
[$tok, $relay] = run_token(40, 903);
$H = ['X-Action-Token: ' . $tok, 'X-Action-Relay: ' . $relay];
$ch = curl_init(BASE . '/projects/documents/save.php');
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $H), CURLOPT_POSTFIELDS => ['title' => 'SMOKE Items found by the agent', 'business_process' => $bpTop, 'file' => new CURLFile($csv)]]);
$b = json_decode((string) curl_exec($ch), true) ?? [];
$c = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$d4 = (int) ($b['record_id'] ?? 0);
ok($c === 200 && $d4 > 0 && (int) $row($d4)['uploaded_by'] === 40, 'the agent, under a run token, uploads a document (' . $c . ' ' . msg($b) . ')');
[$c, $d] = screen($marco, '/projects/documents/' . $d4);
ok(($d['document']['uploaded']['agent'] ?? false) === true && str_contains(page($marco, '/projects/documents/' . $d4)['body'], '(an agent)'), 'and it is labelled an agent\'s');
ok(act_token('/projects/documents/delete.php', ['project_document' => $d4], $H)[0] === 403 && $row($d4) !== null, 'it is refused removing one, even its own: 403');
kernel_state(function ($s) { unset($s['facts']); return $s; });

echo "9. removing\n";
$path4 = $store . $row($d4)['storage_path'];
$since = last_activity_id();
[$c, $b] = act($lena, '/projects/documents/delete.php', ['project_document' => $d4]);
ok($c === 200 && $row($d4) === null && !is_file($path4) && ($b['location'] ?? '') === '/projects/documents/?notice=removed', 'project_document_delete by a lead: the row and the file are gone; it lands on the list');
$l = json_decode((string) (activity('project_document.delete', $since)[0]['before'] ?? '{}'), true);
ok(($l['title'] ?? '') === 'SMOKE Items found by the agent' && ($l['filename'] ?? '') === 'smoke-items.csv', 'project_document.delete keeps its number, title and the file\'s name');
ok(page($marco, '/projects/documents/' . $d4)['code'] === 404 && req('GET', '/projects/documents/get.php?id=' . $d4, ['jar' => $marco])['code'] === 404 && act($lena, '/projects/documents/delete.php', ['project_document' => $d4])[0] === 404, 'afterwards it is not there: 404');
$path3 = $store . $row($d3)['storage_path'];
[$c, $b] = act($colin, '/projects/documents/delete.php', ['project_document' => $d3, 'return_to' => '/projects/processes/' . $bpTop]);
ok($c === 200 && $row($d3) === null && !is_file($path3) && str_starts_with((string) ($b['location'] ?? ''), '/projects/processes/' . $bpTop), 'its uploader removes their own, and lands where they came from');
[$c, $b] = act($lena, '/settings/processes/archive.php', ['business_process' => $bpSub]);
ok($row($d2) !== null && (int) $row($d2)['business_process_id'] === $bpSub && page($marco, '/projects/documents/' . $d2 . '/edit')['code'] === 200, 'a document keeps its process when the process is archived');

echo "10. the day the documents are for one role\n";
$su("DELETE FROM hd_role_rights WHERE right_key = 'documents.use' AND role_key <> 'lead'");
$priya2 = as_member(26); $lena2 = as_member(28);
ok(!str_contains(page($priya2, '/')['body'], 'nav-documents') && page($priya2, '/projects/documents/')['code'] === 403 && req('GET', '/projects/documents/get.php?id=' . $d1, ['jar' => $priya2])['code'] === 403
    && upload($priya2, '/projects/documents/save.php', [], $txt)[0] === 403, 'the right taken from the other roles: a requester has no menu item, no list, no file — even of her own document — and no upload');
[$c, $d] = screen($lena2, '/projects/documents/');
ok($c === 200 && array_column($d['documents'], 'document_id') === [$d2, $d1] && str_contains(page($lena2, '/')['body'], 'nav-documents'), 'the role that keeps it sees them all');
$r = page($priya2, '/projects/questions/');
ok($r['code'] === 200, 'and the question board is untouched');
$su("INSERT INTO hd_role_rights (role_key, right_key) SELECT r, 'documents.use' FROM unnest(ARRAY['user', 'collaborator', 'support', 'admin']) r ON CONFLICT DO NOTHING");

foreach ([$d1, $d2] as $id) {                                                  // the store is the checkout's: leave nothing of the proof in it
    $p = $row($id)['storage_path'] ?? null;
    if ($p !== null && str_starts_with($p, 'documents/')) { @unlink($store . $p); }
}
array_map('unlink', glob($tmp . '/*') ?: []);
@rmdir($tmp);
finish();
