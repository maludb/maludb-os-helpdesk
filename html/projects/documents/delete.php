<?php
declare(strict_types=1);
/**
 * Action `project_document_delete` (log `project_document.delete`; confirm; a person, never an agent: whoever uploaded the document, or a lead). The document leaves the
 * list and its file leaves storage; the log keeps its number, title and the file's name.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
require_human();
$pdo = db();
$d = document_from_request($pdo);
if (!document_may($d)['delete']) {
    refuse(403, 'Only whoever uploaded the document, or a lead, removes it.');
}
$path = hd_guard($pdo, static function () use ($pdo, $d): string {
    $pdo->beginTransaction();
    $path = delete_document($pdo, $d['document_id']);
    document_log($pdo, $d, 'project_document.delete', ['before' => ['number' => $d['number'], 'title' => $d['title'], 'filename' => $d['filename'], 'byte_size' => $d['byte_size'], 'business_process_id' => $d['business_process_id']]]);
    $pdo->commit();
    return $path;
});
document_unlink($path);
$land = return_path('/projects/documents/');
hd_done('Removed ' . $d['number'] . ' — ' . $d['title'], $d['document_id'], hd_land(preg_match('#^/projects/documents/\d+#', $land) === 1 ? '/projects/documents/' : $land, 'removed'), 'projectDocumentChanged', ['project_document_id' => $d['document_id']]);
