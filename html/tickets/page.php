<?php
declare(strict_types=1);
/**
 * /tickets/page — the tickets reported from one screen of another application (screen `tickets-for-page`; tickets.view_own; params: source_app, source_url,
 * source_title — what that application's Helpdesk button sends, db/017). The caller sees the ones they may see anywhere else (mcp_tickets), 50 a page.
 */
require_once dirname(__DIR__, 2) . '/app/features/tickets/handler.php';
require_login();
require_human();
require_right('tickets.view_own');
$pdo = db();
$source = ticket_source_from_request($_GET);
if ($source === null) {
    refuse(422, 'Open this from the Helpdesk button of the page you are asking about.');
}
if ($source === false) {
    refuse(422, 'That page is not one of your applications.');
}
$page = max(1, request_integer('page') ?? 1);
$rows = find_tickets_for_source($pdo, $source['app'], $source['path'], 51, ($page - 1) * 50);
$more = count($rows) > 50;
$rows = array_slice($rows, 0, 50);
log_screen_view($pdo, 'tickets-for-page');
if (wants_json()) {
    respond_screen(['source' => present_source($source), 'page' => $page, 'more' => $more, 'tickets' => array_map('present_ticket_brief', $rows), 'can_create' => has_right('tickets.create')]);
}
parse_str(source_query($source), $query);
$data = ['source' => $source, 'canCreate' => has_right('tickets.create'), 'rows' => $rows, 'page' => $page, 'more' => $more, 'query' => $query, 'here' => here_url(), 'tz' => member_timezone()];
if (is_htmx_request() && ($_SERVER['HTTP_HX_TARGET'] ?? '') === 'ticket-list') {
    header('Vary: HX-Request');
    echo view('tickets/partials/ticket-list.php', $data + ['base' => '/tickets/page']);
    exit;
}
render_screen('Tickets for ' . source_words($source), view('tickets/page.php', $data), ['activeNav' => 'my-tickets', 'screen' => 'tickets-for-page', 'entity' => 'ticket']);
