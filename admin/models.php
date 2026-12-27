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

function parseWeightInput(mixed $raw): ?float
{
    $str = trim((string) $raw);
    if ($str === '') {
        return null;
    }
    $str = str_replace(',', '.', $str);
    if (!is_numeric($str)) {
        return null;
    }
    $val = (float) $str;
    if ($val < 0.0 || $val > 1.0) {
        return null;
    }
    return round($val, 4);
}

function getDefaultWeights(int $count, array $codes = []): array
{
    if ($count <= 0) {
        return [];
    }
    if ($count === 3) {
        return ['0.3333', '0.3333', '0.3334'];
    }
    $base = floor((1.0 / $count) * 10000) / 10000;
    $weights = array_fill(0, $count, number_format($base, 4, '.', ''));
    $sum = $base * $count;
    $diff = round(1.0 - $sum, 4);
    if ($diff > 0.0) {
        $weights[$count - 1] = number_format($base + $diff, 4, '.', '');
    }
    return $weights;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'save_all');

    try {
        $listStmt = $pdo->query(
            'SELECT id, code, name, architecture, checkpoint_path, weight, is_active
             FROM models
             ORDER BY id ASC'
        );
        $currentModels = $listStmt ? $listStmt->fetchAll() : [];

        if (empty($currentModels)) {
            $flashMsg = 'Tidak ada data model di tabel models.';
            $flashType = 'warning';
        } elseif ($action === 'reset_default') {
            $codes = array_map(static fn(array $m): string => strtolower((string) ($m['code'] ?? '')), $currentModels);
            $defaultWeights = getDefaultWeights(count($currentModels), $codes);

            $pdo->beginTransaction();
            $updStmt = $pdo->prepare(
                'UPDATE models
                 SET weight = :weight, is_active = 1
                 WHERE id = :id'
            );

            foreach ($currentModels as $idx => $m) {
                $updStmt->execute([
                    ':weight' => $defaultWeights[$idx] ?? '0.3333',
                    ':id' => (int) $m['id'],
                ]);
            }
            $pdo->commit();

            $flashMsg = 'Bobot dan status seluruh model berhasil direset ke pengaturan standar.';
            $flashType = 'success';
        } else {
            $weightsInput = is_array($_POST['weights'] ?? null) ? $_POST['weights'] : [];
            $activeInput = is_array($_POST['is_active'] ?? null) ? $_POST['is_active'] : [];

            $preparedUpdates = [];
            $activeCount = 0;

            foreach ($currentModels as $m) {
                $mId = (int) $m['id'];
                $parsedWeight = parseWeightInput($weightsInput[$mId] ?? $m['weight']);
                if ($parsedWeight === null) {
                    throw new RuntimeException('Nilai bobot pada model ' . (string) $m['name'] . ' tidak valid (gunakan angka 0.0000 - 1.0000).');
                }

                $isActive = isset($activeInput[$mId]) && (string) $activeInput[$mId] === '1' ? 1 : 0;
                if ($isActive === 1) {
                    $activeCount++;
                }

                $finalWeight = $isActive === 1 ? $parsedWeight : 0.0;

                $preparedUpdates[] = [
                    'id' => $mId,
                    'weight' => number_format($finalWeight, 4, '.', ''),
                    'is_active' => $isActive,
                ];
            }

            if ($activeCount <= 0) {
                throw new RuntimeException('Minimal harus ada 1 model yang berstatus Aktif.');
            }

            $pdo->beginTransaction();
            $updStmt = $pdo->prepare(
                'UPDATE models
                 SET weight = :weight, is_active = :is_active
                 WHERE id = :id'
            );

            foreach ($preparedUpdates as $u) {
                $updStmt->execute([
                    ':weight' => $u['weight'],
                    ':is_active' => $u['is_active'],
                    ':id' => $u['id'],
                ]);
            }
            $pdo->commit();

            $flashMsg = 'Seluruh perubahan bobot dan status model berhasil disimpan.';
            $flashType = 'success';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $flashMsg = $e->getMessage() !== '' ? $e->getMessage() : 'Gagal memperbarui data model.';
        $flashType = 'danger';
    }
}

$stmt = $pdo->query(
    'SELECT id, code, name, architecture, checkpoint_path, weight, is_active, updated_at
     FROM models
     ORDER BY id ASC'
);
$models = $stmt ? $stmt->fetchAll() : [];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Model &amp; Bobot Ensemble — Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/user_sidebar.css">
    <style>
        .models-panel {
            background: #ffffff;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: clamp(16px, 2vw, 20px);
            padding: clamp(1rem, 2.2vw, 1.35rem);
            box-shadow: 0 12px 30px -20px rgba(15, 23, 42, 0.2);
            min-width: 0;
            max-width: 100%;
        }

        .models-table-wrap {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .models-table {
            width: 100%;
            min-width: 680px;
            table-layout: fixed;
        }

        .models-table thead th {
            background-color: #f8fafc;
            color: #475569;
            font-weight: 700;
            font-size: 0.74rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-bottom: 1px solid #e2e8f0;
            padding: 0.78rem 0.75rem;
            white-space: nowrap;
        }

        .models-table tbody td {
            padding: 0.82rem 0.75rem;
            border-color: #f1f5f9;
            vertical-align: middle;
        }

        .models-table tbody tr {
            transition: background-color 0.15s ease;
        }

        .models-table tbody tr:hover {
            background-color: #f8fbff;
        }

        .col-model-info {
            width: 22%;
            min-width: 145px;
        }

        .col-arch-ckpt {
            width: 46%;
            min-width: 170px;
        }

        .col-weight {
            width: 16%;
            min-width: 112px;
        }

        .col-status {
            width: 16%;
            min-width: 118px;
        }

        .arch-ckpt-cell {
            min-width: 0;
            max-width: 100%;
        }

        .models-panel .form-control,
        .models-panel .form-select {
            border-radius: 10px;
            border-color: #cbd5e1;
            min-height: 36px;
            font-size: 0.84rem;
            background-color: #ffffff;
        }

        .models-panel .form-control:focus,
        .models-panel .form-select:focus {
            border-color: #0d6efd;
            box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.14);
        }

        .checkpoint-pill {
            display: block;
            width: 100%;
            max-width: 100%;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 0.22rem 0.5rem;
            font-size: 11px;
            color: #64748b;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* Tablet / Medium layout */
        @media (max-width: 991.98px) {
            .models-table {
                min-width: 580px;
            }

            .col-model-info {
                width: 24%;
                min-width: 125px;
            }

            .col-arch-ckpt {
                width: 38%;
                min-width: 130px;
            }

            .col-weight {
                width: 19%;
                min-width: 104px;
            }

            .col-status {
                width: 19%;
                min-width: 110px;
            }
        }

        /* Phone Card View (< 576px) */
        .phone-models-list {
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
            min-width: 0;
        }

        .phone-model-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 15px;
            padding: 0.95rem;
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            min-width: 0;
        }

        .phone-model-ckpt {
            display: block;
            width: 100%;
            max-width: 100%;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 0.4rem 0.55rem;
            font-size: 11px;
            color: #475569;
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .phone-model-fields {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.65rem;
        }

        @media (max-width: 575.98px) {

            .models-footer .btn-submit-all,
            .reset-form-wrap,
            .reset-form-wrap .btn {
                width: 100%;
            }
        }

        .nowrap-pill {
            white-space: nowrap;
        }

        .flash-auto-dismiss {
            transition: opacity 0.45s ease, transform 0.45s ease;
        }

        .flash-auto-dismiss.is-hiding {
            opacity: 0;
            transform: translateY(-6px);
        }
    </style>
</head>

<body>
    <div class="user-shell">
        <?php renderAdminSidebar('model'); ?>

        <main class="user-main">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-4 border-bottom">
                <div>
                    <span
                        class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary px-3 py-1.5 fw-semibold nowrap-pill">
                        ✦ Model &amp; Bobot
                    </span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div
                        class="bg-white border rounded-pill px-3 py-1.5 small shadow-sm d-flex align-items-center gap-2 nowrap-pill">
                        <span
                            class="fw-semibold text-dark"><?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="text-secondary">@<?= htmlspecialchars($displayUser, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-start align-items-sm-center gap-3 mb-4">
                <div>
                    <h1 class="h3 fw-bold text-dark mb-1" style="font-size: clamp(1.3rem, 2.4vw, 1.75rem);">
                        Model &amp; Bobot Ensemble
                    </h1>
                    <p class="small text-secondary mb-0">
                        Konfigurasikan bobot voting (standar 0,3333 CNN dan 0,3334 Vision Transformer) serta status
                        aktif model di tabel
                    </p>
                </div>

                <form method="post" class="reset-form-wrap m-0"
                    onsubmit="return confirm('Reset bobot ke standar (0.3333 / 0.3333 / 0.3334) dan aktifkan semua model?');">
                    <input type="hidden" name="action" value="reset_default">
                    <button type="submit"
                        class="btn btn-outline-secondary btn-sm rounded-3 fw-semibold px-3 py-2 nowrap-pill">
                        Reset ke Standar
                    </button>
                </form>
            </div>

            <?php if ($flashMsg !== ''): ?>
                <div id="modelsFlashAlert"
                    class="alert alert-<?= htmlspecialchars($flashType, ENT_QUOTES, 'UTF-8') ?> flash-auto-dismiss py-2.5 px-3 small rounded-3 shadow-sm mb-4"
                    role="alert">
                    <?= htmlspecialchars($flashMsg, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form method="post" class="wire-panel models-panel" id="modelsConfigForm">
                <input type="hidden" name="action" value="save_all">

                <!-- Tablet & Desktop Table View (>= 576px) -->
                <div class="models-table-wrap d-none d-sm-block">
                    <table class="table table-hover align-middle mb-0 models-table">
                        <thead>
                            <tr>
                                <th class="col-model-info">Kode &amp; Nama</th>
                                <th class="col-arch-ckpt">Arsitektur &amp; Checkpoint</th>
                                <th class="col-weight">Bobot</th>
                                <th class="col-status">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($models)): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-secondary py-5 small">
                                        Belum ada data model terdaftar.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($models as $m): ?>
                                    <?php
                                    $mId = (int) $m['id'];
                                    $isActive = (int) ($m['is_active'] ?? 0) === 1;
                                    $weightFormatted = number_format((float) ($m['weight'] ?? 0), 4, ',', '');
                                    ?>
                                    <tr data-model-id="<?= $mId ?>">
                                        <td class="small col-model-info">
                                            <div class="fw-bold text-dark text-truncate">
                                                <?= htmlspecialchars((string) $m['name'], ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                            <span
                                                class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary font-monospace mt-1">
                                                <?= htmlspecialchars((string) $m['code'], ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        </td>
                                        <td class="small col-arch-ckpt">
                                            <div class="arch-ckpt-cell">
                                                <div class="fw-semibold text-dark text-truncate mb-1"
                                                    title="<?= htmlspecialchars((string) ($m['architecture'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>">
                                                    <?= htmlspecialchars((string) ($m['architecture'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                                <div class="checkpoint-pill font-monospace"
                                                    title="<?= htmlspecialchars((string) ($m['checkpoint_path'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                                    <?= htmlspecialchars((string) ($m['checkpoint_path'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="col-weight">
                                            <input type="text" name="weights[<?= $mId ?>]" data-model-id="<?= $mId ?>"
                                                data-field-role="table"
                                                class="form-control form-control-sm font-monospace fw-semibold model-weight-input"
                                                value="<?= htmlspecialchars($weightFormatted, ENT_QUOTES, 'UTF-8') ?>"
                                                inputmode="decimal" required>
                                        </td>
                                        <td class="col-status">
                                            <select name="is_active[<?= $mId ?>]" data-model-id="<?= $mId ?>"
                                                data-field-role="table"
                                                class="form-select form-select-sm fw-medium model-status-select">
                                                <option value="1" <?= $isActive ? 'selected' : '' ?>>Aktif</option>
                                                <option value="0" <?= !$isActive ? 'selected' : '' ?>>Nonaktif</option>
                                            </select>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Phone Card View (< 576px) -->
                <div class="d-sm-none">
                    <?php if (empty($models)): ?>
                        <div class="text-center text-secondary py-5 small">
                            Belum ada data model terdaftar.
                        </div>
                    <?php else: ?>
                        <div class="phone-models-list">
                            <?php foreach ($models as $m): ?>
                                <?php
                                $mId = (int) $m['id'];
                                $isActive = (int) ($m['is_active'] ?? 0) === 1;
                                $weightFormatted = number_format((float) ($m['weight'] ?? 0), 4, ',', '');
                                ?>
                                <article class="phone-model-card" data-model-id="<?= $mId ?>">
                                    <div class="d-flex justify-content-between align-items-start gap-2" style="min-width: 0;">
                                        <div style="min-width: 0;">
                                            <div class="fw-bold text-dark text-break">
                                                <?= htmlspecialchars((string) $m['name'], ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                            <div class="small fw-semibold text-secondary mt-0.5 text-break">
                                                <?= htmlspecialchars((string) ($m['architecture'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        </div>
                                        <span
                                            class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary font-monospace nowrap-pill flex-shrink-0">
                                            <?= htmlspecialchars((string) $m['code'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </div>

                                    <div style="min-width: 0;">
                                        <div class="text-secondary fw-semibold mb-1" style="font-size: 0.68rem;">CHECKPOINT
                                        </div>
                                        <div class="phone-model-ckpt font-monospace"
                                            title="<?= htmlspecialchars((string) ($m['checkpoint_path'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars((string) ($m['checkpoint_path'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
                                        </div>
                                    </div>

                                    <div class="phone-model-fields">
                                        <div>
                                            <label class="form-label text-secondary fw-semibold mb-1"
                                                style="font-size: 0.7rem;">BOBOT</label>
                                            <input type="text" name="weights[<?= $mId ?>]" data-model-id="<?= $mId ?>"
                                                data-field-role="phone"
                                                class="form-control form-control-sm font-monospace fw-semibold model-weight-input"
                                                value="<?= htmlspecialchars($weightFormatted, ENT_QUOTES, 'UTF-8') ?>"
                                                inputmode="decimal" required>
                                        </div>
                                        <div>
                                            <label class="form-label text-secondary fw-semibold mb-1"
                                                style="font-size: 0.7rem;">STATUS</label>
                                            <select name="is_active[<?= $mId ?>]" data-model-id="<?= $mId ?>"
                                                data-field-role="phone"
                                                class="form-select form-select-sm fw-medium model-status-select">
                                                <option value="1" <?= $isActive ? 'selected' : '' ?>>Aktif</option>
                                                <option value="0" <?= !$isActive ? 'selected' : '' ?>>Nonaktif</option>
                                            </select>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($models)): ?>
                    <div
                        class="models-footer d-flex flex-wrap justify-content-between align-items-center gap-3 pt-3 mt-3 border-top">
                        <div class="d-flex flex-wrap align-items-center gap-2 small text-secondary">
                            <span>Total bobot ensemble disarankan berjumlah 1.00 (atau dinormalisasi otomatis oleh
                                sistem)</span>
                            <span id="activeWeightSummary"
                                class="badge rounded-pill text-bg-light border text-dark font-monospace nowrap-pill">
                                Total Bobot Aktif: 1,0000
                            </span>
                        </div>
                        <button type="submit"
                            class="btn btn-primary btn-sm rounded-3 fw-semibold px-4 py-2 shadow-sm btn-submit-all nowrap-pill">
                            Simpan Semua Perubahan
                        </button>
                    </div>
                <?php endif; ?>
            </form>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function () {
            const flashEl = document.getElementById('modelsFlashAlert');
            if (flashEl) {
                setTimeout(function () {
                    flashEl.classList.add('is-hiding');
                    setTimeout(function () {
                        flashEl.classList.add('d-none');
                    }, 450);
                }, 3000);
            }

            const weightInputs = Array.from(document.querySelectorAll('.model-weight-input'));
            const statusSelects = Array.from(document.querySelectorAll('.model-status-select'));
            if (statusSelects.length === 0) return;

            const summaryBadge = document.getElementById('activeWeightSummary');
            const modelIds = Array.from(new Set(
                statusSelects.map((el) => String(el.dataset.modelId || '')).filter(Boolean)
            ));

            function isPhoneViewport() {
                return window.matchMedia('(max-width: 575.98px)').matches;
            }

            function toggleActiveViewportFields() {
                const activeRole = isPhoneViewport() ? 'phone' : 'table';
                document.querySelectorAll('[data-field-role]').forEach((el) => {
                    el.disabled = el.dataset.fieldRole !== activeRole;
                });
            }

            function syncByModelId(modelId, sourceEl) {
                const isWeight = sourceEl.classList.contains('model-weight-input');
                const selector = isWeight ? '.model-weight-input' : '.model-status-select';
                document.querySelectorAll(`${selector}[data-model-id="${modelId}"]`).forEach((peer) => {
                    if (peer !== sourceEl) {
                        peer.value = sourceEl.value;
                    }
                });
            }

            function getPrimaryStatus(modelId) {
                const preferredRole = isPhoneViewport() ? 'phone' : 'table';
                const el = document.querySelector(`.model-status-select[data-model-id="${modelId}"][data-field-role="${preferredRole}"]`)
                    || document.querySelector(`.model-status-select[data-model-id="${modelId}"]`);
                return el ? el.value : '0';
            }

            function getPrimaryWeightInput(modelId) {
                const preferredRole = isPhoneViewport() ? 'phone' : 'table';
                return document.querySelector(`.model-weight-input[data-model-id="${modelId}"][data-field-role="${preferredRole}"]`)
                    || document.querySelector(`.model-weight-input[data-model-id="${modelId}"]`);
            }

            function parseDecimalValue(rawStr) {
                const cleaned = String(rawStr || '').trim().replace(',', '.');
                const parsed = Number(cleaned);
                return Number.isFinite(parsed) ? parsed : 0;
            }

            function formatComma(num) {
                return Number(num).toFixed(4).replace('.', ',');
            }

            function updateActiveWeightSummary() {
                if (!summaryBadge) return;

                let activeSum = 0;
                modelIds.forEach((modelId) => {
                    if (getPrimaryStatus(modelId) === '1') {
                        const weightInput = getPrimaryWeightInput(modelId);
                        if (weightInput) {
                            activeSum += parseDecimalValue(weightInput.value);
                        }
                    }
                });

                const roundedSum = Number(activeSum.toFixed(4));
                summaryBadge.textContent = 'Total Bobot Aktif: ' + formatComma(roundedSum);

                summaryBadge.classList.remove(
                    'text-bg-light',
                    'text-bg-success',
                    'text-bg-warning',
                    'bg-opacity-10',
                    'text-success',
                    'text-dark',
                    'border-success',
                    'border-warning'
                );

                if (Math.abs(roundedSum - 1.0) <= 0.0005) {
                    summaryBadge.classList.add('bg-success', 'bg-opacity-10', 'text-success', 'border', 'border-success');
                } else {
                    summaryBadge.classList.add('bg-warning', 'bg-opacity-10', 'text-dark', 'border', 'border-warning');
                }
            }

            function setModelWeightValue(modelId, formattedVal) {
                document.querySelectorAll(`.model-weight-input[data-model-id="${modelId}"]`).forEach((inputEl) => {
                    inputEl.value = formattedVal;
                });
            }

            function distributeWeightsAutomatically() {
                const activeIds = [];
                const inactiveIds = [];

                modelIds.forEach((modelId) => {
                    if (getPrimaryStatus(modelId) === '1') {
                        activeIds.push(modelId);
                    } else {
                        inactiveIds.push(modelId);
                    }
                });

                inactiveIds.forEach((modelId) => {
                    setModelWeightValue(modelId, formatComma(0));
                });

                const activeCount = activeIds.length;
                if (activeCount === 0) {
                    updateActiveWeightSummary();
                    return;
                }

                if (activeCount === 3) {
                    const presetThree = [0.3333, 0.3333, 0.3334];
                    activeIds.forEach((modelId, idx) => {
                        setModelWeightValue(modelId, formatComma(presetThree[idx] ?? (1 / 3)));
                    });
                    updateActiveWeightSummary();
                    return;
                }

                const baseShare = Math.floor((10000 / activeCount)) / 10000;
                let assignedSum = 0;

                activeIds.forEach((modelId, idx) => {
                    let share = baseShare;
                    if (idx === activeCount - 1) {
                        share = Number((1 - assignedSum).toFixed(4));
                    } else {
                        assignedSum = Number((assignedSum + share).toFixed(4));
                    }
                    setModelWeightValue(modelId, formatComma(share));
                });

                updateActiveWeightSummary();
            }

            statusSelects.forEach((selectEl) => {
                selectEl.addEventListener('change', function () {
                    const modelId = String(this.dataset.modelId || '');
                    syncByModelId(modelId, this);
                    distributeWeightsAutomatically();
                });
            });

            weightInputs.forEach((inputEl) => {
                inputEl.addEventListener('input', function () {
                    const modelId = String(this.dataset.modelId || '');
                    syncByModelId(modelId, this);
                    updateActiveWeightSummary();
                });
            });

            window.addEventListener('resize', function () {
                toggleActiveViewportFields();
                updateActiveWeightSummary();
            });

            toggleActiveViewportFields();
            updateActiveWeightSummary();
        })();
    </script>
</body>

</html>