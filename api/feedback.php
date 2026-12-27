<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');

require_once dirname(__DIR__) . '/config/db.php';

$userId = (int) ($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Sesi login berakhir.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$rawInput = file_get_contents('php://input');
$jsonData = json_decode((string) $rawInput, true);
$input = is_array($jsonData) ? $jsonData : $_POST;

$cid = filter_var($input['id'] ?? ($input['classification_id'] ?? 0), FILTER_VALIDATE_INT);
$feedback = trim((string) ($input['feedback'] ?? ($input['user_feedback'] ?? '')));

if (!$cid || $cid <= 0 || !in_array($feedback, ['Correct', 'Incorrect'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Parameter umpan balik tidak valid.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $checkStmt = $pdo->prepare('SELECT id, user_id FROM classifications WHERE id = :id LIMIT 1');
    $checkStmt->execute([':id' => $cid]);
    $row = $checkStmt->fetch();

    if (!$row) {
        http_response_code(404);
        echo json_encode([
            'ok' => false,
            'message' => 'Data klasifikasi tidak ditemukan.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ((int) $row['user_id'] !== $userId) {
        http_response_code(403);
        echo json_encode([
            'ok' => false,
            'message' => 'Anda hanya dapat mengubah umpan balik pada data klasifikasi milik sendiri.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmt = $pdo->prepare('UPDATE classifications SET user_feedback = :feedback WHERE id = :id AND user_id = :user_id');
    $stmt->execute([
        ':feedback' => $feedback,
        ':id' => $cid,
        ':user_id' => $userId,
    ]);

    echo json_encode([
        'ok' => true,
        'id' => $cid,
        'feedback' => $feedback,
        'message' => 'Status tersimpan: ' . $feedback,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Gagal menyimpan ke database.'], JSON_UNESCAPED_UNICODE);
}