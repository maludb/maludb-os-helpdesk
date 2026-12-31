<?php
declare(strict_types=1);

/**
 * One business process as a dashboard (db/025; docs/build-specs/projects.md §9): where it sits in the tree, what it is, the
 * tickets and test cases that name it, the backlog items that change it, the sprints those items were planned into, and its
 * history. Everything counts the process and every process under it. Tickets are shown as far as the caller may see tickets
 * (mcp_tickets decides); a test case as far as test_case_visible() lets them.
 */

/** The process with its place in the tree: `ancestors` (top first, [process_id, name]), `children` (rows), `tree_ids` (it and everything under it), `module`, `project`. Null when there is none. */
function process_dashboard_place(PDO $pdo, int $id): ?array
{
    $all = [];
    foreach (find_business_processes($pdo, true) as $p) {
        $all[$p['process_id']] = $p;
    }
    if (!isset($all[$id])) {
        return null;
    }
    $bp = $all[$id];
    $ancestors = [];
    for ($up = $bp['parent_id'], $n = 0; $up !== null && isset($all[$up]) && $n < 50; $up = $all[$up]['parent_id'], $n++) {
        array_unshift($ancestors, ['process_id' => $up, 'name' => $all[$up]['name']]);
    }
    $kids = [];
    foreach ($all as $p) {
        if ($p['parent_id'] !== null) {
            $kids[$p['parent_id']][] = $p['process_id'];
        }
    }
    $tree = [$id];
    for ($i = 0; $i < count($tree) && $i < 5000; $i++) {
        foreach ($kids[$tree[$i]] ?? [] as $k) {
            $tree[] = $k;
        }
    }
    $module = $bp['module_id'] === null ? null : find_project_module($pdo, $bp['module_id']);
    return ['process' => $bp, 'ancestors' => $ancestors, 'tree_ids' => $tree, 'module' => $module,
            'children' => array_values(array_filter($all, static fn (array $p): bool => $p['parent_id'] === $id && $p['archived_at'] === null)),
            'all' => array_values(array_filter($all, static fn (array $p): bool => $p['archived_at'] === null))];
}

/** The tickets that name one of these processes, newest activity first, as far as the caller may see tickets: [rows, how many there are in all]. Each row carries business_process_id. */
function find_process_tickets(PDO $pdo, array $ids, int $limit = 25): array
{
    $in = implode(',', array_map('intval', $ids));
    $st = $pdo->query("SELECT t.*, k.business_process_id, k.backlog FROM mcp_tickets t JOIN tickets k ON k.id = t.ticket_id WHERE k.business_process_id IN ($in) ORDER BY t.last_activity_at DESC, t.ticket_id DESC LIMIT " . (int) $limit);
    $rows = array_map(static function (array $t): array {
        $t = ticket_cast($t);
        $t['business_process_id'] = (int) $t['business_process_id'];
        $t['backlog'] = in_array($t['backlog'], [true, 't', 1, '1'], true);
        return $t;
    }, $st->fetchAll());
    $seen = (int) $pdo->query("SELECT count(*) FROM mcp_tickets t JOIN tickets k ON k.id = t.ticket_id WHERE k.business_process_id IN ($in)")->fetchColumn();
    $open = (int) $pdo->query("SELECT count(*) FROM mcp_tickets t JOIN tickets k ON k.id = t.ticket_id WHERE k.business_process_id IN ($in) AND t.status_category IN ('" . implode("', '", OPEN_CATEGORIES) . "')")->fetchColumn();
    $total = (int) $pdo->query("SELECT count(*) FROM tickets WHERE business_process_id IN ($in)")->fetchColumn();
    return [$rows, ['seen' => $seen, 'open' => $open, 'hidden' => max(0, $total - $seen)]];
}

/** The backlog items that change one of these processes: the item's own process, or — when it has none — its ticket's. Newest first. */
function find_process_backlog_items(PDO $pdo, array $ids, int $limit = 200): array
{
    $in = implode(',', array_map('intval', $ids));
    $st = $pdo->query(BACKLOG_ITEM_SELECT . " WHERE COALESCE(b.business_process_id, k.business_process_id) IN ($in) ORDER BY b.id DESC LIMIT " . (int) $limit);
    return backlog_items_hide_tickets($pdo, array_map('backlog_item_cast', $st->fetchAll()));
}

/** The sprints these items were planned into, the active one first, then the latest: each sprint's row with `items` (its items for this process) and `done` (how many of them are done). */
function process_sprints(PDO $pdo, array $items): array
{
    $by = [];
    foreach ($items as $b) {
        if ($b['sprint_id'] !== null) {
            $by[$b['sprint_id']][] = $b;
        }
    }
    $out = [];
    foreach (find_sprints($pdo, true) as $s) {
        if (isset($by[$s['sprint_id']])) {
            $mine = $by[$s['sprint_id']];
            $out[] = $s + ['items' => $mine, 'done' => count(array_filter($mine, static fn (array $b): bool => $b['state'] === 'done'))];
        }
    }
    return $out;
}

/**
 * The history, newest first: what was done to the process itself and to the processes under it (added, renamed, moved,
 * described, archived, restored), the tickets filed against them, the test cases written and made ready, and the backlog
 * items — added, planned into a sprint, submitted, approved, sent back, dropped. Each event: at, who, icon, words, url (or null),
 * process (the name of the process under this one it happened to, or null).
 */
function process_history(PDO $pdo, array $place, array $tickets, array $cases, array $items, array $questions = [], int $limit = 60, array $documents = []): array
{
    $id = $place['process']['process_id'];
    $in = implode(',', array_map('intval', $place['tree_ids']));
    $names = [];
    foreach ($pdo->query("SELECT id, name FROM business_processes WHERE id IN ($in)")->fetchAll() as $r) {
        $names[(int) $r['id']] = (string) $r['name'];
    }
    $under = static fn (?int $pid): ?string => $pid === null || $pid === $id ? null : ($names[$pid] ?? null);
    $ev = [];
    $st = $pdo->query("SELECT a.occurred_at, a.action, a.entity_id, a.before, a.after, m.display_name FROM activity_log a LEFT JOIN members m ON m.id = a.actor_member_id
                        WHERE a.entity_type = 'business_process' AND a.entity_id IN ($in) AND a.action LIKE 'business\\_process.%' ORDER BY a.occurred_at DESC, a.id DESC LIMIT " . (int) $limit);
    foreach ($st->fetchAll() as $a) {
        $before = json_decode((string) ($a['before'] ?? 'null'), true);
        $after = json_decode((string) ($a['after'] ?? 'null'), true) ?: [];
        $pid = (int) $a['entity_id'];
        if ($a['action'] === 'business_process.archive') {
            $words = ['Archived'];
        } elseif ($a['action'] === 'business_process.restore') {
            $words = ['Restored'];
        } elseif ($before === null) {
            $words = ['Added'];
        } else {
            $words = [];
            if (array_key_exists('name', $after)) {
                $words[] = 'Renamed from "' . ($before['name'] ?? '') . '" to "' . $after['name'] . '"';
            }
            if (array_key_exists('parent_id', $after) || array_key_exists('module_id', $after)) {
                $words[] = 'Moved in the tree';
            }
            if (array_key_exists('description', $after)) {
                $words[] = $after['description'] === null ? 'Description removed' : (($before['description'] ?? null) === null ? 'Description written' : 'Description changed');
            }
            if ($words === []) {
                $words = ['Changed'];
            }
        }
        $ev[] = ['at' => $a['occurred_at'], 'who' => $a['display_name'], 'icon' => 'git-merge', 'words' => implode('; ', $words), 'url' => $pid === $id ? null : '/projects/processes/' . $pid, 'process' => $under($pid)];
    }
    foreach ($tickets as $t) {
        $ev[] = ['at' => $t['created_at'], 'who' => $t['requester_name'], 'icon' => 'message-square', 'words' => 'Ticket ' . $t['number'] . ' filed: ' . $t['subject'], 'url' => '/tickets/' . $t['ticket_id'], 'process' => $under($t['business_process_id'])];
    }
    foreach ($cases as $c) {
        $ev[] = ['at' => $c['created_at'], 'who' => $c['owner_name'], 'icon' => 'check-square', 'words' => 'Test case ' . $c['number'] . ' written: ' . $c['title'], 'url' => '/tests/' . $c['test_case_id'], 'process' => $under($c['business_process_id'])];
        if ($c['ready_at'] !== null) {
            $ev[] = ['at' => $c['ready_at'], 'who' => null, 'icon' => 'check-square', 'words' => 'Test case ' . $c['number'] . ' made ready', 'url' => '/tests/' . $c['test_case_id'], 'process' => $under($c['business_process_id'])];
        }
    }
    if ($items !== []) {
        $byId = [];
        foreach ($items as $b) {
            $byId[$b['backlog_item_id']] = $b;
        }
        $bin = implode(',', array_keys($byId));
        $sprintNames = [];
        foreach ($pdo->query('SELECT id, name FROM sprints')->fetchAll() as $r) {
            $sprintNames[(int) $r['id']] = (string) $r['name'];
        }
        $st = $pdo->query("SELECT a.occurred_at, a.action, a.entity_id, a.after, m.display_name FROM activity_log a LEFT JOIN members m ON m.id = a.actor_member_id
                            WHERE a.entity_type = 'backlog_item' AND a.entity_id IN ($bin) AND a.action IN ('backlog_item.create', 'backlog_item.update', 'backlog_item.plan') ORDER BY a.occurred_at DESC, a.id DESC LIMIT 200");
        foreach ($st->fetchAll() as $a) {
            $b = $byId[(int) $a['entity_id']];
            $after = json_decode((string) ($a['after'] ?? 'null'), true) ?: [];
            $words = null;
            if ($a['action'] === 'backlog_item.create') {
                $words = 'Backlog item ' . $b['number'] . ' added: ' . $b['title'] . (isset($after['sprint_id'], $sprintNames[(int) $after['sprint_id']]) ? ' (in ' . $sprintNames[(int) $after['sprint_id']] . ')' : '');
            } elseif (array_key_exists('sprint_id', $after)) {
                $words = $after['sprint_id'] === null ? $b['number'] . ' taken out of its sprint' : $b['number'] . ' planned into ' . ($sprintNames[(int) $after['sprint_id']] ?? 'a sprint');
            }
            if ($words !== null) {
                $ev[] = ['at' => $a['occurred_at'], 'who' => $a['display_name'], 'icon' => 'layers', 'words' => $words, 'url' => '/projects/backlog/' . $b['backlog_item_id'], 'process' => $under($b['process_id'])];
            }
        }
        $st = $pdo->query("SELECT d.backlog_item_id, d.decision, d.decided_at, m.display_name FROM backlog_decisions d LEFT JOIN members m ON m.id = d.member_id WHERE d.backlog_item_id IN ($bin) ORDER BY d.id DESC LIMIT 200");
        foreach ($st->fetchAll() as $d) {
            $b = $byId[(int) $d['backlog_item_id']];
            $ev[] = ['at' => $d['decided_at'], 'who' => $d['display_name'], 'icon' => $d['decision'] === 'approved' ? 'check-circle' : 'layers',
                     'words' => $b['number'] . ': ' . ($d['display_name'] ?? 'someone') . ' ' . (DECISION_WORDS[$d['decision']] ?? $d['decision']), 'url' => '/projects/backlog/' . $b['backlog_item_id'], 'process' => $under($b['process_id'])];
        }
    }
    $ev = array_merge($ev, question_history_events($pdo, $questions, $under));                     // db/026: asked, answered, asked again, withdrawn
    $ev = array_merge($ev, document_history_events($documents, $under));                           // db/028: uploaded
    usort($ev, static fn (array $a, array $b): int => strcmp((string) $b['at'], (string) $a['at']));
    return array_slice($ev, 0, $limit);
}

function present_process_event(array $e): array
{
    return ['at' => json_ts($e['at']), 'by' => $e['who'], 'what' => $e['words'], 'url' => $e['url'], 'under' => $e['process']];
}
