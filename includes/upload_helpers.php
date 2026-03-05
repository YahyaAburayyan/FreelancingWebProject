<?php

/**
 * Standardizes file uploads across GitLancerHub.
 * Uses __DIR__ for filesystem paths and returns relative web paths.
 */

function upload_image($file, $baseSubdir, $id, $filenamePrefix, $maxBytes, $minW = 0, $minH = 0, $allowedMimes = ['image/jpeg', 'image/png'])
{
    $result = ['success' => false, 'path' => null, 'errors' => []];

    // 1. Basic PHP upload error check
    if ($file['error'] !== UPLOAD_ERR_OK) {
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            $result['errors'][] = 'File exceeds maximum allowed size.';
        } else {
            $result['errors'][] = 'An error occurred during upload (Code: ' . $file['error'] . ').';
        }
        return $result;
    }

    // 2. Host-safe image validation (getimagesize)
    $image_info = @getimagesize($file['tmp_name']);
    if ($image_info === false) {
        $result['errors'][] = 'Invalid image file.';
        return $result;
    }

    // 3. MIME type check
    if (!in_array($image_info['mime'], $allowedMimes)) {
        $result['errors'][] = 'Invalid file type. Allowed: ' . implode(', ', $allowedMimes);
    }

    // 4. Size check
    if ($file['size'] > $maxBytes) {
        $result['errors'][] = 'File is too large. maximum allowed is ' . round($maxBytes / 1024 / 1024, 2) . 'MB.';
    }

    // 5. Dimension check
    $width = $image_info[0];
    $height = $image_info[1];
    if ($width < $minW || $height < $minH) {
        $result['errors'][] = "Image dimensions too small. Minimum required: {$minW}x{$minH}px (Current: {$width}x{$height}px).";
    }

    if (!empty($result['errors'])) {
        return $result;
    }

    // 6. Path generation & Directory creation
    // Project root is one level up from includes/
    $baseDir = dirname(__DIR__) . '/uploads/' . $baseSubdir . '/' . $id;
    if (!is_dir($baseDir)) {
        if (!mkdir($baseDir, 0755, true)) {
            error_log("UPLOAD ERROR: Could not create directory $baseDir");
            $result['errors'][] = 'Server error: Could not create upload directory.';
            return $result;
        }
    }

    if (!is_writable($baseDir)) {
        error_log("UPLOAD ERROR: Directory $baseDir is not writable.");
        $result['errors'][] = 'Server error: Upload directory is not writable.';
        return $result;
    }

    $ext = ($image_info['mime'] === 'image/png') ? 'png' : 'jpg';
    $filename = $filenamePrefix . '.' . $ext;
    $destFs = $baseDir . '/' . $filename;
    $destWeb = 'uploads/' . $baseSubdir . '/' . $id . '/' . $filename;

    // 7. Move file
    if (move_uploaded_file($file['tmp_name'], $destFs)) {
        $result['success'] = true;
        $result['path'] = $destWeb;
    } else {
        error_log("UPLOAD ERROR: move_uploaded_file failed for $destFs");
        $result['errors'][] = 'Server error: Failed to save the file.';
    }

    return $result;
}


function upload_file_generic($file, $baseSubdir, $id, $filenamePrefix, $maxBytes, $allowedExts = [], $allowedMimes = [])
{
    $result = ['success' => false, 'path' => null, 'errors' => []];

    // 1. Basic PHP upload error check
    if ($file['error'] !== UPLOAD_ERR_OK) {
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            $result['errors'][] = 'File "' . $file['name'] . '" exceeds maximum allowed size.';
        } else {
            $result['errors'][] = 'An error occurred during upload of "' . $file['name'] . '" (Code: ' . $file['error'] . ').';
        }
        return $result;
    }

    // 2. Extension check
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!empty($allowedExts) && !in_array($ext, $allowedExts)) {
        $result['errors'][] = 'Invalid file extension for "' . $file['name'] . '". Allowed: ' . implode(', ', $allowedExts);
    }

    // 3. MIME type check (if finfo is available and mimes provided)
    if (!empty($allowedMimes) && function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        if (!in_array($mime, $allowedMimes)) {
            $result['errors'][] = 'Invalid MIME type for "' . $file['name'] . '".';
        }
    }

    // 4. Size check
    if ($file['size'] > $maxBytes) {
        $result['errors'][] = 'File "' . $file['name'] . '" is too large (' . round($file['size'] / 1024 / 1024, 2) . 'MB). Max: ' . round($maxBytes / 1024 / 1024, 2) . 'MB.';
    }

    if (!empty($result['errors'])) {
        return $result;
    }

    // 5. Path generation
    $baseDir = dirname(__DIR__) . '/uploads/' . $baseSubdir . '/' . $id;
    if (!is_dir($baseDir)) {
        if (!mkdir($baseDir, 0755, true)) {
            error_log("UPLOAD ERROR: Could not create directory $baseDir");
            $result['errors'][] = 'Server error: Could not create upload directory.';
            return $result;
        }
    }

    if (!is_writable($baseDir)) {
        error_log("UPLOAD ERROR: Directory $baseDir is not writable.");
        $result['errors'][] = 'Server error: Upload directory is not writable.';
        return $result;
    }

    // Use timestamp + original name (sanitized) to avoid collisions if multiple files
    $safeName = $filenamePrefix . '_' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file['name']);
    $destFs = $baseDir . '/' . $safeName;
    $destWeb = 'uploads/' . $baseSubdir . '/' . $id . '/' . $safeName;

    // 6. Move file
    if (move_uploaded_file($file['tmp_name'], $destFs)) {
        $result['success'] = true;
        $result['path'] = $destWeb;
        $result['name'] = $file['name'];
        $result['size'] = $file['size'];
        $result['type'] = $ext;
    } else {
        error_log("UPLOAD ERROR: move_uploaded_file failed for $destFs");
        $result['errors'][] = 'Server error: Failed to save the file "' . $file['name'] . '".';
    }

    return $result;
}
