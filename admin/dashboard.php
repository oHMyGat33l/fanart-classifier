<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$displayName = (string) ($_SESSION['user_name'] ?? 'Admin');
$displayUser = (string) ($_SESSION['user_username'] ?? 'admin');

$totalClassifications = (int) $pdo->query('SELECT COUNT(*) FROM classifications')->fetchColumn();
$totalUsers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
$activeModelsCount = (int) $pdo->query('SELECT COUNT(*) FROM models WHERE is_active = 1')->fetchColumn();

$feedbackStats = $pdo->query(
    "SELECT
        SUM(CASE WHEN user_feedback = 'Correct' THEN 1 ELSE 0 END) AS correct_cnt,
        SUM(CASE WHEN user_feedback = 'Incorrect' THEN 1 ELSE 0 END) AS incorrect_cnt
     FROM classifications"
)->fetch();

$correctCnt = (int) ($feedbackStats['correct_cnt'] ?? 0);
$incorrectCnt = (int) ($feedbackStats['incorrect_cnt'] ?? 0);
$totalFeedback = $correctCnt + $incorrectCnt;
$unfilledCnt = max(0, $totalClassifications - $totalFeedback);
$feedbackAccuracy = $totalFeedback > 0 ? ($correctCnt / $totalFeedback) * 100 : 0.0;
$feedbackCoverage = $totalClassifications > 0 ? ($totalFeedback / $totalClassifications) * 100 : 0.0;

$correctBarPct = $totalClassifications > 0 ? ($correctCnt / $totalClassifications) * 100 : 0.0;
$incorrectBarPct = $totalClassifications > 0 ? ($incorrectCnt / $totalClassifications) * 100 : 0.0;
$unfilledBarPct = max(0.0, 100.0 - $correctBarPct - $incorrectBarPct);

$modelsRows = $pdo->query(
    'SELECT id, code, name, architecture, checkpoint_path, weight, is_active
     FROM models
     ORDER BY id ASC'
)->fetchAll();

$recentLogs = $pdo->query(
    "SELECT c.id, c.image_path, c.predicted_label, c.confidence_human, c.confidence_ai,
            c.user_feedback, c.created_at,
            COALESCE(u.username, 'Anonim') AS username
     FROM classifications c
     LEFT JOIN users u ON u.id = c.user_id
     ORDER BY c.created_at DESC, c.id DESC
     LIMIT 8"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin — AI vs Human Classifier</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/user_sidebar.css">
    <style>
        .admin-stat-card {
            background: #ffffff;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 18px;
            padding: 1.15rem 1.25rem;
            box-shadow: 0 12px 28px -20px rgba(15, 23, 42, 0.22);
            transition: transform 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .admin-stat-card:hover {
            transform: translateY(-2px);
            border-color: rgba(13, 110, 253, 0.28);
            box-shadow: 0 16px 32px -18px rgba(13, 110, 253, 0.22);
        }

        .admin-stat-label {
            font-size: 0.78rem;
            font-weight: 600;
            color: #64748b;
            margin-bottom: 0.35rem;
        }

        .admin-stat-value {
            font-size: 1.75rem;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.02em;
            line-height: 1.15;
        }

        .feedback-stack-bar {
            display: flex;
            width: 100%;
            height: 6px;
            border-radius: 999px;
            overflow: hidden;
            background-color: #e2e8f0;
            margin-top: 0.55rem;
        }

        .feedback-stack-correct {
            background-color: #198754;
            height: 100%;
        }

        .feedback-stack-incorrect {
            background-color: #dc3545;
            height: 100%;
        }

        .feedback-stack-unfilled {
            background-color: #cbd5e1;
            height: 100%;
        }

        .admin-panel {
            background: #ffffff;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 20px;
            padding: 1.35rem;
            box-shadow: 0 12px 30px -20px rgba(15, 23, 42, 0.2);
        }

        .admin-table thead th {
            background-color: #f8fafc;
            color: #475569;
            font-weight: 600;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            border-bottom: 1px solid #e2e8f0;
            padding: 0.7rem 0.75rem;
        }

        .admin-table tbody td {
            padding: 0.75rem;
            border-color: #f1f5f9;
        }

        .admin-table tbody tr {
            transition: background-color 0.15s ease;
        }

        .admin-table tbody tr:hover {
            background-color: #f8fbff;
        }

        .admin-conf-meter {
            width: 82px;
            height: 5px;
            background-color: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
            margin-top: 0.25rem;
        }

        .admin-conf-fill {
            height: 100%;
            border-radius: 999px;
        }
    </style>
</head>

<body>
    <div class="user-shell">
        <?php renderAdminSidebar('ringkasan'); ?>

        <main class="user-main">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-4 border-bottom">
                <div>
                    <span class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary px-3 py-1.5 fw-semibold">
                        ✦ Dashboard Admin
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

            <div class="mb-4">
                <h1 class="h3 fw-bold text-dark mb-1">Ringkasan Sistem Klasifikasi</h1>
                <p class="small text-secondary mb-0">
                    Monitoring model ensemble, umpan balik pengguna, dan aktivitas klasifikasi
                </p>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3">
                    <div class="wire-panel admin-stat-card h-100">
                        <div class="admin-stat-label">Total Klasifikasi</div>
                        <div class="admin-stat-value"><?= number_format($totalClassifications) ?></div>
                        <div class="small text-secondary mt-1">Akumulasi seluruh prediksi</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="wire-panel admin-stat-card h-100">
                        <div class="admin-stat-label">Pengguna Terdaftar</div>
                        <div class="admin-stat-value"><?= number_format($totalUsers) ?></div>
                        <div class="small text-secondary mt-1">Akun role user aktif</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="wire-panel admin-stat-card h-100">
                        <div class="admin-stat-label">Model Aktif</div>
                        <div class="admin-stat-value text-primary"><?= $activeModelsCount ?> / <?= count($modelsRows) ?>
                        </div>
                        <div class="small text-secondary mt-1">Siap untuk inference</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="wire-panel admin-stat-card h-100">
                        <div class="admin-stat-label">Kesesuaian Feedback</div>
                        <div class="admin-stat-value text-success"><?= number_format($feedbackAccuracy, 1) ?>%</div>
                        <div class="small text-secondary mt-1">
                            Sesuai: <?= $correctCnt ?> · Tidak: <?= $incorrectCnt ?>
                        </div>
                        <div class="text-secondary mt-1" style="font-size: 11.5px;">
                            Terisi: <?= $totalFeedback ?> / <?= number_format($totalClassifications) ?>
                            (<?= number_format($feedbackCoverage, 1) ?>%) · Kosong: <?= $unfilledCnt ?>
                        </div>
                        <div class="feedback-stack-bar" aria-hidden="true"
                            title="Sesuai: <?= $correctCnt ?>, Tidak Sesuai: <?= $incorrectCnt ?>, Belum Diisi: <?= $unfilledCnt ?>">
                            <div class="feedback-stack-correct"
                                style="width: <?= number_format($correctBarPct, 2, '.', '') ?>%;"></div>
                            <div class="feedback-stack-incorrect"
                                style="width: <?= number_format($incorrectBarPct, 2, '.', '') ?>%;"></div>
                            <div class="feedback-stack-unfilled"
                                style="width: <?= number_format($unfilledBarPct, 2, '.', '') ?>%;"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="wire-panel admin-panel h-100">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <h2 class="h6 fw-bold text-dark mb-0">Konfigurasi Ensemble</h2>
                                <div class="small text-secondary" style="font-size: 0.75rem;">Bobot voting &amp; status
                                    model</div>
                            </div>
                            <a href="models.php"
                                class="btn btn-sm btn-outline-primary rounded-3 fw-semibold px-3">Kelola</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 admin-table">
                                <thead>
                                    <tr>
                                        <th>Model</th>
                                        <th>Bobot</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($modelsRows as $m): ?>
                                        <?php $modelActive = (int) $m['is_active'] === 1; ?>
                                        <tr>
                                            <td>
                                                <div class="fw-semibold small text-dark">
                                                    <?= htmlspecialchars((string) $m['name'], ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                                <div class="text-secondary" style="font-size: 11.5px;">
                                                    <?= htmlspecialchars((string) $m['architecture'], ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                            </td>
                                            <td class="small fw-semibold font-monospace text-dark">
                                                <?= number_format((float) $m['weight'], 4) ?>
                                            </td>
                                            <td>
                                                <span
                                                    class="badge rounded-pill px-2.5 py-1 <?= $modelActive ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                                    <?= $modelActive ? 'Aktif' : 'Nonaktif' ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="wire-panel admin-panel h-100">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <h2 class="h6 fw-bold text-dark mb-0">Klasifikasi Terbaru</h2>
                                <div class="small text-secondary" style="font-size: 0.75rem;">8 aktivitas prediksi
                                    terakhir</div>
                            </div>
                            <a href="classifications.php"
                                class="btn btn-sm btn-outline-primary rounded-3 fw-semibold px-3">
                                Lihat Semua
                            </a>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0 admin-table">
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Prediksi</th>
                                        <th>Confidence</th>
                                        <th>Feedback</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($recentLogs)): ?>
                                        <tr>
                                            <td colspan="4" class="text-center text-secondary py-4 small">
                                                Belum ada data klasifikasi.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($recentLogs as $r): ?>
                                            <?php
                                            $isHuman = strtolower((string) $r['predicted_label']) === 'human';
                                            $conf = $isHuman ? (float) $r['confidence_human'] : (float) $r['confidence_ai'];
                                            if ($conf > 1.0) {
                                                $conf /= 100.0;
                                            }
                                            $conf = max(0.0, min(1.0, $conf));
                                            $fb = (string) ($r['user_feedback'] ?? '');
                                            ?>
                                            <tr>
                                                <td class="small fw-semibold text-dark">
                                                    @<?= htmlspecialchars((string) $r['username'], ENT_QUOTES, 'UTF-8') ?>
                                                </td>
                                                <td>
                                                    <span
                                                        class="badge rounded-pill px-2.5 py-1 <?= $isHuman ? 'text-bg-success' : 'text-bg-primary' ?>">
                                                        <?= $isHuman ? 'Human' : 'AI' ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="small fw-semibold text-dark">
                                                        <?= number_format($conf * 100, 2) ?>%
                                                    </div>
                                                    <div class="admin-conf-meter" aria-hidden="true">
                                                        <div class="admin-conf-fill <?= $isHuman ? 'bg-success' : 'bg-primary' ?>"
                                                            style="width: <?= number_format($conf * 100, 2, '.', '') ?>%;">
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="small">
                                                    <?php if ($fb === 'Correct'): ?>
                                                        <span
                                                            class="badge rounded-pill text-bg-success bg-opacity-15 text-success border border-success-subtle px-2.5 py-1">
                                                            Correct
                                                        </span>
                                                    <?php elseif ($fb === 'Incorrect'): ?>
                                                        <span
                                                            class="badge rounded-pill text-bg-danger bg-opacity-15 text-danger border border-danger-subtle px-2.5 py-1">
                                                            Incorrect
                                                        </span>
                                                    <?php else: ?>
                                                        <span
                                                            class="badge rounded-pill text-bg-light text-secondary border px-2.5 py-1 fw-medium">
                                                            Belum Diisi
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>