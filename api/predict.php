<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';

function jsonResponse(int $statusCode, array $payload): never
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function cleanupFiles(array $paths): void
{
    foreach ($paths as $path) {
        if (!is_string($path) || $path === '') {
            continue;
        }
        if (is_file($path)) {
            @unlink($path);
        } elseif (is_dir($path)) {
            $files = glob(rtrim($path, '/\\') . DIRECTORY_SEPARATOR . '*');
            if (is_array($files)) {
                foreach ($files as $f) {
                    if (is_file($f)) {
                        @unlink($f);
                    }
                }
            }
            @rmdir($path);
        }
    }
}

function clampDecimal65(float $val): float
{
    if ($val < 0.0) {
        return 0.0;
    }
    if ($val > 9.99999) {
        return 9.99999;
    }
    return round($val, 5);
}

function syncModelXaiFiles(array $decoded, string $xaiDirAbs, string $xaiSingleAbs, string $projectRoot, array $activeCodes): void
{
    $codeToFile = [
        'resnet50' => 'resnet50_gradcam.png',
        'efficientnet_b3' => 'efficientnet_b3_gradcam.png',
        'vit_b16' => 'vit_b16_rollout.png',
    ];

    $mapKeys = [
        'resnet50_gradcam.png' => ['xai_resnet50', 'resnet50_xai', 'resnet50_gradcam', 'gradcam_resnet50'],
        'efficientnet_b3_gradcam.png' => ['xai_efficientnet_b3', 'efficientnet_b3_xai', 'efficientnet_b3_gradcam', 'gradcam_efficientnet_b3'],
        'vit_b16_rollout.png' => ['xai_vit_b16', 'vit_b16_xai', 'vit_b16_rollout', 'rollout_vit_b16'],
    ];

    $allowedFiles = [];
    foreach ($activeCodes as $code) {
        if (isset($codeToFile[$code])) {
            $allowedFiles[] = $codeToFile[$code];
        }
    }

    foreach ($mapKeys as $targetName => $keys) {
        if (!in_array($targetName, $allowedFiles, true)) {
            $stalePath = $xaiDirAbs . DIRECTORY_SEPARATOR . $targetName;
            if (is_file($stalePath)) {
                @unlink($stalePath);
            }
            continue;
        }

        $destPath = $xaiDirAbs . DIRECTORY_SEPARATOR . $targetName;
        if (is_file($destPath)) {
            continue;
        }

        foreach ($keys as $k) {
            $candidate = (string) ($decoded[$k] ?? '');
            if ($candidate === '') {
                continue;
            }
            $fullCandidate = preg_match('/^[a-zA-Z]:\\\\|^\\//', $candidate)
                ? $candidate
                : $projectRoot . DIRECTORY_SEPARATOR . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $candidate), '\\/');

            if (is_file($fullCandidate)) {
                @copy($fullCandidate, $destPath);
                break;
            }
        }
    }

    if (is_file($xaiSingleAbs)) {
        foreach ($allowedFiles as $targetName) {
            $destPath = $xaiDirAbs . DIRECTORY_SEPARATOR . $targetName;
            if (!is_file($destPath)) {
                @copy($xaiSingleAbs, $destPath);
            }
        }
    }
}

function inferViaLocalServer(string $serverBaseUrl, string $inputAbsPath, string $mime, string $xaiAbsPath, string $xaiDirAbs, array $activeModels): ?array
{
    if (!function_exists('curl_init')) {
        return null;
    }

    $activeCodes = array_values(array_map(static fn(array $m): string => (string) $m['code'], $activeModels));
    $endpoint = rtrim($serverBaseUrl, '/') . '/predict?xai_out=' . urlencode($xaiAbsPath)
        . '&xai_dir=' . urlencode($xaiDirAbs)
        . '&active_models=' . urlencode(implode(',', $activeCodes));

    $cfile = new CURLFile($inputAbsPath, $mime, basename($inputAbsPath));
    $postFields = [
        'image' => $cfile,
        'active_models' => json_encode($activeModels, JSON_UNESCAPED_UNICODE),
    ];

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $endpoint,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postFields,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => 120,
    ]);

    $raw = curl_exec($ch);
    $curlErrNo = curl_errno($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    unset($ch);

    if ($raw === false || $curlErrNo !== 0) {
        return null;
    }

    $decoded = json_decode((string) $raw, true);
    if ($httpCode >= 400 || !is_array($decoded) || empty($decoded['success'])) {
        return [
            '__server_error' => true,
            'http_code' => $httpCode >= 400 ? $httpCode : 500,
            'message' => $decoded['detail'] ?? ($decoded['message'] ?? 'Gagal menjalankan inferensi pada server Python.'),
            'debug' => $raw,
        ];
    }

    return $decoded;
}

function inferViaCli(string $pythonBin, string $scriptPath, string $inputAbsPath, string $xaiAbsPath, string $xaiDirAbs, array $activeModels): array
{
    $activeCodes = array_values(array_map(static fn(array $m): string => (string) $m['code'], $activeModels));
    $cmd = escapeshellarg($pythonBin) . ' '
        . escapeshellarg($scriptPath) . ' '
        . '--image ' . escapeshellarg($inputAbsPath) . ' '
        . '--xai-out ' . escapeshellarg($xaiAbsPath) . ' '
        . '--xai-dir ' . escapeshellarg($xaiDirAbs) . ' '
        . '--active-models ' . escapeshellarg(implode(',', $activeCodes));

    $rawOutput = shell_exec($cmd . ' 2>&1');
    $decoded = json_decode((string) $rawOutput, true);

    if (!is_array($decoded) || empty($decoded['success'])) {
        return [
            '__server_error' => true,
            'http_code' => 500,
            'message' => $decoded['message'] ?? 'Gagal menjalankan proses inferensi model Python.',
            'debug' => $rawOutput,
        ];
    }

    return $decoded;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(405, ['success' => false, 'message' => 'Metode tidak diizinkan.']);
}

if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    jsonResponse(400, ['success' => false, 'message' => 'File gambar tidak ditemukan atau gagal diunggah.']);
}

$maxBytes = 10 * 1024 * 1024;
if ((int) $_FILES['image']['size'] > $maxBytes) {
    jsonResponse(400, ['success' => false, 'message' => 'Ukuran file melebihi batas maksimal 10 MB.']);
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string) $finfo->file($_FILES['image']['tmp_name']);
$allowedMimes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
];

if (!isset($allowedMimes[$mime])) {
    jsonResponse(400, ['success' => false, 'message' => 'Format file harus JPG atau PNG.']);
}

$allModelsStmt = $pdo->query(
    'SELECT id, code, name, architecture, checkpoint_path, weight, is_active
     FROM models
     ORDER BY id ASC'
);
$allModels = $allModelsStmt ? $allModelsStmt->fetchAll() : [];

$activeModelsRaw = array_values(array_filter(
    $allModels,
    static fn(array $row): bool => (int) ($row['is_active'] ?? 0) === 1
));

if (empty($activeModelsRaw)) {
    jsonResponse(400, [
        'success' => false,
        'message' => 'Tidak ada model yang aktif. Aktifkan minimal 1 model di halaman Model & Bobot.',
    ]);
}

$weightSum = 0.0;
foreach ($activeModelsRaw as $am) {
    $weightSum += max(0.0, (float) ($am['weight'] ?? 0.0));
}
$equalWeight = 1.0 / count($activeModelsRaw);

$activeModels = [];
$activeById = [];
$activeByCode = [];
foreach ($activeModelsRaw as $am) {
    $mId = (int) $am['id'];
    $code = strtolower(trim((string) $am['code']));
    $rawW = max(0.0, (float) ($am['weight'] ?? 0.0));
    $normW = $weightSum > 0.0 ? ($rawW / $weightSum) : $equalWeight;

    $entry = [
        'id' => $mId,
        'code' => $code,
        'name' => (string) $am['name'],
        'architecture' => (string) ($am['architecture'] ?? ''),
        'checkpoint_path' => (string) ($am['checkpoint_path'] ?? ''),
        'weight' => round($normW, 6),
    ];
    $activeModels[] = $entry;
    $activeById[$mId] = $entry;
    if ($code !== '') {
        $activeByCode[$code] = $entry;
    }
}

$ext = $allowedMimes[$mime];
$baseName = 'fanart_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
$inputRelPath = 'uploads/inputs/' . $baseName . '.' . $ext;
$xaiDirRelPath = 'uploads/xai/' . $baseName;
$xaiSingleRelPath = $xaiDirRelPath . '/' . $baseName . '_xai.png';

$projectRoot = dirname(__DIR__);
$inputAbsPath = $projectRoot . '/' . $inputRelPath;
$xaiDirAbsPath = $projectRoot . '/' . $xaiDirRelPath;
$xaiSingleAbsPath = $projectRoot . '/' . $xaiSingleRelPath;

if (!is_dir(dirname($inputAbsPath)) && !mkdir(dirname($inputAbsPath), 0775, true) && !is_dir(dirname($inputAbsPath))) {
    jsonResponse(500, ['success' => false, 'message' => 'Gagal membuat direktori penyimpanan gambar input.']);
}

if (!is_dir($xaiDirAbsPath) && !mkdir($xaiDirAbsPath, 0775, true) && !is_dir($xaiDirAbsPath)) {
    jsonResponse(500, ['success' => false, 'message' => 'Gagal membuat direktori penyimpanan hasil XAI.']);
}

if (!move_uploaded_file($_FILES['image']['tmp_name'], $inputAbsPath)) {
    jsonResponse(500, ['success' => false, 'message' => 'Gagal menyimpan file unggahan ke server.']);
}

$inferenceServerUrl = 'http://127.0.0.1:8000';
$pythonBin = 'C:\\Python\\python.exe';
$scriptPath = $projectRoot . '/python/predict_ensemble.py';

$decoded = inferViaLocalServer($inferenceServerUrl, $inputAbsPath, $mime, $xaiSingleAbsPath, $xaiDirAbsPath, $activeModels);
if ($decoded === null) {
    $decoded = inferViaCli($pythonBin, $scriptPath, $inputAbsPath, $xaiSingleAbsPath, $xaiDirAbsPath, $activeModels);
}

if (!empty($decoded['__server_error'])) {
    cleanupFiles([$inputAbsPath, $xaiDirAbsPath]);
    jsonResponse((int) ($decoded['http_code'] ?? 500), [
        'success' => false,
        'message' => (string) ($decoded['message'] ?? 'Gagal menjalankan proses inferensi model Python.'),
        'debug' => $decoded['debug'] ?? null,
    ]);
}

$activeCodesList = array_values(array_map(static fn(array $m): string => $m['code'], $activeModels));
syncModelXaiFiles($decoded, $xaiDirAbsPath, $xaiSingleAbsPath, $projectRoot, $activeCodesList);

$hasAnyXai = false;
foreach ($activeCodesList as $ac) {
    $fileName = match ($ac) {
        'resnet50' => 'resnet50_gradcam.png',
        'efficientnet_b3' => 'efficientnet_b3_gradcam.png',
        'vit_b16' => 'vit_b16_rollout.png',
        default => '',
    };
    if ($fileName !== '' && is_file($xaiDirAbsPath . '/' . $fileName)) {
        $hasAnyXai = true;
        break;
    }
}
if (!$hasAnyXai && is_file($xaiSingleAbsPath)) {
    $hasAnyXai = true;
}

$dbXaiPath = $hasAnyXai ? $xaiDirRelPath : null;

$rawModelsList = is_array($decoded['models'] ?? null) ? $decoded['models'] : [];
$filteredDetails = [];
$ensembleHuman = 0.0;
$ensembleAi = 0.0;

foreach ($rawModelsList as $m) {
    if (!is_array($m)) {
        continue;
    }
    $mId = (int) ($m['model_id'] ?? ($m['id'] ?? 0));
    $mCode = strtolower(trim((string) ($m['code'] ?? ($m['model_code'] ?? ''))));

    $matchedActive = null;
    if ($mId > 0 && isset($activeById[$mId])) {
        $matchedActive = $activeById[$mId];
    } elseif ($mCode !== '' && isset($activeByCode[$mCode])) {
        $matchedActive = $activeByCode[$mCode];
    }

    if ($matchedActive === null) {
        continue;
    }

    $pHuman = (float) ($m['prob_human'] ?? 0.0);
    $pAi = (float) ($m['prob_ai'] ?? 0.0);
    if ($pHuman > 1.0 || $pAi > 1.0) {
        $pHuman /= 100.0;
        $pAi /= 100.0;
    }
    $pHuman = max(0.0, min(1.0, $pHuman));
    $pAi = max(0.0, min(1.0, $pAi));
    if (($pHuman + $pAi) <= 0.0) {
        $pAi = 1.0 - $pHuman;
    }

    $w = (float) $matchedActive['weight'];
    $ensembleHuman += $pHuman * $w;
    $ensembleAi += $pAi * $w;

    $mPred = strtolower((string) ($m['predicted_label'] ?? ''));
    if ($mPred !== 'human' && $mPred !== 'ai') {
        $mPred = $pHuman >= $pAi ? 'human' : 'ai';
    }

    $filteredDetails[] = [
        'model_id' => (int) $matchedActive['id'],
        'code' => (string) $matchedActive['code'],
        'name' => (string) $matchedActive['name'],
        'predicted_label' => $mPred,
        'prob_human' => clampDecimal65($pHuman),
        'prob_ai' => clampDecimal65($pAi),
    ];
}

if (empty($filteredDetails)) {
    $fallbackHuman = (float) ($decoded['confidence_human'] ?? 0.5);
    $fallbackAi = (float) ($decoded['confidence_ai'] ?? (1.0 - $fallbackHuman));
    if ($fallbackHuman > 1.0 || $fallbackAi > 1.0) {
        $fallbackHuman /= 100.0;
        $fallbackAi /= 100.0;
    }
    foreach ($activeModels as $am) {
        $w = (float) $am['weight'];
        $ensembleHuman += $fallbackHuman * $w;
        $ensembleAi += $fallbackAi * $w;
        $filteredDetails[] = [
            'model_id' => (int) $am['id'],
            'code' => (string) $am['code'],
            'name' => (string) $am['name'],
            'predicted_label' => $fallbackHuman >= $fallbackAi ? 'human' : 'ai',
            'prob_human' => clampDecimal65($fallbackHuman),
            'prob_ai' => clampDecimal65($fallbackAi),
        ];
    }
}

$totalProb = $ensembleHuman + $ensembleAi;
if ($totalProb > 0.0) {
    $ensembleHuman /= $totalProb;
    $ensembleAi /= $totalProb;
} else {
    $ensembleHuman = 0.5;
    $ensembleAi = 0.5;
}

$predictedLabel = $ensembleHuman >= $ensembleAi ? 'human' : 'ai';
$confHuman = clampDecimal65($ensembleHuman);
$confAi = clampDecimal65($ensembleAi);
$userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "INSERT INTO classifications
            (user_id, image_path, predicted_label, confidence_human, confidence_ai, xai_path)
         VALUES
            (:user_id, :image_path, :predicted_label, :confidence_human, :confidence_ai, :xai_path)"
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':image_path' => $inputRelPath,
        ':predicted_label' => $predictedLabel,
        ':confidence_human' => $confHuman,
        ':confidence_ai' => $confAi,
        ':xai_path' => $dbXaiPath,
    ]);
    $classificationId = (int) $pdo->lastInsertId();

    $detailStmt = $pdo->prepare(
        "INSERT INTO classification_details
            (classification_id, model_id, predicted_label, prob_human, prob_ai)
         VALUES
            (:classification_id, :model_id, :predicted_label, :prob_human, :prob_ai)"
    );

    foreach ($filteredDetails as $fd) {
        $detailStmt->execute([
            ':classification_id' => $classificationId,
            ':model_id' => (int) $fd['model_id'],
            ':predicted_label' => (string) $fd['predicted_label'],
            ':prob_human' => (float) $fd['prob_human'],
            ':prob_ai' => (float) $fd['prob_ai'],
        ]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    cleanupFiles([$inputAbsPath, $xaiDirAbsPath]);
    jsonResponse(500, [
        'success' => false,
        'message' => 'Gagal menyimpan hasil klasifikasi ke basis data.',
    ]);
}

jsonResponse(200, [
    'success' => true,
    'classification_id' => $classificationId,
    'image_url' => $inputRelPath,
    'xai_url' => $dbXaiPath ?? '',
    'predicted_label' => $predictedLabel,
    'label_text' => $predictedLabel === 'ai' ? 'Buatan AI' : 'Buatan Manusia',
    'confidence_human' => $confHuman,
    'confidence_ai' => $confAi,
    'models' => $filteredDetails,
]);