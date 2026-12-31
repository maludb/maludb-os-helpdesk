<?php
declare(strict_types=1);

/** The prelude of every Projects screen and handler (db/022; docs/build-specs/projects.md): the ticket prelude (a backlog item comes from a ticket), then this feature's files. */
require_once dirname(__DIR__) . '/tickets/handler.php';
require_once __DIR__ . '/queries.php';
require_once __DIR__ . '/write.php';
require_once __DIR__ . '/present.php';
require_once dirname(__DIR__) . '/tests/handler.php';              // business processes (db/019) hang under a project's modules (db/023)
require_once __DIR__ . '/structure.php';
require_once __DIR__ . '/process.php';
require_once __DIR__ . '/questions.php';                                 // stakeholder questions (db/026)
require_once __DIR__ . '/documents.php';                                 // project documents (db/028)

/** Words from the request, trimmed: null when empty; an error when over the limit. A field left out keeps what it had. */
function project_words(string $name, int $max, string $label, array &$errors, ?string $keep = null): ?string
{
    if (!req_has($name)) {
        return $keep;
    }
    $v = trim(str_replace("\r\n", "\n", (string) req_val($name)));
    if (mb_strlen($v) > $max) {
        $errors[$name] = $label . ' is at most ' . number_format($max) . ' characters.';
        return $keep;
    }
    return $v === '' ? null : $v;
}

/** A day (YYYY-MM-DD) from the request, or null when empty. */
function project_day(string $name, string $label, array &$errors, ?string $keep = null): ?string
{
    if (!req_has($name)) {
        return $keep;
    }
    $v = trim((string) req_val($name));
    if ($v === '') {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
    if ($d === false || $d->format('Y-m-d') !== $v) {
        $errors[$name] = $label . ' is a day, as 2027-01-15.';
        return $keep;
    }
    return $v;
}

/**
 * The gate of every screen and handler on one backlog item: the record, for those who see the backlog (projects.read) — and for
 * anyone who may see the ticket it came from (the requester follows what became of their ticket; they change nothing: every
 * write asks for projects.write or projects.approve after this). To the others it does not exist.
 */
function backlog_item_from_request(PDO $pdo): array
{
    require_login();
    $id = request_integer('backlog_item') ?? request_integer('id') ?? refuse(404, 'Backlog item not found.');
    $b = find_backlog_item($pdo, $id) ?? refuse(404, 'Backlog item not found.');
    if (!has_right('projects.read') && !$b['ticket_visible']) {
        refuse(404, 'Backlog item not found.');
    }
    return $b;
}

/** The gate of a change to an item's artifacts, title or description: the right to write, and a draft. */
function draft_backlog_item(PDO $pdo): array
{
    $b = backlog_item_from_request($pdo);
    require_right('projects.write');
    if ($b['state'] !== 'draft') {
        refuse(422, backlog_locked_words($b));
    }
    return $b;
}

function backlog_locked_words(array $b): string
{
    return match ($b['state']) {
        'awaiting_approval' => $b['number'] . ' is waiting for approval, so it cannot be changed. Take it back or have it sent back first.',
        'approved' => $b['number'] . ' is approved: what was approved is what is there. A lead sends it back to change it.',
        'dropped' => $b['number'] . ' was dropped and can no longer be changed.',
        default => $b['number'] . ' is ' . strtolower(BACKLOG_STATES[$b['state']][0]) . ' and can no longer be changed.',
    };
}

function backlog_log(PDO $pdo, array $b, string $action, array $opts = []): void
{
    log_activity($pdo, $action, 'backlog_item', $b['backlog_item_id'], $opts);
}
