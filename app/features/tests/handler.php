<?php
declare(strict_types=1);

/** The prelude of every test-case screen and handler (db/019): the ticket prelude (a test case lists its tickets), then this feature's files. */
require_once dirname(__DIR__) . '/tickets/handler.php';
require_once __DIR__ . '/queries.php';
require_once __DIR__ . '/write.php';
require_once __DIR__ . '/present.php';

/** The applications a test case can be about: key => name, from the kernel's list of what the person may open (this one left out). Empty when the kernel has not answered. */
function test_case_modules(): array
{
    $feed = function_exists('os_my_applications') ? os_my_applications() : null;
    $out = [];
    foreach ((is_array($feed) ? ($feed['applications'] ?? []) : []) as $a) {
        if (empty($a['current']) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', (string) ($a['key'] ?? ''))) {
            $out[(string) $a['key']] = (string) $a['name'];
        }
    }
    asort($out, SORT_NATURAL | SORT_FLAG_CASE);
    return $out;
}

/** One line of words from the request, or null when empty; an error when over the limit. */
function test_words(string $name, int $max, string $label, array &$errors, ?string $keep = null): ?string
{
    if (!req_has($name)) {
        return $keep;
    }
    $v = trim((string) req_val($name));
    if (mb_strlen($v) > $max) {
        $errors[$name] = $label . ' is at most ' . number_format($max) . ' characters.';
        return $keep;
    }
    return $v === '' ? null : $v;
}

/** The gate of a write on a test case: the record the caller may see, then may change. */
function editable_test_case(PDO $pdo): array
{
    $t = test_case_from_request($pdo);
    if (!can_edit_test_case($t)) {
        refuse($t['state'] === 'retired' ? 422 : 403, $t['state'] === 'retired' ? $t['number'] . ' is retired and can no longer be changed.'
            : ($t['state'] === 'ready' ? 'A ready test case is changed by a lead.' : 'Only its owner or a lead changes a draft.'));
    }
    return $t;
}

function test_log(PDO $pdo, array $t, string $action, array $opts = []): void
{
    log_activity($pdo, $action, 'test_case', $t['test_case_id'], $opts);
}
