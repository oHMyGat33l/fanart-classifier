<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
  session_start();
}

require_once __DIR__ . '/config/db.php';

if (!empty($_SESSION['user_id'])) {
  $dest = strtolower((string) ($_SESSION['user_role'] ?? 'user')) === 'admin'
    ? 'admin_dashboard.php'
    : 'user_dashboard.php';
  header('Location: ' . $dest);
  exit;
}

$errorMsg = '';
$successMsg = '';
$nameVal = trim((string) ($_POST['name'] ?? ''));
$usernameVal = trim((string) ($_POST['username'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $passwordVal = (string) ($_POST['password'] ?? '');
  $confirmVal = (string) ($_POST['password_confirm'] ?? '');

  if ($nameVal === '' || $usernameVal === '' || $passwordVal === '') {
    $errorMsg = 'Nama lengkap, username, dan kata sandi wajib diisi.';
  } elseif (!preg_match('/^[a-zA-Z0-9_]{3,32}$/', $usernameVal)) {
    $errorMsg = 'Username harus 3-32 karakter (huruf, angka, atau garis bawah).';
  } elseif (strlen($passwordVal) < 6) {
    $errorMsg = 'Kata sandi minimal 6 karakter.';
  } elseif ($passwordVal !== $confirmVal) {
    $errorMsg = 'Konfirmasi kata sandi tidak cocok.';
  } else {
    $checkStmt = $pdo->prepare('SELECT id FROM users WHERE username = :username LIMIT 1');
    $checkStmt->execute([':username' => $usernameVal]);

    if ($checkStmt->fetch()) {
      $errorMsg = 'Username sudah digunakan, silakan pilih yang lain.';
    } else {
      $hash = password_hash($passwordVal, PASSWORD_DEFAULT);
      $ins = $pdo->prepare(
        'INSERT INTO users (name, username, password, role, is_active)
         VALUES (:name, :username, :password, :role, :is_active)'
      );
      $ins->execute([
        ':name' => $nameVal,
        ':username' => $usernameVal,
        ':password' => $hash,
        ':role' => 'user',
        ':is_active' => 1,
      ]);

      $successMsg = 'Registrasi berhasil! Silakan masuk menggunakan akun baru kamu.';
      $nameVal = '';
      $usernameVal = '';
    }
  }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Daftar Akun — AI vs Human Fanart Classifier</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/user_sidebar.css">
  <style>
    body.auth-page {
      position: relative;
      min-height: 100vh;
      display: flex;
      align-items: center;
      background-image:
        linear-gradient(135deg, rgba(15, 23, 42, 0.42), rgba(15, 23, 42, 0.28)),
        url('assets/img/bgregis.webp');
      background-size: cover;
      background-position: center;
      background-repeat: no-repeat;
      background-attachment: fixed;
    }

    body.auth-page>.container {
      position: relative;
      z-index: 1;
    }

    .auth-card {
      background: rgba(255, 255, 255, 0.94);
      backdrop-filter: blur(12px);
      -webkit-backdrop-filter: blur(12px);
      border: 1px solid rgba(255, 255, 255, 0.45);
      border-radius: 20px;
      box-shadow: 0 24px 55px -15px rgba(15, 23, 42, 0.35);
      padding: 2rem;
    }

    .auth-logo-wrap {
      width: 64px;
      height: 64px;
      margin: 0 auto 0.9rem;
      border-radius: 16px;
      background: rgba(13, 110, 253, 0.09);
      border: 1px solid rgba(13, 110, 253, 0.16);
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .auth-card .form-control {
      padding: 0.65rem 0.85rem;
      border-radius: 10px;
      border-color: #dce2ec;
      background-color: rgba(255, 255, 255, 0.96);
    }

    .auth-card .form-control:focus {
      border-color: #0d6efd;
      box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.16);
      background-color: #ffffff;
    }

    .auth-submit-btn {
      padding: 0.7rem 1rem;
      border-radius: 10px;
      font-weight: 600;
      box-shadow: 0 8px 18px -6px rgba(13, 110, 253, 0.45);
    }
  </style>
</head>

<body class="auth-page">
  <div class="container py-4">
    <div class="row justify-content-center">
      <div class="col-sm-11 col-md-7 col-lg-5">
        <div class="auth-card">
          <div class="text-center mb-4">
            <div class="auth-logo-wrap">
              <img src="assets/img/logo-klasifikasi-ai.svg" alt="Logo AI vs Human Classifier" width="44" height="44">
            </div>
            <span class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary px-3 py-1 fw-semibold mb-2">
              ✦ Fanart Classifier
            </span>
            <h1 class="h4 fw-bold text-dark mb-1">Buat Akun Baru</h1>
            <p class="small text-secondary mb-0">
              Daftar untuk menyimpan riwayat analisis &amp; XAI
            </p>
          </div>

          <?php if ($errorMsg !== ''): ?>
            <div class="alert alert-danger py-2 px-3 small rounded-3 mb-3" role="alert">
              <?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?>
            </div>
          <?php endif; ?>

          <?php if ($successMsg !== ''): ?>
            <div class="alert alert-success py-2 px-3 small rounded-3 mb-3" role="alert">
              <?= htmlspecialchars($successMsg, ENT_QUOTES, 'UTF-8') ?>
              <div class="mt-2">
                <a href="login.php" class="btn btn-success btn-sm rounded-3 fw-semibold">Ke Halaman Masuk</a>
              </div>
            </div>
          <?php endif; ?>

          <form method="post" novalidate>
            <div class="mb-3">
              <label for="name" class="form-label small fw-semibold text-dark">Nama Lengkap</label>
              <input type="text" id="name" name="name" class="form-control" placeholder="Contoh: Raka Pratama" required
                autofocus value="<?= htmlspecialchars($nameVal, ENT_QUOTES, 'UTF-8') ?>">
            </div>

            <div class="mb-3">
              <label for="username" class="form-label small fw-semibold text-dark">Username</label>
              <input type="text" id="username" name="username" class="form-control"
                placeholder="3-32 karakter (huruf, angka, _)" required
                value="<?= htmlspecialchars($usernameVal, ENT_QUOTES, 'UTF-8') ?>">
            </div>

            <div class="row g-3 mb-4">
              <div class="col-sm-6">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <label for="password" class="form-label small fw-semibold text-dark mb-0">Kata Sandi</label>
                  <button type="button" id="togglePasswordBtn"
                    class="btn btn-link btn-sm p-0 text-decoration-none text-secondary small">
                    Lihat
                  </button>
                </div>
                <input type="password" id="password" name="password" class="form-control" placeholder="Min. 6 karakter"
                  required>
              </div>

              <div class="col-sm-6">
                <label for="password_confirm" class="form-label small fw-semibold text-dark mb-1">Konfirmasi
                  Sandi</label>
                <input type="password" id="password_confirm" name="password_confirm" class="form-control"
                  placeholder="Ulangi sandi" required>
              </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 auth-submit-btn">
              Daftar Akun
            </button>
          </form>

          <hr class="my-4 opacity-50">

          <div class="d-flex justify-content-between align-items-center small">
            <a href="index.php" class="text-decoration-none text-secondary fw-medium">
              &larr; Beranda
            </a>
            <span class="text-secondary">
              Sudah punya akun?
              <a href="login.php" class="fw-semibold text-primary text-decoration-none">Masuk</a>
            </span>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    (function () {
      const toggleBtn = document.getElementById('togglePasswordBtn');
      const passwordInput = document.getElementById('password');
      const confirmInput = document.getElementById('password_confirm');
      if (!toggleBtn || !passwordInput) return;

      toggleBtn.addEventListener('click', function () {
        const isHidden = passwordInput.type === 'password';
        const nextType = isHidden ? 'text' : 'password';
        passwordInput.type = nextType;
        if (confirmInput) {
          confirmInput.type = nextType;
        }
        toggleBtn.textContent = isHidden ? 'Sembunyikan' : 'Lihat';
      });
    })();
  </script>
</body>

</html>