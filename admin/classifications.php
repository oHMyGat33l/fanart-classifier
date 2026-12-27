<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    require_once dirname(__DIR__) . '/config/db.php';
}

$displayName = (string) ($_SESSION['user_name'] ?? 'Admin');
$displayUser = (string) ($_SESSION['user_username'] ?? 'admin');
$flashMsg = '';
$flashType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_classification') {
    $delId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if ($delId && $delId > 0) {
        $rowStmt = $pdo->prepare('SELECT image_path, xai_path FROM classifications WHERE id = :id LIMIT 1');
        $rowStmt->execute([':id' => $delId]);
        $targetRow = $rowStmt->fetch();

        $pdo->beginTransaction();
        try {
            $delDetails = $pdo->prepare('DELETE FROM classification_details WHERE classification_id = :cid');
            $delDetails->execute([':cid' => $delId]);

            $delMain = $pdo->prepare('DELETE FROM classifications WHERE id = :id');
            $delMain->execute([':id' => $delId]);

            $pdo->commit();

            if ($targetRow) {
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
            }

            $flashMsg = 'Data klasifikasi #' . $delId . ' berhasil dihapus.';
            $flashType = 'success';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $flashMsg = 'Gagal menghapus data klasifikasi.';
            $flashType = 'danger';
        }
    }
}

function normalizeDateInput(string $rawDate): string
{
    $val = trim($rawDate);
    if ($val === '') {
        return '';
    }
    $dt = DateTime::createFromFormat('Y-m-d', $val);
    if ($dt !== false && $dt->format('Y-m-d') === $val) {
        return $val;
    }
    return '';
}

$filterLabel = strtolower(trim((string) ($_GET['label'] ?? '')));
if (!in_array($filterLabel, ['human', 'ai'], true)) {
    $filterLabel = '';
}
$filterFeedback = trim((string) ($_GET['feedback'] ?? ''));
if (!in_array($filterFeedback, ['Correct', 'Incorrect', 'none'], true)) {
    $filterFeedback = '';
}
$searchUser = trim((string) ($_GET['q'] ?? ''));
$rekapStartDate = normalizeDateInput((string) ($_GET['rekap_start'] ?? ($_GET['start_date'] ?? '')));
$rekapEndDate = normalizeDateInput((string) ($_GET['rekap_end'] ?? ($_GET['end_date'] ?? '')));

$rekapLabel = strtolower(trim((string) ($_GET['rekap_label'] ?? $filterLabel)));
if (!in_array($rekapLabel, ['human', 'ai'], true)) {
    $rekapLabel = '';
}

$hasActiveFilter = ($filterLabel !== '' || $filterFeedback !== '' || $searchUser !== '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 7;

$whereParts = [];
$params = [];

if ($filterLabel !== '') {
    $whereParts[] = 'LOWER(c.predicted_label) = :label';
    $params[':label'] = $filterLabel;
}

if ($filterFeedback === 'Correct' || $filterFeedback === 'Incorrect') {
    $whereParts[] = 'c.user_feedback = :feedback';
    $params[':feedback'] = $filterFeedback;
} elseif ($filterFeedback === 'none') {
    $whereParts[] = "(c.user_feedback IS NULL OR TRIM(c.user_feedback) = '')";
}

if ($searchUser !== '') {
    $likePattern = '%' . $searchUser . '%';
    $whereParts[] = '(u.username LIKE :q1 OR u.name LIKE :q2 OR CAST(c.id AS CHAR) LIKE :q3)';
    $params[':q1'] = $likePattern;
    $params[':q2'] = $likePattern;
    $params[':q3'] = $likePattern;
}

$whereSql = $whereParts ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

$countSql = "SELECT COUNT(*)
             FROM classifications c
             LEFT JOIN users u ON u.id = c.user_id
             $whereSql";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$listSql = "SELECT c.id, c.user_id, c.image_path, c.predicted_label, c.confidence_human, c.confidence_ai,
                   c.user_feedback, c.created_at,
                   COALESCE(u.username, 'Anonim') AS username,
                   COALESCE(u.name, 'Pengunjung') AS full_name
            FROM classifications c
            LEFT JOIN users u ON u.id = c.user_id
            $whereSql
            ORDER BY c.created_at DESC, c.id DESC
            LIMIT :limit OFFSET :offset";
$listStmt = $pdo->prepare($listSql);
foreach ($params as $k => $v) {
    $listStmt->bindValue($k, $v, PDO::PARAM_STR);
}
$listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$listStmt->execute();
$rows = $listStmt->fetchAll();

/**
 * Normalisasi probabilitas decimal(6,5) ke rentang 0.0 - 1.0
 */
function normalizeProb(mixed $rawVal): float
{
    if ($rawVal === null || $rawVal === '' || !is_numeric($rawVal)) {
        return 0.0;
    }
    $val = (float) $rawVal;
    if ($val > 1.0) {
        $val /= 100.0;
    }
    return max(0.0, min(1.0, $val));
}

/**
 * Format tanggal upload untuk desktop & mobile
 */
function formatUploadDateParts(?string $rawDateTime): array
{
    if (!$rawDateTime) {
        return ['date' => '-', 'time' => '-', 'short' => '-', 'full' => '-'];
    }
    $ts = strtotime($rawDateTime);
    if ($ts === false) {
        return ['date' => '-', 'time' => '-', 'short' => '-', 'full' => '-'];
    }
    return [
        'date' => date('d/m/Y', $ts),
        'time' => date('H:i', $ts),
        'short' => date('d M H:i', $ts),
        'full' => date('d/m/Y H:i', $ts),
    ];
}

/**
 * Petakan nama/kode/ID model ke key standar:
 * 'resnet50' | 'efficientnet_b3' | 'vit_b16'
 */
function detectModelBucket(string $rawLabel, int $modelId = 0): ?string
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
        $bucket = detectModelBucket((string) ($d['model_label'] ?? ''), $mid);
        if ($cid <= 0 || $bucket === null) {
            continue;
        }

        $lbl = strtolower(trim((string) ($d['predicted_label'] ?? '')));
        $pHuman = normalizeProb($d['prob_human'] ?? null);
        $pAi = normalizeProb($d['prob_ai'] ?? null);

        if ($lbl !== 'human' && $lbl !== 'ai') {
            $lbl = ($pHuman >= $pAi) ? 'human' : 'ai';
        }

        $pct = ($lbl === 'human' ? $pHuman : $pAi) * 100.0;

        $detailsByClassId[$cid][$bucket] = [
            'label' => $lbl,
            'pct' => $pct,
            'prob_human' => $pHuman * 100.0,
            'prob_ai' => $pAi * 100.0,
        ];
    }
}

function buildAdminClassUrl(
    int $targetPage,
    string $label,
    string $feedback,
    string $q,
    string $rekapStart = '',
    string $rekapEnd = ''
): string {
    $query = ['page' => $targetPage];
    if ($label !== '') {
        $query['label'] = $label;
    }
    if ($feedback !== '') {
        $query['feedback'] = $feedback;
    }
    if ($q !== '') {
        $query['q'] = $q;
    }
    if ($rekapStart !== '') {
        $query['rekap_start'] = $rekapStart;
    }
    if ($rekapEnd !== '') {
        $query['rekap_end'] = $rekapEnd;
    }
    return 'classifications.php?' . http_build_query($query);
}

$exportQuery = http_build_query(array_filter([
    'q' => $searchUser,
    'label' => $rekapLabel,
    'feedback' => $filterFeedback,
    'start_date' => $rekapStartDate,
    'end_date' => $rekapEndDate,
], static fn(string $v): bool => $v !== ''));
$exportUrl = 'export_classifications.php' . ($exportQuery !== '' ? '?' . $exportQuery : '');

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
    <title>Semua Klasifikasi — Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/user_sidebar.css">
    <style>
        .audit-panel {
            background: #ffffff;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 20px;
            padding: 1.35rem;
            box-shadow: 0 12px 30px -20px rgba(15, 23, 42, 0.2);
            overflow: visible;
        }

        .admin-filter-bar {
            background: linear-gradient(180deg, #f8faff 0%, #f1f5fc 100%);
            border: 1px solid #e2e8f3;
            border-radius: 16px;
            padding: 0.72rem 0.85rem;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.6rem;
        }

        .admin-filter-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.55rem;
            flex: 1 1 auto;
            min-width: 0;
        }

        .admin-label-pills {
            display: inline-flex;
            align-items: center;
            background: #e8eef8;
            padding: 3px;
            border-radius: 11px;
            gap: 2px;
            flex: 0 0 auto;
        }

        .admin-label-pill-btn {
            border: 0;
            background: transparent;
            color: #475569;
            font-size: 0.78rem;
            font-weight: 600;
            padding: 0.36rem 0.72rem;
            border-radius: 8px;
            transition: all 0.16s ease;
            line-height: 1.2;
            cursor: pointer;
            white-space: nowrap;
        }

        .admin-label-pill-btn:hover {
            color: #0f172a;
            background: rgba(255, 255, 255, 0.55);
        }

        .admin-label-pill-btn.is-active {
            background: #ffffff;
            color: #0d6efd;
            box-shadow: 0 2px 8px -2px rgba(15, 23, 42, 0.16);
        }

        .admin-filter-select {
            height: 35px;
            width: auto !important;
            min-width: 185px;
            flex: 0 0 auto;
            font-size: 0.8rem;
            border-radius: 10px !important;
            border-color: #dbe3f0;
            background-color: #ffffff;
        }

        .admin-filter-input-wrap {
            position: relative;
            flex: 1 1 210px;
            max-width: 280px;
            min-width: 180px;
        }

        .admin-filter-icon {
            position: absolute;
            left: 11px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            pointer-events: none;
            display: inline-flex;
        }

        .admin-filter-input {
            height: 35px;
            width: 100%;
            padding-left: 32px;
            font-size: 0.8rem;
            border-radius: 10px !important;
            border-color: #dbe3f0;
            background-color: #ffffff;
        }

        .admin-filter-input:focus,
        .admin-filter-select:focus {
            border-color: #0d6efd;
            box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.14);
        }

        .rekap-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.45rem;
        }

        .rekap-date-group {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            flex: 0 1 auto;
        }

        .rekap-date-input {
            width: 132px;
            min-width: 118px;
            border-radius: 10px !important;
            border-color: #dce2ec;
            font-size: 0.78rem !important;
            padding: 0.32rem 0.5rem !important;
        }

        .rekap-date-input:focus {
            border-color: #198754 !important;
            box-shadow: 0 0 0 0.18rem rgba(25, 135, 84, 0.14) !important;
        }

        .rekap-label-select {
            width: auto !important;
            min-width: 138px;
            border-radius: 10px !important;
            border-color: rgba(25, 135, 84, 0.32);
            background-color: #ffffff;
            color: #14532d;
            font-size: 0.78rem !important;
            font-weight: 600;
            padding: 0.32rem 1.8rem 0.32rem 0.58rem !important;
        }

        .rekap-label-select:focus {
            border-color: #198754 !important;
            box-shadow: 0 0 0 0.18rem rgba(25, 135, 84, 0.14) !important;
        }

        .rekap-reset-btn {
            border-radius: 10px;
            padding: 0.34rem 0.65rem;
            font-size: 0.78rem;
            font-weight: 500;
        }

        .rekap-btn {
            border-radius: 10px;
            padding: 0.36rem 0.78rem;
            font-size: 0.8rem;
            font-weight: 600;
            border: 1px solid rgba(25, 135, 84, 0.28);
            background-color: rgba(25, 135, 84, 0.08);
            color: #15803d;
            transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease, transform 0.15s ease;
        }

        .rekap-btn:hover,
        .rekap-btn:focus-visible {
            background-color: #198754;
            border-color: #198754;
            color: #ffffff;
            transform: translateY(-1px);
        }

        .audit-table {
            width: 100%;
            table-layout: auto;
        }

        .audit-table thead th {
            position: sticky;
            top: 0;
            z-index: 10;
            background-color: #f8fafc;
            color: #475569;
            font-weight: 600;
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            border-bottom: 1px solid #cbd5e1;
            box-shadow: 0 2px 6px -4px rgba(15, 23, 42, 0.18);
            padding: 0.68rem 0.48rem;
            white-space: nowrap;
        }

        .audit-table tbody td {
            padding: 0.7rem 0.48rem;
            border-color: #f1f5f9;
        }

        @media (max-width: 1279.98px) {
            .audit-table .col-secondary {
                display: none;
            }

            .audit-table thead th,
            .audit-table tbody td {
                padding: 0.62rem 0.4rem;
            }
        }

        .audit-table thead th.col-time,
        .audit-table tbody td.time-cell {
            width: 88px;
            white-space: nowrap;
        }

        .audit-table thead th.col-feedback,
        .audit-table tbody td.feedback-cell {
            width: 108px;
            text-align: center;
            white-space: nowrap;
        }

        .audit-table thead th.col-action,
        .audit-table tbody td.action-cell {
            width: 108px;
            text-align: center;
            white-space: nowrap;
        }

        .upload-time-box {
            line-height: 1.25;
        }

        .upload-date-txt {
            font-size: 0.75rem;
            font-weight: 600;
            color: #0f172a;
        }

        .upload-clock-txt {
            font-size: 0.68rem;
            color: #64748b;
        }

        .audit-table tbody tr {
            transition: background-color 0.15s ease;
        }

        .audit-table tbody tr:hover {
            background-color: #f8fbff;
        }

        .audit-thumb {
            width: 42px;
            height: 42px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 10px -4px rgba(15, 23, 42, 0.15);
            transition: transform 0.2s ease;
        }

        .audit-table tbody tr:hover .audit-thumb {
            transform: scale(1.05);
        }

        .ensemble-box {
            line-height: 1.25;
            min-width: 76px;
        }

        .ensemble-pct {
            font-size: 0.78rem;
            font-weight: 700;
            color: #0f172a;
            margin-top: 0.28rem;
        }

        .audit-conf-meter {
            width: 70px;
            height: 5px;
            background-color: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
            margin-top: 0.2rem;
        }

        .audit-conf-fill {
            height: 100%;
            border-radius: 999px;
        }

        .model-score-box {
            line-height: 1.2;
            min-width: 66px;
        }

        .model-score-pct {
            font-size: 0.78rem;
            font-weight: 600;
            color: #0f172a;
        }

        .model-score-lbl {
            font-size: 0.66rem;
            font-weight: 500;
        }

        .audit-action-group {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.3rem;
            white-space: nowrap;
        }

        .audit-action-btn {
            font-size: 0.72rem !important;
            line-height: 1.15 !important;
            padding: 0.26rem 0.46rem !important;
            border-radius: 8px !important;
            white-space: nowrap;
        }

        .audit-pagination .page-link {
            border-radius: 9px;
            margin: 0 2px;
            border-color: #e2e8f0;
            color: #334155;
            font-weight: 500;
        }

        .audit-pagination .page-item.active .page-link {
            background-color: #0d6efd;
            border-color: #0d6efd;
            color: #ffffff;
            box-shadow: 0 6px 14px -6px rgba(13, 110, 253, 0.65);
        }

        .flash-auto-dismiss {
            transition: opacity 0.45s ease, transform 0.45s ease;
        }

        .flash-auto-dismiss.is-hiding {
            opacity: 0;
            transform: translateY(-6px);
        }

        @media (max-width: 991.98px) {
            .audit-panel {
                padding: 1rem;
                border-radius: 16px;
            }

            .rekap-controls {
                width: 100%;
                justify-content: flex-start;
            }
        }

        @media (max-width: 767.98px) {
            .audit-panel {
                padding: 1rem;
                border-radius: 16px;
            }

            .admin-filter-input-wrap {
                max-width: none;
                min-width: 0;
                width: 100%;
                flex: 1 1 100%;
            }

            .admin-filter-select {
                width: 100% !important;
                min-width: 0;
                flex: 1 1 100%;
            }

            .rekap-controls {
                width: 100%;
                justify-content: space-between;
            }

            .rekap-date-group {
                flex: 1 1 45%;
            }

            .rekap-date-input {
                width: 100% !important;
                min-width: 0;
            }

            .rekap-label-select {
                flex: 1 1 100%;
                min-width: 0;
            }

            .mobile-clf-card {
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 14px;
                padding: 0.75rem 0.85rem;
                margin-bottom: 0.65rem;
                box-shadow: 0 2px 8px -4px rgba(15, 23, 42, 0.08);
                transition: border-color 0.15s ease, box-shadow 0.15s ease;
            }

            .mobile-clf-card:has([aria-expanded="true"]) {
                border-color: rgba(13, 110, 253, 0.35);
                box-shadow: 0 8px 20px -10px rgba(13, 110, 253, 0.18);
            }

            .mobile-clf-summary {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 0.6rem;
                cursor: pointer;
                user-select: none;
            }

            .mobile-clf-thumb {
                width: 46px;
                height: 46px;
                object-fit: cover;
                border-radius: 10px;
                border: 1px solid #e2e8f0;
                flex-shrink: 0;
            }

            .mobile-clf-thumb-placeholder {
                width: 46px;
                height: 46px;
                border-radius: 10px;
                background: #f1f5f9;
                color: #94a3b8;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 0.7rem;
                flex-shrink: 0;
            }

            .mobile-clf-meta {
                min-width: 0;
                flex: 1 1 auto;
            }

            .mobile-clf-title {
                display: flex;
                align-items: center;
                gap: 0.35rem;
                font-size: 0.84rem;
                font-weight: 700;
                color: #0f172a;
                line-height: 1.25;
            }

            .mobile-clf-id {
                font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
                font-size: 0.74rem;
                font-weight: 600;
                color: #64748b;
            }

            .mobile-clf-sub {
                font-size: 0.72rem;
                color: #64748b;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
                margin-top: 0.1rem;
            }

            .mobile-clf-right {
                display: flex;
                align-items: center;
                gap: 0.45rem;
                flex-shrink: 0;
                text-align: right;
            }

            .mobile-clf-score {
                font-size: 0.76rem;
                font-weight: 700;
                color: #0f172a;
                line-height: 1.15;
                margin-top: 0.2rem;
            }

            .mobile-clf-chevron {
                width: 24px;
                height: 24px;
                border-radius: 8px;
                background: #f8fafc;
                color: #475569;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                transition: transform 0.22s ease, background-color 0.22s ease, color 0.22s ease;
            }

            [aria-expanded="true"] .mobile-clf-chevron {
                transform: rotate(180deg);
                background: rgba(13, 110, 253, 0.1);
                color: #0d6efd;
            }

            .mobile-clf-collapse-body {
                margin-top: 0.7rem;
                padding-top: 0.7rem;
                border-top: 1px dashed #e2e8f0;
            }

            .mobile-model-grid {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 0.45rem;
                margin-bottom: 0.65rem;
            }

            .mobile-model-tile {
                background: #f8fafc;
                border: 1px solid #eef2f6;
                border-radius: 10px;
                padding: 0.45rem 0.5rem;
                text-align: center;
            }

            .mobile-model-name {
                font-size: 0.65rem;
                font-weight: 600;
                color: #64748b;
                text-transform: uppercase;
                letter-spacing: 0.02em;
            }

            .mobile-model-val {
                font-size: 0.78rem;
                font-weight: 700;
                color: #0f172a;
                margin-top: 0.1rem;
            }

            .mobile-model-lbl {
                font-size: 0.66rem;
                font-weight: 600;
            }

            .mobile-clf-footer {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 0.5rem;
            }
        }
    </style>
</head>

<body>
    <div class="user-shell">
        <?php renderAdminSidebar('riwayat'); ?>

        <main class="user-main">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-4 border-bottom">
                <div>
                    <span class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary px-3 py-1.5 fw-semibold">
                        ✦ Semua Klasifikasi
                    </span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-white border rounded-pill px-3 py-1 small shadow-sm">
                        <span
                            class="fw-semibold text-dark"><?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="text-secondary">@<?= htmlspecialchars($displayUser, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
                <div>
                    <h1 class="h3 fw-bold text-dark mb-1">Semua Data Klasifikasi</h1>
                    <p class="small text-secondary mb-0">
                        Audit hasil prediksi ensemble &amp; tiap model, umpan balik pengguna, dan kelola riwayat
                    </p>
                </div>
                <span class="badge rounded-pill text-bg-light border text-secondary px-3 py-1.5 fw-medium">
                    <?= $hasActiveFilter ? 'Hasil filter: ' . number_format($totalRows) . ' data' : 'Total: ' . number_format($totalRows) . ' data' ?>
                </span>
            </div>

            <?php if ($flashMsg !== ''): ?>
                <div id="adminFlashAlert"
                    class="alert alert-<?= htmlspecialchars($flashType, ENT_QUOTES, 'UTF-8') ?> flash-auto-dismiss py-2.5 px-3 small rounded-3 shadow-sm mb-4"
                    role="alert">
                    <?= htmlspecialchars($flashMsg, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <div class="wire-panel audit-panel mb-4">
                <form method="get" action="classifications.php" id="adminAutoFilterForm" class="admin-filter-bar">
                    <?php if ($rekapStartDate !== ''): ?>
                        <input type="hidden" name="rekap_start"
                            value="<?= htmlspecialchars($rekapStartDate, ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <?php if ($rekapEndDate !== ''): ?>
                        <input type="hidden" name="rekap_end"
                            value="<?= htmlspecialchars($rekapEndDate, ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <input type="hidden" name="label" id="adminLabelInput"
                        value="<?= htmlspecialchars($filterLabel, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="admin-filter-group">
                        <div class="admin-label-pills" role="group" aria-label="Filter Label Prediksi">
                            <button type="button"
                                class="admin-label-pill-btn <?= $filterLabel === '' ? 'is-active' : '' ?>"
                                data-label-value="">Semua</button>
                            <button type="button"
                                class="admin-label-pill-btn <?= $filterLabel === 'ai' ? 'is-active' : '' ?>"
                                data-label-value="ai">AI</button>
                            <button type="button"
                                class="admin-label-pill-btn <?= $filterLabel === 'human' ? 'is-active' : '' ?>"
                                data-label-value="human">Manusia</button>
                        </div>

                        <select name="feedback" id="adminFeedbackSelect"
                            class="form-select form-select-sm admin-filter-select"
                            aria-label="Filter Feedback User">
                            <option value="">Semua Feedback</option>
                            <option value="Correct" <?= $filterFeedback === 'Correct' ? 'selected' : '' ?>>Sesuai (Correct)</option>
                            <option value="Incorrect" <?= $filterFeedback === 'Incorrect' ? 'selected' : '' ?>>Tidak Sesuai (Incorrect)</option>
                            <option value="none" <?= $filterFeedback === 'none' ? 'selected' : '' ?>>Belum ada</option>
                        </select>

                        <div class="admin-filter-input-wrap">
                            <span class="admin-filter-icon" aria-hidden="true">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round">
                                    <circle cx="11" cy="11" r="8"></circle>
                                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                                </svg>
                            </span>
                            <input type="text" name="q" id="adminSearchInput"
                                class="form-control form-control-sm admin-filter-input"
                                placeholder="Cari username, nama, atau ID..."
                                aria-label="Cari username, nama, atau ID"
                                value="<?= htmlspecialchars($searchUser, ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>

                    <?php if ($hasActiveFilter): ?>
                        <?php
                        $resetParams = array_filter([
                            'rekap_start' => $rekapStartDate,
                            'rekap_end' => $rekapEndDate,
                        ], static fn(string $v): bool => $v !== '');
                        $resetHref = 'classifications.php' . (!empty($resetParams) ? '?' . http_build_query($resetParams) : '');
                        ?>
                        <a href="<?= htmlspecialchars($resetHref, ENT_QUOTES, 'UTF-8') ?>"
                            class="btn btn-light border btn-sm rounded-3 px-3 py-1 fw-medium text-secondary text-decoration-none">
                            Reset
                        </a>
                    <?php endif; ?>
                </form>
            </div>

            <div class="wire-panel audit-panel">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="d-flex flex-wrap align-items-center gap-2 small text-secondary">
                        <span>
                            Menampilkan <strong class="text-dark"><?= count($rows) ?></strong> dari
                            <strong class="text-dark"><?= number_format($totalRows) ?></strong> data
                        </span>
                        <span aria-hidden="true">•</span>
                        <span>Halaman <?= $page ?> / <?= $totalPages ?></span>
                    </div>

                    <div class="rekap-controls">
                        <div class="rekap-date-group">
                            <label for="rekapStartDate" class="small text-secondary mb-0 text-nowrap">Dari</label>
                            <input type="date" id="rekapStartDate" name="rekap_start"
                                class="form-control form-control-sm rekap-date-input"
                                value="<?= htmlspecialchars($rekapStartDate, ENT_QUOTES, 'UTF-8') ?>"
                                aria-label="Tanggal mulai rekap">
                        </div>
                        <div class="rekap-date-group">
                            <label for="rekapEndDate" class="small text-secondary mb-0 text-nowrap">s.d.</label>
                            <input type="date" id="rekapEndDate" name="rekap_end"
                                class="form-control form-control-sm rekap-date-input"
                                value="<?= htmlspecialchars($rekapEndDate, ENT_QUOTES, 'UTF-8') ?>"
                                aria-label="Tanggal akhir rekap">
                        </div>

                        <select id="rekapLabelSelect" class="form-select form-select-sm rekap-label-select"
                            aria-label="Pilih target label rekap">
                            <option value="" <?= $rekapLabel === '' ? 'selected' : '' ?>>Rekap: Semua</option>
                            <option value="ai" <?= $rekapLabel === 'ai' ? 'selected' : '' ?>>Rekap: AI saja</option>
                            <option value="human" <?= $rekapLabel === 'human' ? 'selected' : '' ?>>Rekap: Manusia saja</option>
                        </select>

                        <button type="button" id="resetRekapDateBtn"
                            class="btn btn-outline-secondary btn-sm rekap-reset-btn text-nowrap"
                            title="Kosongkan tanggal rekap">
                            Reset Tgl
                        </button>

                        <a id="downloadRekapBtn" href="<?= htmlspecialchars($exportUrl, ENT_QUOTES, 'UTF-8') ?>"
                            class="btn rekap-btn d-inline-flex align-items-center gap-1.5 text-decoration-none text-nowrap">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                <polyline points="7 10 12 15 17 10"></polyline>
                                <line x1="12" y1="15" x2="12" y2="3"></line>
                            </svg>
                            <span>Rekap</span>
                        </a>
                    </div>
                </div>

                <!-- DESKTOP VIEW (>= 768px): TABEL STICKY HEADER + COLUMN PRIORITY -->
                <div class="table-responsive d-none d-md-block" style="overflow-x: auto; overflow-y: visible;">
                    <table class="table table-hover align-middle mb-0 audit-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Gambar</th>
                                <th>Pengguna</th>
                                <th>Ensemble</th>
                                <th class="col-secondary">ResNet-50</th>
                                <th class="col-secondary">EffNet-B3</th>
                                <th class="col-secondary">ViT-B/16</th>
                                <th class="col-time col-secondary">Waktu</th>
                                <th class="col-feedback">Feedback</th>
                                <th class="col-action">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rows)): ?>
                                <tr>
                                    <td colspan="10" class="text-center text-secondary py-5 small">
                                        Tidak ada data klasifikasi yang cocok.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($rows as $r): ?>
                                    <?php
                                    $cid = (int) $r['id'];
                                    $isHuman = strtolower((string) $r['predicted_label']) === 'human';
                                    $conf = $isHuman
                                        ? normalizeProb($r['confidence_human'] ?? null)
                                        : normalizeProb($r['confidence_ai'] ?? null);

                                    $imgRel = ltrim(str_replace(['/', '\\'], '/', (string) $r['image_path']), '/');
                                    $imgUrl = $imgRel !== '' ? '../' . $imgRel : '';
                                    $fb = (string) ($r['user_feedback'] ?? '');
                                    $rowModels = $detailsByClassId[$cid] ?? [];
                                    $dtParts = formatUploadDateParts($r['created_at'] ?? null);
                                    ?>
                                    <tr data-id="<?= $cid ?>">
                                        <td class="small fw-semibold font-monospace text-secondary">#<?= $cid ?></td>
                                        <td>
                                            <?php if ($imgUrl !== ''): ?>
                                                <img src="<?= htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8') ?>"
                                                    alt="Thumbnail #<?= $cid ?>" class="audit-thumb"
                                                    onerror="this.style.display='none'">
                                            <?php endif; ?>
                                        </td>
                                        <td class="small">
                                            <div class="fw-semibold text-dark">
                                                <?= htmlspecialchars((string) $r['full_name'], ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                            <div class="text-secondary">
                                                @<?= htmlspecialchars((string) $r['username'], ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="ensemble-box">
                                                <span
                                                    class="badge rounded-pill px-2 py-0.5 <?= $isHuman ? 'text-bg-success' : 'text-bg-primary' ?>">
                                                    <?= $isHuman ? 'Manusia' : 'AI' ?>
                                                </span>
                                                <div class="ensemble-pct">
                                                    <?= number_format($conf * 100, 2) ?>%
                                                </div>
                                                <div class="audit-conf-meter" aria-hidden="true">
                                                    <div class="audit-conf-fill <?= $isHuman ? 'bg-success' : 'bg-primary' ?>"
                                                        style="width: <?= number_format($conf * 100, 2, '.', '') ?>%;"></div>
                                                </div>
                                            </div>
                                        </td>

                                        <?php foreach (array_keys($modelColumns) as $mKey): ?>
                                            <?php $mInfo = $rowModels[$mKey] ?? null; ?>
                                            <td class="col-secondary">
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

                                        <td class="time-cell col-secondary">
                                            <div class="upload-time-box">
                                                <div class="upload-date-txt">
                                                    <?= htmlspecialchars($dtParts['date'], ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                                <div class="upload-clock-txt">
                                                    <?= htmlspecialchars($dtParts['time'], ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                            </div>
                                        </td>

                                        <td class="small feedback-cell">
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

                                        <td class="action-cell">
                                            <div class="audit-action-group">
                                                <button type="button"
                                                    class="btn btn-outline-primary btn-sm fw-medium audit-action-btn btn-ajax-detail"
                                                    data-id="<?= $cid ?>" data-endpoint="../api/classification_detail.php">
                                                    Detail
                                                </button>
                                                <form method="post" class="d-inline m-0"
                                                    onsubmit="return confirm('Hapus data klasifikasi #<?= $cid ?> beserta file terkait?');">
                                                    <input type="hidden" name="action" value="delete_classification">
                                                    <input type="hidden" name="id" value="<?= $cid ?>">
                                                    <button type="submit"
                                                        class="btn btn-outline-danger btn-sm fw-medium audit-action-btn">
                                                        Hapus
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- MOBILE VIEW (< 768px): KARTU + EXPAND DETAIL -->
                <div class="d-md-none" id="mobileClassificationAccordion">
                    <?php if (empty($rows)): ?>
                        <div class="text-center text-secondary py-5 small">
                            Tidak ada data klasifikasi yang cocok.
                        </div>
                    <?php else: ?>
                        <?php foreach ($rows as $r): ?>
                            <?php
                            $cid = (int) $r['id'];
                            $isHuman = strtolower((string) $r['predicted_label']) === 'human';
                            $conf = $isHuman
                                ? normalizeProb($r['confidence_human'] ?? null)
                                : normalizeProb($r['confidence_ai'] ?? null);

                            $imgRel = ltrim(str_replace(['/', '\\'], '/', (string) $r['image_path']), '/');
                            $imgUrl = $imgRel !== '' ? '../' . $imgRel : '';
                            $fb = (string) ($r['user_feedback'] ?? '');
                            $rowModels = $detailsByClassId[$cid] ?? [];
                            $dtParts = formatUploadDateParts($r['created_at'] ?? null);
                            $collapseId = 'mobileClfDetail_' . $cid;
                            ?>
                            <div class="mobile-clf-card" data-id="<?= $cid ?>">
                                <div class="mobile-clf-summary" role="button" data-bs-toggle="collapse"
                                    data-bs-target="#<?= $collapseId ?>" aria-expanded="false"
                                    aria-controls="<?= $collapseId ?>">
                                    <?php if ($imgUrl !== ''): ?>
                                        <img src="<?= htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8') ?>"
                                            alt="Thumbnail #<?= $cid ?>" class="mobile-clf-thumb"
                                            onerror="this.style.display='none'">
                                    <?php else: ?>
                                        <span class="mobile-clf-thumb-placeholder">No Img</span>
                                    <?php endif; ?>

                                    <div class="mobile-clf-meta">
                                        <div class="mobile-clf-title">
                                            <span class="mobile-clf-id">#<?= $cid ?></span>
                                            <span class="text-truncate">
                                                <?= htmlspecialchars((string) $r['full_name'], ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        </div>
                                        <div class="mobile-clf-sub">
                                            @<?= htmlspecialchars((string) $r['username'], ENT_QUOTES, 'UTF-8') ?>
                                            • <?= htmlspecialchars($dtParts['short'], ENT_QUOTES, 'UTF-8') ?>
                                            •
                                            <?php if ($fb === 'Correct'): ?>
                                                <span class="text-success fw-semibold admin-hist-feedback">Sesuai</span>
                                            <?php elseif ($fb === 'Incorrect'): ?>
                                                <span class="text-danger fw-semibold admin-hist-feedback">Tidak Sesuai</span>
                                            <?php else: ?>
                                                <span class="text-secondary admin-hist-feedback">Belum ada</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <div class="mobile-clf-right">
                                        <div>
                                            <span
                                                class="badge rounded-pill px-2 py-0.5 <?= $isHuman ? 'text-bg-success' : 'text-bg-primary' ?>">
                                                <?= $isHuman ? 'Manusia' : 'AI' ?>
                                            </span>
                                            <div class="mobile-clf-score">
                                                <?= number_format($conf * 100, 2) ?>%
                                            </div>
                                        </div>
                                        <span class="mobile-clf-chevron" aria-hidden="true">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                <polyline points="6 9 12 15 18 9"></polyline>
                                            </svg>
                                        </span>
                                    </div>
                                </div>

                                <div class="collapse" id="<?= $collapseId ?>">
                                    <div class="mobile-clf-collapse-body">
                                        <div class="mobile-model-grid">
                                            <?php foreach ($modelColumns as $mKey => $mTitle): ?>
                                                <?php $mInfo = $rowModels[$mKey] ?? null; ?>
                                                <div class="mobile-model-tile">
                                                    <div class="mobile-model-name">
                                                        <?= htmlspecialchars($mTitle, ENT_QUOTES, 'UTF-8') ?>
                                                    </div>
                                                    <?php if ($mInfo !== null): ?>
                                                        <?php $mIsHuman = ($mInfo['label'] === 'human'); ?>
                                                        <div class="mobile-model-val">
                                                            <?= number_format((float) $mInfo['pct'], 2) ?>%
                                                        </div>
                                                        <div
                                                            class="mobile-model-lbl <?= $mIsHuman ? 'text-success' : 'text-primary' ?>">
                                                            <?= $mIsHuman ? 'Manusia' : 'AI' ?>
                                                        </div>
                                                    <?php else: ?>
                                                        <div class="mobile-model-val text-secondary">-</div>
                                                        <div class="mobile-model-lbl text-secondary">N/A</div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>

                                        <div class="mobile-clf-footer">
                                            <div class="small text-secondary">
                                                Diupload: <strong
                                                    class="text-dark"><?= htmlspecialchars($dtParts['full'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            </div>

                                            <div class="audit-action-group" onclick="event.stopPropagation();">
                                                <button type="button"
                                                    class="btn btn-outline-primary btn-sm fw-medium audit-action-btn btn-ajax-detail"
                                                    data-id="<?= $cid ?>" data-endpoint="../api/classification_detail.php">
                                                    Detail
                                                </button>
                                                <form method="post" class="d-inline m-0"
                                                    onsubmit="return confirm('Hapus data klasifikasi #<?= $cid ?> beserta file terkait?');">
                                                    <input type="hidden" name="action" value="delete_classification">
                                                    <input type="hidden" name="id" value="<?= $cid ?>">
                                                    <button type="submit"
                                                        class="btn btn-outline-danger btn-sm fw-medium audit-action-btn">
                                                        Hapus
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php if ($totalPages > 1): ?>
                    <nav class="d-flex justify-content-center justify-content-md-end mt-4 pt-2"
                        aria-label="Paginasi klasifikasi admin">
                        <ul class="pagination pagination-sm mb-0 audit-pagination flex-wrap justify-content-center">
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link"
                                    href="<?= htmlspecialchars(buildAdminClassUrl(max(1, $page - 1), $filterLabel, $filterFeedback, $searchUser, $rekapStartDate, $rekapEndDate), ENT_QUOTES, 'UTF-8') ?>">Prev</a>
                            </li>
                            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                    <a class="page-link"
                                        href="<?= htmlspecialchars(buildAdminClassUrl($p, $filterLabel, $filterFeedback, $searchUser, $rekapStartDate, $rekapEndDate), ENT_QUOTES, 'UTF-8') ?>"><?= $p ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                <a class="page-link"
                                    href="<?= htmlspecialchars(buildAdminClassUrl(min($totalPages, $page + 1), $filterLabel, $filterFeedback, $searchUser, $rekapStartDate, $rekapEndDate), ENT_QUOTES, 'UTF-8') ?>">Next</a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>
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
        document.addEventListener("DOMContentLoaded", () => {
            const flashEl = document.getElementById("adminFlashAlert");
            if (flashEl) {
                setTimeout(() => {
                    flashEl.classList.add("is-hiding");
                    setTimeout(() => {
                        flashEl.classList.add("d-none");
                    }, 450);
                }, 3000);
            }

            // Auto-filter di halaman Semua Klasifikasi
            const filterForm = document.getElementById("adminAutoFilterForm");
            const labelInput = document.getElementById("adminLabelInput");
            const searchInput = document.getElementById("adminSearchInput");
            const feedbackSelect = document.getElementById("adminFeedbackSelect");
            const pillButtons = filterForm ? filterForm.querySelectorAll(".admin-label-pill-btn[data-label-value]") : [];

            function buildFilterSignature() {
                const params = new URLSearchParams();
                const lblVal = labelInput ? labelInput.value.trim() : "";
                const fbVal = feedbackSelect ? feedbackSelect.value.trim() : "";
                const qVal = searchInput ? searchInput.value.trim() : "";

                if (lblVal !== "") params.set("label", lblVal);
                if (fbVal !== "") params.set("feedback", fbVal);
                if (qVal !== "") params.set("q", qVal);
                return params.toString();
            }

            let searchDebounceTimer = null;
            let lastFilterSignature = buildFilterSignature();

            function triggerAutoFilter(force = false, keepSearchFocus = false) {
                if (!filterForm) return;
                const currentSignature = buildFilterSignature();
                if (!force && currentSignature === lastFilterSignature) {
                    return;
                }
                lastFilterSignature = currentSignature;

                if (keepSearchFocus) {
                    try {
                        sessionStorage.setItem("adminClassFocusSearch", "1");
                    } catch (_) {}
                }

                if (typeof filterForm.requestSubmit === "function") {
                    filterForm.requestSubmit();
                } else {
                    filterForm.submit();
                }
            }

            try {
                if (sessionStorage.getItem("adminClassFocusSearch") === "1") {
                    sessionStorage.removeItem("adminClassFocusSearch");
                    if (searchInput) {
                        searchInput.focus();
                        const len = searchInput.value.length;
                        searchInput.setSelectionRange(len, len);
                    }
                }
            } catch (_) {}

            pillButtons.forEach((btn) => {
                btn.addEventListener("click", () => {
                    const nextLabel = btn.getAttribute("data-label-value") ?? "";
                    if (labelInput) {
                        labelInput.value = nextLabel;
                    }
                    pillButtons.forEach((b) => b.classList.remove("is-active"));
                    btn.classList.add("is-active");
                    triggerAutoFilter(true, false);
                });
            });

            if (feedbackSelect) {
                feedbackSelect.addEventListener("change", () => {
                    triggerAutoFilter(false, false);
                });
            }

            if (searchInput) {
                searchInput.addEventListener("input", () => {
                    clearTimeout(searchDebounceTimer);
                    searchDebounceTimer = setTimeout(() => {
                        triggerAutoFilter(false, true);
                    }, 350);
                });
            }

            const startDateEl = document.getElementById("rekapStartDate");
            const endDateEl = document.getElementById("rekapEndDate");
            const rekapLabelEl = document.getElementById("rekapLabelSelect");
            const resetDateBtn = document.getElementById("resetRekapDateBtn");
            const exportBtn = document.getElementById("downloadRekapBtn");

            if (startDateEl && endDateEl && exportBtn) {
                const baseParams = {
                    q: <?= json_encode($searchUser, JSON_UNESCAPED_UNICODE) ?>,
                    feedback: <?= json_encode($filterFeedback, JSON_UNESCAPED_UNICODE) ?>
                };

                const syncExportUrl = () => {
                    const queryPairs = [];
                    for (const [key, val] of Object.entries(baseParams)) {
                        if (val && String(val).trim() !== "") {
                            queryPairs.push(
                                encodeURIComponent(key) + "=" + encodeURIComponent(String(val).trim())
                            );
                        }
                    }

                    const chosenLabel = rekapLabelEl ? rekapLabelEl.value.trim() : "";
                    if (chosenLabel !== "") {
                        queryPairs.push("label=" + encodeURIComponent(chosenLabel));
                    }

                    const sVal = startDateEl.value.trim();
                    const eVal = endDateEl.value.trim();
                    if (sVal !== "") {
                        queryPairs.push("start_date=" + encodeURIComponent(sVal));
                    }
                    if (eVal !== "") {
                        queryPairs.push("end_date=" + encodeURIComponent(eVal));
                    }

                    const qs = queryPairs.join("&");
                    exportBtn.href = "export_classifications.php" + (qs ? "?" + qs : "");

                    if (resetDateBtn) {
                        const isEmpty = (sVal === "" && eVal === "");
                        resetDateBtn.classList.toggle("disabled", isEmpty);
                        resetDateBtn.setAttribute("aria-disabled", String(isEmpty));
                    }
                };

                if (resetDateBtn) {
                    resetDateBtn.addEventListener("click", () => {
                        startDateEl.value = "";
                        endDateEl.value = "";
                        syncExportUrl();
                    });
                }

                exportBtn.addEventListener("click", (e) => {
                    const sVal = startDateEl.value.trim();
                    const eVal = endDateEl.value.trim();
                    if (sVal !== "" && eVal !== "" && sVal > eVal) {
                        e.preventDefault();
                        alert("Tanggal 'Dari' tidak boleh lebih besar dari tanggal 's.d.'.");
                        endDateEl.focus();
                        return;
                    }
                    syncExportUrl();
                });

                if (rekapLabelEl) {
                    rekapLabelEl.addEventListener("change", syncExportUrl);
                }
                startDateEl.addEventListener("change", syncExportUrl);
                startDateEl.addEventListener("input", syncExportUrl);
                endDateEl.addEventListener("change", syncExportUrl);
                endDateEl.addEventListener("input", syncExportUrl);
                syncExportUrl();
            }
        });
    </script>
</body>

</html>