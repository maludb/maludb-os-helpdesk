<?php
declare(strict_types=1);

/**
 * The question board (db/026, db/027; docs/build-specs/stakeholder-questions.md §8): anyone who signs in posts a question
 * without stopping work, anyone responds, and the question stays open until its asker (or a lead) marks the response that
 * settled it. A question may name a business process. Everyone holding questions.use — every role — sees every question.
 * An agent may post and respond (labelled as an agent's); only a person marks a question answered. The ticket a question
 * came from is named only to those who may see it.
 * The writers run inside the handler's transaction; a refusal is a DomainException with the sentence the person reads.
 */

const QUESTION_STATES = ['open' => ['Open', 'warning'], 'answered' => ['Answered', 'success'], 'withdrawn' => ['Withdrawn', 'secondary']];
const QUESTION_ASK_KINDS = ['system_owner' => 'The system owner', 'process_owner' => 'The business process owner', 'sme' => 'A subject matter expert'];
const QUESTION_ENTRY_WORDS = ['answer' => 'responded', 'follow_up' => 'added', 'reopened' => 'asked again', 'withdrawn' => 'withdrew the question'];

const QUESTION_SELECT = "SELECT q.id AS question_id, q.number, q.question, q.detail, q.state, q.business_process_id, business_process_path(q.business_process_id) AS business_process,
        q.ask_kind, q.ask_member_id, am.display_name AS ask_member_name, q.ticket_id, k.number AS ticket_number, k.subject AS ticket_subject,
        q.backlog_item_id, b.number AS backlog_item_number, b.title AS backlog_item_title, q.asked_by, qm.display_name AS asked_by_name,
        q.answered_by, COALESCE(a.given_by_name, wm.display_name) AS answered_by_name, q.answered_at, q.created_at, q.updated_at, a.body AS answer,
        q.answer_entry_id, q.resolved_by, rm.display_name AS resolved_by_name, q.asked_agent_name, qm.member_kind AS asked_by_kind, a.agent_name AS answer_agent_name, wm.member_kind AS answered_by_kind,
        (SELECT count(*) FROM stakeholder_question_entries r WHERE r.question_id = q.id AND r.kind = 'answer') AS responses
   FROM stakeholder_questions q LEFT JOIN members am ON am.id = q.ask_member_id LEFT JOIN members qm ON qm.id = q.asked_by LEFT JOIN members wm ON wm.id = q.answered_by LEFT JOIN members rm ON rm.id = q.resolved_by
        LEFT JOIN tickets k ON k.id = q.ticket_id LEFT JOIN backlog_items b ON b.id = q.backlog_item_id
        LEFT JOIN stakeholder_question_entries a ON a.id = q.answer_entry_id AND q.state = 'answered'";

function question_cast(array $q): array
{
    foreach (['question_id', 'business_process_id', 'ask_member_id', 'ticket_id', 'backlog_item_id', 'asked_by', 'answered_by', 'answer_entry_id', 'resolved_by'] as $k) {
        $q[$k] = $q[$k] === null ? null : (int) $q[$k];
    }
    $q['responses'] = (int) $q['responses'];
    return $q;
}

/** Who wrote something, as people read it: an agent is always named as one — "Claude Code (an agent, for Ana)" from a terminal, "Dispatcher (an agent)" for one of the OS's. */
function question_author_words(?string $name, ?string $kind, ?string $agentName): string
{
    if ($agentName !== null) {
        return $agentName . ' (an agent' . ($name === null ? '' : ', for ' . $name) . ')';
    }
    return ($name ?? 'Someone') . ($kind === 'agent' ? ' (an agent)' : '');
}

/** Who a question is for, in words: the named person, the kind of stakeholder, both, or "Anyone who knows". $inline: for the middle of a sentence ("for the system owner"). */
function question_for_words(array $q, bool $inline = false): string
{
    $kind = $q['ask_kind'] === null ? null : QUESTION_ASK_KINDS[$q['ask_kind']];
    if ($q['ask_member_name'] !== null) {
        return $q['ask_member_name'] . ($kind === null ? '' : ' (' . lcfirst($kind) . ')');
    }
    $words = $kind ?? 'Anyone who knows';
    return $inline ? lcfirst($words) : $words;
}

/**
 * The filters of the list: q (number or words), state (open | answered | withdrawn | all), process (an id: it and everything
 * under it; or none), for (a kind of stakeholder, me, or a member's id), mine (asked by me), ticket, item, only_mine_or_for_me
 * (the reader has no Projects: only what they asked or were asked).
 */
function questions_where(array $f, bool $withState = true): array
{
    $w = ['true'];
    $args = [];
    $me = (int) current_member_id();
    if (($f['q'] ?? '') !== '') {
        $w[] = '(q.question ILIKE :q OR q.number ILIKE :q)';
        $args['q'] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $f['q']) . '%';
    }
    if ($withState && isset(QUESTION_STATES[$f['state'] ?? ''])) {
        $w[] = 'q.state = :state';
        $args['state'] = (string) $f['state'];
    }
    if (($f['process'] ?? '') === 'none') {
        $w[] = 'q.business_process_id IS NULL';
    } elseif (!empty($f['process'])) {
        $w[] = 'q.business_process_id IN (SELECT business_process_tree_ids(:process))';
        $args['process'] = (int) $f['process'];
    }
    $for = $f['for'] ?? '';
    if (isset(QUESTION_ASK_KINDS[$for])) {
        $w[] = 'q.ask_kind = :for';
        $args['for'] = $for;
    } elseif ($for === 'me') {
        $w[] = 'q.ask_member_id = ' . $me;
    } elseif (is_int($for) && $for > 0) {
        $w[] = 'q.ask_member_id = ' . $for;
    }
    if (!empty($f['mine'])) {
        $w[] = 'q.asked_by = ' . $me;
    }
    if (!empty($f['ticket'])) {
        $w[] = 'q.ticket_id = ' . (int) $f['ticket'];
    }
    if (!empty($f['item'])) {
        $w[] = 'q.backlog_item_id = ' . (int) $f['item'];
    }
    if (!empty($f['only_mine_or_for_me'])) {
        $w[] = '(q.ask_member_id = ' . $me . ' OR q.asked_by = ' . $me . ')';
    }
    return [implode(' AND ', $w), $args];
}

/** Open: the longest waiting first. Answered: the latest answer first. Otherwise the newest first. */
function find_questions(PDO $pdo, array $filters, int $limit = 50, int $offset = 0): array
{
    [$where, $args] = questions_where($filters);
    $order = match ($filters['state'] ?? '') {
        'open' => 'q.created_at, q.id',
        'answered' => 'q.answered_at DESC, q.id DESC',
        default => 'q.id DESC',
    };
    $st = $pdo->prepare(QUESTION_SELECT . ' WHERE ' . $where . ' ORDER BY ' . $order . ' LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset);
    $st->execute($args);
    return backlog_items_hide_tickets($pdo, array_map('question_cast', $st->fetchAll()));
}

function find_question(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(QUESTION_SELECT . ' WHERE q.id = :id');
    $st->execute(['id' => $id]);
    $q = $st->fetch();
    return $q === false ? null : backlog_items_hide_tickets($pdo, [question_cast($q)])[0];
}

/** How many in each state, under the same filters (the tabs' counters); `all` sums them. */
function question_state_counts(PDO $pdo, array $filters): array
{
    [$where, $args] = questions_where($filters, false);
    $st = $pdo->prepare('SELECT q.state, count(*) AS n FROM stakeholder_questions q WHERE ' . $where . ' GROUP BY q.state');
    $st->execute($args);
    $out = array_fill_keys(array_keys(QUESTION_STATES), 0);
    foreach ($st->fetchAll() as $r) {
        $out[$r['state']] = (int) $r['n'];
    }
    return $out + ['all' => array_sum($out)];
}

/** The thread of a question, oldest first. */
function find_question_entries(PDO $pdo, int $id): array
{
    $st = $pdo->prepare('SELECT e.id AS entry_id, e.kind, e.body, e.given_by_name, e.agent_name, e.created_by, m.display_name AS created_by_name, m.member_kind AS created_by_kind, e.created_at
                           FROM stakeholder_question_entries e LEFT JOIN members m ON m.id = e.created_by WHERE e.question_id = :q ORDER BY e.id');
    $st->execute(['q' => $id]);
    return $st->fetchAll();
}

/** The questions that name one of these business processes: the open ones first (longest waiting first), then the rest, newest first. */
function find_process_questions(PDO $pdo, array $ids, int $limit = 200): array
{
    $in = implode(',', array_map('intval', $ids));
    $st = $pdo->query(QUESTION_SELECT . " WHERE q.business_process_id IN ($in) ORDER BY (q.state = 'open') DESC, CASE WHEN q.state = 'open' THEN q.created_at END, q.id DESC LIMIT " . (int) $limit);
    return backlog_items_hide_tickets($pdo, array_map('question_cast', $st->fetchAll()));
}

/** How many open questions name each business process directly: process_id => n (the tree's count). */
function open_question_counts(PDO $pdo): array
{
    $out = [];
    foreach ($pdo->query("SELECT business_process_id, count(*) AS n FROM stakeholder_questions WHERE state = 'open' AND business_process_id IS NOT NULL GROUP BY 1")->fetchAll() as $r) {
        $out[(int) $r['business_process_id']] = (int) $r['n'];
    }
    return $out;
}

/** The open questions put to this person by name (the menu's "Questions for me" and its count). */
function questions_waiting_for(PDO $pdo, int $memberId): int
{
    $st = $pdo->prepare("SELECT count(*) FROM stakeholder_questions WHERE ask_member_id = :m AND state = 'open'");
    $st->execute(['m' => $memberId]);
    return (int) $st->fetchColumn();
}

/** The people a question may be put to by name: every active person, by name. */
function question_people(PDO $pdo): array
{
    return $pdo->query("SELECT id AS member_id, display_name FROM members WHERE member_kind = 'human' AND status = 'active' AND capability IS NOT NULL ORDER BY lower(display_name), id LIMIT 500")->fetchAll();
}

/** May the caller see the board, post a question and respond: every role holds questions.use (db/027) — but not an invited external (a customer's person): the board is the house's. */
function question_board(): bool
{
    return has_right('questions.use') && empty(current_member()['is_external']);
}

/** The gate of asking: the board, or 403 with the sentence a person reads. */
function require_question_board(): void
{
    require_login();
    if (!question_board()) {
        refuse(403, 'You may not use the question board.');
    }
}

/**
 * What the caller may do to a question — the one place that says so. Everyone on the board sees it and responds (an agent
 * too); its asker, or a lead, changes it, marks the response that settled it (a person only) and withdraws it.
 */
function question_may(array $q): array
{
    $board = question_board();
    $approve = has_right('projects.approve');
    $me = (int) current_member_id();
    $asked = $q['ask_member_id'] === $me;
    $own = $q['asked_by'] === $me;
    $human = (current_member()['member_kind'] ?? '') === 'human';
    $sees = $board || $asked || $own;
    $live = in_array($q['state'], ['open', 'answered'], true);
    return ['see' => $sees,
            'edit' => $q['state'] === 'open' && ($own || $approve),
            'answer' => $sees && $live,
            'resolve' => $human && $live && ($own || $approve),
            'follow_up' => $sees && $q['state'] === 'open',
            'reopen' => $q['state'] === 'answered' && ($own || has_right('projects.write')),
            'withdraw' => ($q['state'] === 'open' && $own) || ($approve && $q['state'] !== 'withdrawn')];
}

/** The gate of every screen and handler on one question: the record, for those who may see it. To the others it does not exist. */
function question_from_request(PDO $pdo): array
{
    require_login();
    $id = request_integer('stakeholder_question') ?? request_integer('id') ?? refuse(404, 'Question not found.');
    $q = find_question($pdo, $id) ?? refuse(404, 'Question not found.');
    if (!question_may($q)['see']) {
        refuse(404, 'Question not found.');
    }
    return $q;
}

function question_log(PDO $pdo, array $q, string $action, array $opts = []): void
{
    log_activity($pdo, $action, 'stakeholder_question', $q['question_id'], $opts);
}

/** The question's state, its row locked for this transaction. */
function lock_question(PDO $pdo, int $id): string
{
    $st = $pdo->prepare('SELECT state FROM stakeholder_questions WHERE id = :id FOR UPDATE');
    $st->execute(['id' => $id]);
    $state = $st->fetchColumn();
    if ($state === false) {
        throw new DomainException('Not found.');
    }
    return (string) $state;
}

/** Ask (id null) or change a question. $f: question, detail, business_process_id, ask_kind, ask_member_id, ticket_id, backlog_item_id. Only an open question changes. */
function save_question(PDO $pdo, ?int $id, array $f, int $by, ?string $agentName = null): int
{
    $args = ['q' => $f['question'], 'd' => $f['detail'], 'bp' => $f['business_process_id'], 'ak' => $f['ask_kind'], 'am' => $f['ask_member_id'], 't' => $f['ticket_id'], 'b' => $f['backlog_item_id']];
    if ($id === null) {
        $st = $pdo->prepare('INSERT INTO stakeholder_questions (question, detail, business_process_id, ask_kind, ask_member_id, ticket_id, backlog_item_id, asked_by, asked_agent_name) VALUES (:q, :d, :bp, :ak, :am, :t, :b, :by, :an) RETURNING id');
        $st->execute($args + ['by' => $by, 'an' => $agentName]);
        return (int) $st->fetchColumn();
    }
    if (lock_question($pdo, $id) !== 'open') {
        throw new DomainException('Only an open question can be changed.');
    }
    $pdo->prepare('UPDATE stakeholder_questions SET question = :q, detail = :d, business_process_id = :bp, ask_kind = :ak, ask_member_id = :am, ticket_id = :t, backlog_item_id = :b, updated_at = now() WHERE id = :id')->execute($args + ['id' => $id]);
    return $id;
}

function add_question_entry(PDO $pdo, int $id, string $kind, ?string $body, ?string $givenBy, int $by, ?string $agentName = null): int
{
    $st = $pdo->prepare('INSERT INTO stakeholder_question_entries (question_id, kind, body, given_by_name, created_by, agent_name) VALUES (:q, :k, :b, :g, :by, :an) RETURNING id');
    $st->execute(['q' => $id, 'k' => $kind, 'b' => $body, 'g' => $givenBy, 'by' => $by, 'an' => $agentName]);
    return (int) $st->fetchColumn();
}

/** A response to an open or an answered question (db/027): it joins the thread and closes nothing. Answers the new entry's id. */
function answer_question(PDO $pdo, int $id, string $body, ?string $givenBy, int $by, ?string $agentName = null): int
{
    if (lock_question($pdo, $id) === 'withdrawn') {
        throw new DomainException('The question was withdrawn; it takes no response.');
    }
    $entry = add_question_entry($pdo, $id, 'answer', $body, $givenBy, $by, $agentName);
    $pdo->prepare('UPDATE stakeholder_questions SET updated_at = now() WHERE id = :id')->execute(['id' => $id]);
    return $entry;
}

/** This response settled it: the question is answered and the response stands as its answer. On an answered question it replaces the one chosen before. Answers the state it was in. */
function resolve_question(PDO $pdo, int $id, int $entryId, int $by): string
{
    $from = lock_question($pdo, $id);
    if ($from === 'withdrawn') {
        throw new DomainException('The question was withdrawn.');
    }
    $st = $pdo->prepare("SELECT created_by FROM stakeholder_question_entries WHERE id = :e AND question_id = :q AND kind = 'answer'");
    $st->execute(['e' => $entryId, 'q' => $id]);
    $e = $st->fetch();
    if ($e === false) {
        throw new DomainException('That response is not on this question.');
    }
    $pdo->prepare("UPDATE stakeholder_questions SET state = 'answered', answer_entry_id = :e, answered_by = :w, answered_at = now(), resolved_by = :by, updated_at = now() WHERE id = :id")
        ->execute(['e' => $entryId, 'w' => $e['created_by'], 'by' => $by, 'id' => $id]);
    return $from;
}

/** The answer did not settle it: open again, with what is still not known. */
function reopen_question(PDO $pdo, int $id, string $body, int $by): void
{
    if (lock_question($pdo, $id) !== 'answered') {
        throw new DomainException('Only an answered question can be asked again.');
    }
    add_question_entry($pdo, $id, 'reopened', $body, null, $by);
    $pdo->prepare("UPDATE stakeholder_questions SET state = 'open', answer_entry_id = NULL, resolved_by = NULL, answered_by = NULL, answered_at = NULL, updated_at = now() WHERE id = :id")->execute(['id' => $id]);
}

/** More about an open question, from either side ("which invoice?" — "the one from Acme, line 4"). */
function follow_up_question(PDO $pdo, int $id, string $body, int $by): void
{
    if (lock_question($pdo, $id) !== 'open') {
        throw new DomainException('Only an open question takes more words. Ask it again first.');
    }
    add_question_entry($pdo, $id, 'follow_up', $body, null, $by);
    $pdo->prepare('UPDATE stakeholder_questions SET updated_at = now() WHERE id = :id')->execute(['id' => $id]);
}

/** Nobody needs it any more. It keeps its thread. Answers the state it was in. */
function withdraw_question(PDO $pdo, int $id, ?string $note, int $by): string
{
    $from = lock_question($pdo, $id);
    if ($from === 'withdrawn') {
        throw new DomainException('It was already withdrawn.');
    }
    add_question_entry($pdo, $id, 'withdrawn', $note, null, $by);
    $pdo->prepare("UPDATE stakeholder_questions SET state = 'withdrawn', answer_entry_id = NULL, resolved_by = NULL, answered_by = NULL, answered_at = NULL, updated_at = now() WHERE id = :id")->execute(['id' => $id]);
    return $from;
}

// ---- telling people (db/029): posted → everyone on the board, and by name the person it is put to; a response → its asker; marked answered → its asker and the response's author
function question_notice(PDO $pdo, int $to, string $kind, array $q, string $subject, string $body, string $dedupe): int
{
    return notify_member($pdo, $to, $kind, null, $q['number'] . ' — ' . $subject, $body . "\n\nSee it here: " . app_url('/projects/questions/' . $q['question_id']), 'sq:' . $q['question_id'] . ':' . $dedupe, null, $q['question_id']);
}

/** A question was posted by $by: every person on the board is told in the application (by email when they chose it); the person it names is told it is theirs. How many were told. */
function question_notify_posted(PDO $pdo, array $q, int $by): int
{
    $who = question_author_words($q['asked_by_name'], $q['asked_by_kind'], $q['asked_agent_name']);
    $body = $who . ' asks: ' . $q['question'] . ($q['detail'] === null ? '' : "\n\n" . $q['detail']);
    $n = 0;
    foreach ($pdo->query("SELECT id FROM members WHERE member_kind = 'human' AND status = 'active' AND capability IS NOT NULL AND NOT is_external ORDER BY id LIMIT 2000")->fetchAll(PDO::FETCH_COLUMN) as $m) {
        $m = (int) $m;
        if ($m === $by) {
            continue;
        }
        $named = $m === $q['ask_member_id'];
        $n += question_notice($pdo, $m, $named ? 'question_put_to_me' : 'question_posted', $q, ($named ? 'a question for you: ' : 'a new question: ') . excerpt($q['question'], 120), $body, 'posted') > 0 ? 1 : 0;
    }
    return $n;
}

/** Someone responded: whoever asked is told (not when they wrote it themselves). $who: the responder as people read it. */
function question_notify_response(PDO $pdo, array $q, int $entryId, string $body, string $who, int $by): int
{
    return $q['asked_by'] === null || $q['asked_by'] === $by ? 0 : question_notice($pdo, $q['asked_by'], 'question_answered', $q, $who . ' responded: ' . excerpt($q['question'], 100), $who . ' responded to "' . $q['question'] . "\":\n\n" . $body, 'e' . $entryId);
}

/** A response was marked as the answer by $by: the asker is told (when a lead did it), and the response's author that theirs settled it. */
function question_notify_resolved(PDO $pdo, array $q, int $entryId, int $by): int
{
    $st = $pdo->prepare('SELECT e.created_by, e.body, m.display_name FROM stakeholder_question_entries e LEFT JOIN members m ON m.id = :by WHERE e.id = :e');
    $st->execute(['e' => $entryId, 'by' => $by]);
    $e = $st->fetch();
    if ($e === false) {
        return 0;
    }
    $n = 0;
    $author = $e['created_by'] === null ? null : (int) $e['created_by'];
    if ($author !== null && $author !== $by) {
        $n += question_notice($pdo, $author, 'question_answered', $q, 'your response was marked as the answer: ' . excerpt($q['question'], 90), ($e['display_name'] ?? 'Someone') . ' marked your response as the answer to "' . $q['question'] . "\":\n\n" . $e['body'], 'r' . $entryId . ':author');
    }
    if ($q['asked_by'] !== null && $q['asked_by'] !== $by && $q['asked_by'] !== $author) {
        $n += question_notice($pdo, $q['asked_by'], 'question_answered', $q, 'answered: ' . excerpt($q['question'], 110), ($e['display_name'] ?? 'Someone') . ' marked a response as the answer to "' . $q['question'] . "\":\n\n" . $e['body'], 'r' . $entryId . ':asker');
    }
    return $n;
}

/** The history of the questions on a business process's dashboard: asked, answered, asked again, withdrawn. $questions: find_process_questions(). Events as process_history()'s. */
function question_history_events(PDO $pdo, array $questions, callable $under): array
{
    if ($questions === []) {
        return [];
    }
    $byId = [];
    $ev = [];
    foreach ($questions as $q) {
        $byId[$q['question_id']] = $q;
        $ev[] = ['at' => $q['created_at'], 'who' => $q['asked_by_name'], 'icon' => 'help-circle', 'words' => 'Question ' . $q['number'] . ' asked: ' . $q['question'], 'url' => '/projects/questions/' . $q['question_id'], 'process' => $under($q['business_process_id'])];
        if ($q['state'] === 'answered') {
            $ev[] = ['at' => $q['answered_at'], 'who' => $q['resolved_by_name'] ?? $q['answered_by_name'], 'icon' => 'check-circle', 'words' => 'Question ' . $q['number'] . ' answered', 'url' => '/projects/questions/' . $q['question_id'], 'process' => $under($q['business_process_id'])];
        }
    }
    $st = $pdo->query("SELECT e.question_id, e.kind, e.created_at, COALESCE(e.given_by_name, m.display_name) AS who FROM stakeholder_question_entries e LEFT JOIN members m ON m.id = e.created_by
                        WHERE e.question_id IN (" . implode(',', array_keys($byId)) . ") AND e.kind <> 'follow_up' ORDER BY e.id DESC LIMIT 200");
    foreach ($st->fetchAll() as $e) {
        $q = $byId[(int) $e['question_id']];
        $ev[] = ['at' => $e['created_at'], 'who' => $e['who'], 'icon' => $e['kind'] === 'answer' ? 'message-circle' : 'help-circle',
                 'words' => 'Question ' . $q['number'] . ' ' . ['answer' => 'got a response', 'reopened' => 'asked again', 'withdrawn' => 'withdrawn'][$e['kind']], 'url' => '/projects/questions/' . $q['question_id'], 'process' => $under($q['business_process_id'])];
    }
    return $ev;
}

function present_question(array $q): array
{
    return ['question_id' => $q['question_id'], 'number' => $q['number'], 'question' => $q['question'], 'detail' => $q['detail'], 'state' => $q['state'], 'state_label' => QUESTION_STATES[$q['state']][0],
            'business_process' => $q['business_process_id'] === null ? null : ['business_process_id' => $q['business_process_id'], 'label' => $q['business_process']],
            'for' => ['kind' => $q['ask_kind'], 'member' => $q['ask_member_id'] === null ? null : ['member_id' => $q['ask_member_id'], 'name' => $q['ask_member_name']], 'words' => question_for_words($q)],
            'ticket' => empty($q['ticket_visible']) ? null : ['ticket_id' => $q['ticket_id'], 'number' => $q['ticket_number'], 'subject' => $q['ticket_subject']],
            'backlog_item' => $q['backlog_item_id'] === null ? null : ['backlog_item_id' => $q['backlog_item_id'], 'number' => $q['backlog_item_number'], 'title' => $q['backlog_item_title']],
            'asked' => ['at' => json_ts($q['created_at']), 'by' => $q['asked_by_name'], 'agent' => $q['asked_agent_name'] !== null || $q['asked_by_kind'] === 'agent', 'agent_name' => $q['asked_agent_name']],
            'responses' => $q['responses'],
            'answer' => $q['state'] !== 'answered' ? null : ['entry_id' => $q['answer_entry_id'], 'body' => $q['answer'], 'by' => $q['answered_by_name'], 'agent' => $q['answer_agent_name'] !== null || $q['answered_by_kind'] === 'agent', 'at' => json_ts($q['answered_at']), 'marked_by' => $q['resolved_by_name']],
            'updated_at' => json_ts($q['updated_at'])];
}

function present_question_entry(array $e): array
{
    return ['entry_id' => (int) $e['entry_id'], 'kind' => $e['kind'], 'body' => $e['body'], 'by' => $e['created_by_name'], 'given_by' => $e['given_by_name'],
            'agent' => $e['agent_name'] !== null || $e['created_by_kind'] === 'agent', 'agent_name' => $e['agent_name'], 'at' => json_ts($e['created_at'])];
}
