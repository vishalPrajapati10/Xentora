<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

handle_cors_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    send_json(['success' => false, 'error' => 'Method not allowed. Use POST.'], 405);
}

$category = strtolower(trim((string)($_POST['category'] ?? '')));
if (!in_array($category, ['normal', 'adult'], true)) {
    send_json(['success' => false, 'error' => 'Invalid category. Choose "normal" or "adult".'], 400);
}

$requestedType = strtolower(trim((string)($_POST['media_type'] ?? '')));
if ($requestedType !== '' && !in_array($requestedType, ['photo', 'video'], true)) {
    send_json(['success' => false, 'error' => 'Invalid media_type. Choose "photo" or "video".'], 400);
}

if (!isset($_FILES['file'])) {
    send_json(['success' => false, 'error' => 'No file uploaded. Send multipart/form-data with field "file".'], 400);
}

$file = $_FILES['file'];
$uploadError = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
if ($uploadError !== UPLOAD_ERR_OK) {
    $errorMessages = [
        UPLOAD_ERR_INI_SIZE   => 'File exceeds server upload_max_filesize limit.',
        UPLOAD_ERR_FORM_SIZE  => 'File exceeds form MAX_FILE_SIZE limit.',
        UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
        UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
        UPLOAD_ERR_NO_TMP_DIR => 'Missing server temporary folder.',
        UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
        UPLOAD_ERR_EXTENSION  => 'A PHP extension stopped the file upload.',
    ];
    $msg = $errorMessages[$uploadError] ?? 'Unknown upload error.';
    send_json(['success' => false, 'error' => $msg], 400);
}

$tmpPath = (string)($file['tmp_name'] ?? '');
if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
    send_json(['success' => false, 'error' => 'Invalid uploaded file.'], 400);
}

$mimeType = '';
if (function_exists('finfo_open')) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo !== false) {
        $detected = finfo_file($finfo, $tmpPath);
        if (is_string($detected)) {
            $mimeType = $detected;
        }
        finfo_close($finfo);
    }
}
if ($mimeType === '' && function_exists('mime_content_type')) {
    $detected = mime_content_type($tmpPath);
    if (is_string($detected)) {
        $mimeType = $detected;
    }
}

$allowedMimeMap = [
    // Photos
    'image/jpeg'      => ['type' => 'photo', 'ext' => 'jpg'],
    'image/png'       => ['type' => 'photo', 'ext' => 'png'],
    'image/webp'      => ['type' => 'photo', 'ext' => 'webp'],
    'image/gif'       => ['type' => 'photo', 'ext' => 'gif'],
    // Videos
    'video/mp4'       => ['type' => 'video', 'ext' => 'mp4'],
    'video/webm'      => ['type' => 'video', 'ext' => 'webm'],
    'video/quicktime' => ['type' => 'video', 'ext' => 'mov'],
    'video/x-matroska'=> ['type' => 'video', 'ext' => 'mkv'],
];

if (!isset($allowedMimeMap[$mimeType])) {
    send_json([
        'success' => false,
        'error' => 'Unsupported file type: ' . ($mimeType !== '' ? $mimeType : 'unknown') . '. Allowed: JPG, PNG, WEBP, GIF, MP4, WEBM, MOV, MKV.',
    ], 415);
}

$detectedType = $allowedMimeMap[$mimeType]['type'];
$ext = $allowedMimeMap[$mimeType]['ext'];

if ($requestedType !== '' && $requestedType !== $detectedType) {
    send_json([
        'success' => false,
        'error' => "Selected media_type '{$requestedType}' does not match uploaded file type '{$detectedType}'.",
    ], 400);
}

$subDir = $detectedType === 'photo' ? 'photos' : 'videos';
$rootDir = dirname(__DIR__);
$targetDir = $rootDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $subDir;
if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
    send_json(['success' => false, 'error' => 'Failed to create upload directory.'], 500);
}

$storedFilename = bin2hex(random_bytes(12)) . '.' . $ext;
$targetPath = $targetDir . DIRECTORY_SEPARATOR . $storedFilename;

if (!move_uploaded_file($tmpPath, $targetPath)) {
    send_json(['success' => false, 'error' => 'Failed to save uploaded file.'], 500);
}

$originalName = basename((string)($file['name'] ?? $storedFilename));
$title = trim((string)($_POST['title'] ?? ''));
if ($title === '') {
    $title = pathinfo($originalName, PATHINFO_FILENAME);
}
$fileSize = (int)($file['size'] ?? filesize($targetPath));
$relativePath = 'uploads/' . $subDir . '/' . $storedFilename;

$pdo = get_db();
$stmt = $pdo->prepare(
    'INSERT INTO media (title, media_type, category, filename, original_name, mime_type, file_size, file_path)
     VALUES (:title, :media_type, :category, :filename, :original_name, :mime_type, :file_size, :file_path)'
);
$stmt->execute([
    ':title'         => $title,
    ':media_type'    => $detectedType,
    ':category'      => $category,
    ':filename'      => $storedFilename,
    ':original_name' => $originalName,
    ':mime_type'     => $mimeType,
    ':file_size'     => $fileSize,
    ':file_path'     => $relativePath,
]);

$id = (int)$pdo->lastInsertId();
$row = $pdo->query('SELECT * FROM media WHERE id = ' . $id)->fetch();

send_json([
    'success' => true,
    'message' => 'Media uploaded and saved to database.',
    'data'    => $row,
], 201);
