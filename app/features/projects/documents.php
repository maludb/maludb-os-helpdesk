<?php
declare(strict_types=1);

/**
 * Project documents (db/028; docs/build-specs/project-documents.md): a stakeholder or a developer uploads a document that may
 * help the project, and — as a question may — it may name the business process it is about. Everyone holding documents.use
 * sees every document, uploads and downloads; to start with that is every role. The owner narrows it to one role later by
 * taking the right from the others: document_library() is the one place that asks.
 * One file a document, stored under storage/documents/ (document_store()) and served only through /projects/documents/get.php.
 * The writers run inside the handler's transaction; a refusal is a DomainException with the sentence the person reads.
 */

/** What a document may be: what a ticket takes (ATTACHMENT_MIME_ALLOW) and the other kinds a project is handed. */
const DOCUMENT_MIME_ALLOW = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/pdf', 'text/plain', 'text/csv', 'text/markdown', 'application/json', 'application/zip',
    'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/vnd.oasis.opendocument.text',
    'application/vnd.oasis.opendocument.spreadsheet', 'application/vnd.oasis.opendocument.presentation', 'application/rtf', 'text/rtf', 'application/xml', 'text/xml',
    'application/vnd.ms-office', 'application/CDFV2', 'application/vnd.ms-outlook', 'message/rfc822', 'application/vnd.visio', 'application/vnd.ms-visio.drawing.main+xml'];
/** Shown in the browser; everything else is a download. Never SVG or HTML: a document must not run in the application's name. */
const DOCUMENT_INLINE = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/pdf'];

const DOCUMENT_SELECT = "SELECT d.id AS document_id, d.number, d.title, d.description, d.business_process_id, business_process_path(d.business_process_id) AS business_process,
        d.filename, d.mime_type, d.byte_size, d.sha256, d.storage_path, d.uploaded_by, m.display_name AS uploaded_by_name, m.member_kind AS uploaded_by_kind, d.created_at, d.updated_at
   FROM project_documents d LEFT JOIN members m ON m.id = d.uploaded_by";

function document_cast(array $d): array
{
    foreach (['document_id', 'business_process_id', 'uploaded_by'] as $k) {
        $d[$k] = $d[$k] === null ? null : (int) $d[$k];
    }
    $d['byte_size'] = (int) $d['byte_size'];
    return $d;
}

/** A size in php.ini's words ("8M", "2G", "0") as bytes. */
function document_ini_bytes(string $v): int
{
    $v = trim($v);
    $n = (int) $v;
    return match (strtolower(substr($v, -1))) {
        'g' => $n * 1073741824,
        'm' => $n * 1048576,
        'k' => $n * 1024,
        default => $n,
    };
}

/** Where the files are kept: storage/ of the application, unless DOCUMENT_STORAGE_DIR names another directory (the proofs' scratch store). A document's storage_path is under it. */
function document_store(): string
{
    $dir = rtrim((string) (env('DOCUMENT_STORAGE_DIR', '') ?: ''), '/');
    return ($dir !== '' && $dir[0] === '/' ? $dir : APP_ROOT . '/storage') . '/';
}

/** The file of a document on disk, or null when its path is not one of ours. */
function document_file(array $d): ?string
{
    $p = (string) $d['storage_path'];
    return preg_match('#^documents/\d+-[a-f0-9]{12}$#', $p) === 1 ? document_store() . $p : null;
}

/** The largest document taken: DOCUMENT_MAX_BYTES (25 MB unless set), and never more than PHP itself lets through. */
function document_max_bytes(): int
{
    $max = max(1024, (int) (env('DOCUMENT_MAX_BYTES', '26214400') ?: 26214400));
    foreach (['upload_max_filesize', 'post_max_size'] as $k) {
        $php = document_ini_bytes((string) ini_get($k));
        if ($php > 0) {
            $max = min($max, $php);
        }
    }
    return $max;
}

function document_size_words(int $bytes): string
{
    return $bytes >= 1048576 ? rtrim(rtrim(number_format($bytes / 1048576, 1), '0'), '.') . ' MB' : ($bytes >= 1024 ? (int) ceil($bytes / 1024) . ' KB' : $bytes . ' bytes');
}

/** The icon of a kind of file. */
function document_icon(string $mime): string
{
    return match (true) {
        str_starts_with($mime, 'image/') => 'image',
        $mime === 'application/zip' => 'archive',
        str_contains($mime, 'sheet') || str_contains($mime, 'excel') || $mime === 'text/csv' => 'grid',
        default => 'file-text',
    };
}

/**
 * May the caller see the documents, upload one and download them: whoever holds documents.use — every role, until the owner
 * narrows it — but not an invited external (a customer's person): the documents are the house's. THE one rule of who sees them.
 */
function document_library(): bool
{
    return has_right('documents.use') && empty(current_member()['is_external']);
}

/** The gate of every documents screen and handler: 403 with the sentence a person reads. */
function require_document_library(): void
{
    require_login();
    if (!document_library()) {
        refuse(403, 'You may not use the project\'s documents.');
    }
}

/** What the caller may do to a document — the one place that says so. Everyone in the library sees and downloads; whoever uploaded it, or a lead, changes and removes it (removing is a person's act). */
function document_may(array $d): array
{
    $library = document_library();
    $own = $d['uploaded_by'] === (int) current_member_id();
    $mine = $library && ($own || has_right('projects.approve'));
    return ['see' => $library, 'edit' => $mine, 'delete' => $mine && (current_member()['member_kind'] ?? '') === 'human'];
}

/** The gate of every screen and handler on one document: the record, for those who may see it. */
function document_from_request(PDO $pdo): array
{
    require_document_library();
    $id = request_integer('project_document') ?? request_integer('id') ?? refuse(404, 'Document not found.');
    return find_document($pdo, $id) ?? refuse(404, 'Document not found.');
}

/** The filters of the list: q (words of the title, the file's name, or the number), process (an id: it and everything under it; or none), mine (uploaded by me). */
function documents_where(array $f): array
{
    $w = ['true'];
    $args = [];
    if (($f['q'] ?? '') !== '') {
        $w[] = '(d.title ILIKE :q OR d.filename ILIKE :q OR d.number ILIKE :q)';
        $args['q'] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $f['q']) . '%';
    }
    if (($f['process'] ?? '') === 'none') {
        $w[] = 'd.business_process_id IS NULL';
    } elseif (!empty($f['process'])) {
        $w[] = 'd.business_process_id IN (SELECT business_process_tree_ids(:process))';
        $args['process'] = (int) $f['process'];
    }
    if (!empty($f['mine'])) {
        $w[] = 'd.uploaded_by = ' . (int) current_member_id();
    }
    return [implode(' AND ', $w), $args];
}

/** The newest first. */
function find_documents(PDO $pdo, array $filters, int $limit = 50, int $offset = 0): array
{
    [$where, $args] = documents_where($filters);
    $st = $pdo->prepare(DOCUMENT_SELECT . ' WHERE ' . $where . ' ORDER BY d.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset);
    $st->execute($args);
    return array_map('document_cast', $st->fetchAll());
}

function count_documents(PDO $pdo, array $filters): int
{
    [$where, $args] = documents_where($filters);
    $st = $pdo->prepare('SELECT count(*) FROM project_documents d WHERE ' . $where);
    $st->execute($args);
    return (int) $st->fetchColumn();
}

function find_document(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(DOCUMENT_SELECT . ' WHERE d.id = :id');
    $st->execute(['id' => $id]);
    $d = $st->fetch();
    return $d === false ? null : document_cast($d);
}

/** The documents that name one of these business processes, newest first (the process's dashboard). */
function find_process_documents(PDO $pdo, array $ids, int $limit = 200): array
{
    $in = implode(',', array_map('intval', $ids));
    if ($in === '') {
        return [];
    }
    return array_map('document_cast', $pdo->query(DOCUMENT_SELECT . " WHERE d.business_process_id IN ($in) ORDER BY d.id DESC LIMIT " . (int) $limit)->fetchAll());
}

function document_log(PDO $pdo, array $d, string $action, array $opts = []): void
{
    log_activity($pdo, $action, 'project_document', $d['document_id'], $opts);
}

/** The words a title is made of when none was typed: the file's name without its ending. */
function document_title_from(string $filename): string
{
    $t = trim((string) preg_replace('/[_\s]+/', ' ', pathinfo($filename, PATHINFO_FILENAME)));
    return mb_substr($t === '' ? $filename : $t, 0, 200);
}

/**
 * Check an uploaded file before anything is written: it arrived, it is not too large, it is a kind a document may be.
 * $file: a $_FILES entry. Answers ['tmp', 'name', 'mime', 'size', 'sha256'].
 */
function checked_document_upload(array $file): array
{
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    $tooLarge = 'A document is at most ' . document_size_words(document_max_bytes()) . '.';
    if ($err === UPLOAD_ERR_NO_FILE) {
        throw new DomainException('Choose a file.');
    }
    if ($err !== UPLOAD_ERR_OK) {
        throw new DomainException($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE ? $tooLarge : 'The upload did not arrive. Try again.');
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_file($tmp)) {
        throw new DomainException('The upload did not arrive. Try again.');
    }
    $size = (int) filesize($tmp);
    if ($size < 1) {
        throw new DomainException('That file is empty.');
    }
    if ($size > document_max_bytes()) {
        throw new DomainException($tooLarge);
    }
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $name = basename(str_replace('\\', '/', (string) ($file['name'] ?? 'file')));
    $name = mb_substr(preg_replace('/[^\w.\- ()]+/u', '_', $name) ?: 'file', -255);
    if (!in_array($mime, DOCUMENT_MIME_ALLOW, true) || preg_match('/\.(exe|bat|cmd|com|msi|scr|ps1|sh|js|vbs|jar|dll|php\d?|phtml|html?|svg)$/i', $name)) {
        throw new DomainException('That kind of file is not accepted (PDFs, office documents, text, images and zip are).');
    }
    return ['tmp' => $tmp, 'name' => $name, 'mime' => $mime, 'size' => $size, 'sha256' => (string) hash_file('sha256', $tmp)];
}

/** Keep an uploaded document: its row, then its file. $up: checked_document_upload(). $f: title, description, business_process_id. Answers the document's id. */
function add_document(PDO $pdo, array $up, array $f, int $by): int
{
    $st = $pdo->prepare("INSERT INTO project_documents (title, description, business_process_id, filename, mime_type, byte_size, sha256, storage_path, uploaded_by)
                         VALUES (:t, :d, :bp, :n, :mt, :s, :h, 'pending', :by) RETURNING id");
    $st->execute(['t' => $f['title'], 'd' => $f['description'], 'bp' => $f['business_process_id'], 'n' => $up['name'], 'mt' => $up['mime'], 's' => $up['size'], 'h' => $up['sha256'], 'by' => $by]);
    $id = (int) $st->fetchColumn();
    $dir = document_store() . 'documents';
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new DomainException('The document store is not writable.');
    }
    $path = 'documents/' . $id . '-' . substr($up['sha256'], 0, 12);
    $full = document_store() . $path;
    if (!(is_uploaded_file($up['tmp']) ? @move_uploaded_file($up['tmp'], $full) : @rename($up['tmp'], $full))) {
        throw new DomainException('The document could not be stored.');
    }
    $pdo->prepare('UPDATE project_documents SET storage_path = :p WHERE id = :id')->execute(['p' => $path, 'id' => $id]);
    return $id;
}

/** Change what is said about a document: its title, what it is, its business process. The file stays. */
function update_document(PDO $pdo, int $id, array $f): void
{
    $st = $pdo->prepare('UPDATE project_documents SET title = :t, description = :d, business_process_id = :bp, updated_at = now() WHERE id = :id');
    $st->execute(['t' => $f['title'], 'd' => $f['description'], 'bp' => $f['business_process_id'], 'id' => $id]);
    if ($st->rowCount() !== 1) {
        throw new DomainException('Not found.');
    }
}

/** Take a document away: its row goes; answers the file to remove once the transaction is through (document_unlink()). */
function delete_document(PDO $pdo, int $id): string
{
    $st = $pdo->prepare('DELETE FROM project_documents WHERE id = :id RETURNING storage_path');
    $st->execute(['id' => $id]);
    $path = $st->fetchColumn();
    if ($path === false) {
        throw new DomainException('Not found.');
    }
    return (string) $path;
}

function document_unlink(string $storagePath): void
{
    $full = document_file(['storage_path' => $storagePath]);
    if ($full !== null && is_file($full)) {
        @unlink($full);
    }
}

/** The history of the documents on a business process's dashboard: uploaded. $documents: find_process_documents(). Events as process_history()'s. */
function document_history_events(array $documents, callable $under): array
{
    $ev = [];
    foreach ($documents as $d) {
        $ev[] = ['at' => $d['created_at'], 'who' => $d['uploaded_by_name'], 'icon' => 'file-text', 'words' => 'Document ' . $d['number'] . ' uploaded: ' . $d['title'], 'url' => '/projects/documents/' . $d['document_id'], 'process' => $under($d['business_process_id'])];
    }
    return $ev;
}

function present_document(array $d): array
{
    return ['document_id' => $d['document_id'], 'number' => $d['number'], 'title' => $d['title'], 'description' => $d['description'],
            'business_process' => $d['business_process_id'] === null ? null : ['business_process_id' => $d['business_process_id'], 'label' => $d['business_process']],
            'file' => ['filename' => $d['filename'], 'mime_type' => $d['mime_type'], 'byte_size' => $d['byte_size'], 'size' => document_size_words($d['byte_size']), 'sha256' => $d['sha256'],
                       'url' => '/projects/documents/get.php?id=' . $d['document_id']],
            'uploaded' => ['at' => json_ts($d['created_at']), 'by' => $d['uploaded_by_name'], 'agent' => $d['uploaded_by_kind'] === 'agent'],
            'updated_at' => json_ts($d['updated_at'])];
}
