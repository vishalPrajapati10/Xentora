<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

handle_cors_preflight();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST' && strtoupper((string)($_POST['_method'] ?? '')) === 'DELETE') {
    $method = 'DELETE';
}

$pdo = get_db();

if ($method === 'GET') {
    $type = strtolower(trim((string)($_GET['type'] ?? '')));
    $category = strtolower(trim((string)($_GET['category'] ?? '')));
    $limit = isset($_GET['limit']) ? max(1, min(200, (int)$_GET['limit'])) : 50;
    $offset = isset($_GET['offset']) ? max(0, (int)$_GET['offset']) : 0;

    $where = [];
    $params = [];

    if ($type !== '') {
        if (!in_array($type, ['photo', 'video'], true)) {
            send_json(['success' => false, 'error' => 'Invalid type filter. Use "photo" or "video".'], 400);
        }
        $where[] = 'media_type = :type';
        $params[':type'] = $type;
    }

    if ($category !== '') {
        if (!in_array($category, ['normal', 'adult'], true)) {
            send_json(['success' => false, 'error' => 'Invalid category filter. Use "normal" or "adult".'], 400);
        }
        $where[] = 'category = :category';
        $params[':category'] = $category;
    }

    $sql = 'SELECT * FROM media';
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY datetime(created_at) DESC, id DESC LIMIT :limit OFFSET :offset';

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $items = $stmt->fetchAll();

    send_json([
        'success' => true,
        'count'   => count($items),
        'data'    => $items,
    ]);
}

if ($method === 'DELETE') {
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($id <= 0) {
        $raw = file_get_contents('php://input');
        if (is_string($raw) && $raw !== '') {
            $json = json_decode($raw, true);
            if (is_array($json) && isset($json['id'])) {
                $id = (int)$json['id'];
            }
        }
    }
    if ($id <= 0 && isset($_POST['id'])) {
        $id = (int)$_POST['id'];
    }

    if ($id <= 0) {
        send_json(['success' => false, 'error' => 'Valid media id is required.'], 400);
    }

    $stmt = $pdo->prepare('SELECT * FROM media WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $item = $stmt->fetch();

    if (!$item) {
        send_json(['success' => false, 'error' => 'Media item not found.'], 404);
    }

    $rootDir = realpath(dirname(__DIR__));
    $uploadsRoot = $rootDir !== false ? realpath($rootDir . DIRECTORY_SEPARATOR . 'uploads') : false;
    $targetFile = $rootDir !== false ? realpath($rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $item['file_path'])) : false;

    if ($uploadsRoot !== false && $targetFile !== false && strpos($targetFile, $uploadsRoot) === 0 && is_file($targetFile)) {
        @unlink($targetFile);
    }

    $del = $pdo->prepare('DELETE FROM media WHERE id = :id');
    $del->execute([':id' => $id]);

    send_json([
        'success'    => true,
        'message'    => 'Media deleted.',
        'deleted_id' => $id,
    ]);
}

send_json(['success' => false, 'error' => 'Method not allowed. Use GET or DELETE.'], 405);
