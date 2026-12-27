<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';

function redirectByRole(string $role): never
{
    if (strtolower($role) === 'admin') {
        header('Location: admin/dashboard.php');
        exit;
    }
    header('Location: user/dashboard.php');
    exit;
}

if (!empty($_SESSION['user_id']) && !empty($_SESSION['user_role'])) {
    redirectByRole((string) $_SESSION['user_role']);
}

$errorMsg = '';
$usernameInput = trim((string) ($_POST['username'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $passwordInput = (string) ($_POST['password'] ?? '');

    if ($usernameInput === '' || $passwordInput === '') {
        $errorMsg = 'Username dan kata sandi wajib diisi.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
        $stmt->execute([':username' => $usernameInput]);
        $user = $stmt->fetch();

        $storedHash = '';
        if (is_array($user)) {
            $storedHash = (string) ($user['password_hash'] ?? ($user['password'] ?? ''));
        }

        if (!$user || $storedHash === '' || !password_verify($passwordInput, $storedHash)) {
            $errorMsg = 'Username atau kata sandi salah.';
        } elseif (isset($user['is_active']) && (int) $user['is_active'] !== 1) {
            $errorMsg = 'Akun kamu sedang dinonaktifkan. Hubungi admin.';
        } else {
            $role = (string) ($user['role'] ?? 'user');
            $fullName = (string) ($user['name'] ?? ($user['full_name'] ?? $user['username']));

            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['user_name'] = $fullName;
            $_SESSION['user_username'] = (string) $user['username'];
            $_SESSION['user_role'] = $role;

            redirectByRole($role);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — AI vs Human Fanart Classifier</title>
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
                url('assets/img/bglogin.webp');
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
            <div class="col-sm-10 col-md-6 col-lg-4">
                <div class="auth-card">
                    <div class="text-center mb-4">
                        <div class="auth-logo-wrap">
                            <img src="assets/img/logo-klasifikasi-ai.svg" alt="Logo AI vs Human Classifier" width="44"
                                height="44">
                        </div>
                        <span
                            class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary px-3 py-1 fw-semibold mb-2">
                            ✦ Fanart Classifier
                        </span>
                        <h1 class="h4 fw-bold text-dark mb-1">Selamat Datang Kembali</h1>
                        <p class="small text-secondary mb-0">
                            Masuk untuk mengklasifikasi ilustrasi fanart 2D (Human vs AI)
                        </p>
                    </div>

                    <?php if ($errorMsg !== ''): ?>
                        <div class="alert alert-danger py-2 px-3 small rounded-3 mb-3" role="alert">
                            <?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" novalidate>
                        <div class="mb-3">
                            <label for="username" class="form-label small fw-semibold text-dark">Username</label>
                            <input type="text" id="username" name="username" class="form-control"
                                placeholder="Masukkan username kamu" required autofocus
                                value="<?= htmlspecialchars($usernameInput, ENT_QUOTES, 'UTF-8') ?>">
                        </div>

                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="password" class="form-label small fw-semibold text-dark mb-0">Kata
                                    Sandi</label>
                                <button type="button" id="togglePasswordBtn"
                                    class="btn btn-link btn-sm p-0 text-decoration-none text-secondary small">
                                    Tampilkan
                                </button>
                            </div>
                            <input type="password" id="password" name="password" class="form-control"
                                placeholder="Masukkan kata sandi" required>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 auth-submit-btn">
                            Masuk ke Akun
                        </button>
                    </form>

                    <hr class="my-4 opacity-50">

                    <div class="d-flex justify-content-between align-items-center small">
                        <a href="index.php" class="text-decoration-none text-secondary fw-medium">
                            &larr; Beranda
                        </a>
                        <span class="text-secondary">
                            Belum punya akun?
                            <a href="register.php" class="fw-semibold text-primary text-decoration-none">Daftar</a>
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
            if (!toggleBtn || !passwordInput) return;

            toggleBtn.addEventListener('click', function () {
                const isHidden = passwordInput.type === 'password';
                passwordInput.type = isHidden ? 'text' : 'password';
                toggleBtn.textContent = isHidden ? 'Sembunyikan' : 'Tampilkan';
            });
        })();
    </script>
</body>

</html>