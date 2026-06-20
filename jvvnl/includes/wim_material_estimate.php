<?php
/**
 * WIM material / estimate PDF uploads (stored under uploads/wim_materials/).
 * PDF is shown embedded below the WIM on print_wim.php — see wim_attachment.php.
 */

declare(strict_types=1);

/** @return string Absolute path to upload directory */
function wim_material_upload_dir(): string
{
    $d = realpath(__DIR__ . '/../uploads/wim_materials');
    if ($d === false) {
        $d = __DIR__ . '/../uploads/wim_materials';
        if (!is_dir($d)) {
            mkdir($d, 0755, true);
        }
        $d = realpath($d) ?: $d;
    }
    return $d;
}

/**
 * Relative path stored in DB: uploads/wim_materials/{id}.pdf
 */
function wim_material_relative_path(int $wim_id): string
{
    return 'uploads/wim_materials/' . $wim_id . '.pdf';
}

function wim_material_absolute_path(?string $relative): ?string
{
    if ($relative === null || $relative === '') {
        return null;
    }
    $base = realpath(__DIR__ . '/..');
    if ($base === false) {
        return null;
    }
    // Build candidate path safely (support both slash styles from DB values).
    $cleanRel = ltrim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $relative), DIRECTORY_SEPARATOR);
    $candidate = $base . DIRECTORY_SEPARATOR . $cleanRel;

    // Canonical file path must exist.
    $realFile = realpath($candidate);
    if ($realFile === false || !is_file($realFile)) {
        return null;
    }

    // Ensure resolved file remains under app base directory.
    $baseNorm = str_replace('\\', '/', rtrim($base, '\\/')) . '/';
    $fileNorm = str_replace('\\', '/', $realFile);
    if (DIRECTORY_SEPARATOR === '\\') {
        $baseNorm = strtolower($baseNorm);
        $fileNorm = strtolower($fileNorm);
    }
    if (strpos($fileNorm, $baseNorm) !== 0) {
        return null;
    }

    return $realFile;
}

function wim_material_exists(?string $relative): bool
{
    $abs = wim_material_absolute_path($relative);
    return $abs !== null && is_readable($abs);
}

/** @return ?string Error message or null if OK */
function wim_validate_pdf_upload(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return 'File upload failed.';
    }
    if (($file['size'] ?? 0) > 15 * 1024 * 1024) {
        return 'PDF must be 15 MB or smaller.';
    }
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if ($ext !== 'pdf') {
        return 'Only PDF files are allowed.';
    }
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) {
            $mime = finfo_file($fi, $file['tmp_name']);
            finfo_close($fi);
            if ($mime !== false && !in_array($mime, ['application/pdf', 'application/x-pdf'], true)) {
                return 'Uploaded file is not a PDF.';
            }
        }
    }
    return null;
}

/**
 * Move upload to uploads/wim_materials/{id}.pdf and update DB column.
 */
function wim_save_material_pdf(PDO $pdo, int $wim_id, array $file): ?string
{
    $err = wim_validate_pdf_upload($file);
    if ($err !== null) {
        return $err;
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $destDir = wim_material_upload_dir();
    $dest = $destDir . DIRECTORY_SEPARATOR . $wim_id . '.pdf';
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return 'Could not save PDF file.';
    }
    $rel = wim_material_relative_path($wim_id);
    try {
        $st = $pdo->prepare('UPDATE wim_memos SET material_estimate_pdf=? WHERE id=?');
        $st->execute([$rel, $wim_id]);
    } catch (PDOException $e) {
        @unlink($dest);
        return 'Database column missing — run migrate_wim_material_estimate.php once.';
    }
    return null;
}

function wim_delete_material_pdf(PDO $pdo, int $wim_id): void
{
    $st = $pdo->prepare('SELECT material_estimate_pdf FROM wim_memos WHERE id=?');
    $st->execute([$wim_id]);
    $rel = $st->fetchColumn();
    $path = wim_material_absolute_path($rel !== false ? (string)$rel : null);
    if ($path !== null && is_file($path)) {
        @unlink($path);
    }
    try {
        $pdo->prepare('UPDATE wim_memos SET material_estimate_pdf=NULL WHERE id=?')->execute([$wim_id]);
    } catch (PDOException $e) {
        // Column may not exist yet
    }
}
