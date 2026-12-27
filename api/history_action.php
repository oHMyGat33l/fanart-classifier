<?php
declare(strict_types=1);

ob_start();
ini_set('display_errors', '0');

session_start();
header('Content-Type: application/json; charset=utf-8');

function sendJson(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    if (ob_get_level() > 0) {
        ob_clean();
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(405, ['success' => false, 'message' => 'Metode tidak diizinkan.']);
}

if (empty($_SESSION['user_id'])) {
    sendJson(401, ['success' => false, 'message' => 'Silakan login terlebih dahulu.']);
}

$userId = (int) $_SESSION['user_id'];
$action = $_POST['action'] ?? '';

if ($action === 'feedback') {
    $classificationId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $feedback = (string) ($_POST['feedback'] ?? '');

    if (!$classificationId || $classificationId <= 0 || !in_array($feedback, ['Correct', 'Incorrect'], true)) {
        sendJson(400, ['success' => false, 'message' => 'Parameter feedback tidak valid.']);
    }

    try {
        $check = $pdo->prepare('SELECT id FROM classifications WHERE id = :id AND user_id = :user_id LIMIT 1');
        $check->execute([
            ':id' => $classificationId,
            ':user_id' => $userId,
        ]);
        if (!$check->fetch()) {
            sendJson(404, ['success' => false, 'message' => 'Data riwayat tidak ditemukan.']);
        }

        $upd = $pdo->prepare(
            'UPDATE classifications SET user_feedback = :feedback WHERE id = :id AND user_id = :user_id'
        );
        $upd->execute([
            ':feedback' => $feedback,
            ':id' => $classificationId,
            ':user_id' => $userId,
        ]);

        sendJson(200, [
            'success' => true,
            'feedback' => $feedback,
            'message' => 'Feedback berhasil disimpan.',
        ]);
    } catch (Throwable $e) {
        sendJson(500, ['success' => false, 'message' => 'Gagal menyimpan feedback: ' . $e->getMessage()]);
    }
}

if ($action === 'delete') {
    $classificationId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$classificationId || $classificationId <= 0) {
        sendJson(400, ['success' => false, 'message' => 'ID riwayat tidak valid.']);
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT id, image_path, xai_path FROM classifications WHERE id = :id AND user_id = :user_id LIMIT 1'
        );
        $stmt->execute([
            ':id' => $classificationId,
            ':user_id' => $userId,
        ]);
        $row = $stmt->fetch();

        if (!$row) {
            sendJson(404, ['success' => false, 'message' => 'Data riwayat tidak ditemukan.']);
        }

        $pdo->beginTransaction();

        $delDetail = $pdo->prepare('DELETE FROM classification_details WHERE classification_id = :cid');
        $delDetail->execute([':cid' => $classificationId]);

        $delMain = $pdo->prepare('DELETE FROM classifications WHERE id = :id AND user_id = :user_id');
        $delMain->execute([
            ':id' => $classificationId,
            ':user_id' => $userId,
        ]);

        $pdo->commit();

        $baseDir = realpath(__DIR__ . '/..');
        foreach (['image_path', 'xai_path'] as $col) {
            $relPath = ltrim((string) ($row[$col] ?? ''), '/\\');
            if ($relPath !== '' && $baseDir !== false) {
                $fullPath = realpath(__DIR__ . '/../' . $relPath);
                if (
                    $fullPath !== false &&
                    str_starts_with($fullPath, $baseDir . DIRECTORY_SEPARATOR) &&
                    is_file($fullPath)
                ) {
                    @unlink($fullPath);
                }
            }
        }

        sendJson(200, [
            'success' => true,
            'message' => 'Riwayat klasifikasi berhasil dihapus.',
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        sendJson(500, ['success' => false, 'message' => 'Gagal menghapus data riwayat: ' . $e->getMessage()]);
    }
}

sendJson(400, ['success' => false, 'message' => 'Aksi tidak dikenali.']);