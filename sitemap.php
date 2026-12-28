<?php
declare(strict_types=1);

header('Content-Type: application/xml; charset=utf-8');

$baseUrl = 'https://xentora.appnexustechnology.com';

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
echo "  <url>\n";
echo "    <loc>{$baseUrl}/</loc>\n";
echo "    <changefreq>daily</changefreq>\n";
echo "    <priority>1.0</priority>\n";

try {
    require_once __DIR__ . '/api/db.php';
    $pdo = get_db();
    $stmt = $pdo->query('SELECT title, file_path, media_type, created_at FROM media WHERE category = "normal" ORDER BY created_at DESC LIMIT 200');
    $rows = $stmt ? $stmt->fetchAll() : [];

    foreach ($rows as $row) {
        if (($row['media_type'] ?? '') === 'photo' && !empty($row['file_path'])) {
            $imgUrl = htmlspecialchars($baseUrl . '/' . ltrim((string)$row['file_path'], '/'), ENT_XML1, 'UTF-8');
            $imgTitle = htmlspecialchars((string)($row['title'] ?? 'Xentora Photo'), ENT_XML1, 'UTF-8');
            echo "    <image:image>\n";
            echo "      <image:loc>{$imgUrl}</image:loc>\n";
            echo "      <image:title>{$imgTitle}</image:title>\n";
            echo "    </image:image>\n";
        }
    }
} catch (Throwable $e) {
    // Still output valid homepage sitemap if DB is not yet initialized
}

echo "  </url>\n";
echo "</urlset>\n";
