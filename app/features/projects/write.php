<?php
declare(strict_types=1);

/**
 * Projects — the writers (db/022). Every function runs inside the handler's transaction; a refusal is a DomainException
 * with the sentence the person reads (hd_guard() turns it into a 422). A change of state locks the item's row first and
 * checks the state it finds there, so two people pressing at once cannot both win.
 */

/** The item's state, its row locked for this transaction. */
function lock_backlog_item(PDO $pdo, int $id): string
{
    $st = $pdo->prepare('SELECT state FROM backlog_items WHERE id = :id FOR UPDATE');
    $st->execute(['id' => $id]);
    $state = $st->fetchColumn();
    if ($state === false) {
        throw new DomainException('Not found.');
    }
    return (string) $state;
}

/** Create (id null) or change a backlog item. $f: title, description, kind, priority, ticket_id, sprint_id. A new item from a ticket puts that ticket on the backlog (db/021). */
function save_backlog_item(PDO $pdo, ?int $id, array $f, int $by): int
{
    $args = ['title' => $f['title'], 'd' => $f['description'], 'kind' => $f['kind'], 'p' => $f['priority'], 's' => $f['sprint_id'], 'bp' => $f['business_process_id'] ?? null];
    if ($id === null) {
        $st = $pdo->prepare('INSERT INTO backlog_items (title, description, kind, priority, sprint_id, business_process_id, ticket_id, owner_member_id, created_by) VALUES (:title, :d, :kind, :p, :s, :bp, :t, :by, :by2) RETURNING id');
        $st->execute($args + ['t' => $f['ticket_id'], 'by' => $by, 'by2' => $by]);
        $id = (int) $st->fetchColumn();
        if ($f['ticket_id'] !== null) {
            $pdo->prepare('UPDATE tickets SET backlog = true WHERE id = :t AND NOT backlog')->execute(['t' => $f['ticket_id']]);
        }
        return $id;
    }
    $pdo->prepare('UPDATE backlog_items SET title = :title, description = :d, kind = :kind, priority = :p, sprint_id = :s, business_process_id = :bp, updated_at = now() WHERE id = :id')->execute($args + ['id' => $id]);
    return $id;
}

/** Add (artifactId null) or change an artifact of a draft item. One build prompt an item. Answers the artifact's id. */
function save_backlog_artifact(PDO $pdo, int $itemId, ?int $artifactId, string $kind, ?string $title, string $body, int $by): int
{
    if (lock_backlog_item($pdo, $itemId) !== 'draft') {
        throw new DomainException('Only a draft can be changed.');
    }
    try {
        if ($artifactId === null) {
            $st = $pdo->prepare('INSERT INTO backlog_artifacts (backlog_item_id, kind, title, body, created_by, updated_by) VALUES (:i, :k, :t, :b, :by, :by2) RETURNING id');
            $st->execute(['i' => $itemId, 'k' => $kind, 't' => $title, 'b' => $body, 'by' => $by, 'by2' => $by]);
            $artifactId = (int) $st->fetchColumn();
        } else {
            $st = $pdo->prepare('UPDATE backlog_artifacts SET kind = :k, title = :t, body = :b, updated_by = :by, updated_at = now() WHERE id = :a AND backlog_item_id = :i');
            $st->execute(['k' => $kind, 't' => $title, 'b' => $body, 'by' => $by, 'a' => $artifactId, 'i' => $itemId]);
            if ($st->rowCount() !== 1) {
                throw new DomainException('That artifact is not in this backlog item.');
            }
        }
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23505') {
            throw new DomainException('This item already has a build prompt. Change that one.');
        }
        throw $e;
    }
    $pdo->prepare('UPDATE backlog_items SET updated_at = now() WHERE id = :id')->execute(['id' => $itemId]);
    return $artifactId;
}

function remove_backlog_artifact(PDO $pdo, int $itemId, int $artifactId): array
{
    if (lock_backlog_item($pdo, $itemId) !== 'draft') {
        throw new DomainException('Only a draft can be changed.');
    }
    $st = $pdo->prepare('DELETE FROM backlog_artifacts WHERE id = :a AND backlog_item_id = :i RETURNING kind, title');
    $st->execute(['a' => $artifactId, 'i' => $itemId]);
    $gone = $st->fetch();
    if ($gone === false) {
        throw new DomainException('That artifact is not in this backlog item.');
    }
    $pdo->prepare('UPDATE backlog_items SET updated_at = now() WHERE id = :id')->execute(['id' => $itemId]);
    return $gone;
}

/** One line in the record of decisions, with the build prompt as it stands now. Answers the prompt's fingerprint (or null). */
function record_backlog_decision(PDO $pdo, int $itemId, string $decision, ?string $note, int $by): ?string
{
    $prompt = backlog_prompt($pdo, $itemId);
    $sha = $prompt === null ? null : hash('sha256', $prompt);
    $pdo->prepare('INSERT INTO backlog_decisions (backlog_item_id, decision, note, prompt, prompt_sha256, member_id) VALUES (:i, :d, :n, :p, :s, :by)')
        ->execute(['i' => $itemId, 'd' => $decision, 'n' => $note, 'p' => $prompt, 's' => $sha, 'by' => $by]);
    return $sha;
}

/** Draft → Awaiting approval: the item must have its build prompt. From here its artifacts are locked. */
function submit_backlog_item(PDO $pdo, int $id, ?string $note, int $by): ?string
{
    if (lock_backlog_item($pdo, $id) !== 'draft') {
        throw new DomainException('Only a draft can be submitted for approval.');
    }
    if (backlog_prompt($pdo, $id) === null) {
        throw new DomainException('Write the build prompt first: it is what gets approved.');
    }
    $pdo->prepare("UPDATE backlog_items SET state = 'awaiting_approval', submitted_at = now(), submitted_by = :by, approved_at = NULL, approved_by = NULL, updated_at = now() WHERE id = :id")->execute(['by' => $by, 'id' => $id]);
    return record_backlog_decision($pdo, $id, 'submitted', $note, $by);
}

/** Awaiting approval → Approved: the build prompt, exactly as it stands, may be run. */
function approve_backlog_item(PDO $pdo, int $id, ?string $note, int $by): ?string
{
    if (lock_backlog_item($pdo, $id) !== 'awaiting_approval') {
        throw new DomainException('Only an item that is waiting for approval can be approved.');
    }
    $pdo->prepare("UPDATE backlog_items SET state = 'approved', approved_at = now(), approved_by = :by, updated_at = now() WHERE id = :id")->execute(['by' => $by, 'id' => $id]);
    return record_backlog_decision($pdo, $id, 'approved', $note, $by);
}

/** Awaiting approval or Approved → Draft: it can be changed again; an approval it had no longer stands. $decision: sent_back (an approver) or taken_back (the one who submitted). */
function return_backlog_item(PDO $pdo, int $id, string $decision, ?string $note, int $by): string
{
    $state = lock_backlog_item($pdo, $id);
    if (!in_array($state, $decision === 'taken_back' ? ['awaiting_approval'] : ['awaiting_approval', 'approved'], true)) {
        throw new DomainException($decision === 'taken_back' ? 'Only an item that is waiting for approval can be taken back.' : 'Only an item that is waiting for approval, or approved, can be sent back.');
    }
    record_backlog_decision($pdo, $id, $decision, $note, $by);
    $pdo->prepare("UPDATE backlog_items SET state = 'draft', approved_at = NULL, approved_by = NULL, updated_at = now() WHERE id = :id")->execute(['id' => $id]);
    return $state;
}

/** Out of the backlog: it keeps its artifacts and its record, and can no longer be changed. */
function drop_backlog_item(PDO $pdo, int $id, ?string $note, int $by): string
{
    $state = lock_backlog_item($pdo, $id);
    if (!in_array($state, ['draft', 'awaiting_approval', 'approved'], true)) {
        throw new DomainException('That item can no longer be dropped.');
    }
    record_backlog_decision($pdo, $id, 'dropped', $note, $by);
    $pdo->prepare("UPDATE backlog_items SET state = 'dropped', approved_at = NULL, approved_by = NULL, updated_at = now() WHERE id = :id")->execute(['id' => $id]);
    return $state;
}

/** Add (id null) or change a sprint. One sprint is active at a time. */
function save_sprint(PDO $pdo, ?int $id, array $f, int $by): int
{
    if ($f['state'] === 'active') {
        $st = $pdo->prepare("SELECT name FROM sprints WHERE state = 'active' AND id <> :id");
        $st->execute(['id' => $id ?? 0]);
        if (($other = $st->fetchColumn()) !== false) {
            throw new DomainException($other . ' is the active sprint. Close it first.');
        }
    }
    $args = ['n' => $f['name'], 'g' => $f['goal'], 'a' => $f['starts_on'], 'z' => $f['ends_on'], 's' => $f['state']];
    try {
        if ($id === null) {
            $st = $pdo->prepare('INSERT INTO sprints (name, goal, starts_on, ends_on, state, created_by) VALUES (:n, :g, :a, :z, :s, :by) RETURNING id');
            $st->execute($args + ['by' => $by]);
            return (int) $st->fetchColumn();
        }
        $pdo->prepare('UPDATE sprints SET name = :n, goal = :g, starts_on = :a, ends_on = :z, state = :s, updated_at = now() WHERE id = :id')->execute($args + ['id' => $id]);
        return $id;
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23505') {
            throw new DomainException('There is already a sprint called ' . $f['name'] . '.');
        }
        throw $e;
    }
}
