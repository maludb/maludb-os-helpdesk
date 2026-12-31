<?php
declare(strict_types=1);
/**
 * /projects/documents/new (screen `project-document-add`; documents.use; params process — the business process the document is about) and /projects/documents/{id}/edit
 * (screen `project-document-edit`; whoever uploaded it, or a lead: the title, what it is and its business process — the file stays).
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
require_document_library();
require_human();
$pdo = db();
$id = request_integer('id');
$cur = null;
$prefill = ['title' => '', 'description' => null, 'business_process_id' => request_integer('process')];
if ($id !== null) {
    $cur = document_from_request($pdo);
    if (!document_may($cur)['edit']) {
        refuse(403, 'Only whoever uploaded the document, or a lead, changes it.');
    }
}
$screen = $cur === null ? 'project-document-add' : 'project-document-edit';
log_screen_view($pdo, $screen);
if (wants_json()) {
    respond_screen(['document' => $cur === null ? null : present_document($cur), 'prefill' => $cur === null ? $prefill : null, 'max_bytes' => document_max_bytes()]);
}
render_screen($cur === null ? 'Upload a document' : 'Change ' . $cur['number'], view('projects/document-form.php', ['cur' => $cur, 'prefill' => $prefill, 'processes' => find_business_processes($pdo), 'maxBytes' => document_max_bytes(), 'here' => here_url()]),
    ['activeNav' => 'documents', 'screen' => $screen, 'entity' => 'project_document', 'recordId' => $id === null ? '' : (string) $id]);
