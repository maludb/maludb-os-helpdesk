<?php
declare(strict_types=1);
/**
 * Actions `project_document_add` / `project_document_update` (by the presence of `project_document`; logs `project_document.add` — the file's name, size and kind — and
 * `project_document.update`, before/after of the changed fields, never the words of the description). Uploading: anyone holding documents.use, a person or an agent.
 * Changing: whoever uploaded it, or a lead. file (multipart; needed to upload — one file a document), title (the file's name stands in when left out), description (what it
 * is and why it helps), business_process (the process it is about; optional). A field left out stays; the file of a document is never replaced — upload the new one.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
// a body over PHP's post_max_size arrives with nothing in it — not even the CSRF token: say what happened, not "your session expired"
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    require_login();
    refuse(422, 'A document is at most ' . document_size_words(document_max_bytes()) . '.');
}
hd_handler_begin();
require_document_library();
$pdo = db();
$me = (int) current_member_id();
$id = request_integer('project_document');
$cur = null;
if ($id !== null) {
    $cur = document_from_request($pdo);
    if (!document_may($cur)['edit']) {
        refuse(403, 'Only whoever uploaded the document, or a lead, changes it.');
    }
}
$errors = [];
$up = null;
if ($cur === null) {
    try {
        $up = checked_document_upload(is_array($_FILES['file'] ?? null) && !is_array($_FILES['file']['name'] ?? null) ? $_FILES['file'] : []);
    } catch (DomainException $e) {
        $errors['file'] = $e->getMessage();
    }
}
$title = req_has('title') ? trim((string) preg_replace('/\s+/u', ' ', (string) req_val('title'))) : (string) ($cur['title'] ?? '');
if ($title === '' && $cur === null && $up !== null) {
    $title = document_title_from($up['name']);
}
if (mb_strlen($title) > 200 || ($title === '' && $cur !== null)) {
    $errors['title'] = 'Give the document a title, in up to 200 characters.';
}
$description = project_words('description', 4000, 'The description', $errors, $cur['description'] ?? null);
$process = hd_ref($pdo, 'business_process', $cur['business_process_id'] ?? null, 'SELECT 1 FROM business_processes WHERE id = :id AND (archived_at IS NULL OR id = ' . (int) ($cur['business_process_id'] ?? 0) . ')', 'business process', $errors);
if ($errors !== []) {
    hd_refuse_fields($errors);
}
$f = ['title' => $title, 'description' => $description, 'business_process_id' => $process];
$loggable = static fn (array $d): array => ['title' => $d['title'], 'has_description' => $d['description'] !== null, 'business_process_id' => $d['business_process_id']];
$new = hd_guard($pdo, static function () use ($pdo, $me, $cur, $up, $f, $loggable): array {
    $pdo->beginTransaction();
    if ($cur === null) {
        $after = find_document($pdo, add_document($pdo, $up, $f, $me));
        document_log($pdo, $after, 'project_document.add', ['after' => ['number' => $after['number'], 'filename' => $after['filename'], 'byte_size' => $after['byte_size'], 'mime_type' => $after['mime_type']] + $loggable($after)]);
    } else {
        update_document($pdo, $cur['document_id'], $f);
        $after = find_document($pdo, $cur['document_id']);
        $d = hd_diff($loggable($cur), $loggable($after));
        if ($d['after'] !== []) {
            document_log($pdo, $after, 'project_document.update', ['before' => $d['before'], 'after' => $d['after']]);
        }
    }
    $pdo->commit();
    return $after;
});
hd_done(($cur === null ? 'Uploaded ' : 'Saved ') . $new['number'] . ' — ' . $new['title'], $new['document_id'], hd_land(return_path('/projects/documents/' . $new['document_id']), $cur === null ? 'uploaded' : 'saved'), 'projectDocumentChanged',
    ['project_document_id' => $new['document_id'], 'number' => $new['number'], 'url' => '/projects/documents/get.php?id=' . $new['document_id']]);
