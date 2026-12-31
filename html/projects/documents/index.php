<?php
declare(strict_types=1);
/**
 * /projects/documents/ — the project's documents (screen `project-documents`; db/028; documents.use; params q — words of the title, the file's name or the number; process — an id
 * (it and everything under it) or none; mine = yes (uploaded by me)). The newest first, 50 a page. Everyone holding documents.use — every role, to start with — sees every document.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
require_document_library();
require_human();
$pdo = db();
$filters = ['q' => mb_substr(request_string('q'), 0, 80), 'process' => request_string('process') === 'none' ? 'none' : (request_integer('process') ?? ''), 'mine' => request_string('mine') === 'yes'];
$page = max(1, request_integer('page') ?? 1);
$rows = find_documents($pdo, $filters, 51, ($page - 1) * 50);
$more = count($rows) > 50;
$rows = array_slice($rows, 0, 50);
$total = count_documents($pdo, $filters);
log_screen_view($pdo, 'project-documents');
if (wants_json()) {
    respond_screen(['filters' => $filters, 'page' => $page, 'more' => $more, 'total' => $total, 'documents' => array_map('present_document', $rows), 'can_upload' => true, 'max_bytes' => document_max_bytes()]);
}
$query = array_filter(['q' => $filters['q'], 'process' => $filters['process'], 'mine' => $filters['mine'] ? 'yes' : ''], static fn ($v): bool => $v !== '' && $v !== null);
render_screen('Documents', view('projects/documents.php', ['rows' => $rows, 'filters' => $filters, 'total' => $total, 'page' => $page, 'more' => $more, 'query' => $query, 'processes' => find_business_processes($pdo),
    'seesProjects' => has_right('projects.read'), 'tz' => member_timezone(), 'here' => here_url(),
    'notice' => hd_notice($_GET['notice'] ?? null, ['removed' => ['success', 'The document was removed.']])]),
    ['activeNav' => 'documents', 'screen' => 'project-documents', 'entity' => 'project_document']);
