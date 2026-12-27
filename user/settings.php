<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

$userId = (int) $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT name, username, role FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $userId]);
$profile = $stmt->fetch() ?: [
    'name' => (string) ($_SESSION['user_name'] ?? ''),
    'username' => (string) ($_SESSION['user_username'] ?? ''),
    'role' => (string) ($_SESSION['user_role'] ?? 'user'),
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Akun — AI vs Human Classifier</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/user_sidebar.css">
    <style>
        .settings-panel {
            background: #ffffff;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 20px;
            padding: 1.5rem;
            box-shadow: 0 12px 30px -20px rgba(15, 23, 42, 0.2);
        }

        .settings-panel .form-control {
            padding: 0.62rem 0.85rem;
            border-radius: 10px;
            border-color: #dce2ec;
        }

        .settings-panel .form-control:focus {
            border-color: #0d6efd;
            box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.14);
        }

        .settings-section-title {
            letter-spacing: -0.01em;
        }
    </style>
</head>

<body>
    <div class="user-shell">
        <?php renderUserSidebar('pengaturan'); ?>

        <main class="user-main">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-4 border-bottom">
                <div>
                    <span class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary px-3 py-1.5 fw-semibold">
                        ✦ Pengaturan Akun
                    </span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-white border rounded-pill px-3 py-1 small shadow-sm">
                        <span
                            class="fw-semibold text-dark"><?= htmlspecialchars((string) $profile['name'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span
                            class="text-secondary">@<?= htmlspecialchars((string) $profile['username'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
                <div>
                    <h1 class="h3 fw-bold text-dark mb-1">Pengaturan Akun</h1>
                    <p class="small text-secondary mb-0">Kelola informasi profil dan ubah kata sandi akun</p>
                </div>
                <span class="badge rounded-pill text-bg-light border text-secondary px-3 py-1.5 fw-medium">
                    Peran: <?= htmlspecialchars(ucfirst((string) $profile['role']), ENT_QUOTES, 'UTF-8') ?> Terdaftar
                </span>
            </div>

            <div id="settingsAlert" class="alert mb-4 py-2 px-3 small rounded-3" role="alert" hidden></div>

            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="wire-panel settings-panel mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h2 class="h6 fw-bold text-dark mb-0 settings-section-title">Informasi Profil</h2>
                            <span class="small text-secondary">Identitas</span>
                        </div>
                        <form id="profileForm">
                            <input type="hidden" name="action" value="update_profile">
                            <div class="mb-3">
                                <label for="profName" class="form-label small fw-semibold text-dark">Nama
                                    Lengkap</label>
                                <input type="text" class="form-control" id="profName" name="name"
                                    placeholder="Masukkan nama lengkap"
                                    value="<?= htmlspecialchars((string) $profile['name'], ENT_QUOTES, 'UTF-8') ?>"
                                    required>
                            </div>
                            <div class="mb-4">
                                <label for="profUsername"
                                    class="form-label small fw-semibold text-dark">Username</label>
                                <input type="text" class="form-control" id="profUsername" name="username"
                                    placeholder="Masukkan username"
                                    value="<?= htmlspecialchars((string) $profile['username'], ENT_QUOTES, 'UTF-8') ?>"
                                    required>
                            </div>
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-1">
                                <button type="submit"
                                    class="btn btn-primary btn-sm fw-semibold px-4 py-2 rounded-3 shadow-sm">
                                    Simpan Profil
                                </button>
                                <span class="small text-secondary">
                                    Status: <strong
                                        class="text-dark fw-semibold"><?= htmlspecialchars(ucfirst((string) $profile['role']), ENT_QUOTES, 'UTF-8') ?></strong>
                                </span>
                            </div>
                        </form>
                    </div>

                    <div class="wire-panel settings-panel">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h2 class="h6 fw-bold text-dark mb-0 settings-section-title">Sesi &amp; Data Akun</h2>
                            <span class="small text-secondary">Keamanan</span>
                        </div>
                        <div class="d-grid gap-2">
                            <button type="button" id="btnDeleteAllHistory"
                                class="btn btn-outline-danger btn-sm fw-semibold py-2 rounded-3">
                                Hapus Seluruh Riwayat Klasifikasi
                            </button>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="wire-panel settings-panel">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h2 class="h6 fw-bold text-dark mb-0 settings-section-title">Ganti Password</h2>
                            <span class="small text-secondary">Kredensial</span>
                        </div>
                        <form id="passwordForm">
                            <input type="hidden" name="action" value="change_password">
                            <div class="mb-3">
                                <label for="curPass" class="form-label small fw-semibold text-dark">Password Saat
                                    Ini</label>
                                <input type="password" class="form-control" id="curPass" name="current_password"
                                    placeholder="Masukkan password saat ini" required>
                            </div>
                            <div class="mb-3">
                                <label for="newPass" class="form-label small fw-semibold text-dark">Password
                                    Baru</label>
                                <input type="password" class="form-control" id="newPass" name="new_password"
                                    placeholder="Buat password baru" required>
                            </div>
                            <div class="mb-4">
                                <label for="confPass" class="form-label small fw-semibold text-dark">Konfirmasi Password
                                    Baru</label>
                                <input type="password" class="form-control" id="confPass" name="confirm_password"
                                    placeholder="Ulangi password baru" required>
                            </div>
                            <button type="submit"
                                class="btn btn-primary btn-sm fw-semibold px-4 py-2 rounded-3 shadow-sm">
                                Perbarui Password
                            </button>
                            <div class="small text-secondary mt-3">
                                Minimal 8 karakter kombinasi huruf &amp; angka
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/user_app.js"></script>
</body>

</html>