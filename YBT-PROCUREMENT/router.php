<?php
// Router script for the desktop app's embedded PHP server.
// Serves uploaded images from persistent YBT_DATA_DIR/uploads first,
// falling back to bundled app/uploads so existing and new images always load.

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if (strpos($uriPath, '/uploads/') === 0) {
    $relative = ltrim(substr($uriPath, strlen('/uploads/')), '/');
    // Prevent directory traversal
    if ($relative !== '' && strpos($relative, '..') === false) {
        $dataDir = getenv('YBT_DATA_DIR');
        $candidates = [];
        if ($dataDir && trim($dataDir) !== '') {
            $candidates[] = rtrim(trim($dataDir), '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $relative;
        }
        $candidates[] = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $relative;

        foreach ($candidates as $filePath) {
            if (is_file($filePath)) {
                $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
                $mimeMap = [
                    'jpg'  => 'image/jpeg',
                    'jpeg' => 'image/jpeg',
                    'png'  => 'image/png',
                    'gif'  => 'image/gif',
                    'webp' => 'image/webp',
                    'svg'  => 'image/svg+xml',
                    'ico'  => 'image/x-icon',
                ];
                $mime = $mimeMap[$ext] ?? 'application/octet-stream';
                header('Content-Type: ' . $mime);
                header('Content-Length: ' . filesize($filePath));
                header('Cache-Control: public, max-age=3600');
                readfile($filePath);
                exit;
            }
        }
    }
    http_response_code(404);
    echo 'Image not found';
    exit;
}

// Let PHP's built-in server handle all other files normally
return false;
