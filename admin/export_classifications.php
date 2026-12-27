<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/db.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$stmtAdmin = $pdo->prepare(
    'SELECT id, name, username, role, is_active FROM users WHERE id = :id LIMIT 1'
);
$stmtAdmin->execute([':id' => (int) $_SESSION['user_id']]);
$currentAdmin = $stmtAdmin->fetch();

if (
    !$currentAdmin
    || (int) ($currentAdmin['is_active'] ?? 0) !== 1
    || strtolower((string) ($currentAdmin['role'] ?? '')) !== 'admin'
) {
    header('Location: ../user/dashboard.php');
    exit;
}

function normalizeProbExport(mixed $rawVal): float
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

function detectModelBucketExport(string $rawLabel, int $modelId = 0): ?string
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

function formatLabelIndo(?string $rawLabel): string
{
    $val = strtolower(trim((string) $rawLabel));
    if ($val === 'human') {
        return 'Manusia';
    }
    if ($val === 'ai') {
        return 'AI';
    }
    return trim((string) $rawLabel) !== '' ? trim((string) $rawLabel) : '-';
}

function formatFeedbackIndo(?string $rawFeedback): string
{
    $val = trim((string) $rawFeedback);
    if ($val === 'Correct') {
        return 'Sesuai';
    }
    if ($val === 'Incorrect') {
        return 'Tidak Sesuai';
    }
    return 'Belum ada';
}

function normalizeDateExport(string $rawDate): string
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

function eHtml(?string $val): string
{
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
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
$startDate = normalizeDateExport((string) ($_GET['start_date'] ?? ($_GET['rekap_start'] ?? '')));
$endDate = normalizeDateExport((string) ($_GET['end_date'] ?? ($_GET['rekap_end'] ?? '')));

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

if ($startDate !== '') {
    $whereParts[] = 'DATE(c.created_at) >= :start_date';
    $params[':start_date'] = $startDate;
}

if ($endDate !== '') {
    $whereParts[] = 'DATE(c.created_at) <= :end_date';
    $params[':end_date'] = $endDate;
}

$whereSql = $whereParts ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

$sql = "SELECT c.id, c.user_id, c.image_path, c.predicted_label, c.confidence_human, c.confidence_ai,
               c.user_feedback, c.created_at,
               COALESCE(u.username, 'Anonim') AS username,
               COALESCE(u.name, 'Pengunjung') AS full_name
        FROM classifications c
        LEFT JOIN users u ON u.id = c.user_id
        $whereSql
        ORDER BY c.created_at DESC, c.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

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

    foreach (array_chunk($classIds, 200) as $chunkIds) {
        $placeholders = implode(',', array_fill(0, count($chunkIds), '?'));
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
        $detailStmt->execute($chunkIds);
        foreach ($detailStmt->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $cid = (int) ($d['classification_id'] ?? 0);
            $mid = (int) ($d['model_id'] ?? 0);
            $bucket = detectModelBucketExport((string) ($d['model_label'] ?? ''), $mid);
            if ($cid <= 0 || $bucket === null) {
                continue;
            }

            $lbl = strtolower(trim((string) ($d['predicted_label'] ?? '')));
            $pHuman = normalizeProbExport($d['prob_human'] ?? null);
            $pAi = normalizeProbExport($d['prob_ai'] ?? null);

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
}

$totalData = count($rows);
$countHuman = 0;
$countAi = 0;
$countFeedbackSesuai = 0;
$countFeedbackTidakSesuai = 0;
$countFeedbackBelumAda = 0;

foreach ($rows as $r) {
    $lblLower = strtolower(trim((string) ($r['predicted_label'] ?? '')));
    if ($lblLower === 'human') {
        $countHuman++;
    } elseif ($lblLower === 'ai') {
        $countAi++;
    }

    $fbRaw = trim((string) ($r['user_feedback'] ?? ''));
    if ($fbRaw === 'Correct') {
        $countFeedbackSesuai++;
    } elseif ($fbRaw === 'Incorrect') {
        $countFeedbackTidakSesuai++;
    } else {
        $countFeedbackBelumAda++;
    }
}

$labelDesc = match ($filterLabel) {
    'human' => 'Buatan Manusia (Human)',
    'ai' => 'Buatan AI (AI)',
    default => 'Semua Label',
};

$feedbackDesc = match ($filterFeedback) {
    'Correct' => 'Sesuai (Correct)',
    'Incorrect' => 'Tidak Sesuai (Incorrect)',
    'none' => 'Belum ada',
    default => 'Semua Feedback',
};

$searchDesc = $searchUser !== '' ? $searchUser : 'Semua';
$periodeDesc = ($startDate !== '' || $endDate !== '')
    ? (($startDate !== '' ? $startDate : 'Awal') . ' s.d. ' . ($endDate !== '' ? $endDate : 'Sekarang'))
    : 'Semua Tanggal';

$labelSlug = match ($filterLabel) {
    'ai' => '-ai',
    'human' => '-manusia',
    default => '',
};

$exportedBy = trim((string) ($_SESSION['user_name'] ?? 'Admin'));
$filename = 'rekap-klasifikasi' . $labelSlug . '-' . date('Y-m-d_His') . '.xls';

if (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

echo "\xEF\xBB\xBF";
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <style>
        body {
            font-family: Calibri, Arial, sans-serif;
            font-size: 11pt;
            color: #0f172a;
        }

        .title {
            font-size: 15pt;
            font-weight: bold;
            color: #0d6efd;
        }

        .subtitle {
            font-size: 10pt;
            color: #475569;
        }

        .meta-table td {
            padding: 3px 8px 3px 0;
            font-size: 10pt;
            vertical-align: top;
        }

        .meta-label {
            font-weight: bold;
            color: #334155;
        }

        table.data-table {
            border-collapse: collapse;
            width: 100%;
            margin-top: 10px;
        }

        table.data-table th {
            background-color: #0d6efd;
            color: #ffffff;
            font-weight: bold;
            border: 1px solid #cbd5e1;
            padding: 7px 8px;
            text-align: center;
            white-space: nowrap;
        }

        table.data-table td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            vertical-align: middle;
        }

        tr.alt-row td {
            background-color: #f8fafc;
        }

        .center {
            text-align: center;
        }

        .right {
            text-align: right;
        }

        .mono {
            font-family: Consolas, monospace;
        }

        .badge-human {
            background-color: #dcfce7;
            color: #166534;
            font-weight: bold;
        }

        .badge-ai {
            background-color: #dbeafe;
            color: #1e40af;
            font-weight: bold;
        }

        .fb-ok {
            background-color: #dcfce7;
            color: #166534;
            font-weight: bold;
        }

        .fb-no {
            background-color: #fee2e2;
            color: #991b1b;
            font-weight: bold;
        }

        .summary-table {
            border-collapse: collapse;
            margin-top: 16px;
        }

        .summary-table th {
            background-color: #1e293b;
            color: #ffffff;
            border: 1px solid #cbd5e1;
            padding: 6px 10px;
            text-align: left;
        }

        .summary-table td {
            border: 1px solid #cbd5e1;
            padding: 6px 10px;
        }
    </style>
</head>

<body>
    <div class="title">REKAP DATA KLASIFIKASI FANART 2D (AI VS MANUSIA)</div>
    <div class="subtitle">Sistem Klasifikasi Ensemble (ResNet-50, EfficientNet-B3, ViT-B/16) &amp; XAI</div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Diekspor oleh:</td>
            <td><?= eHtml($exportedBy) ?></td>
            <td class="meta-label">Periode Tanggal:</td>
            <td><?= eHtml($periodeDesc) ?></td>
        </tr>
        <tr>
            <td class="meta-label">Waktu Cetak:</td>
            <td><?= eHtml(date('Y-m-d H:i:s')) ?></td>
            <td class="meta-label">Pencarian (q):</td>
            <td><?= eHtml($searchDesc) ?></td>
        </tr>
        <tr>
            <td class="meta-label">Total Baris:</td>
            <td><?= number_format($totalData) ?> data</td>
            <td class="meta-label">Filter Label &amp; Feedback:</td>
            <td><?= eHtml($labelDesc) ?> • <?= eHtml($feedbackDesc) ?></td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th>No</th>
                <th>ID</th>
                <th>Nama Pengguna</th>
                <th>Username</th>
                <th>Label Ensemble</th>
                <th>Probabilitas Ensemble</th>
                <th>Label ResNet-50</th>
                <th>Prob. ResNet-50</th>
                <th>Label EffNet-B3</th>
                <th>Prob. EffNet-B3</th>
                <th>Label ViT-B/16</th>
                <th>Prob. ViT-B/16</th>
                <th>Feedback</th>
                <th>Waktu Klasifikasi</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="14" class="center">Tidak ada data klasifikasi yang sesuai dengan filter.</td>
                    </tr>
            <?php else: ?>
                    <?php foreach ($rows as $idx => $r): ?>
                            <?php
                            $cid = (int) $r['id'];
                            $lblLower = strtolower(trim((string) ($r['predicted_label'] ?? '')));
                            $isHuman = ($lblLower === 'human');
                            $conf = $isHuman
                                ? normalizeProbExport($r['confidence_human'] ?? null)
                                : normalizeProbExport($r['confidence_ai'] ?? null);

                            $rowModels = $detailsByClassId[$cid] ?? [];
                            $resInfo = $rowModels['resnet50'] ?? null;
                            $effInfo = $rowModels['efficientnet_b3'] ?? null;
                            $vitInfo = $rowModels['vit_b16'] ?? null;

                            $uname = trim((string) ($r['username'] ?? 'Anonim'));
                            $unameFormatted = ($uname !== '' && $uname !== 'Anonim') ? '@' . ltrim($uname, '@') : '@Anonim';

                            $fbRaw = trim((string) ($r['user_feedback'] ?? ''));
                            $fbClass = match ($fbRaw) {
                                'Correct' => 'fb-ok',
                                'Incorrect' => 'fb-no',
                                default => '',
                            };
                            $rowClass = ($idx % 2 === 1) ? ' class="alt-row"' : '';
                            ?>
                            <tr<?= $rowClass ?>>
                                <td class="center"><?= $idx + 1 ?></td>
                                <td class="center mono">#<?= $cid ?></td>
                                <td><?= eHtml((string) ($r['full_name'] ?? 'Pengunjung')) ?></td>
                                <td class="mono"><?= eHtml($unameFormatted) ?></td>
                                <td class="center <?= $isHuman ? 'badge-human' : 'badge-ai' ?>">
                                    <?= eHtml(formatLabelIndo($r['predicted_label'] ?? null)) ?>
                                </td>
                                <td class="right"><?= number_format($conf * 100.0, 2, '.', '') ?>%</td>

                                <td class="center"><?= $resInfo !== null ? eHtml(formatLabelIndo($resInfo['label'])) : '-' ?></td>
                                <td class="right">
                                    <?= $resInfo !== null ? number_format((float) $resInfo['pct'], 2, '.', '') . '%' : '-' ?></td>

                                <td class="center"><?= $effInfo !== null ? eHtml(formatLabelIndo($effInfo['label'])) : '-' ?></td>
                                <td class="right">
                                    <?= $effInfo !== null ? number_format((float) $effInfo['pct'], 2, '.', '') . '%' : '-' ?></td>

                                <td class="center"><?= $vitInfo !== null ? eHtml(formatLabelIndo($vitInfo['label'])) : '-' ?></td>
                                <td class="right">
                                    <?= $vitInfo !== null ? number_format((float) $vitInfo['pct'], 2, '.', '') . '%' : '-' ?></td>

                                <td class="center <?= $fbClass ?>"><?= eHtml(formatFeedbackIndo($fbRaw)) ?></td>
                                <td class="center mono"><?= eHtml((string) ($r['created_at'] ?? '')) ?></td>
                            </tr>
                    <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <table class="summary-table">
        <thead>
            <tr>
                <th>Ringkasan Rekap</th>
                <th>Jumlah Data</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Total Data Diekspor</td>
                <td class="right"><strong><?= number_format($totalData) ?></strong></td>
            </tr>
            <tr>
                <td>Prediksi Ensemble - Manusia</td>
                <td class="right"><?= number_format($countHuman) ?></td>
            </tr>
            <tr>
                <td>Prediksi Ensemble - AI</td>
                <td class="right"><?= number_format($countAi) ?></td>
            </tr>
            <tr>
                <td>Feedback - Sesuai</td>
                <td class="right"><?= number_format($countFeedbackSesuai) ?></td>
            </tr>
            <tr>
                <td>Feedback - Tidak Sesuai</td>
                <td class="right"><?= number_format($countFeedbackTidakSesuai) ?></td>
            </tr>
            <tr>
                <td>Feedback - Belum ada</td>
                <td class="right"><?= number_format($countFeedbackBelumAda) ?></td>
            </tr>
        </tbody>
    </table>
</body>

</html>
<?php
exit;