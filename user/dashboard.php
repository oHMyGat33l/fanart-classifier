<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$displayName = (string) ($_SESSION['user_name'] ?? 'User');
$displayUser = (string) ($_SESSION['user_username'] ?? 'user');
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Beranda User — AI vs Human Classifier</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/user_sidebar.css">
  <style>
    .dash-hero-title {
      letter-spacing: -0.02em;
    }

    .dash-dropzone {
      position: relative;
      background:
        radial-gradient(circle at 50% 0%, rgba(13, 110, 253, 0.06), transparent 60%),
        #ffffff;
      border: 2px dashed #cbd5e1;
      border-radius: 20px;
      padding: 2.5rem 1.5rem;
      text-align: center;
      cursor: pointer;
      transition: border-color 0.2s ease, background-color 0.2s ease, transform 0.2s ease, box-shadow 0.2s ease;
      box-shadow: 0 10px 28px -18px rgba(15, 23, 42, 0.22);
    }

    .dash-dropzone:hover,
    .dash-dropzone.is-dragover,
    .dash-dropzone.dragover {
      border-color: #0d6efd;
      background-color: #f8fbff;
      transform: translateY(-2px);
      box-shadow: 0 18px 34px -18px rgba(13, 110, 253, 0.35);
    }

    .dash-upload-icon {
      width: 56px;
      height: 56px;
      border-radius: 16px;
      background: linear-gradient(135deg, rgba(13, 110, 253, 0.14), rgba(99, 102, 241, 0.14));
      color: #0d6efd;
      border: 1px solid rgba(13, 110, 253, 0.2);
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.4rem;
      font-weight: 700;
    }

    .dash-panel {
      background: #ffffff;
      border: 1px solid rgba(15, 23, 42, 0.08);
      border-radius: 20px;
      padding: 1.5rem;
      box-shadow: 0 12px 30px -20px rgba(15, 23, 42, 0.2);
    }

    .dash-step-card {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 1.15rem 1rem;
      transition: transform 0.2s ease, border-color 0.2s ease, background-color 0.2s ease;
    }

    .dash-step-card:hover {
      background: #ffffff;
      border-color: rgba(13, 110, 253, 0.35);
      transform: translateY(-2px);
    }

    .dash-step-num {
      width: 28px;
      height: 28px;
      border-radius: 999px;
      background: rgba(13, 110, 253, 0.12);
      color: #0d6efd;
      font-size: 0.78rem;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 0.6rem;
    }
  </style>
</head>

<body>
  <div class="user-shell">
    <?php renderUserSidebar('beranda'); ?>

    <main class="user-main">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-4 border-bottom">
        <div>
          <span class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary px-3 py-1.5 fw-semibold">
            ✦ Beranda Klasifikasi
          </span>
        </div>
        <div class="d-flex align-items-center gap-2">
          <div class="bg-white border rounded-pill px-3 py-1 small shadow-sm">
            <span class="fw-semibold text-dark"><?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="text-secondary">@<?= htmlspecialchars($displayUser, ENT_QUOTES, 'UTF-8') ?></span>
          </div>
        </div>
      </div>

      <div class="text-center mx-auto mb-4" style="max-width: 720px;">
        <h1 class="h2 fw-bolder text-dark mb-2 dash-hero-title">
          Klasifikasi Gambar: Buatan Manusia atau <span class="text-primary">Buatan AI</span>
        </h1>
        <p class="text-secondary small mb-0">
          Unggah gambar ilustrasi digital (fanart) untuk diklasifikasikan menggunakan ResNet-50, EfficientNet-B3, dan
          Vision Transformer (ViT-B/16).
        </p>
      </div>

      <div class="wire-dropzone dash-dropzone mb-4" id="userDropZone">
        <input type="file" id="userImageInput" accept=".jpg,.jpeg,.png,image/jpeg,image/png" hidden>
        <div class="upload-badge-icon dash-upload-icon mx-auto mb-3">↑</div>
        <p class="fw-bold fs-5 text-dark mb-1">Klik atau seret gambar ke sini</p>
        <p class="small text-secondary mb-3">Format: JPG, PNG (Max. 10MB) • Otomatis terklasifikasi</p>
        <button type="button" id="btnUserChoose" class="btn btn-primary fw-semibold px-4 py-2 rounded-3 shadow-sm">
          Pilih Gambar
        </button>
        <p id="userFileInfo" class="small fw-medium text-dark mt-3 mb-0"></p>

        <div id="userProcessing"
          class="alert alert-primary d-none align-items-center justify-content-center gap-2 mt-3 mb-0 py-2 px-3 small fw-semibold rounded-3"
          role="status">
          <div class="spinner-border spinner-border-sm text-primary" aria-hidden="true"></div>
          <span id="userProcessingText">Sedang menganalisis gambar...</span>
        </div>

        <div id="userAlert" class="alert alert-danger d-none mt-3 mb-0 py-2 px-3 small fw-medium rounded-3"
          role="alert"></div>
      </div>

      <div class="wire-panel dash-panel">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <h2 class="h6 fw-bold text-dark mb-0">Arsitektur Sistem</h2>
          <span class="badge rounded-pill text-bg-light border text-secondary fw-medium px-3 py-1">
            Ensemble + XAI
          </span>
        </div>

        <div class="row g-3 text-center">
          <div class="col-md-4">
            <div class="arch-step-card dash-step-card h-100">
              <div class="dash-step-num">1</div>
              <div class="fw-bold small text-dark mb-1">Input (Citra)</div>
              <div class="small text-secondary">Fanart 2D (JPG/PNG)</div>
            </div>
          </div>
          <div class="col-md-4">
            <div class="arch-step-card dash-step-card h-100">
              <div class="dash-step-num">2</div>
              <div class="fw-bold small text-dark mb-1">Proses (Model)</div>
              <div class="small text-secondary">ResNet-50, EfficientNet-B3, ViT-B/16</div>
            </div>
          </div>
          <div class="col-md-4">
            <div class="arch-step-card dash-step-card h-100">
              <div class="dash-step-num">3</div>
              <div class="fw-bold small text-dark mb-1">Output (Hasil)</div>
              <div class="small text-secondary">Klasifikasi + Confidence + Grad-CAM Visualisasi</div>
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