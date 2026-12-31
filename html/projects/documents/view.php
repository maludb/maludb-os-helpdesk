<?php
declare(strict_types=1);
/**
 * /projects/documents/{id} — one document (screen `project-document-view`; documents.use): its title, what it is, the business process it is about, the file to open or
 * download, who uploaded it and when.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
$pdo = db();
$d = document_from_request($pdo);
require_human();
$may = document_may($d);
log_activity($pdo, 'screen.view', null, null, ['screen' => 'project-document-view', 'after' => ['project_document_id' => $d['document_id']]]);
if (wants_json()) {
    respond_screen(['document' => present_document($d), 'may' => $may]);
}
render_screen($d['number'] . ' ' . $d['title'], view('projects/document.php', ['d' => $d, 'may' => $may, 'seesProjects' => has_right('projects.read'), 'tz' => member_timezone(), 'here' => here_url(),
    'notice' => hd_notice($_GET['notice'] ?? null, ['uploaded' => ['success', 'The document is uploaded. Everyone on the project can open it.'], 'saved' => ['success', 'Saved.']])]),
    ['activeNav' => 'documents', 'screen' => 'project-document-view', 'entity' => 'project_document', 'recordId' => (string) $d['document_id']]);
