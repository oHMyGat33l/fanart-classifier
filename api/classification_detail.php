<?php
declare(strict_types=1);
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');

function sendJsonResponse(int $statusCode, array $payload): void
{
    if (ob_get_length()) {
        ob_clean();
    }
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

require_once dirname(__DIR__) . '/config/db.php';

if (!function_exists('normalizeProbValue')) {
    function normalizeProbValue(float $val): float
    {
        if ($val > 1.0 && $val <= 100.0) {
            $val = $val / 100.0;
        }
        if ($val < 0.0) {
            return 0.0;
        }
        if ($val > 1.0) {
            return 1.0;
        }
        return $val;
    }
}

function toWebAssetUrl(string $relPath): string
{
    $clean = ltrim(str_replace(['/', '\\'], '/', trim($relPath)), '/');
    if ($clean === '') {
        return '';
    }
    if (preg_match('#^(https?://|\.\./|/)#i', $clean)) {
        return $clean;
    }
    return '../' . $clean;
}

function resolveXaiImage(string $xaiPath, string $fallbackImg, array $candidateNames): string
{
    $projectRoot = dirname(__DIR__);
    $cleanXai = ltrim(str_replace(['/', '\\'], '/', trim($xaiPath)), '/');
    $cleanFallback = ltrim(str_replace(['/', '\\'], '/', trim($fallbackImg)), '/');

    if ($cleanXai !== '') {
        $fullXai = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanXai);
        if (is_dir($fullXai)) {
            foreach ($candidateNames as $name) {
                $rel = rtrim($cleanXai, '/') . '/' . $name;
                if (is_file($projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel))) {
                    return toWebAssetUrl($rel);
                }
            }
        } elseif (is_file($fullXai)) {
            $dir = dirname($cleanXai);
            $prefix = ($dir !== '.' && $dir !== '' && $dir !== '/') ? $dir . '/' : '';
            foreach ($candidateNames as $name) {
                $rel = $prefix . $name;
                if (is_file($projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel))) {
                    return toWebAssetUrl($rel);
                }
            }
            return toWebAssetUrl($cleanXai);
        }
    }

    return toWebAssetUrl($cleanFallback);
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    sendJsonResponse(401, [
        'ok' => false,
        'message' => 'Sesi login telah berakhir. Silakan masuk kembali.',
    ]);
}

$userRole = strtolower(trim((string) ($_SESSION['user_role'] ?? 'user')));
$isAdmin = ($userRole === 'admin');
$cid = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$cid || $cid <= 0) {
    sendJsonResponse(400, [
        'ok' => false,
        'message' => 'ID klasifikasi tidak valid.',
    ]);
}

try {
    if ($isAdmin) {
        $stmt = $pdo->prepare(
            'SELECT c.id, c.user_id, c.image_path, c.predicted_label, c.confidence_human, c.confidence_ai,
                    c.xai_path, c.user_feedback, c.created_at,
                    COALESCE(u.username, \'Anonim\') AS username,
                    COALESCE(u.name, \'Pengunjung\') AS full_name
             FROM classifications c
             LEFT JOIN users u ON u.id = c.user_id
             WHERE c.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $cid]);
    } else {
        $stmt = $pdo->prepare(
            'SELECT c.id, c.user_id, c.image_path, c.predicted_label, c.confidence_human, c.confidence_ai,
                    c.xai_path, c.user_feedback, c.created_at,
                    COALESCE(u.username, \'user\') AS username,
                    COALESCE(u.name, \'User\') AS full_name
             FROM classifications c
             LEFT JOIN users u ON u.id = c.user_id
             WHERE c.id = :id AND c.user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute([':id' => $cid, ':user_id' => $userId]);
    }

    $record = $stmt->fetch();
    if (!$record) {
        sendJsonResponse(404, [
            'ok' => false,
            'message' => 'Data klasifikasi tidak ditemukan atau Anda tidak memiliki akses.',
        ]);
    }

    $dStmt = $pdo->prepare(
        "SELECT cd.model_id, cd.predicted_label, cd.prob_human, cd.prob_ai,
                COALESCE(m.name, CONCAT('Model #', cd.model_id)) AS model_name,
                m.code AS model_code,
                m.architecture AS model_architecture,
                m.weight AS model_weight
         FROM classification_details cd
         LEFT JOIN models m ON m.id = cd.model_id
         WHERE cd.classification_id = :cid
         ORDER BY cd.id ASC"
    );
    $dStmt->execute([':cid' => $cid]);
    $rawDetails = $dStmt->fetchAll();

    $details = [];
    $recordedCodes = [];
    foreach ($rawDetails as $d) {
        $dHuman = strtolower((string) $d['predicted_label']) === 'human';
        $pHuman = normalizeProbValue((float) $d['prob_human']);
        $pAi = normalizeProbValue((float) $d['prob_ai']);
        $score = $dHuman ? $pHuman : $pAi;
        $code = strtolower(trim((string) ($d['model_code'] ?? '')));
        if ($code !== '') {
            $recordedCodes[] = $code;
        }

        $details[] = [
            'model_id' => (int) $d['model_id'],
            'model_name' => (string) $d['model_name'],
            'model_code' => $code,
            'model_architecture' => (string) ($d['model_architecture'] ?? ''),
            'predicted_label' => $dHuman ? 'human' : 'ai',
            'label_text' => $dHuman ? 'Buatan Manusia' : 'Buatan AI',
            'prob_human' => $pHuman,
            'prob_ai' => $pAi,
            'confidence' => $score,
            'confidence_pct' => number_format($score * 100, 2) . '%',
        ];
    }

    $isHuman = strtolower((string) $record['predicted_label']) === 'human';
    $confHuman = normalizeProbValue((float) $record['confidence_human']);
    $confAi = normalizeProbValue((float) $record['confidence_ai']);
    $mainConf = $isHuman ? $confHuman : $confAi;

    $imgPath = ltrim(str_replace(['/', '\\'], '/', (string) $record['image_path']), '/');
    $xaiPath = ltrim(str_replace(['/', '\\'], '/', (string) ($record['xai_path'] ?? '')), '/');
    $imgUrl = toWebAssetUrl($imgPath);

    $imgResnet = resolveXaiImage($xaiPath, $imgPath, ['resnet50_gradcam.png', 'resnet50.png', 'gradcam_resnet50.png']);
    $imgEffnet = resolveXaiImage($xaiPath, $imgPath, ['efficientnet_b3_gradcam.png', 'efficientnet_b3.png', 'gradcam_efficientnet_b3.png']);
    $imgVit = resolveXaiImage($xaiPath, $imgPath, ['vit_b16_rollout.png', 'vit_b16.png', 'rollout_vit_b16.png']);

    $xaiAbsDir = $xaiPath !== ''
        ? dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $xaiPath)
        : '';
    $hasCustomXai = ($xaiPath !== '' && (is_dir($xaiAbsDir) || is_file($xaiAbsDir)));

    $recordOwnerId = (int) $record['user_id'];
    $canFeedback = ($recordOwnerId === $userId);

    sendJsonResponse(200, [
        'ok' => true,
        'data' => [
            'id' => (int) $record['id'],
            'user_id' => $recordOwnerId,
            'full_name' => (string) $record['full_name'],
            'username' => (string) $record['username'],
            'is_admin' => $isAdmin,
            'can_feedback' => $canFeedback,
            'image_url' => $imgUrl,
            'predicted_label' => $isHuman ? 'human' : 'ai',
            'label_text' => $isHuman ? 'Buatan Manusia' : 'Buatan AI',
            'badge_text' => $isHuman ? 'HUMAN' : 'AI',
            'confidence_human' => $confHuman,
            'confidence_ai' => $confAi,
            'main_confidence' => $mainConf,
            'confidence_human_pct' => number_format($confHuman * 100, 2) . '%',
            'confidence_ai_pct' => number_format($confAi * 100, 2) . '%',
            'main_confidence_pct' => number_format($mainConf * 100, 2) . '%',
            'user_feedback' => (string) ($record['user_feedback'] ?? ''),
            'created_at' => (string) $record['created_at'],
            'has_custom_xai' => $hasCustomXai,
            'active_codes' => array_values(array_unique($recordedCodes)),
            'xai' => [
                'resnet50' => $imgResnet,
                'efficientnet_b3' => $imgEffnet,
                'vit_b16' => $imgVit,
            ],
            'details' => $details,
        ],
    ]);
} catch (Throwable $e) {
    sendJsonResponse(500, [
        'ok' => false,
        'message' => 'Terjadi kesalahan saat mengambil detail klasifikasi.',
    ]);
}