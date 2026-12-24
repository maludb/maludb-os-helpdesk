<?php
declare(strict_types=1);

/**
 * Projects — the reads (db/022; docs/build-specs/projects.md, slice 1). Everyone holding projects.read sees every backlog
 * item, sprint and decision. The ticket an item came from is named only to those who may see that ticket (mcp_tickets
 * decides): find_backlog_item() and the lists blank it for the others.
 */

const BACKLOG_STATES = ['draft' => ['Draft', 'secondary'], 'awaiting_approval' => ['Awaiting approval', 'warning'], 'approved' => ['Approved', 'success'],
                        'in_build' => ['In build', 'primary'], 'done' => ['Done', 'dark'], 'dropped' => ['Dropped', 'dark']];
const BACKLOG_KINDS = ['story' => 'Story', 'defect' => 'Defect', 'task' => 'Task'];
const ARTIFACT_KINDS = ['story' => 'User story', 'acceptance' => 'Acceptance criteria', 'design' => 'Design note', 'test_plan' => 'Test plan', 'build_prompt' => 'Build prompt', 'other' => 'Other'];
const SPRINT_STATES = ['planned' => ['Planned', 'secondary'], 'active' => ['Active', 'success'], 'closed' => ['Closed', 'dark']];
const DECISION_WORDS = ['submitted' => 'submitted it for approval', 'approved' => 'approved the build prompt', 'sent_back' => 'sent it back', 'taken_back' => 'took it back', 'dropped' => 'dropped it'];

const BACKLOG_ITEM_SELECT = "SELECT b.id AS backlog_item_id, b.number, b.title, b.description, b.kind, b.priority, b.state, b.ticket_id, k.number AS ticket_number, k.subject AS ticket_subject,
        b.sprint_id, s.name AS sprint_name, s.state AS sprint_state, b.owner_member_id, om.display_name AS owner_name, b.submitted_at, b.submitted_by, sm.display_name AS submitted_by_name,
        b.approved_at, b.approved_by, am.display_name AS approved_by_name, b.created_at, b.updated_at,
        b.business_process_id, COALESCE(b.business_process_id, k.business_process_id) AS process_id, business_process_path(COALESCE(b.business_process_id, k.business_process_id)) AS business_process,
        (SELECT count(*) FROM backlog_artifacts a WHERE a.backlog_item_id = b.id) AS artifact_count,
        EXISTS (SELECT 1 FROM backlog_artifacts a WHERE a.backlog_item_id = b.id AND a.kind = 'build_prompt') AS has_prompt
   FROM backlog_items b LEFT JOIN tickets k ON k.id = b.ticket_id LEFT JOIN sprints s ON s.id = b.sprint_id LEFT JOIN members om ON om.id = b.owner_member_id
        LEFT JOIN members sm ON sm.id = b.submitted_by LEFT JOIN members am ON am.id = b.approved_by";

function backlog_item_cast(array $b): array
{
    foreach (['backlog_item_id', 'ticket_id', 'sprint_id', 'owner_member_id', 'submitted_by', 'approved_by', 'artifact_count', 'business_process_id', 'process_id'] as $k) {
        $b[$k] = $b[$k] === null ? null : (int) $b[$k];
    }
    $b['has_prompt'] = (bool) $b['has_prompt'];
    return $b;
}

/** Of these tickets, the ones the caller may see (mcp_tickets decides). */
function visible_ticket_ids(PDO $pdo, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if ($ids === []) {
        return [];
    }
    return array_map('intval', $pdo->query('SELECT ticket_id FROM mcp_tickets WHERE ticket_id IN (' . implode(',', $ids) . ')')->fetchAll(PDO::FETCH_COLUMN));
}

/** Blank the ticket's number and subject on the items whose ticket the caller may not see; `ticket_visible` says which. */
function backlog_items_hide_tickets(PDO $pdo, array $rows): array
{
    $seen = visible_ticket_ids($pdo, array_column($rows, 'ticket_id'));
    foreach ($rows as &$b) {
        $b['ticket_visible'] = $b['ticket_id'] !== null && in_array($b['ticket_id'], $seen, true);
        if (!$b['ticket_visible']) {
            $b['ticket_number'] = null;
            $b['ticket_subject'] = null;
        }
    }
    return $rows;
}

/** The filters of the backlog: q (number or title), state (one, or all; by default what is not done or dropped), kind, sprint (an id, or none), ticket, mine. */
function backlog_items_where(array $f): array
{
    $w = ['true'];
    $args = [];
    if (($f['q'] ?? '') !== '') {
        $w[] = '(b.title ILIKE :q OR b.number ILIKE :q)';
        $args['q'] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $f['q']) . '%';
    }
    if (isset(BACKLOG_STATES[$f['state'] ?? ''])) {
        $w[] = 'b.state = :state';
        $args['state'] = (string) $f['state'];
    } elseif (($f['state'] ?? '') !== 'all') {
        $w[] = "b.state NOT IN ('done', 'dropped')";
    }
    if (isset(BACKLOG_KINDS[$f['kind'] ?? ''])) {
        $w[] = 'b.kind = :kind';
        $args['kind'] = (string) $f['kind'];
    }
    if (($f['sprint'] ?? '') === 'none') {
        $w[] = 'b.sprint_id IS NULL';
    } elseif (!empty($f['sprint'])) {
        $w[] = 'b.sprint_id = :sprint';
        $args['sprint'] = (int) $f['sprint'];
    }
    if (!empty($f['ticket'])) {
        $w[] = 'b.ticket_id = :ticket';
        $args['ticket'] = (int) $f['ticket'];
    }
    if (!empty($f['mine'])) {
        $w[] = 'b.owner_member_id = :mine';
        $args['mine'] = (int) current_member_id();
    }
    return [implode(' AND ', $w), $args];
}

function find_backlog_items(PDO $pdo, array $filters, int $limit = 50, int $offset = 0): array
{
    [$where, $args] = backlog_items_where($filters);
    $st = $pdo->prepare(BACKLOG_ITEM_SELECT . ' WHERE ' . $where . " ORDER BY array_position(ARRAY['urgent', 'high', 'normal', 'low'], b.priority), b.id LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset);
    $st->execute($args);
    return backlog_items_hide_tickets($pdo, array_map('backlog_item_cast', $st->fetchAll()));
}

function find_backlog_item(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(BACKLOG_ITEM_SELECT . ' WHERE b.id = :id');
    $st->execute(['id' => $id]);
    $b = $st->fetch();
    return $b === false ? null : backlog_items_hide_tickets($pdo, [backlog_item_cast($b)])[0];
}

/** How many items in each state (the backlog's counters). */
function backlog_state_counts(PDO $pdo): array
{
    $out = array_fill_keys(array_keys(BACKLOG_STATES), 0);
    foreach ($pdo->query('SELECT state, count(*) AS n FROM backlog_items GROUP BY state')->fetchAll() as $r) {
        $out[$r['state']] = (int) $r['n'];
    }
    return $out;
}

/** The artifacts of an item: the build prompt first, then the others in the order they were written. */
function find_backlog_artifacts(PDO $pdo, int $itemId): array
{
    $st = $pdo->prepare("SELECT a.id AS artifact_id, a.backlog_item_id, a.kind, a.title, a.body, a.created_by, cm.display_name AS created_by_name, a.updated_by, um.display_name AS updated_by_name, a.created_at, a.updated_at
                           FROM backlog_artifacts a LEFT JOIN members cm ON cm.id = a.created_by LEFT JOIN members um ON um.id = a.updated_by
                          WHERE a.backlog_item_id = :id ORDER BY (a.kind = 'build_prompt') DESC, a.id");
    $st->execute(['id' => $itemId]);
    return array_map(static fn (array $a): array => ['artifact_id' => (int) $a['artifact_id'], 'backlog_item_id' => (int) $a['backlog_item_id']] + $a, $st->fetchAll());
}

function find_backlog_artifact(PDO $pdo, int $itemId, int $artifactId): ?array
{
    foreach (find_backlog_artifacts($pdo, $itemId) as $a) {
        if ($a['artifact_id'] === $artifactId) {
            return $a;
        }
    }
    return null;
}

/** The build prompt of an item as it stands, or null. */
function backlog_prompt(PDO $pdo, int $itemId): ?string
{
    $st = $pdo->prepare("SELECT body FROM backlog_artifacts WHERE backlog_item_id = :id AND kind = 'build_prompt'");
    $st->execute(['id' => $itemId]);
    $v = $st->fetchColumn();
    return $v === false ? null : (string) $v;
}

/** What was decided on an item, the newest first. */
function find_backlog_decisions(PDO $pdo, int $itemId): array
{
    $st = $pdo->prepare('SELECT d.id AS decision_id, d.backlog_item_id, d.decision, d.note, d.prompt_sha256, d.member_id, m.display_name AS member_name, d.decided_at
                           FROM backlog_decisions d LEFT JOIN members m ON m.id = d.member_id WHERE d.backlog_item_id = :id ORDER BY d.id DESC');
    $st->execute(['id' => $itemId]);
    return $st->fetchAll();
}

/** The latest approvals and returns across the backlog (the Approvals screen's "Decided lately"). */
function find_recent_decisions(PDO $pdo, int $limit = 20): array
{
    $st = $pdo->query("SELECT d.id AS decision_id, d.backlog_item_id, b.number, b.title, d.decision, d.note, d.member_id, m.display_name AS member_name, d.decided_at
                         FROM backlog_decisions d JOIN backlog_items b ON b.id = d.backlog_item_id LEFT JOIN members m ON m.id = d.member_id
                        WHERE d.decision IN ('approved', 'sent_back') ORDER BY d.id DESC LIMIT " . (int) $limit);
    return $st->fetchAll();
}

/** May the caller take the action on the item as it stands? The handlers ask the same questions. */
function backlog_may(array $b): array
{
    $write = has_right('projects.write');
    $approve = has_right('projects.approve');
    $me = (int) current_member_id();
    return ['edit' => $write && $b['state'] === 'draft',
            'plan' => $write && !in_array($b['state'], ['done', 'dropped'], true),
            'submit' => $write && $b['state'] === 'draft' && $b['has_prompt'],
            'approve' => $approve && $b['state'] === 'awaiting_approval',
            'send_back' => ($approve && in_array($b['state'], ['awaiting_approval', 'approved'], true)) || ($write && $b['state'] === 'awaiting_approval' && $b['submitted_by'] === $me),
            'drop' => $approve && in_array($b['state'], ['draft', 'awaiting_approval', 'approved'], true)];
}

/** The backlog items of a ticket (for the ticket's screen). */
function find_ticket_backlog_items(PDO $pdo, int $ticketId): array
{
    $st = $pdo->prepare('SELECT id AS backlog_item_id, number, title, state FROM backlog_items WHERE ticket_id = :t ORDER BY id');
    $st->execute(['t' => $ticketId]);
    return $st->fetchAll();
}

/** Tickets entered for the backlog (db/021) that have no backlog item yet, as far as the caller may see tickets. */
function find_tickets_waiting_for_backlog(PDO $pdo, int $limit = 25): array
{
    $st = $pdo->query("SELECT t.* FROM mcp_tickets t WHERE t.status_category IN ('" . implode("', '", OPEN_CATEGORIES) . "')
                          AND t.ticket_id IN (SELECT k.id FROM tickets k WHERE k.backlog AND NOT EXISTS (SELECT 1 FROM backlog_items b WHERE b.ticket_id = k.id))
                        ORDER BY t.created_at, t.ticket_id LIMIT " . (int) $limit);
    return array_map('ticket_cast', $st->fetchAll());
}

// ---- sprints -------------------------------------------------------------------------------------------------------------
const SPRINT_SELECT = "SELECT s.id AS sprint_id, s.name, s.goal, s.starts_on, s.ends_on, s.state, s.created_at, s.updated_at,
        (SELECT count(*) FROM backlog_items b WHERE b.sprint_id = s.id AND b.state <> 'dropped') AS item_count,
        (SELECT count(*) FROM backlog_items b WHERE b.sprint_id = s.id AND b.state IN ('approved', 'in_build', 'done')) AS approved_count,
        (SELECT count(*) FROM backlog_items b WHERE b.sprint_id = s.id AND b.state = 'done') AS done_count
   FROM sprints s";

function sprint_cast(array $s): array
{
    foreach (['sprint_id', 'item_count', 'approved_count', 'done_count'] as $k) {
        $s[$k] = (int) $s[$k];
    }
    return $s;
}

/** The sprints: the active first, then the planned, then (when asked) the closed. */
function find_sprints(PDO $pdo, bool $withClosed = false): array
{
    $st = $pdo->query(SPRINT_SELECT . ($withClosed ? '' : " WHERE s.state <> 'closed'") . " ORDER BY array_position(ARRAY['active', 'planned', 'closed'], s.state), s.starts_on NULLS LAST, s.id");
    return array_map('sprint_cast', $st->fetchAll());
}

function find_sprint(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(SPRINT_SELECT . ' WHERE s.id = :id');
    $st->execute(['id' => $id]);
    $s = $st->fetch();
    return $s === false ? null : sprint_cast($s);
}
