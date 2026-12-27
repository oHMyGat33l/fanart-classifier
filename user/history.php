<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    require_once dirname(__DIR__) . '/config/db.php';
}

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

/**
 * Format tanggal upload untuk desktop & mobile
 */
function formatHistoryDateParts(?string $rawDateTime): array
{
    if (!$rawDateTime) {
        return ['date' => '-', 'time' => '-', 'short' => '-', 'full' => '-'];
    }
    $ts = strtotime($rawDateTime);
    if ($ts === false) {
        return ['date' => '-', 'time' => '-', 'short' => '-', 'full' => '-'];
    }
    return [
        'date'  => date('d/m/Y', $ts),
        'time'  => date('H:i', $ts),
        'short' => date('d M H:i', $ts),
        'full'  => date('d/m/Y H:i', $ts),
    ];
}

/**
 * Petakan nama/kode/ID model ke key standar:
 * 'resnet50' | 'efficientnet_b3' | 'vit_b16'
 */
function detectHistoryModelBucket(string $rawLabel, int $modelId = 0): ?string
{
    $n = strtolower(trim($rawLabel));
    $n = preg_replace('/[^a-z0-9]+/', '_', $n) ?? $n;

    if (str_contains($n, 'resnet')) {
        return 'resnet50';
    }
    if (str_contains($n, 'efficientnet') || str_contains($n, 'effnet')) {
        return 'efficientnet_b3';
    }
    if (str_contains($n, 'vit') || str_contains($n, 'vision_transformer') || str_contains($n, 'transformer')) {
        return 'vit_b16';
    }

    return match ($modelId) {
        1 => 'resnet50',
        2 => 'efficientnet_b3',
        3 => 'vit_b16',
        default => null,
    };
}

$displayName = (string) ($_SESSION['user_name'] ?? 'User');
$displayUser = (string) ($_SESSION['user_username'] ?? 'user');

$userId = (int) ($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    header('Location: ../login.php');
    exit;
}

// Parameter filter riwayat
$rawLabelFilter = strtolower(trim((string) ($_GET['label'] ?? '')));
$labelFilter = in_array($rawLabelFilter, ['ai', 'human'], true) ? $rawLabelFilter : '';

$rawFeedbackFilter = trim((string) ($_GET['feedback'] ?? ''));
$feedbackFilter = in_array($rawFeedbackFilter, ['Correct', 'Incorrect', 'none'], true) ? $rawFeedbackFilter : '';

$whereClauses = ['user_id = :user_id'];
$filterParams = [':user_id' => $userId];

if ($labelFilter !== '') {
    $whereClauses[] = 'LOWER(predicted_label) = :predicted_label';
    $filterParams[':predicted_label'] = $labelFilter;
}

if ($feedbackFilter === 'Correct' || $feedbackFilter === 'Incorrect') {
    $whereClauses[] = 'user_feedback = :user_feedback';
    $filterParams[':user_feedback'] = $feedbackFilter;
} elseif ($feedbackFilter === 'none') {
    $whereClauses[] = "(user_feedback IS NULL OR TRIM(user_feedback) = '')";
}

$whereSql = implode(' AND ', $whereClauses);

$perPage = 7;
$page = max(1, (int) ($_GET['page'] ?? 1));

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM classifications WHERE {$whereSql}");
foreach ($filterParams as $paramKey => $paramVal) {
    $countStmt->bindValue($paramKey, $paramVal, is_int($paramVal) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$countStmt->execute();
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT id, image_path, predicted_label, confidence_human, confidence_ai, user_feedback, created_at
     FROM classifications
     WHERE {$whereSql}
     ORDER BY created_at DESC, id DESC
     LIMIT :limit OFFSET :offset"
);
foreach ($filterParams as $paramKey => $paramVal) {
    $stmt->bindValue($paramKey, $paramVal, is_int($paramVal) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

// Query string aktif untuk paginasi
$activeQueryParams = [];
if ($labelFilter !== '') {
    $activeQueryParams['label'] = $labelFilter;
}
if ($feedbackFilter !== '') {
    $activeQueryParams['feedback'] = $feedbackFilter;
}
$hasActiveFilter = !empty($activeQueryParams);

$buildPageUrl = static function (int $targetPage) use ($activeQueryParams): string {
    $params = $activeQueryParams;
    $params['page'] = $targetPage;
    return '?' . http_build_query($params);
};

// Deteksi kolom tabel `models` secara dinamis
$modelCols = [];
try {
    $mColStmt = $pdo->query('SHOW COLUMNS FROM models');
    foreach ($mColStmt->fetchAll(PDO::FETCH_ASSOC) as $mInfo) {
        if (!empty($mInfo['Field'])) {
            $modelCols[strtolower((string) $mInfo['Field'])] = (string) $mInfo['Field'];
        }
    }
} catch (Throwable $e) {
    $modelCols = [];
}

$detailsByClassId = [];
if (!empty($rows)) {
    $classIds = array_values(array_unique(array_map(
        static fn(array $r): int => (int) $r['id'],
        $rows
    )));
    $placeholders = implode(',', array_fill(0, count($classIds), '?'));

    $modelNameCol = $modelCols['name']
        ?? ($modelCols['model_name']
            ?? ($modelCols['code']
                ?? ($modelCols['model_code']
                    ?? ($modelCols['slug']
                        ?? ($modelCols['architecture'] ?? null)))));

    if (!empty($modelCols) && $modelNameCol !== null) {
        $detailSql = "SELECT cd.classification_id, cd.model_id, cd.predicted_label, cd.prob_human, cd.prob_ai,
                             m.`$modelNameCol` AS model_label
                      FROM classification_details cd
                      LEFT JOIN models m ON m.id = cd.model_id
                      WHERE cd.classification_id IN ($placeholders)";
    } else {
        $detailSql = "SELECT cd.classification_id, cd.model_id, cd.predicted_label, cd.prob_human, cd.prob_ai,
                             '' AS model_label
                      FROM classification_details cd
                      WHERE cd.classification_id IN ($placeholders)";
    }

    $detailStmt = $pdo->prepare($detailSql);
    $detailStmt->execute($classIds);
    $detailRows = $detailStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($detailRows as $d) {
        $cid = (int) ($d['classification_id'] ?? 0);
        $mid = (int) ($d['model_id'] ?? 0);
        $bucket = detectHistoryModelBucket((string) ($d['model_label'] ?? ''), $mid);
        if ($cid <= 0 || $bucket === null) {
            continue;
        }

        $lbl = strtolower(trim((string) ($d['predicted_label'] ?? '')));
        $pHuman = normalizeProbValue((float) ($d['prob_human'] ?? 0.0));
        $pAi = normalizeProbValue((float) ($d['prob_ai'] ?? 0.0));

        if ($lbl !== 'human' && $lbl !== 'ai') {
            $lbl = ($pHuman >= $pAi) ? 'human' : 'ai';
        }

        $pct = ($lbl === 'human' ? $pHuman : $pAi) * 100.0;

        $detailsByClassId[$cid][$bucket] = [
            'label' => $lbl,
            'pct' => $pct,
        ];
    }
}

$modelColumns = [
    'resnet50' => 'ResNet-50',
    'efficientnet_b3' => 'EffNet-B3',
    'vit_b16' => 'ViT-B/16',
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Analisis — AI vs Human Classifier</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/user_sidebar.css">
    <style>
        html,
        body,
        .user-shell,
        .user-main {
            max-width: 100%;
            overflow-x: clip !important;
        }

        .history-panel {
            background: #ffffff;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 20px;
            padding: 1.35rem;
            box-shadow: 0 12px 30px -20px rgba(15, 23, 42, 0.2);
            overflow: visible;
        }

        .history-filter-bar {
            background: linear-gradient(180deg, #f8faff 0%, #f1f5fc 100%);
            border: 1px solid #e2e8f3;
            border-radius: 16px;
            padding: 0.75rem 0.9rem;
            margin-bottom: 1.1rem;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.65rem;
        }

        .history-filter-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.55rem;
        }

        .label-pill-group {
            display: inline-flex;
            align-items: center;
            background: #e9eff8;
            padding: 3px;
            border-radius: 11px;
            gap: 2px;
        }

        .label-pill-btn {
            border: 0;
            background: transparent;
            color: #475569;
            font-size: 0.78rem;
            font-weight: 600;
            padding: 0.34rem 0.72rem;
            border-radius: 8px;
            transition: all 0.16s ease;
            line-height: 1.2;
            cursor: pointer;
        }

        .label-pill-btn:hover {
            color: #0f172a;
            background: rgba(255, 255, 255, 0.55);
        }

        .label-pill-btn.is-active {
            background: #ffffff;
            color: #0d6efd;
            box-shadow: 0 2px 8px -2px rgba(15, 23, 42, 0.16);
        }

        .filter-control-select {
            height: 34px;
            font-size: 0.8rem;
            border-radius: 10px !important;
            border-color: #dbe3f0;
            background-color: #ffffff;
        }

        .filter-control-select:focus {
            border-color: #8fb0ff;
            box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.12);
        }

        .history-table-wrap {
            width: 100%;
            overflow-x: auto;
            overflow-y: visible;
            -webkit-overflow-scrolling: touch;
            border-radius: 12px;
        }

        .history-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .history-table thead th {
            position: sticky;
            top: 0;
            z-index: 20;
            background-color: #f8fafc;
            color: #475569;
            font-weight: 600;
            font-size: 0.68rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            border-bottom: 1px solid #cbd5e1;
            box-shadow: 0 2px 6px -4px rgba(15, 23, 42, 0.18);
            padding: 0.68rem 0.52rem;
            white-space: nowrap;
            vertical-align: middle;
        }

        .history-table tbody td {
            padding: 0.72rem 0.52rem;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
        }

        .history-table thead th.col-id,
        .history-table tbody td.col-id {
            width: 60px;
        }

        .history-table thead th.col-thumb,
        .history-table tbody td.col-thumb {
            width: 62px;
        }

        .history-table thead th.col-ensemble,
        .history-table tbody td.col-ensemble {
            width: 112px;
        }

        .history-table thead th.col-model,
        .history-table tbody td.col-model {
            width: 104px;
        }

        .history-table thead th.col-date,
        .history-table tbody td.col-date {
            width: 98px;
            white-space: nowrap;
        }

        .history-table thead th.col-feedback,
        .history-table tbody td.col-feedback {
            width: 104px;
            text-align: center;
            white-space: nowrap;
        }

        .history-table thead th.col-action,
        .history-table tbody td.col-action {
            width: 124px;
            text-align: end;
            white-space: nowrap;
        }

        @media (max-width: 1199.98px) {
            .history-table .col-date {
                display: none;
            }

            .history-table thead th,
            .history-table tbody td {
                padding: 0.64rem 0.42rem;
            }

            .history-table thead th.col-model,
            .history-table tbody td.col-model {
                width: 92px;
            }

            .model-score-box {
                min-width: 66px;
            }

            .ensemble-box {
                min-width: 78px;
            }

            .conf-meter {
                width: 64px;
            }
        }

        @media (max-width: 991.98px) {
            .history-table thead th {
                top: 52px;
            }

            .history-table .col-feedback {
                display: none;
            }

            .history-thumb {
                width: 40px;
                height: 40px;
            }

            .history-action-btn {
                padding: 0.26rem 0.44rem !important;
                font-size: 0.68rem !important;
            }
        }

        .history-table tbody tr {
            transition: background-color 0.15s ease;
        }

        .history-table tbody tr:hover {
            background-color: #f8fbff;
        }

        .history-thumb {
            width: 44px;
            height: 44px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 10px -4px rgba(15, 23, 42, 0.15);
            transition: transform 0.2s ease;
            display: block;
        }

        .history-table tbody tr:hover .history-thumb {
            transform: scale(1.05);
        }

        .ensemble-box {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            line-height: 1.25;
            min-width: 86px;
        }

        .ensemble-badge {
            min-width: 64px;
            text-align: center;
        }

        .ensemble-pct {
            font-size: 0.78rem;
            font-weight: 700;
            color: #0f172a;
            margin-top: 0.28rem;
            font-variant-numeric: tabular-nums;
        }

        .conf-meter {
            width: 74px;
            height: 5px;
            background-color: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
            margin-top: 0.22rem;
        }

        .conf-meter-fill {
            height: 100%;
            border-radius: 999px;
        }

        .model-score-box {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            line-height: 1.25;
            min-width: 72px;
        }

        .model-score-pct {
            font-size: 0.76rem;
            font-weight: 700;
            color: #0f172a;
            font-variant-numeric: tabular-nums;
        }

        .model-score-lbl {
            font-size: 0.67rem;
            font-weight: 600;
            margin-top: 0.08rem;
        }

        .upload-time-box {
            line-height: 1.28;
        }

        .upload-date-txt {
            font-size: 0.74rem;
            font-weight: 600;
            color: #0f172a;
            font-variant-numeric: tabular-nums;
        }

        .upload-clock-txt {
            font-size: 0.68rem;
            color: #64748b;
            font-variant-numeric: tabular-nums;
        }

        .history-action-group {
            display: inline-flex;
            align-items: center;
            justify-content: flex-end;
            gap: 0.3rem;
            white-space: nowrap;
        }

        .history-action-btn {
            font-size: 0.7rem !important;
            font-weight: 500 !important;
            line-height: 1.15 !important;
            padding: 0.28rem 0.5rem !important;
            border-radius: 8px !important;
            white-space: nowrap;
        }

        .history-pagination .page-link {
            border-radius: 9px;
            margin: 0 2px;
            border-color: #e2e8f0;
            color: #334155;
            font-weight: 500;
        }

        .history-pagination .page-item.active .page-link {
            background-color: #0d6efd;
            border-color: #0d6efd;
            color: #ffffff;
            box-shadow: 0 6px 14px -6px rgba(13, 110, 253, 0.65);
        }

        @media (max-width: 767.98px) {
            .history-panel {
                padding: 0.75rem;
                border-radius: 16px;
            }

            .history-filter-bar {
                padding: 0.65rem;
                border-radius: 14px;
            }

            .mobile-hist-card {
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 14px;
                padding: 0.7rem 0.75rem;
                margin-bottom: 0.65rem;
                box-shadow: 0 2px 8px -4px rgba(15, 23, 42, 0.08);
                transition: border-color 0.15s ease, box-shadow 0.15s ease;
                overflow: hidden;
            }

            .mobile-hist-card:last-child {
                margin-bottom: 0;
            }

            .mobile-hist-card:has([aria-expanded="true"]) {
                border-color: rgba(13, 110, 253, 0.35);
                box-shadow: 0 8px 20px -10px rgba(13, 110, 253, 0.18);
            }

            .mobile-hist-summary {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 0.5rem;
                cursor: pointer;
                user-select: none;
            }

            .mobile-hist-thumb {
                width: 44px;
                height: 44px;
                object-fit: cover;
                border-radius: 10px;
                border: 1px solid #e2e8f0;
                flex-shrink: 0;
            }

            .mobile-hist-thumb-placeholder {
                width: 44px;
                height: 44px;
                border-radius: 10px;
                background: #f1f5f9;
                color: #94a3b8;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 0.66rem;
                font-weight: 600;
                flex-shrink: 0;
            }

            .mobile-hist-meta {
                min-width: 0;
                flex: 1 1 auto;
            }

            .mobile-hist-title {
                display: flex;
                align-items: center;
                gap: 0.3rem;
                font-size: 0.8rem;
                font-weight: 700;
                color: #0f172a;
                line-height: 1.25;
            }

            .mobile-hist-id {
                font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
                font-size: 0.72rem;
                font-weight: 700;
                color: #64748b;
                flex-shrink: 0;
            }

            .mobile-hist-sub {
                font-size: 0.68rem;
                color: #64748b;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
                margin-top: 0.12rem;
            }

            .mobile-hist-right {
                display: flex;
                align-items: center;
                gap: 0.35rem;
                flex-shrink: 0;
                text-align: right;
            }

            .mobile-hist-score {
                font-size: 0.74rem;
                font-weight: 700;
                color: #0f172a;
                line-height: 1.2;
                margin-top: 0.2rem;
                font-variant-numeric: tabular-nums;
            }

            .mobile-hist-chevron {
                width: 24px;
                height: 24px;
                border-radius: 8px;
                background: #f8fafc;
                color: #475569;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
                transition: transform 0.22s ease, background-color 0.22s ease, color 0.22s ease;
            }

            [aria-expanded="true"] .mobile-hist-chevron {
                transform: rotate(180deg);
                background: rgba(13, 110, 253, 0.1);
                color: #0d6efd;
            }

            .mobile-hist-collapse-body {
                margin-top: 0.65rem;
                padding-top: 0.65rem;
                border-top: 1px dashed #e2e8f0;
                position: relative;
                z-index: 2;
            }

            .mobile-model-grid {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 0.35rem;
                margin-bottom: 0.65rem;
            }

            .mobile-model-tile {
                background: #f8fafc;
                border: 1px solid #eef2f6;
                border-radius: 10px;
                padding: 0.4rem 0.25rem;
                text-align: center;
                min-width: 0;
            }

            .mobile-model-name {
                font-size: 0.6rem;
                font-weight: 700;
                color: #64748b;
                text-transform: uppercase;
                letter-spacing: 0.01em;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .mobile-model-val {
                font-size: 0.72rem;
                font-weight: 700;
                color: #0f172a;
                margin-top: 0.12rem;
                font-variant-numeric: tabular-nums;
                white-space: nowrap;
            }

            .mobile-model-lbl {
                font-size: 0.64rem;
                font-weight: 600;
                white-space: nowrap;
            }

            .mobile-hist-footer {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: space-between;
                gap: 0.45rem;
            }

            .mobile-hist-actions {
                display: inline-flex;
                align-items: center;
                gap: 0.35rem;
                position: relative;
                z-index: 5;
            }

            .mobile-hist-actions .btn {
                pointer-events: auto;
                cursor: pointer;
                touch-action: manipulation;
            }
        }

        @media (max-width: 379.98px) {
            .mobile-model-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
    </style>
</head>

<body>
    <div class="user-shell">
        <?php renderUserSidebar('riwayat'); ?>

        <main class="user-main">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-4 border-bottom">
                <div>
                    <span class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary px-3 py-1.5 fw-semibold">
                        ✦ Riwayat Klasifikasi
                    </span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-white border rounded-pill px-3 py-1 small shadow-sm text-truncate" style="max-width: 100%;">
                        <span
                            class="fw-semibold text-dark"><?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="text-secondary">@<?= htmlspecialchars($displayUser, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
                <div>
                    <h1 class="h3 fw-bold text-dark mb-1">Riwayat Analisis</h1>
                    <p class="small text-secondary mb-0">Daftar gambar yang pernah dianalisis</p>
                </div>
                <span class="badge rounded-pill text-bg-light border text-secondary px-3 py-1.5 fw-medium">
                    <?= $hasActiveFilter ? 'Hasil filter: ' . (int) $totalRows : 'Total: ' . (int) $totalRows . ' analisis' ?>
                </span>
            </div>

            <div id="historyActionAlert" class="alert alert-success py-2 px-3 small rounded-3 mb-4 d-none" role="alert">
            </div>

            <div class="wire-panel history-panel">
                <form method="GET" action="" id="historyAutoFilterForm" class="history-filter-bar">
                    <div class="history-filter-group">
                        <input type="hidden" name="label" id="historyLabelInput"
                            value="<?= htmlspecialchars($labelFilter, ENT_QUOTES, 'UTF-8') ?>">

                        <div class="label-pill-group" role="group" aria-label="Filter Label Prediksi">
                            <button type="button"
                                class="label-pill-btn <?= $labelFilter === '' ? 'is-active' : '' ?>"
                                data-label-value="">Semua</button>
                            <button type="button"
                                class="label-pill-btn <?= $labelFilter === 'ai' ? 'is-active' : '' ?>"
                                data-label-value="ai">AI</button>
                            <button type="button"
                                class="label-pill-btn <?= $labelFilter === 'human' ? 'is-active' : '' ?>"
                                data-label-value="human">Manusia</button>
                        </div>

                        <select name="feedback" id="historyFeedbackSelect"
                            class="form-select form-select-sm filter-control-select"
                            style="width: auto; min-width: 146px;"
                            aria-label="Filter Feedback">
                            <option value="">Semua Feedback</option>
                            <option value="Correct" <?= $feedbackFilter === 'Correct' ? 'selected' : '' ?>>Sesuai</option>
                            <option value="Incorrect" <?= $feedbackFilter === 'Incorrect' ? 'selected' : '' ?>>Tidak Sesuai</option>
                            <option value="none" <?= $feedbackFilter === 'none' ? 'selected' : '' ?>>Belum ada</option>
                        </select>
                    </div>

                    <?php if ($hasActiveFilter): ?>
                        <div class="d-flex align-items-center gap-2 ms-auto">
                            <a href="history.php"
                                class="btn btn-light border btn-sm rounded-3 px-2.5 py-1 fw-medium text-secondary d-inline-flex align-items-center"
                                style="height: 32px; font-size: 0.76rem;">
                                Reset
                            </a>
                        </div>
                    <?php endif; ?>
                </form>

                <!-- DESKTOP & TABLET VIEW (>= 768px) -->
                <div class="history-table-wrap d-none d-md-block">
                    <table class="table table-hover align-middle mb-0 history-table" id="userHistoryTable">
                        <thead>
                            <tr>
                                <th class="col-id">ID</th>
                                <th class="col-thumb">Gambar</th>
                                <th class="col-ensemble">Ensemble</th>
                                <th class="col-model">ResNet-50</th>
                                <th class="col-model">EffNet-B3</th>
                                <th class="col-model">ViT-B/16</th>
                                <th class="col-date">Tanggal</th>
                                <th class="col-feedback">Feedback</th>
                                <th class="col-action">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rows)): ?>
                                <tr>
                                    <td colspan="9" class="text-center text-secondary py-5 small">
                                        <?= $hasActiveFilter
                                            ? 'Tidak ada riwayat analisis yang cocok dengan filter.'
                                            : 'Belum ada riwayat analisis. Silakan unggah gambar di menu Beranda.' ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rows as $row): ?>
                                    <?php
                                    $rid = (int) $row['id'];
                                    $isHuman = strtolower((string) $row['predicted_label']) === 'human';
                                    $conf = $isHuman
                                        ? normalizeProbValue((float) $row['confidence_human'])
                                        : normalizeProbValue((float) $row['confidence_ai']);
                                    $confPct = number_format($conf * 100, 2);
                                    $barWidth = max(0, min(100, $conf * 100));
                                    $imgUrl = toWebAssetUrl((string) $row['image_path']);
                                    $fb = (string) ($row['user_feedback'] ?? '');
                                    $rowModels = $detailsByClassId[$rid] ?? [];
                                    $dtParts = formatHistoryDateParts($row['created_at'] ?? null);
                                    ?>
                                    <tr data-id="<?= $rid ?>">
                                        <td class="col-id small fw-semibold font-monospace text-secondary">#<?= $rid ?></td>
                                        <td class="col-thumb">
                                            <?php if ($imgUrl !== ''): ?>
                                                <img src="<?= htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Thumbnail #<?= $rid ?>"
                                                    class="history-thumb" onerror="this.style.display='none'">
                                            <?php endif; ?>
                                        </td>
                                        <td class="col-ensemble">
                                            <div class="ensemble-box">
                                                <span
                                                    class="badge rounded-pill px-2.5 py-0.5 fw-semibold ensemble-badge <?= $isHuman ? 'text-bg-success' : 'text-bg-primary' ?>">
                                                    <?= $isHuman ? 'Manusia' : 'AI' ?>
                                                </span>
                                                <div class="ensemble-pct"><?= $confPct ?>%</div>
                                                <div class="conf-meter" aria-hidden="true">
                                                    <div class="conf-meter-fill <?= $isHuman ? 'bg-success' : 'bg-primary' ?>"
                                                        style="width: <?= number_format($barWidth, 2, '.', '') ?>%;"></div>
                                                </div>
                                            </div>
                                        </td>

                                        <?php foreach (array_keys($modelColumns) as $mKey): ?>
                                            <?php $mInfo = $rowModels[$mKey] ?? null; ?>
                                            <td class="col-model">
                                                <?php if ($mInfo !== null): ?>
                                                    <?php $mIsHuman = ($mInfo['label'] === 'human'); ?>
                                                    <div class="model-score-box">
                                                        <div class="model-score-pct">
                                                            <?= number_format((float) $mInfo['pct'], 2) ?>%
                                                        </div>
                                                        <div class="model-score-lbl <?= $mIsHuman ? 'text-success' : 'text-primary' ?>">
                                                            <?= $mIsHuman ? 'Manusia' : 'AI' ?>
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-secondary small">-</span>
                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; ?>

                                        <td class="col-date">
                                            <div class="upload-time-box">
                                                <div class="upload-date-txt">
                                                    <?= htmlspecialchars($dtParts['date'], ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                                <div class="upload-clock-txt">
                                                    <?= htmlspecialchars($dtParts['time'], ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                            </div>
                                        </td>

                                        <td class="small col-feedback">
                                            <?php if ($fb === 'Correct'): ?>
                                                <span
                                                    class="badge rounded-pill bg-success bg-opacity-10 text-success border border-success-subtle px-2 py-0.5">
                                                    Sesuai
                                                </span>
                                            <?php elseif ($fb === 'Incorrect'): ?>
                                                <span
                                                    class="badge rounded-pill bg-danger bg-opacity-10 text-danger border border-danger-subtle px-2 py-0.5">
                                                    Tidak Sesuai
                                                </span>
                                            <?php else: ?>
                                                <span class="text-secondary" style="white-space: nowrap;">Belum ada</span>
                                            <?php endif; ?>
                                        </td>

                                        <td class="col-action">
                                            <div class="history-action-group">
                                                <button type="button"
                                                    class="btn btn-outline-primary btn-sm fw-medium history-action-btn btn-ajax-detail"
                                                    data-id="<?= $rid ?>"
                                                    data-endpoint="../api/classification_detail.php">
                                                    Detail
                                                </button>
                                                <button type="button"
                                                    class="btn btn-outline-danger btn-sm fw-medium history-action-btn btn-history-delete"
                                                    data-id="<?= $rid ?>">
                                                    Hapus
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- MOBILE VIEW (< 768px): KARTU EXPANDABLE GAYA ADMIN -->
                <div class="d-md-none" id="userHistoryAccordion">
                    <?php if (empty($rows)): ?>
                        <div class="text-center text-secondary py-5 small">
                            <?= $hasActiveFilter
                                ? 'Tidak ada riwayat analisis yang cocok dengan filter.'
                                : 'Belum ada riwayat analisis. Silakan unggah gambar di menu Beranda.' ?>
                        </div>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $rid = (int) $row['id'];
                            $isHuman = strtolower((string) $row['predicted_label']) === 'human';
                            $conf = $isHuman
                                ? normalizeProbValue((float) $row['confidence_human'])
                                : normalizeProbValue((float) $row['confidence_ai']);
                            $confPct = number_format($conf * 100, 2);
                            $imgUrl = toWebAssetUrl((string) $row['image_path']);
                            $fb = (string) ($row['user_feedback'] ?? '');
                            $rowModels = $detailsByClassId[$rid] ?? [];
                            $dtParts = formatHistoryDateParts($row['created_at'] ?? null);
                            $collapseId = 'userHistDetail_' . $rid;
                            ?>
                            <div class="mobile-hist-card" data-id="<?= $rid ?>">
                                <div class="mobile-hist-summary"
                                    role="button"
                                    data-bs-toggle="collapse"
                                    data-bs-target="#<?= $collapseId ?>"
                                    aria-expanded="false"
                                    aria-controls="<?= $collapseId ?>">
                                    <?php if ($imgUrl !== ''): ?>
                                        <img src="<?= htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Thumbnail #<?= $rid ?>"
                                            class="mobile-hist-thumb" onerror="this.style.display='none'">
                                    <?php else: ?>
                                        <span class="mobile-hist-thumb-placeholder">No Img</span>
                                    <?php endif; ?>

                                    <div class="mobile-hist-meta">
                                        <div class="mobile-hist-title">
                                            <span class="mobile-hist-id">#<?= $rid ?></span>
                                            <span class="text-truncate">
                                                <?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        </div>
                                        <div class="mobile-hist-sub">
                                            @<?= htmlspecialchars($displayUser, ENT_QUOTES, 'UTF-8') ?>
                                            • <?= htmlspecialchars($dtParts['short'], ENT_QUOTES, 'UTF-8') ?>
                                            <?php if ($fb === 'Correct'): ?>
                                                • <span class="text-success fw-semibold mobile-hist-feedback">Sesuai</span>
                                            <?php elseif ($fb === 'Incorrect'): ?>
                                                • <span class="text-danger fw-semibold mobile-hist-feedback">Tidak Sesuai</span>
                                            <?php else: ?>
                                                <span class="text-secondary mobile-hist-feedback d-none">Belum ada</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <div class="mobile-hist-right">
                                        <div>
                                            <span
                                                class="badge rounded-pill px-2 py-0.5 <?= $isHuman ? 'text-bg-success' : 'text-bg-primary' ?>">
                                                <?= $isHuman ? 'Manusia' : 'AI' ?>
                                            </span>
                                            <div class="mobile-hist-score"><?= $confPct ?>%</div>
                                        </div>
                                        <span class="mobile-hist-chevron" aria-hidden="true">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="2.2" stroke-linecap="round"
                                                stroke-linejoin="round">
                                                <polyline points="6 9 12 15 18 9"></polyline>
                                            </svg>
                                        </span>
                                    </div>
                                </div>

                                <div class="collapse" id="<?= $collapseId ?>">
                                    <div class="mobile-hist-collapse-body" onclick="event.stopPropagation();">
                                        <div class="mobile-model-grid">
                                            <?php foreach ($modelColumns as $mKey => $mTitle): ?>
                                                <?php $mInfo = $rowModels[$mKey] ?? null; ?>
                                                <div class="mobile-model-tile">
                                                    <div class="mobile-model-name"><?= htmlspecialchars($mTitle, ENT_QUOTES, 'UTF-8') ?></div>
                                                    <?php if ($mInfo !== null): ?>
                                                        <?php $mIsHuman = ($mInfo['label'] === 'human'); ?>
                                                        <div class="mobile-model-val">
                                                            <?= number_format((float) $mInfo['pct'], 2) ?>%
                                                        </div>
                                                        <div class="mobile-model-lbl <?= $mIsHuman ? 'text-success' : 'text-primary' ?>">
                                                            <?= $mIsHuman ? 'Manusia' : 'AI' ?>
                                                        </div>
                                                    <?php else: ?>
                                                        <div class="mobile-model-val text-secondary">-</div>
                                                        <div class="mobile-model-lbl text-secondary">N/A</div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>

                                        <div class="mobile-hist-footer">
                                            <div class="small text-secondary">
                                                Diupload: <strong class="text-dark"><?= htmlspecialchars($dtParts['full'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            </div>
                                            <div class="mobile-hist-actions">
                                                <button type="button"
                                                    class="btn btn-outline-primary btn-sm rounded-3 fw-medium px-2.5 py-1 btn-ajax-detail"
                                                    data-id="<?= $rid ?>"
                                                    data-endpoint="../api/classification_detail.php">
                                                    Detail
                                                </button>
                                                <button type="button"
                                                    class="btn btn-outline-danger btn-sm rounded-3 fw-medium px-2.5 py-1 btn-history-delete"
                                                    data-id="<?= $rid ?>">
                                                    Hapus
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <nav class="d-flex justify-content-center mt-4 pt-2" aria-label="Paginasi Riwayat">
                    <ul class="pagination pagination-sm mb-0 history-pagination flex-wrap justify-content-center">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= htmlspecialchars($buildPageUrl(max(1, $page - 1)), ENT_QUOTES, 'UTF-8') ?>">&lt;</a>
                        </li>
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                <a class="page-link" href="<?= htmlspecialchars($buildPageUrl($p), ENT_QUOTES, 'UTF-8') ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= htmlspecialchars($buildPageUrl(min($totalPages, $page + 1)), ENT_QUOTES, 'UTF-8') ?>">&gt;</a>
                        </li>
                    </ul>
                </nav>
            </div>
        </main>
    </div>

    <div class="modal fade" id="classificationDetailModal" tabindex="-1"
        aria-labelledby="classificationDetailModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content border-0 rounded-4 shadow-lg">
                <div class="modal-header border-bottom px-4 py-3">
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="classificationDetailModalLabel">Detail Hasil
                            Klasifikasi</h5>
                        <div class="small text-secondary" id="ajaxDetailMeta">Memuat data...</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body p-4" id="ajaxDetailBody">
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status"></div>
                        <div class="small text-secondary mt-2">Mengambil detail klasifikasi...</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/user_app.js"></script>
    <script>
        (function () {
            const form = document.getElementById('historyAutoFilterForm');
            if (!form) return;

            const labelInput = document.getElementById('historyLabelInput');
            const feedbackSelect = document.getElementById('historyFeedbackSelect');
            const pillButtons = form.querySelectorAll('.label-pill-btn[data-label-value]');

            function buildFilterSignature() {
                const parts = [];
                const lblVal = labelInput ? labelInput.value.trim() : '';
                const fbVal = feedbackSelect ? feedbackSelect.value.trim() : '';

                if (lblVal !== '') parts.push('label=' + encodeURIComponent(lblVal));
                if (fbVal !== '') parts.push('feedback=' + encodeURIComponent(fbVal));
                return parts.join('&');
            }

            let lastSubmittedSignature = buildFilterSignature();

            function submitAutoFilter(force = false) {
                const currentSignature = buildFilterSignature();
                if (!force && currentSignature === lastSubmittedSignature) {
                    return;
                }
                lastSubmittedSignature = currentSignature;

                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            }

            pillButtons.forEach((btn) => {
                btn.addEventListener('click', () => {
                    const nextVal = btn.getAttribute('data-label-value') ?? '';
                    if (labelInput) {
                        labelInput.value = nextVal;
                    }
                    pillButtons.forEach((b) => b.classList.remove('is-active'));
                    btn.classList.add('is-active');
                    submitAutoFilter(true);
                });
            });

            if (feedbackSelect) {
                feedbackSelect.addEventListener('change', () => {
                    submitAutoFilter(false);
                });
            }
        })();
    </script>
</body>

</html>