<?php
declare(strict_types=1);
/**
 * GET /projects/documents/get.php?id= — the file of a document, through the gate (documents.use; log `project_document.download`). nosniff; shown in the
 * browser for images and PDFs — never SVG or HTML (download=1 saves them instead), a download otherwise.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
$pdo = db();
$d = document_from_request($pdo);
$full = document_file($d);
if ($full === null || !is_file($full)) {
    refuse(404, 'The file of this document is not in the store.');
}
log_activity($pdo, 'project_document.download', 'project_document', $d['document_id'], ['after' => ['number' => $d['number'], 'filename' => $d['filename']]]);
$inline = in_array($d['mime_type'], DOCUMENT_INLINE, true) && !request_bool('download');
header('Content-Type: ' . ($inline ? $d['mime_type'] : 'application/octet-stream'));
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . filesize($full));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace(['"', "\r", "\n"], '', $d['filename']) . '"');
header('Cache-Control: private, no-store');
while (ob_get_level() > 0) {
    ob_end_clean();
}
readfile($full);
exit;
