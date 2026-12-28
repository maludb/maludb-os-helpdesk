<?php
declare(strict_types=1);

/**
 * Stakeholder questions (db/026; docs/build-specs/stakeholder-questions.md): a developer files a question for the system
 * owner, a business process owner or an SME without stopping work; a stakeholder answers later. A question may name a
 * business process. Everyone holding projects.read sees every question; the person a question names, and the one who
 * asked it, see that one whatever their rights. The ticket a question came from is named only to those who may see it.
 * The writers run inside the handler's transaction; a refusal is a DomainException with the sentence the person reads.
 */

const QUESTION_STATES = ['open' => ['Open', 'warning'], 'answered' => ['Answered', 'success'], 'withdrawn' => ['Withdrawn', 'secondary']];
const QUESTION_ASK_KINDS = ['system_owner' => 'The system owner', 'process_owner' => 'The business process owner', 'sme' => 'A subject matter expert'];
const QUESTION_ENTRY_WORDS = ['answer' => 'answered', 'follow_up' => 'added', 'reopened' => 'asked again', 'withdrawn' => 'withdrew the question'];

const QUESTION_SELECT = "SELECT q.id AS question_id, q.number, q.question, q.detail, q.state, q.business_process_id, business_process_path(q.business_process_id) AS business_process,
        q.ask_kind, q.ask_member_id, am.display_name AS ask_member_name, q.ticket_id, k.number AS ticket_number, k.subject AS ticket_subject,
        q.backlog_item_id, b.number AS backlog_item_number, b.title AS backlog_item_title, q.asked_by, qm.display_name AS asked_by_name,
        q.answered_by, COALESCE(a.given_by_name, wm.display_name) AS answered_by_name, q.answered_at, q.created_at, q.updated_at, a.body AS answer
   FROM stakeholder_questions q LEFT JOIN members am ON am.id = q.ask_member_id LEFT JOIN members qm ON qm.id = q.asked_by LEFT JOIN members wm ON wm.id = q.answered_by
        LEFT JOIN tickets k ON k.id = q.ticket_id LEFT JOIN backlog_items b ON b.id = q.backlog_item_id
        LEFT JOIN LATERAL (SELECT e.body, e.given_by_name FROM stakeholder_question_entries e WHERE e.question_id = q.id AND e.kind = 'answer' AND q.state = 'answered' ORDER BY e.id DESC LIMIT 1) a ON true";

function question_cast(array $q): array
{
    foreach (['question_id', 'business_process_id', 'ask_member_id', 'ticket_id', 'backlog_item_id', 'asked_by', 'answered_by'] as $k) {
        $q[$k] = $q[$k] === null ? null : (int) $q[$k];
    }
    return $q;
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
    $st = $pdo->prepare('SELECT e.id AS entry_id, e.kind, e.body, e.given_by_name, e.created_by, m.display_name AS created_by_name, e.created_at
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

/** What the caller may do to a question — the one place that says so. */
function question_may(array $q): array
{
    $read = has_right('projects.read');
    $write = has_right('projects.write');
    $approve = has_right('projects.approve');
    $me = (int) current_member_id();
    $asked = $q['ask_member_id'] === $me;
    $own = $q['asked_by'] === $me;
    $human = (current_member()['member_kind'] ?? '') === 'human';
    $sees = $read || $asked || $own;
    return ['see' => $sees,
            'edit' => $q['state'] === 'open' && (($own && $write) || $approve),
            'answer' => $human && ($read || $asked) && in_array($q['state'], ['open', 'answered'], true),
            'follow_up' => $sees && $q['state'] === 'open',
            'reopen' => $q['state'] === 'answered' && ($write || $own),
            'withdraw' => ($q['state'] === 'open' && $own && $write) || ($approve && $q['state'] !== 'withdrawn')];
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
function save_question(PDO $pdo, ?int $id, array $f, int $by): int
{
    $args = ['q' => $f['question'], 'd' => $f['detail'], 'bp' => $f['business_process_id'], 'ak' => $f['ask_kind'], 'am' => $f['ask_member_id'], 't' => $f['ticket_id'], 'b' => $f['backlog_item_id']];
    if ($id === null) {
        $st = $pdo->prepare('INSERT INTO stakeholder_questions (question, detail, business_process_id, ask_kind, ask_member_id, ticket_id, backlog_item_id, asked_by) VALUES (:q, :d, :bp, :ak, :am, :t, :b, :by) RETURNING id');
        $st->execute($args + ['by' => $by]);
        return (int) $st->fetchColumn();
    }
    if (lock_question($pdo, $id) !== 'open') {
        throw new DomainException('Only an open question can be changed.');
    }
    $pdo->prepare('UPDATE stakeholder_questions SET question = :q, detail = :d, business_process_id = :bp, ask_kind = :ak, ask_member_id = :am, ticket_id = :t, backlog_item_id = :b, updated_at = now() WHERE id = :id')->execute($args + ['id' => $id]);
    return $id;
}

function add_question_entry(PDO $pdo, int $id, string $kind, ?string $body, ?string $givenBy, int $by): void
{
    $pdo->prepare('INSERT INTO stakeholder_question_entries (question_id, kind, body, given_by_name, created_by) VALUES (:q, :k, :b, :g, :by)')->execute(['q' => $id, 'k' => $kind, 'b' => $body, 'g' => $givenBy, 'by' => $by]);
}

/** Answer an open question, or give a better answer to an answered one: the new answer stands, the earlier one stays in the thread. Answers the state it was in. */
function answer_question(PDO $pdo, int $id, string $body, ?string $givenBy, int $by): string
{
    $from = lock_question($pdo, $id);
    if ($from === 'withdrawn') {
        throw new DomainException('The question was withdrawn; it takes no answer.');
    }
    add_question_entry($pdo, $id, 'answer', $body, $givenBy, $by);
    $pdo->prepare("UPDATE stakeholder_questions SET state = 'answered', answered_by = :by, answered_at = now(), updated_at = now() WHERE id = :id")->execute(['by' => $by, 'id' => $id]);
    return $from;
}

/** The answer did not settle it: open again, with what is still not known. */
function reopen_question(PDO $pdo, int $id, string $body, int $by): void
{
    if (lock_question($pdo, $id) !== 'answered') {
        throw new DomainException('Only an answered question can be asked again.');
    }
    add_question_entry($pdo, $id, 'reopened', $body, null, $by);
    $pdo->prepare("UPDATE stakeholder_questions SET state = 'open', answered_by = NULL, answered_at = NULL, updated_at = now() WHERE id = :id")->execute(['id' => $id]);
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
    $pdo->prepare("UPDATE stakeholder_questions SET state = 'withdrawn', answered_by = NULL, answered_at = NULL, updated_at = now() WHERE id = :id")->execute(['id' => $id]);
    return $from;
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
    }
    $st = $pdo->query("SELECT e.question_id, e.kind, e.created_at, COALESCE(e.given_by_name, m.display_name) AS who FROM stakeholder_question_entries e LEFT JOIN members m ON m.id = e.created_by
                        WHERE e.question_id IN (" . implode(',', array_keys($byId)) . ") AND e.kind <> 'follow_up' ORDER BY e.id DESC LIMIT 200");
    foreach ($st->fetchAll() as $e) {
        $q = $byId[(int) $e['question_id']];
        $ev[] = ['at' => $e['created_at'], 'who' => $e['who'], 'icon' => $e['kind'] === 'answer' ? 'check-circle' : 'help-circle',
                 'words' => 'Question ' . $q['number'] . ' ' . ['answer' => 'answered', 'reopened' => 'asked again', 'withdrawn' => 'withdrawn'][$e['kind']], 'url' => '/projects/questions/' . $q['question_id'], 'process' => $under($q['business_process_id'])];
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
            'asked' => ['at' => json_ts($q['created_at']), 'by' => $q['asked_by_name']],
            'answer' => $q['state'] !== 'answered' ? null : ['body' => $q['answer'], 'by' => $q['answered_by_name'], 'at' => json_ts($q['answered_at'])],
            'updated_at' => json_ts($q['updated_at'])];
}

function present_question_entry(array $e): array
{
    return ['entry_id' => (int) $e['entry_id'], 'kind' => $e['kind'], 'body' => $e['body'], 'by' => $e['created_by_name'], 'given_by' => $e['given_by_name'], 'at' => json_ts($e['created_at'])];
}
