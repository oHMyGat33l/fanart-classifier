<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');

require_once dirname(__DIR__) . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Metode tidak diizinkan.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Sesi login telah berakhir.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$rawInput = file_get_contents('php://input');
$jsonData = json_decode((string) $rawInput, true);
$input = is_array($jsonData) ? $jsonData : $_POST;

$cid = filter_var($input['id'] ?? ($input['classification_id'] ?? 0), FILTER_VALIDATE_INT);
if (!$cid || $cid <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'ID klasifikasi tidak valid.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$userRole = strtolower(trim((string) ($_SESSION['user_role'] ?? 'user')));
$isAdmin = ($userRole === 'admin');

try {
    if ($isAdmin) {
        $checkStmt = $pdo->prepare('SELECT id, user_id, image_path, xai_path FROM classifications WHERE id = :id LIMIT 1');
        $checkStmt->execute([':id' => $cid]);
    } else {
        $checkStmt = $pdo->prepare('SELECT id, user_id, image_path, xai_path FROM classifications WHERE id = :id AND user_id = :user_id LIMIT 1');
        $checkStmt->execute([':id' => $cid, ':user_id' => $userId]);
    }

    $targetRow = $checkStmt->fetch();
    if (!$targetRow) {
        http_response_code(404);
        echo json_encode([
            'ok' => false,
            'message' => 'Data klasifikasi tidak ditemukan atau Anda tidak berhak menghapusnya.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pdo->beginTransaction();

    $delDetails = $pdo->prepare('DELETE FROM classification_details WHERE classification_id = :cid');
    $delDetails->execute([':cid' => $cid]);

    if ($isAdmin) {
        $delMain = $pdo->prepare('DELETE FROM classifications WHERE id = :id');
        $delMain->execute([':id' => $cid]);
    } else {
        $delMain = $pdo->prepare('DELETE FROM classifications WHERE id = :id AND user_id = :user_id');
        $delMain->execute([':id' => $cid, ':user_id' => $userId]);
    }

    $pdo->commit();

    $baseDir = dirname(__DIR__);
    $imgRel = ltrim(str_replace(['/', '\\'], '/', (string) ($targetRow['image_path'] ?? '')), '/');
    if ($imgRel !== '') {
        $imgAbs = $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $imgRel);
        if (is_file($imgAbs)) {
            @unlink($imgAbs);
        }
    }

    $xaiRel = ltrim(str_replace(['/', '\\'], '/', (string) ($targetRow['xai_path'] ?? '')), '/');
    if ($xaiRel !== '') {
        $xaiAbs = $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $xaiRel);
        if (is_dir($xaiAbs)) {
            $files = glob(rtrim($xaiAbs, '/\\') . DIRECTORY_SEPARATOR . '*');
            if (is_array($files)) {
                foreach ($files as $f) {
                    if (is_file($f)) {
                        @unlink($f);
                    }
                }
            }
            @rmdir($xaiAbs);
        } elseif (is_file($xaiAbs)) {
            @unlink($xaiAbs);
        }
    }

    echo json_encode([
        'ok' => true,
        'id' => $cid,
        'message' => 'Data klasifikasi #' . $cid . ' berhasil dihapus.',
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'message' => 'Gagal menghapus data klasifikasi di database.',
    ], JSON_UNESCAPED_UNICODE);
}