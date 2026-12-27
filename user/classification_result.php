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

$displayName = (string) ($_SESSION['user_name'] ?? 'User');
$displayUser = (string) ($_SESSION['user_username'] ?? 'user');
$userId = (int) ($_SESSION['user_id'] ?? 0);
$userRole = strtolower(trim((string) ($_SESSION['user_role'] ?? 'user')));
$isAdmin = ($userRole === 'admin');
$cid = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$fromParam = (string) ($_GET['from'] ?? '');
$fromAdmin = ($fromParam === 'admin');
$fromHistory = ($fromParam === 'history');

if ($fromAdmin) {
  $backUrl = '../admin/classifications.php';
  $activeMenu = 'riwayat';
} elseif ($fromHistory) {
  $backUrl = 'history.php';
  $activeMenu = 'riwayat';
} else {
  $backUrl = 'dashboard.php';
  $activeMenu = 'beranda';
}

if ($userId <= 0) {
  header('Location: ../login.php');
  exit;
}

$record = null;
$details = [];

if ($cid && $cid > 0) {
  if ($isAdmin) {
    $stmt = $pdo->prepare(
      'SELECT id, user_id, image_path, predicted_label, confidence_human, confidence_ai, xai_path, user_feedback, created_at
             FROM classifications
             WHERE id = :id
             LIMIT 1'
    );
    $stmt->execute([':id' => $cid]);
  } else {
    $stmt = $pdo->prepare(
      'SELECT id, user_id, image_path, predicted_label, confidence_human, confidence_ai, xai_path, user_feedback, created_at
             FROM classifications
             WHERE id = :id AND user_id = :user_id
             LIMIT 1'
    );
    $stmt->execute([':id' => $cid, ':user_id' => $userId]);
  }
  $record = $stmt->fetch() ?: null;

  if ($record) {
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
    $details = $dStmt->fetchAll();
  }
}

if (!$record) {
  header('Location: ' . $backUrl);
  exit;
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

$isHuman = strtolower((string) $record['predicted_label']) === 'human';
$labelText = $isHuman ? 'Buatan Manusia' : 'Buatan AI';
$confHuman = normalizeProbValue((float) $record['confidence_human']);
$confAi = normalizeProbValue((float) $record['confidence_ai']);
$mainConf = $isHuman ? $confHuman : $confAi;

$imgPath = ltrim(str_replace(['/', '\\'], '/', (string) $record['image_path']), '/');
$xaiPath = ltrim(str_replace(['/', '\\'], '/', (string) ($record['xai_path'] ?? '')), '/');
$imgUrl = toWebAssetUrl($imgPath);
$feedback = (string) ($record['user_feedback'] ?? '');
$canFeedback = ((int) $record['user_id'] === $userId);

$recordedCodes = array_values(array_unique(array_filter(array_map(
  static fn(array $d): string => strtolower(trim((string) ($d['model_code'] ?? ''))),
  $details
))));

$hasRecordedCodes = !empty($recordedCodes);
$showResnet = !$hasRecordedCodes || in_array('resnet50', $recordedCodes, true);
$showEffnet = !$hasRecordedCodes || in_array('efficientnet_b3', $recordedCodes, true);
$showVit = !$hasRecordedCodes || in_array('vit_b16', $recordedCodes, true);

$imgResnet = resolveXaiImage($xaiPath, $imgPath, ['resnet50_gradcam.png', 'resnet50.png', 'gradcam_resnet50.png']);
$imgEffnet = resolveXaiImage($xaiPath, $imgPath, ['efficientnet_b3_gradcam.png', 'efficientnet_b3.png', 'gradcam_efficientnet_b3.png']);
$imgVit = resolveXaiImage($xaiPath, $imgPath, ['vit_b16_rollout.png', 'vit_b16.png', 'rollout_vit_b16.png']);

$xaiAbsDir = $xaiPath !== ''
  ? dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $xaiPath)
  : '';
$hasCustomXai = ($xaiPath !== '' && (is_dir($xaiAbsDir) || is_file($xaiAbsDir)));
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Hasil Klasifikasi — AI vs Human Classifier</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/user_sidebar.css">
  <style>
    .result-panel {
      background: #ffffff;
      border: 1px solid rgba(15, 23, 42, 0.08);
      border-radius: 20px;
      padding: 1.4rem;
      box-shadow: 0 12px 30px -20px rgba(15, 23, 42, 0.2);
    }

    .input-preview-box {
      background: radial-gradient(circle at 50% 0%, rgba(13, 110, 253, 0.06), transparent 65%), #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 1.25rem;
    }

    .input-preview-box img {
      box-shadow: 0 12px 24px -14px rgba(15, 23, 42, 0.28);
    }

    .verdict-box {
      border-radius: 16px;
      padding: 1.05rem 1.2rem;
      border: 1px solid transparent;
    }

    .verdict-box.is-human {
      background: rgba(25, 135, 84, 0.08);
      border-color: rgba(25, 135, 84, 0.22);
    }

    .verdict-box.is-ai {
      background: rgba(13, 110, 253, 0.08);
      border-color: rgba(13, 110, 253, 0.22);
    }

    .model-breakdown-box {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 1rem 1.15rem;
    }

    .model-score-bar {
      height: 5px;
      background-color: #e2e8f0;
      border-radius: 999px;
      overflow: hidden;
      margin-top: 0.35rem;
    }

    .model-score-fill {
      height: 100%;
      border-radius: 999px;
    }

    .feedback-box {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 0.95rem 1.15rem;
    }

    .xai-tile {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 0.85rem;
      height: 100%;
      transition: transform 0.2s ease, border-color 0.2s ease, background-color 0.2s ease;
    }

    .xai-tile:hover {
      background: #ffffff;
      border-color: rgba(13, 110, 253, 0.3);
      transform: translateY(-2px);
    }

    .xai-img-wrap {
      aspect-ratio: 1 / 1;
      border-radius: 12px;
      overflow: hidden;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .xai-img-wrap img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .xai-legend-bar {
      width: 16px;
      height: 120px;
      border-radius: 999px;
      background: linear-gradient(180deg, #dc2626 0%, #f59e0b 35%, #22c55e 70%, #2563eb 100%);
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.12);
      flex-shrink: 0;
    }
  </style>
</head>

<body>
  <div class="user-shell">
    <?php
    if ($isAdmin && function_exists('renderAdminSidebar')) {
      renderAdminSidebar('riwayat');
    } else {
      renderUserSidebar($activeMenu);
    }
    ?>

    <main class="user-main">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-4 border-bottom">
        <div>
          <span class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary px-3 py-1.5 fw-semibold">
            ✦ <?= ($fromHistory || $fromAdmin) ? 'Detail Riwayat Klasifikasi' : 'Hasil Klasifikasi' ?>
          </span>
        </div>
        <div class="d-flex align-items-center gap-2">
          <div class="bg-white border rounded-pill px-3 py-1 small shadow-sm">
            <span class="fw-semibold text-dark"><?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="text-secondary">@<?= htmlspecialchars($displayUser, ENT_QUOTES, 'UTF-8') ?></span>
          </div>
        </div>
      </div>

      <div class="mb-3">
        <a href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>"
          class="btn btn-outline-secondary btn-sm rounded-3 fw-semibold px-3 py-1.5 shadow-2xs">
          &lt; Kembali
        </a>
      </div>

      <div class="mb-4">
        <h1 class="h3 fw-bold text-dark mb-1">
          <?= ($fromHistory || $fromAdmin) ? 'Detail Hasil Klasifikasi' : 'Hasil Klasifikasi' ?>
        </h1>
        <p class="small text-secondary mb-0">Hasil prediksi dan interpretasi model</p>
      </div>

      <div class="row g-4 mb-4">
        <div class="col-lg-5">
          <div class="wire-panel result-panel h-100 d-flex flex-column">
            <h2 class="h6 fw-bold text-dark mb-3">Gambar Masukan</h2>
            <div class="input-preview-box text-center my-auto">
              <?php if ($imgUrl !== ''): ?>
                <img src="<?= htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Preview Gambar Ilustrasi Fanart 2D"
                  class="img-fluid rounded-3" style="max-height: 290px; object-fit: contain;"
                  onerror="this.style.display='none'; var fb=this.nextElementSibling; if(fb){fb.classList.remove('d-none');}">
                <div class="small text-secondary py-4 d-none">Gambar masukan tidak dapat dimuat</div>
              <?php else: ?>
                <div class="small text-secondary py-4">Gambar masukan tidak tersedia</div>
              <?php endif; ?>
              <div class="small text-secondary mt-3">Preview Gambar Ilustrasi Fanart 2D</div>
            </div>
          </div>
        </div>

        <div class="col-lg-7">
          <div class="wire-panel result-panel h-100 d-flex flex-column justify-content-between gap-3">
            <div>
              <h2 class="h6 fw-bold text-dark mb-3">Hasil Akhir (Voting Model)</h2>

              <div class="verdict-box <?= $isHuman ? 'is-human' : 'is-ai' ?> mb-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                  <div class="fw-bold fs-5 text-dark">
                    <?= htmlspecialchars($labelText, ENT_QUOTES, 'UTF-8') ?> (<?= $isHuman ? 'HUMAN' : 'AI' ?>)
                  </div>
                  <span class="badge rounded-pill <?= $isHuman ? 'text-bg-success' : 'text-bg-primary' ?> px-3 py-1.5">
                    <?= number_format($mainConf * 100, 2) ?>%
                  </span>
                </div>
                <div class="small fw-semibold <?= $isHuman ? 'text-success' : 'text-primary' ?>">
                  Skor Confidence: <?= number_format($mainConf * 100, 2) ?>%
                  <span class="text-secondary fw-normal ms-1">
                    (Human: <?= number_format($confHuman * 100, 2) ?>% • AI: <?= number_format($confAi * 100, 2) ?>%)
                  </span>
                </div>
              </div>

              <div class="model-breakdown-box">
                <div class="fw-bold small text-dark mb-2">Ringkasan Prediksi Model</div>
                <?php if (empty($details)): ?>
                  <div class="small text-secondary">Belum ada rincian per model tersimpan untuk data ini.</div>
                <?php else: ?>
                  <div class="d-flex flex-column gap-2">
                    <?php foreach ($details as $d): ?>
                      <?php
                      $dHuman = strtolower((string) $d['predicted_label']) === 'human';
                      $dScore = $dHuman
                        ? normalizeProbValue((float) $d['prob_human'])
                        : normalizeProbValue((float) $d['prob_ai']);
                      $dPct = number_format($dScore * 100, 2);
                      $arch = trim((string) ($d['model_architecture'] ?? ''));
                      ?>
                      <div class="bg-white rounded-3 px-3 py-2 small">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                          <div class="min-w-0">
                            <strong
                              class="text-dark"><?= htmlspecialchars((string) $d['model_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                            <?php if ($arch !== ''): ?>
                              <span class="text-secondary">(<?= htmlspecialchars($arch, ENT_QUOTES, 'UTF-8') ?>)</span>
                            <?php endif; ?>
                          </div>
                          <div class="d-flex align-items-center gap-2 flex-shrink-0">
                            <span class="fw-bold text-dark"><?= $dPct ?>%</span>
                            <span
                              class="badge rounded-pill <?= $dHuman ? 'bg-success text-success border-success-subtle' : 'bg-primary text-primary border-primary-subtle' ?> bg-opacity-10 border px-2 py-0.5"
                              style="font-size: 0.7rem;">
                              <?= $dHuman ? 'HUMAN' : 'AI' ?>
                            </span>
                          </div>
                        </div>
                        <div class="model-score-bar" aria-hidden="true">
                          <div class="model-score-fill <?= $dHuman ? 'bg-success' : 'bg-primary' ?>"
                            style="width: <?= number_format(max(0, min(100, $dScore * 100)), 2, '.', '') ?>%;"></div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <div class="feedback-box">
              <?php if ($canFeedback): ?>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                  <span class="small fw-semibold text-dark">Umpan Balik Prediksi:</span>
                  <div class="d-flex flex-wrap gap-2">
                    <button type="button"
                      class="btn btn-sm rounded-3 fw-medium px-3 btn-feedback-action <?= $feedback === 'Correct' ? 'btn-success' : 'btn-outline-success' ?>"
                      data-id="<?= (int) $record['id'] ?>" data-feedback="Correct">
                      Sesuai (Correct)
                    </button>
                    <button type="button"
                      class="btn btn-sm rounded-3 fw-medium px-3 btn-feedback-action <?= $feedback === 'Incorrect' ? 'btn-danger' : 'btn-outline-danger' ?>"
                      data-id="<?= (int) $record['id'] ?>" data-feedback="Incorrect">
                      Tidak Sesuai (Incorrect)
                    </button>
                  </div>
                </div>
                <div id="feedbackStatus" class="small text-secondary mt-2">
                  <?= $feedback !== '' ? 'Status tersimpan: ' . htmlspecialchars($feedback, ENT_QUOTES, 'UTF-8') : 'Belum ada umpan balik tersimpan' ?>
                </div>
              <?php else: ?>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                  <span class="small fw-semibold text-dark">Umpan Balik Pengguna:</span>
                  <div>
                    <?php if ($feedback === 'Correct'): ?>
                      <span
                        class="badge rounded-pill bg-success bg-opacity-10 text-success border border-success-subtle px-3 py-1">
                        Sesuai (Correct)
                      </span>
                    <?php elseif ($feedback === 'Incorrect'): ?>
                      <span
                        class="badge rounded-pill bg-danger bg-opacity-10 text-danger border border-danger-subtle px-3 py-1">
                        Tidak Sesuai (Incorrect)
                      </span>
                    <?php else: ?>
                      <span class="badge rounded-pill bg-secondary bg-opacity-10 text-secondary border px-3 py-1">
                        Belum ada
                      </span>
                    <?php endif; ?>
                  </div>
                </div>
                <div id="feedbackStatus" class="small text-secondary mt-2">
                  Mode pemantauan: umpan balik hanya dapat diubah oleh pemilik data.
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

      <div class="wire-panel result-panel">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <h2 class="h6 fw-bold text-dark mb-0">Visualisasi Area Penting (Grad-CAM &amp; Attention Rollout)</h2>
          <?php if (!$hasCustomXai): ?>
            <span class="badge rounded-pill text-bg-light border text-secondary px-3 py-1.5 fw-medium">
              Menampilkan citra masukan (file XAI belum tersimpan)
            </span>
          <?php endif; ?>
        </div>
        <div class="row g-3">
          <?php if ($showResnet): ?>
            <div class="col-6 col-lg-3">
              <div class="xai-tile">
                <div class="xai-img-wrap">
                  <img src="<?= htmlspecialchars($imgResnet, ENT_QUOTES, 'UTF-8') ?>" alt="Heatmap ResNet-50"
                    data-fallback="<?= htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8') ?>"
                    onerror="if(this.dataset.fallback && this.src.indexOf(this.dataset.fallback)===-1){this.src=this.dataset.fallback;this.dataset.isFallback='1';}else{this.style.display='none';}">
                </div>
                <div class="fw-bold small text-dark mt-2">Heatmap ResNet-50</div>
              </div>
            </div>
          <?php endif; ?>

          <?php if ($showEffnet): ?>
            <div class="col-6 col-lg-3">
              <div class="xai-tile">
                <div class="xai-img-wrap">
                  <img src="<?= htmlspecialchars($imgEffnet, ENT_QUOTES, 'UTF-8') ?>" alt="Heatmap EfficientNet-B3"
                    data-fallback="<?= htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8') ?>"
                    onerror="if(this.dataset.fallback && this.src.indexOf(this.dataset.fallback)===-1){this.src=this.dataset.fallback;this.dataset.isFallback='1';}else{this.style.display='none';}">
                </div>
                <div class="fw-bold small text-dark mt-2">Heatmap EfficientNet-B3</div>
              </div>
            </div>
          <?php endif; ?>

          <?php if ($showVit): ?>
            <div class="col-6 col-lg-3">
              <div class="xai-tile">
                <div class="xai-img-wrap">
                  <img src="<?= htmlspecialchars($imgVit, ENT_QUOTES, 'UTF-8') ?>" alt="Heatmap ViT-B/16"
                    data-fallback="<?= htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8') ?>"
                    onerror="if(this.dataset.fallback && this.src.indexOf(this.dataset.fallback)===-1){this.src=this.dataset.fallback;this.dataset.isFallback='1';}else{this.style.display='none';}">
                </div>
                <div class="fw-bold small text-dark mt-2">Heatmap ViT-B/16</div>
              </div>
            </div>
          <?php endif; ?>

          <div class="col-6 col-lg-3">
            <div class="xai-tile d-flex flex-column justify-content-between">
              <div class="fw-bold small text-dark mb-2">Keterangan</div>
              <div class="d-flex align-items-center justify-content-center gap-3 my-auto py-1">
                <div class="xai-legend-bar" aria-hidden="true"></div>
                <div class="d-flex flex-column justify-content-between text-start small" style="height: 120px;">
                  <span class="fw-semibold text-dark">Penting</span>
                  <span class="fw-semibold text-dark">Kurang Penting</span>
                </div>
              </div>
              <div class="text-secondary mt-2" style="font-size: 11.5px;">Skala aktivasi heatmap</div>
            </div>
          </div>
        </div>
      </div>
    </main>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="../assets/js/user_app.js"></script>
</body>

</html>