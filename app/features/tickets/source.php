<?php
declare(strict_types=1);

/**
 * Where a ticket was reported from (db/017; docs/crp-proposal.md §4.1). Another application's Helpdesk button sends
 * `source_app` (its catalog key), `source_url` (the screen's address) and `source_title` (the screen's title). They are a
 * hint from the person's browser: nothing is granted by them, the address is accepted only on this installation's own
 * domain, and — when the kernel answers — the application only if the person may open it.
 */

/** The host part every application of this installation shares: `helpdesk.example.com` → `example.com`; an address or a bare name → itself. */
function source_home_domain(): string
{
    $host = strtolower((string) parse_url(app_url(), PHP_URL_HOST));
    if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false || substr_count($host, '.') < 2) {
        return $host;
    }
    return substr($host, strpos($host, '.') + 1);
}

/** The name people know an application by: the kernel's, else the key with a capital. Null when the kernel says the person may not open it. */
function source_app_name(string $key): ?string
{
    $feed = function_exists('os_my_applications') ? os_my_applications() : null;
    if (is_array($feed) && !empty($feed['applications'])) {
        foreach ($feed['applications'] as $a) {
            if (($a['key'] ?? '') === $key) {
                return (string) $a['name'];
            }
        }
        return null;
    }
    return ucfirst(str_replace('_', ' ', $key));
}

/**
 * The source the request names: null when it names none, false when what it names is refused, else
 * {app, app_name, url, path, title}. $in defaults to the request's own parameters.
 */
function ticket_source_from_request(?array $in = null): array|false|null
{
    $in ??= $_POST + $_GET;
    $get = static fn (string $k): string => is_scalar($in[$k] ?? null) ? trim((string) $in[$k]) : '';
    $app = $get('source_app');
    $url = $get('source_url');
    if ($app === '' && $url === '') {
        return null;
    }
    if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $app) || $url === '' || strlen($url) > 2000 || preg_match('/[\x00-\x20\x7f]/', $url)) {
        return false;
    }
    $p = parse_url($url);
    $host = strtolower((string) ($p['host'] ?? ''));
    $home = source_home_domain();
    if ($p === false || !in_array(strtolower((string) ($p['scheme'] ?? '')), ['http', 'https'], true) || $host === '' || isset($p['user']) || $home === ''
        || !($host === $home || str_ends_with($host, '.' . $home))) {
        return false;
    }
    $name = source_app_name($app);
    if ($name === null) {
        return false;
    }
    $path = ($p['path'] ?? '/') . (isset($p['query']) && $p['query'] !== '' ? '?' . $p['query'] : '');
    $clean = strtolower((string) $p['scheme']) . '://' . $host . (isset($p['port']) ? ':' . (int) $p['port'] : '') . $path;
    $title = trim((string) preg_replace('/\s+/u', ' ', $get('source_title')));
    return ['app' => $app, 'app_name' => $name, 'url' => $clean, 'path' => mb_substr($path, 0, 1000), 'title' => $title === '' ? null : mb_substr($title, 0, 200)];
}

/** The same source as the query of a link inside Help Desk (the form, the list of the page's tickets). */
function source_query(array $s): string
{
    return http_build_query(array_filter(['source_app' => $s['app'], 'source_url' => $s['url'], 'source_title' => $s['title']], static fn ($v): bool => $v !== null));
}

/** What a screen says of a source: "Cidery · Batch 2026-014", or the path when the screen sent no title. */
function source_words(array $s): string
{
    return $s['app_name'] . ' · ' . ($s['title'] ?? $s['path']);
}

/** Written inside create_ticket()'s transaction. */
function set_ticket_source(PDO $pdo, int $ticketId, array $s): void
{
    $pdo->prepare('UPDATE tickets SET source_app = :a, source_path = :p, source_title = :t, source_url = :u WHERE id = :id')
        ->execute(['a' => $s['app'], 'p' => $s['path'], 't' => $s['title'], 'u' => $s['url'], 'id' => $ticketId]);
}

/** A ticket's source as the screens show it, or null. The caller has already been allowed to see the ticket. */
function ticket_source(PDO $pdo, int $ticketId): ?array
{
    $st = $pdo->prepare('SELECT source_app AS app, source_path AS path, source_title AS title, source_url AS url FROM tickets WHERE id = :id AND source_app IS NOT NULL');
    $st->execute(['id' => $ticketId]);
    $s = $st->fetch();
    if ($s === false) {
        return null;
    }
    $s['app_name'] = source_app_name((string) $s['app']) ?? ucfirst(str_replace('_', ' ', (string) $s['app']));
    return $s;
}

/** The tickets reported from one screen that the caller may see (mcp_tickets decides), newest activity first. */
function find_tickets_for_source(PDO $pdo, string $app, string $path, int $limit = 50, int $offset = 0): array
{
    $st = $pdo->prepare('SELECT t.* FROM mcp_tickets t WHERE t.ticket_id IN (SELECT id FROM tickets WHERE source_app = :a AND source_path = :p)
                         ORDER BY t.last_activity_at DESC, t.ticket_id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset);
    $st->execute(['a' => $app, 'p' => $path]);
    return array_map('ticket_cast', $st->fetchAll());
}

/** The JSON of a source. */
function present_source(?array $s): ?array
{
    return $s === null ? null : ['application' => $s['app'], 'application_name' => $s['app_name'], 'title' => $s['title'], 'url' => $s['url'], 'path' => $s['path']];
}

// ---- the way back ---------------------------------------------------------------------------------------------------
/** How long the way back is offered after the person arrived from another application. */
const RETURN_HOURS = 12;

/**
 * A person who opens Help Desk from another application's Helpdesk menu must be able to return to the screen they
 * came from, from every page here. Any whole-page GET that names a source (the new ticket, the page's tickets, the
 * dashboard) stores it in the session; the header shows it until they arrive from somewhere else or it lapses.
 * Called by require_login() for a signed-in person.
 */
function remember_return(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !isset($_GET['source_url']) || is_htmx_request()) {
        return;
    }
    $s = ticket_source_from_request($_GET);
    if (is_array($s)) {
        $_SESSION['return_to'] = ['url' => $s['url'], 'app_name' => $s['app_name'], 'title' => $s['title'], 'at' => time()];
    }
}

/** The way back, or null: {url, app_name, title}. */
function return_to(): ?array
{
    $r = $_SESSION['return_to'] ?? null;
    if (!is_array($r) || ($r['at'] ?? 0) < time() - RETURN_HOURS * 3600) {
        unset($_SESSION['return_to']);
        return null;
    }
    return $r;
}

// ---- the context a person chooses (db/019) -----------------------------------------------------------------------------
/**
 * The ticket's test case and business process from the request (`test_case`, `business_process`: ids). A test case must be
 * ready (or the one the ticket already has); a process in the list (or the one it already has). $keep: [test_case_id,
 * business_process_id] of the ticket being changed. A field left out stays. Errors go to $errors.
 */
function ticket_context_from_request(PDO $pdo, array $keep, array &$errors): array
{
    $out = ['test_case_id' => $keep[0], 'business_process_id' => $keep[1]];
    foreach ([['test_case', 'test_case_id', "SELECT 1 FROM test_cases WHERE id = :id AND state = 'ready'", 'test case'],
              ['business_process', 'business_process_id', 'SELECT 1 FROM business_processes WHERE id = :id AND archived_at IS NULL', 'business process']] as [$name, $key, $sql, $label]) {
        if (!array_key_exists($name, $_POST)) {
            continue;
        }
        $v = is_scalar($_POST[$name]) ? trim((string) $_POST[$name]) : '';
        if ($v !== '' && ctype_digit($v) && (int) $v === $out[$key]) {
            continue;                                       // unchanged: a retired test case or an archived process stays on the ticket that has it
        }
        $out[$key] = hd_ref($pdo, $name, $out[$key], $sql, $label, $errors);
    }
    return $out;
}
