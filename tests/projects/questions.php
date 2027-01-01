<?php
/**
 * Proof — the question board (db/026, db/027; docs/build-specs/stakeholder-questions.md §8): anyone who signs in posts a question with nothing but its words and anyone responds; the
 * question stays open until its asker or a lead marks the response that settled it; an agent posts and responds and never marks; the lists of open and answered questions (all, and
 * per business process); reopening, the thread that is never changed, withdrawing, what each role is refused, and the board from a terminal. Runs after structure.php on the same database.
 * The cast: Priya (26, requester — the stakeholder), Marco (27, support — the developer), Lena (28, lead), Colin (29, collaborator), Frontline (40, an agent).
 */
require dirname(__DIR__) . '/phase3/slice3/lib.php';
$W = world();
$priya = as_member(26); $marco = as_member(27); $lena = as_member(28); $colin = as_member(29); $ext = as_member(31);
$row = static fn (int $id): array => q('SELECT * FROM stakeholder_questions WHERE id = :id', ['id' => $id])[0];
$thread = static fn (int $id): array => q('SELECT kind, body, given_by_name, created_by FROM stakeholder_question_entries WHERE question_id = :id ORDER BY id', ['id' => $id]);

echo "1. the menu and who may open it\n";
$r = page($marco, '/');
ok(preg_match('/id="nav-kb".*id="nav-questions".*<label>Projects<\/label>/s', $r['body']) === 1 && str_contains($r['body'], 'Open questions') && !str_contains($r['body'], 'Stakeholder questions'), 'Help has Open questions, after the knowledge base; Projects no longer lists it');
$r = page($priya, '/');
ok(str_contains($r['body'], 'id="nav-questions"') && !str_contains($r['body'], '<label>Projects</label>'), 'a requester has it too, and still no Projects section');
$r = page($priya, '/projects/questions/');
ok($r['code'] === 200 && str_contains($r['body'], 'id="stakeholder-questions-empty"') && str_contains($r['body'], 'id="stakeholder-questions-ask-btn"'), 'the empty board says what it is for; a requester has Ask a question');
ok(page($colin, '/projects/questions/new')['code'] === 200 && page($priya, '/projects/questions/new')['code'] === 200, 'a collaborator and a requester open the form');
ok(!str_contains(page($ext, '/')['body'], 'nav-questions') && page($ext, '/projects/questions/new')['code'] === 403 && act($ext, '/projects/questions/save.php', ['question' => 'SMOKE mine'])[0] === 403, 'an invited external has no board: no menu item, 403 to ask');

echo "2. asking takes one field\n";
$since = last_activity_id();
[$c, $b] = act($marco, '/projects/questions/save.php', ['question' => "  SMOKE The invoice has a line for   dunnage.\nWhat is it? "]);
$q1 = (int) ($b['record_id'] ?? 0);
$r1 = $q1 > 0 ? $row($q1) : [];
ok($c === 200 && preg_match('/^SQ-\d{4,}$/', (string) ($r1['number'] ?? '')) === 1 && $r1['question'] === 'SMOKE The invoice has a line for dunnage. What is it?' && $r1['state'] === 'open' && (int) $r1['asked_by'] === 27
    && $r1['business_process_id'] === null && $r1['ask_kind'] === null, 'stakeholder_question_ask: ' . ($r1['number'] ?? '?') . ', open, with no process and for anyone who knows');
$after = json_decode((string) (activity('stakeholder_question.ask', $since)[0]['after'] ?? '{}'), true);
ok(($after['number'] ?? '') === $r1['number'] && !array_key_exists('detail', $after), 'stakeholder_question.ask logged, without the words of the detail');
[$c, $b] = act($marco, '/projects/questions/save.php', ['question' => '', 'ask_kind' => 'boss', 'business_process' => 999999, 'ask_member' => 40]);
ok($c === 422 && isset(fields($b)['question'], fields($b)['ask_kind'], fields($b)['business_process'], fields($b)['ask_member']), 'no question, a kind that is not one, a process that is not there, an agent as the person: 422 on each field');
[$c, $b] = act($lena, '/settings/processes/save.php', ['name' => 'SMOKE Pay vendors']);
$bpTop = (int) $b['record_id'];
[$c, $b] = act($lena, '/settings/processes/save.php', ['name' => 'SMOKE Match invoices', 'parent' => $bpTop]);
$bpSub = (int) $b['record_id'];
[$c, $b] = act($marco, '/projects/questions/save.php', ['question' => 'SMOKE Where does freight on an invoice go?', 'detail' => 'Seen on the Acme invoice, line 4.', 'business_process' => $bpSub, 'ask_kind' => 'sme', 'ask_member' => 26]);
$q2 = (int) ($b['record_id'] ?? 0);
$r2 = $row($q2);
ok($c === 200 && (int) $r2['business_process_id'] === $bpSub && $r2['ask_kind'] === 'sme' && (int) $r2['ask_member_id'] === 26 && $r2['detail'] === 'Seen on the Acme invoice, line 4.', 'a question with its detail, its business process, for an expert — Priya by name');
[$c, $b] = act($marco, '/projects/questions/save.php', ['question' => 'SMOKE Who approves a vendor payment?', 'business_process' => $bpTop, 'ask_kind' => 'process_owner']);
$q3 = (int) $b['record_id'];
$r = page($marco, '/projects/questions/new?process=' . $bpSub);
ok($r['code'] === 200 && preg_match('/<option value="' . $bpSub . '" selected>/', $r['body']) === 1 && str_contains($r['body'], 'id="stakeholder-question-form-more" open'), 'asked from a process: the form opens with it chosen');

echo "3. the lists: open, answered, all — and by business process\n";
[$c, $d] = screen($marco, '/projects/questions/');
ok($c === 200 && array_column($d['questions'], 'question_id') === [$q1, $q2, $q3] && $d['counts']['open'] === 3 && $d['counts']['answered'] === 0, 'open by default, the longest waiting first; 3 open, 0 answered');
[$c, $d] = screen($marco, '/projects/questions/?process=' . $bpTop);
ok(array_column($d['questions'], 'question_id') === [$q2, $q3], 'by a business process: it and what is under it');
[$c, $d] = screen($marco, '/projects/questions/?process=' . $bpSub);
ok(array_column($d['questions'], 'question_id') === [$q2], 'by the process under it: only its own');
[$c, $d] = screen($marco, '/projects/questions/?process=none');
ok(array_column($d['questions'], 'question_id') === [$q1], 'no process: the one that names none');
[$c, $d] = screen($marco, '/projects/questions/?for=sme');
[$c2, $d2] = screen($marco, '/projects/questions/?for=26');
[$c3, $d3] = screen($lena, '/projects/questions/?mine=yes');
[$c4, $d4] = screen($marco, '/projects/questions/?q=dunnage');
ok(array_column($d['questions'], 'question_id') === [$q2] && array_column($d2['questions'], 'question_id') === [$q2] && $d3['questions'] === [] && array_column($d4['questions'], 'question_id') === [$q1], 'for an expert, for Priya, asked by me (Lena: none), and by its words');
$r = page($marco, '/projects/questions/');
ok(str_contains($r['body'], 'id="stakeholder-question-row-' . $q2 . '"') && str_contains($r['body'], 'SMOKE Pay vendors › SMOKE Match invoices') && str_contains($r['body'], 'for ' . one('SELECT display_name FROM members WHERE id = 26') . ' (a subject matter expert)') && str_contains($r['body'], 'No process'), 'a row names the process path, who it is for, or "No process"');
ok(str_contains($r['body'], 'no response yet'), 'and says nobody has responded yet');

echo "4. anyone responds; the asker says what settled it\n";
[$c, $d] = screen($priya, '/projects/questions/');
ok($c === 200 && array_column($d['questions'], 'question_id') === [$q1, $q2, $q3] && $d['sees_all'] === true && $d['can_ask'] === true, 'Priya, a requester, sees the whole board');
$r = page($priya, '/projects/questions/' . $q2);
ok($r['code'] === 200 && str_contains($r['body'], 'id="stakeholder-question-answer-btn"') && str_contains($r['body'], 'Seen on the Acme invoice') && !str_contains($r['body'], '/projects/processes/') && !str_contains($r['body'], 'stakeholder-question-edit-btn') && !str_contains($r['body'], 'stakeholder-question-withdraw')
    && !str_contains($r['body'], 'stakeholder-question-field-settles'), 'she opens one and may respond; the process is named, not linked; nothing to edit, withdraw or mark answered');
ok(page($priya, '/projects/questions/' . $q1)['code'] === 200 && page($ext, '/projects/questions/' . $q2)['code'] === 404 && act($ext, '/projects/questions/answer.php', ['stakeholder_question' => $q2, 'answer' => 'x'])[0] === 404, 'she reads the others too; to an invited external none exists');
[$c, $b] = act($priya, '/projects/questions/follow-up.php', ['stakeholder_question' => $q2, 'follow_up' => 'Which invoice — the one of the 3rd?']);
ok($c === 200 && $row($q2)['state'] === 'open' && $thread($q2)[0]['kind'] === 'follow_up', 'she asks back: a follow-up, and it stays open');
[$c, $b] = act($priya, '/projects/questions/answer.php', ['stakeholder_question' => $q2, 'answer' => '']);
ok($c === 422 && isset(fields($b)['answer']), 'an empty response: 422');
$since = last_activity_id();
[$c, $b] = act($priya, '/projects/questions/answer.php', ['stakeholder_question' => $q2, 'answer' => "Freight goes to landed cost.\nIt is spread over the lines by weight."]);
$r2 = $row($q2);
$e2 = (int) one("SELECT max(id) FROM stakeholder_question_entries WHERE question_id = :q AND kind = 'answer'", ['q' => $q2]);
ok($c === 200 && $r2['state'] === 'open' && $r2['answered_at'] === null && $e2 > 0 && count(activity('stakeholder_question.answer', $since)) === 1, 'stakeholder_question_answer: Priya responds and the question stays open; logged');
[$c, $b] = act($colin, '/projects/questions/answer.php', ['stakeholder_question' => $q2, 'answer' => 'I think it is an expense.']);
$e2b = (int) one("SELECT max(id) FROM stakeholder_question_entries WHERE question_id = :q AND kind = 'answer'", ['q' => $q2]);
[$c2, $d] = screen($marco, '/projects/questions/' . $q2);
ok($c === 200 && $d['question']['responses'] === 2 && $d['question']['answer'] === null && $d['may']['resolve'] === true, 'a second person responds: 2 responses, still open; its asker may say which settled it');
ok(act($priya, '/projects/questions/resolve.php', ['stakeholder_question' => $q2, 'entry' => $e2])[0] === 403 && act($priya, '/projects/questions/answer.php', ['stakeholder_question' => $q2, 'answer' => 'x', 'settles' => 'yes'])[0] === 403
    && $row($q2)['state'] === 'open', 'someone who did not ask may not mark it answered — by the button or with a response: 403');
ok(act($marco, '/projects/questions/resolve.php', ['stakeholder_question' => $q2])[0] === 422 && act($marco, '/projects/questions/resolve.php', ['stakeholder_question' => $q2, 'entry' => 999999])[0] === 422, 'marking needs a response of this question: 422');
$r = page($marco, '/projects/questions/' . $q2);
ok(str_contains($r['body'], 'id="stakeholder-question-resolve-btn-' . $e2 . '"') && str_contains($r['body'], 'id="stakeholder-question-resolve-btn-' . $e2b . '"') && str_contains($r['body'], 'id="stakeholder-question-field-settles"'), 'the asker has "This answers it" on each response, and "This settles it" on his own');
$since = last_activity_id();
[$c, $b] = act($marco, '/projects/questions/resolve.php', ['stakeholder_question' => $q2, 'entry' => $e2]);
$r2 = $row($q2);
ok($c === 200 && $r2['state'] === 'answered' && (int) $r2['answer_entry_id'] === $e2 && (int) $r2['answered_by'] === 26 && (int) $r2['resolved_by'] === 27 && $r2['answered_at'] !== null && count(activity('stakeholder_question.resolve', $since)) === 1,
    'stakeholder_question_resolve: Marco marks Priya\'s response as the answer; logged');
[$c, $d] = screen($priya, '/projects/questions/' . $q2);
ok(($d['question']['answer']['by'] ?? '') !== '' && str_contains((string) $d['question']['answer']['body'], 'landed cost') && $d['question']['answer']['entry_id'] === $e2 && count($d['thread']) === 3 && $d['may']['reopen'] === false,
    'the question carries the chosen answer; the thread has the follow-up and both responses');
ok(act($marco, '/projects/questions/resolve.php', ['stakeholder_question' => $q2, 'entry' => $e2])[0] === 422, 'the response that is already the answer is not chosen again: 422');

echo "5. an agent posts and responds; a person says what answered it\n";
kernel_state(function ($s) { $s['facts']['902'] = ['valid' => true, 'is_agent' => true, 'member_id' => 40, 'run_id' => 902, 'request_id' => 'req-run-902', 'trigger' => 'duty', 'endpoints' => [['name' => 'Records MCP']]]; return $s; });
[$tok, $relay] = run_token(40, 902);
$H = ['X-Action-Token: ' . $tok, 'X-Action-Relay: ' . $relay];
[$c, $b] = act_token('/projects/questions/save.php', ['question' => 'SMOKE What is a "bill and hold" order?', 'business_process' => $bpTop], $H);
$q4 = (int) ($b['record_id'] ?? 0);
ok($c === 200 && $q4 > 0 && (int) $row($q4)['asked_by'] === 40, 'the agent, under a run token, posts a question');
[$c, $b] = act_token('/projects/questions/answer.php', ['stakeholder_question' => $q1, 'answer' => 'SMOKE Packing material that protects the load.'], $H);
$e1 = (int) one("SELECT max(id) FROM stakeholder_question_entries WHERE question_id = :q AND kind = 'answer'", ['q' => $q1]);
[$c2, $d] = screen($marco, '/projects/questions/' . $q1);
ok($c === 200 && $row($q1)['state'] === 'open' && ($d['thread'][0]['agent'] ?? false) === true, 'and responds to one: the question stays open, the response is an agent\'s');
ok(str_contains(page($marco, '/projects/questions/' . $q1)['body'], 'id="stakeholder-question-entry-' . $e1 . '-agent"') && str_contains(page($marco, '/projects/questions/' . $q4)['body'], '(an agent)'), 'the page labels the agent\'s response and the agent\'s question');
ok(act_token('/projects/questions/resolve.php', ['stakeholder_question' => $q4, 'entry' => $e1], $H)[0] === 403 && act_token('/projects/questions/answer.php', ['stakeholder_question' => $q4, 'answer' => 'x', 'settles' => 'yes'], $H)[0] === 403
    && $row($q4)['state'] === 'open', 'it is refused marking a question answered, even its own: 403');

echo "6. answered, per business process, and on the tree\n";
[$c, $d] = screen($marco, '/projects/questions/?state=answered');
ok(array_column($d['questions'], 'question_id') === [$q2] && $d['counts'] === ['open' => 3, 'answered' => 1, 'withdrawn' => 0, 'all' => 4], 'Answered lists it; 3 open, 1 answered, 4 in all');
$r = page($marco, '/projects/questions/?state=answered');
ok(str_contains($r['body'], 'id="stakeholder-question-row-' . $q2 . '-answer"') && str_contains($r['body'], 'Freight goes to landed cost.'), 'an answered row shows the start of its answer');
[$c, $d] = screen($lena, '/projects/processes/' . $bpTop);
$states = array_column($d['questions'], 'state', 'question_id');
ok($c === 200 && $states === [$q3 => 'open', $q4 => 'open', $q2 => 'answered'], 'the dashboard of the process: its open questions first, then the answered one under it');
ok(count(array_filter($d['history'], static fn (array $h): bool => str_contains($h['what'], 'Question ') && str_contains($h['what'], ' answered') && $h['under'] === 'SMOKE Match invoices')) === 1
    && count(array_filter($d['history'], static fn (array $h): bool => str_contains($h['what'], ' asked: SMOKE Who approves'))) === 1, 'its history has the question asked, and the answer under the process below');
$r = page($lena, '/projects/processes/' . $bpTop);
ok(str_contains($r['body'], 'Questions (2 open, 1 answered)') && str_contains($r['body'], 'id="business-process-questions-open"') && str_contains($r['body'], 'id="business-process-questions-answered"') && str_contains($r['body'], 'id="business-process-question-' . $q2 . '"')
    && preg_match('/id="business-process-tile-questions-n">2</', $r['body']) === 1 && str_contains($r['body'], 'id="business-process-question-ask"'), 'the card lists open and answered; the tile counts 2 open; Ask is there');
$r = page($lena, '/projects/processes/' . $bpSub);
ok(str_contains($r['body'], 'Questions (0 open, 1 answered)') && !str_contains($r['body'], 'id="business-process-question-' . $q3 . '"'), 'the process under it counts only its own');
ok(str_contains(page($colin, '/projects/processes/' . $bpTop)['body'], 'business-process-question-ask'), 'a collaborator sees the card, with Ask');
$r = page($marco, '/projects/structure/');
ok(preg_match('/id="structure-process-' . $bpTop . '-questions"[^>]*><i[^>]*><\/i> 2</', $r['body']) === 1 && !str_contains($r['body'], 'id="structure-process-' . $bpSub . '-questions"'), 'the tree marks the process with 2 open questions, and not the one with none open');

echo "7. not settled: asked again; an answer recorded for someone\n";
[$c, $b] = act($colin, '/projects/questions/reopen.php', ['stakeholder_question' => $q2, 'follow_up' => 'x']);
ok($c === 403, 'a collaborator who did not ask may not ask again: 403');
[$c, $b] = act($marco, '/projects/questions/reopen.php', ['stakeholder_question' => $q2, 'follow_up' => '']);
ok($c === 422 && isset(fields($b)['follow_up']), 'asking again needs what is still open: 422');
[$c, $b] = act($marco, '/projects/questions/reopen.php', ['stakeholder_question' => $q2, 'follow_up' => 'And duty — the same account?']);
$r2 = $row($q2);
ok($c === 200 && $r2['state'] === 'open' && $r2['answered_at'] === null && $r2['answer_entry_id'] === null && array_column($thread($q2), 'kind') === ['follow_up', 'answer', 'answer', 'reopened'], 'stakeholder_question_reopen: open again, with no answer chosen; the responses stay in the thread');
ok(act($marco, '/projects/questions/reopen.php', ['stakeholder_question' => $q2, 'follow_up' => 'again'])[0] === 422, 'an open question cannot be asked again: 422');
[$c, $b] = act($colin, '/projects/questions/answer.php', ['stakeholder_question' => $q2, 'answer' => 'Duty too.', 'given_by' => 'Dana of Accounting']);
$e2c = (int) one("SELECT max(id) FROM stakeholder_question_entries WHERE question_id = :q AND kind = 'answer'", ['q' => $q2]);
ok($c === 200 && $row($q2)['state'] === 'open', 'a collaborator records what Dana said: a response, and it stays open');
[$c, $b] = act($lena, '/projects/questions/resolve.php', ['stakeholder_question' => $q2, 'entry' => $e2c]);
[$c2, $d] = screen($marco, '/projects/questions/' . $q2);
ok($c === 200 && $d['question']['answer']['by'] === 'Dana of Accounting' && $d['question']['answer']['body'] === 'Duty too.' && (int) $row($q2)['answered_by'] === 29 && (int) $row($q2)['resolved_by'] === 28, 'a lead marks it: the answer stands in Dana\'s name, recorded by Colin');
$r = page($marco, '/projects/questions/' . $q2);
ok(str_contains($r['body'], '(recorded by') && str_contains($r['body'], 'Freight goes to landed cost.') && str_contains($r['body'], 'id="stakeholder-question-reopen-btn"') && str_contains($r['body'], 'id="stakeholder-question-entry-' . $e2c . '-chosen"')
    && str_contains($r['body'], 'id="stakeholder-question-resolve-btn-' . $e2 . '"'), 'the page shows the answer, every response, Ask again, and "Make this the answer" on the others');
ok((int) one("SELECT has_table_privilege('helpdesk_rw', 'stakeholder_question_entries', 'UPDATE')::int + has_table_privilege('helpdesk_rw', 'stakeholder_question_entries', 'DELETE')::int + has_table_privilege('helpdesk_rw', 'stakeholder_questions', 'DELETE')::int") === 0,
    'the application cannot change or remove a line of the thread, nor delete a question');

echo "8. changing and withdrawing\n";
ok(page($marco, '/projects/questions/' . $q1 . '/edit')['code'] === 200 && page($colin, '/projects/questions/' . $q1 . '/edit')['code'] === 403 && page($marco, '/projects/questions/' . $q2 . '/edit')['code'] === 422, 'its asker opens Edit on an open question; a collaborator 403; an answered one 422');
$since = last_activity_id();
[$c, $b] = act($marco, '/projects/questions/save.php', ['stakeholder_question' => $q1, 'business_process' => $bpTop, 'ask_kind' => 'system_owner']);
$r1 = $row($q1);
$log = activity('stakeholder_question.update', $since);
ok($c === 200 && (int) $r1['business_process_id'] === $bpTop && $r1['ask_kind'] === 'system_owner' && str_contains($r1['question'], 'dunnage') && array_keys(json_decode((string) ($log[0]['after'] ?? '{}'), true)) == ['ask_kind', 'business_process_id'],
    'stakeholder_question_update: the process and who it is for change, the words left out stay; only what changed is logged');
[$c, $b] = act($lena, '/projects/questions/save.php', ['question' => 'SMOKE Lena asks', 'ask_member' => 27]);
$q5 = (int) $b['record_id'];
ok(act($marco, '/projects/questions/save.php', ['stakeholder_question' => $q5, 'question' => 'x'])[0] === 403 && act($marco, '/projects/questions/withdraw.php', ['stakeholder_question' => $q5])[0] === 403, 'support may not change or withdraw a question someone else asked: 403');
ok(act($lena, '/projects/questions/save.php', ['stakeholder_question' => $q1, 'detail' => 'From the Acme invoice.'])[0] === 200 && $row($q1)['detail'] === 'From the Acme invoice.', 'a lead changes anyone\'s');
ok(act($marco, '/projects/questions/save.php', ['stakeholder_question' => $q2, 'question' => 'x'])[0] === 422, 'an answered question is not changed: 422');
[$c, $d] = screen($marco, '/projects/questions/?for=me');
ok(array_column($d['questions'], 'question_id') === [$q5], '"For me" finds what is put to Marco by name');
[$c, $b] = act($marco, '/projects/questions/withdraw.php', ['stakeholder_question' => $q3, 'note' => 'Found it in the manual.']);
ok($c === 200 && $row($q3)['state'] === 'withdrawn' && $thread($q3) === [['kind' => 'withdrawn', 'body' => 'Found it in the manual.', 'given_by_name' => null, 'created_by' => 27]], 'stakeholder_question_withdraw: its asker withdraws it, with why');
ok(act($marco, '/projects/questions/withdraw.php', ['stakeholder_question' => $q2])[0] === 403 && act($lena, '/projects/questions/withdraw.php', ['stakeholder_question' => $q2])[0] === 200 && $row($q2)['answered_at'] === null, 'an answered question is withdrawn by a lead only');
ok(act($lena, '/projects/questions/withdraw.php', ['stakeholder_question' => $q2])[0] === 422 && act($colin, '/projects/questions/answer.php', ['stakeholder_question' => $q2, 'answer' => 'x'])[0] === 422 && $row($q2)['answer_entry_id'] === null, 'withdrawn: not again, and it takes no response: 422');
[$c, $d] = screen($marco, '/projects/questions/');
[$c2, $d2] = screen($marco, '/projects/questions/?state=all');
ok(array_column($d['questions'], 'question_id') === [$q1, $q4, $q5] && count($d2['questions']) === 5 && $d2['counts']['withdrawn'] === 2, 'withdrawn questions leave Open and Answered and stay under All');
$r = page($lena, '/projects/processes/' . $bpTop);
ok(str_contains($r['body'], 'Questions (2 open, 0 answered)') && !str_contains($r['body'], 'id="business-process-question-' . $q3 . '"'), 'the dashboard no longer lists them');

echo "9. from a backlog item and a ticket\n";
[$c, $b] = act($priya, '/tickets/save.php', ['for' => 'backlog', 'subject' => 'SMOKE invoices need a freight line', 'body' => 'x', 'business_process' => $bpSub]);
$k = (int) $b['record_id'];
[$c, $b] = act($marco, '/projects/backlog/save.php', ['ticket' => $k, 'title' => 'SMOKE a freight line on invoices']);
$item = (int) $b['record_id'];
$r = page($marco, '/projects/backlog/' . $item);
ok(str_contains($r['body'], 'id="backlog-item-questions-empty"') && str_contains($r['body'], '/projects/questions/new?item=' . $item), 'a backlog item has Stakeholder questions, with Ask');
$r = page($marco, '/projects/questions/new?item=' . $item . '&back=' . rawurlencode('/projects/backlog/' . $item));
ok($r['code'] === 200 && str_contains($r['body'], 'name="backlog_item" value="' . $item . '"') && preg_match('/<option value="' . $bpSub . '" selected>/', $r['body']) === 1 && str_contains($r['body'], 'name="return_to" value="/projects/backlog/' . $item . '"'), 'the form takes the item, its business process, and the way back to it');
[$c, $b] = act($marco, '/projects/questions/save.php', ['question' => 'SMOKE Is freight taxed?', 'backlog_item' => $item, 'ticket' => $k, 'business_process' => $bpSub, 'return_to' => '/projects/backlog/' . $item]);
$q6 = (int) $b['record_id'];
ok($c === 200 && str_starts_with((string) ($b['location'] ?? ''), '/projects/backlog/' . $item) && (int) $row($q6)['backlog_item_id'] === $item && (int) $row($q6)['ticket_id'] === $k, 'filed, and the developer lands back on the item');
ok(str_contains(page($marco, '/projects/backlog/' . $item)['body'], 'id="backlog-item-question-' . $q6 . '"'), 'the item lists its question');
$r = page($marco, '/tickets/' . $k);
ok(str_contains($r['body'], 'id="ticket-question-' . $q6 . '"') && str_contains($r['body'], 'id="ticket-question-ask-btn"'), 'the ticket names it, with Ask a question');
ok(str_contains(page($priya, '/tickets/' . $k)['body'], 'id="ticket-question-' . $q6 . '"'), 'for its requester too');
[$c, $d] = screen($marco, '/projects/questions/' . $q6);
[$c2, $d2] = screen($colin, '/projects/questions/' . $q6);
ok(($d['question']['ticket']['ticket_id'] ?? 0) === $k && $d2['question']['ticket'] === null && ($d2['question']['backlog_item']['backlog_item_id'] ?? 0) === $item, 'the ticket is named to those who may see it; a collaborator sees the item only');
ok(act($marco, '/projects/questions/save.php', ['question' => 'x', 'ticket' => 999999])[0] === 422 && page($marco, '/projects/questions/999999')['code'] === 404, 'a ticket that is not there: 422; a question that is not there: 404');
[$c, $b] = act($priya, '/projects/questions/save.php', ['question' => 'SMOKE Can a requester link a backlog item?', 'backlog_item' => $item]);
ok($c === 422 && isset(fields($b)['backlog_item']), 'someone outside the project team does not name a backlog item: 422');

echo "10. one step: the asker responds and settles it\n";
[$c, $b] = act($marco, '/projects/questions/answer.php', ['stakeholder_question' => $q6, 'answer' => 'No: freight is not taxed here.', 'given_by' => 'Dana of Accounting', 'settles' => 'yes']);
$r6 = $row($q6);
ok($c === 200 && $r6['state'] === 'answered' && (int) $r6['resolved_by'] === 27 && $r6['answer_entry_id'] !== null, 'the asker records what he was told and marks it answered in one step');

echo "11. from a terminal\n";
$mail = (string) one('SELECT email FROM members WHERE id = 27');
$run = static function (string $args) use ($mail): array { exec('php ' . escapeshellarg(dirname(__DIR__, 2) . '/bin/question') . ' ' . $args . ' --as=' . escapeshellarg($mail) . ' 2>&1', $out, $code); return [$code, implode("\n", $out)]; };
$since = last_activity_id();
[$code, $out] = $run('ask ' . escapeshellarg('SMOKE terminal: what does "RMA" stand for here?') . ' --detail=' . escapeshellarg('Seen in the returns screen.') . ' --agent=' . escapeshellarg('Claude Code'));
$q7 = (int) one("SELECT id FROM stakeholder_questions WHERE question LIKE 'SMOKE terminal:%'");
$r7 = $q7 > 0 ? $row($q7) : [];
ok($code === 0 && str_contains($out, 'Posted ' . ($r7['number'] ?? '?')) && (int) $r7['asked_by'] === 27 && $r7['asked_agent_name'] === 'Claude Code' && $r7['detail'] === 'Seen in the returns screen.' && count(activity('stakeholder_question.ask', $since)) === 1,
    'bin/question ask: posted for Marco by an agent, with its address printed; logged');
ok(str_contains(page($priya, '/projects/questions/' . $q7)['body'], 'Claude Code (an agent, for '), 'the board says an agent asked it, and for whom');
[$code, $out] = $run('respond ' . $r7['number'] . ' ' . escapeshellarg('Return merchandise authorization.'));
[$code2, $out2] = $run('show ' . $r7['number']);
[$code3, $out3] = $run('list');
ok($code === 0 && $code2 === 0 && str_contains($out2, 'Return merchandise authorization.') && $code3 === 0 && str_contains($out3, $r7['number']) && str_contains($out3, '1 response') && $row($q7)['state'] === 'open', 'respond, show and list: the response is there and the question stays open');
exec('php ' . escapeshellarg(dirname(__DIR__, 2) . '/bin/question') . ' ask ' . escapeshellarg('SMOKE nobody') . ' --as=nobody@example.invalid 2>&1', $o, $code);
ok($code === 1 && (int) one("SELECT count(*) FROM stakeholder_questions WHERE question = 'SMOKE nobody'") === 0, 'someone Help Desk does not know posts nothing');

echo "12. telling people (db/029)\n";
$told = static fn (int $member, int $question): array => array_column(q('SELECT kind FROM notifications WHERE member_id = :m AND stakeholder_question_id = :q ORDER BY id', ['m' => $member, 'q' => $question]), 'kind');
$mailed = static fn (int $member, int $question): array => array_column(q("SELECT kind FROM notification_outbox WHERE member_id = :m AND channel = 'email' AND dedupe_key LIKE :d ORDER BY id", ['m' => $member, 'd' => 'sq:' . $question . ':%']), 'kind');
[$c, $b] = act($lena, '/projects/questions/save.php', ['question' => 'SMOKE notify: who signs off a credit note?', 'ask_member' => 26]);
$q8 = (int) $b['record_id'];
ok($told(26, $q8) === ['question_put_to_me'] && $told(29, $q8) === ['question_posted'] && $told(27, $q8) === ['question_posted'] && $told(28, $q8) === [] && $told(31, $q8) === [] && $told(40, $q8) === [],
    'posted: the person it names is told it is theirs, the rest of the board that it was asked; not the asker, an invited external or an agent');
ok($mailed(26, $q8) === ['question_put_to_me'] && $mailed(29, $q8) === [], 'the named person gets an email by default; the others only in the application');
$body = (string) one("SELECT body FROM notification_outbox WHERE member_id = 26 AND dedupe_key LIKE :d", ['d' => 'sq:' . $q8 . ':%']);
ok(str_contains($body, 'who signs off a credit note?') && str_contains($body, '/projects/questions/' . $q8), 'the email carries the question and its address');
[$c, $b] = act($priya, '/projects/questions/answer.php', ['stakeholder_question' => $q8, 'answer' => 'The controller signs it off.']);
$e8 = (int) one("SELECT max(id) FROM stakeholder_question_entries WHERE question_id = :q", ['q' => $q8]);
ok($c === 200 && $told(28, $q8) === ['question_answered'] && $mailed(28, $q8) === ['question_answered'] && $told(26, $q8) === ['question_put_to_me'] && $told(29, $q8) === ['question_posted'], 'a response: the asker is told, by email too; nobody else');
[$c, $b] = act($lena, '/projects/questions/answer.php', ['stakeholder_question' => $q8, 'answer' => 'Thanks.']);
ok($c === 200 && $told(28, $q8) === ['question_answered'], 'her own response on her own question tells nobody');
[$c, $b] = act($lena, '/projects/questions/resolve.php', ['stakeholder_question' => $q8, 'entry' => $e8]);
ok($c === 200 && $told(26, $q8) === ['question_put_to_me', 'question_answered'] && $told(28, $q8) === ['question_answered'] && str_contains((string) one('SELECT title FROM notifications WHERE member_id = 26 AND stakeholder_question_id = :q ORDER BY id DESC LIMIT 1', ['q' => $q8]), 'your response was marked as the answer'),
    'marked answered by its asker: whoever wrote the response is told theirs settled it');
[$c, $b] = act($marco, '/projects/questions/save.php', ['question' => 'SMOKE notify: is a credit note taxed?']);
$q9 = (int) $b['record_id'];
act($priya, '/projects/questions/answer.php', ['stakeholder_question' => $q9, 'answer' => 'Yes, as the invoice was.']);
$e9 = (int) one("SELECT max(id) FROM stakeholder_question_entries WHERE question_id = :q", ['q' => $q9]);
[$c, $b] = act($lena, '/projects/questions/resolve.php', ['stakeholder_question' => $q9, 'entry' => $e9]);
ok($c === 200 && $told(27, $q9) === ['question_answered', 'question_answered'] && $told(26, $q9) === ['question_posted', 'question_answered'], 'marked answered by a lead: the asker is told it is answered, the author that theirs was chosen');
$r = page($priya, '/notifications');
ok($r['code'] === 200 && str_contains($r['body'], '/projects/questions/' . $q8) && str_contains($r['body'], 'a question for you: SMOKE notify'), 'her notifications open the question');
ok(str_contains(page($priya, '/settings/')['body'], 'A question is posted on the board'), 'the settings let a person choose each of the three');
[$code, $out] = $run('ask ' . escapeshellarg('SMOKE notify terminal: what is a pro-forma invoice?') . ' --agent');
$q10 = (int) one("SELECT id FROM stakeholder_questions WHERE question LIKE 'SMOKE notify terminal:%'");
ok($code === 0 && $told(26, $q10) === ['question_posted'] && $told(27, $q10) === [], 'a question from a terminal tells the board too');
kernel_state(function ($s) { unset($s['facts']); return $s; });
finish();
