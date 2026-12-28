<?php
declare(strict_types=1);

/**
 * Shared SQLite database connection and JSON response helpers.
 */

function send_json(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function handle_cors_preflight(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        send_json(['success' => true], 200);
    }
}

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $rootDir = dirname(__DIR__);
    $dbDir = $rootDir . DIRECTORY_SEPARATOR . 'database';
    if (!is_dir($dbDir) && !mkdir($dbDir, 0755, true) && !is_dir($dbDir)) {
        send_json(['success' => false, 'error' => 'Failed to create database directory.'], 500);
    }

    $dbPath = $dbDir . DIRECTORY_SEPARATOR . 'xentora.sqlite';

    try {
        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS media (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                title TEXT NOT NULL DEFAULT "",
                media_type TEXT NOT NULL CHECK(media_type IN ("photo", "video")),
                category TEXT NOT NULL CHECK(category IN ("normal", "adult")),
                filename TEXT NOT NULL,
                original_name TEXT NOT NULL,
                mime_type TEXT NOT NULL,
                file_size INTEGER NOT NULL,
                file_path TEXT NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_media_type ON media(media_type)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_media_category ON media(category)');
    } catch (Throwable $e) {
        send_json(['success' => false, 'error' => 'Database error: ' . $e->getMessage()], 500);
    }

    return $pdo;
}
