<?php
/**
 * Chunked upload endpoint.
 *
 * The browser slices the file and posts it a few megabytes at a time (see
 * assets/app.js). That's what makes a 1GB default honest on shared hosting:
 * PHP's upload_max_filesize only ever sees one chunk, so the server's limit
 * stops being the ceiling and free disk space becomes the real one. It also
 * means a dropped connection costs one chunk instead of the whole file.
 *
 * Two calls:
 *   action=begin  -> {upload_id}
 *   action=chunk  -> appends; on the last chunk, commits and returns {file}
 */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/shares.php';

if (!mdrive_is_admin()) {
    mdrive_json(['error' => 'Not authorised.'], 403);
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    mdrive_json(['error' => 'POST only.'], 405);
}
mdrive_check_csrf();

$share = mdrive_find_share((int) ($_POST['share_id'] ?? 0));
if (!$share) {
    mdrive_json(['error' => 'No such share.'], 404);
}

$action   = (string) ($_POST['action'] ?? '');
$max_size = (int) setting('max_file_size', (string) (1024 * 1024 * 1024));

/** Upload ids are ours, but they land in a filesystem path — never trust them. */
function mdrive_tmp_path(string $upload_id): string
{
    if (!preg_match('/^[a-z0-9]{24}$/', $upload_id)) {
        mdrive_json(['error' => 'Bad upload id.'], 400);
    }
    return cfg('tmp_dir') . '/' . $upload_id;
}

if ($action === 'begin') {
    $size = (int) ($_POST['size'] ?? 0);
    $name = trim((string) ($_POST['name'] ?? ''));

    if ($name === '') {
        mdrive_json(['error' => 'Missing filename.'], 400);
    }
    if ($size <= 0) {
        mdrive_json(['error' => 'Empty file.'], 400);
    }
    if ($size > $max_size) {
        mdrive_json(['error' => 'Too big — the limit is ' . mdrive_format_bytes($max_size) . '.'], 413);
    }

    $upload_id = strtolower(mdrive_random_key(24));
    if (@file_put_contents(mdrive_tmp_path($upload_id), '') === false) {
        mdrive_json(['error' => 'Cannot write to the upload directory.'], 500);
    }

    mdrive_json(['upload_id' => $upload_id]);
}

if ($action === 'chunk') {
    $upload_id = (string) ($_POST['upload_id'] ?? '');
    $index     = (int) ($_POST['index'] ?? 0);
    $last      = !empty($_POST['last']);
    $tmp       = mdrive_tmp_path($upload_id);

    if (!is_file($tmp)) {
        mdrive_json(['error' => 'That upload expired. Start it again.'], 410);
    }
    if (empty($_FILES['chunk']) || ($_FILES['chunk']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        mdrive_json(['error' => 'Chunk did not arrive.'], 400);
    }

    // The client says where this chunk goes; the file on disk says where we
    // actually are. Only append when they agree, so a retried or duplicated
    // chunk can't corrupt the file by landing twice.
    //
    // clearstatcache() before every read: PHP memoises filesize() per request,
    // and this file is being changed underneath it.
    clearstatcache(true, $tmp);
    $have   = (int) filesize($tmp);
    $offset = (int) ($_POST['offset'] ?? -1);
    if ($offset !== $have) {
        mdrive_json(['error' => 'Out of sync.', 'expected_offset' => $have], 409);
    }

    $in = @fopen($_FILES['chunk']['tmp_name'], 'rb');
    $out = @fopen($tmp, 'ab');
    if (!$in || !$out) {
        mdrive_json(['error' => 'Cannot write the chunk.'], 500);
    }
    stream_copy_to_stream($in, $out);
    fclose($in);
    fclose($out);

    clearstatcache(true, $tmp);
    $written = (int) filesize($tmp);

    // The size ceiling is enforced here, on what actually landed — not on the
    // size the client claimed at begin. A client that lies about its size, or
    // simply keeps sending, gets cut off at the real limit.
    if ($written > $max_size) {
        @unlink($tmp);
        mdrive_json(['error' => 'Too big — the limit is ' . mdrive_format_bytes($max_size) . '.'], 413);
    }

    if (!$last) {
        mdrive_json(['ok' => true, 'received' => $written]);
    }

    // ---- Commit -----------------------------------------------------------
    $orig = trim((string) ($_POST['name'] ?? 'file'));
    // Strip path separators and every control char (incl. CR/LF). The CR/LF part
    // is what keeps a crafted filename from smuggling a header into
    // Content-Disposition when the file is later served by download.php.
    $orig = preg_replace('/[\x00-\x1F\x7F\/\\\\]/', '', $orig);
    $orig = mb_substr($orig, 0, 200) ?: 'file';

    // The name on disk is random and unrelated to the name we show. A share
    // called "tax docs" must never imply a guessable path.
    $ext  = pathinfo($orig, PATHINFO_EXTENSION);
    $disk = strtolower(mdrive_random_key(20)) . ($ext !== '' ? '.' . preg_replace('/[^A-Za-z0-9]/', '', $ext) : '');
    $dest = mdrive_share_dir($share) . '/' . $disk;

    if (!is_dir(dirname($dest))) {
        @mkdir(dirname($dest), 0770, true);
    }
    if (!@rename($tmp, $dest)) {
        @unlink($tmp);
        mdrive_json(['error' => 'Could not store the file.'], 500);
    }

    // Trust the extension for the label, never for serving — download.php sends
    // everything as an attachment with a fixed type regardless of what's here.
    $mime = 'application/octet-stream';
    if (function_exists('finfo_open') && ($fi = @finfo_open(FILEINFO_MIME_TYPE))) {
        $mime = @finfo_file($fi, $dest) ?: $mime;
        finfo_close($fi);
    }

    $stmt = mdrive_db()->prepare(
        'INSERT INTO files (share_id, orig_name, disk_name, size, mime) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([(int) $share['id'], $orig, $disk, filesize($dest), $mime]);

    mdrive_json([
        'file' => [
            'id'   => (int) mdrive_db()->lastInsertId(),
            'name' => $orig,
            'size' => mdrive_format_bytes((int) filesize($dest)),
        ],
    ]);
}

mdrive_json(['error' => 'Unknown action.'], 400);
