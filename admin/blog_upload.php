<?php
// Image upload for the blog editor. Returns {"url": "/uploads/img_x.jpg"} or {"error": "..."}.
require __DIR__ . '/_boot.php';
header('Content-Type: application/json; charset=utf-8');
if (!admin_logged_in() || $_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check()) {
    http_response_code(403);
    exit(json_encode(['error' => 'অনুমতি নেই। পেজ রিলোড করে আবার চেষ্টা করুন।']));
}
try {
    $path = save_image_upload($_FILES['image'] ?? ['error' => UPLOAD_ERR_NO_FILE]);
    if (!$path) {
        throw new RuntimeException('কোনো ছবি পাওয়া যায়নি।');
    }
    echo json_encode(['url' => base_url() . $path], JSON_UNESCAPED_SLASHES);
} catch (RuntimeException $e) {
    http_response_code(422);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
