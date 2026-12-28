<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = (string) $_SESSION['csrf_token'];

$userId = (int) ($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');

    if ($userId <= 0) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'message' => 'Sesi tidak valid. Silakan login ulang.']);
        exit;
    }

    $postedCsrf = (string) ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals($csrfToken, $postedCsrf)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Token keamanan tidak valid. Silakan muat ulang halaman.']);
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'update_profile') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));

            if ($name === '' || $username === '') {
                http_response_code(422);
                echo json_encode(['ok' => false, 'message' => 'Nama lengkap dan username wajib diisi.']);
                exit;
            }

            if (!preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $username)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'message' => 'Username hanya boleh berisi huruf, angka, titik, strip, atau underscore (3-40 karakter).']);
                exit;
            }

            $chk = $pdo->prepare('SELECT id FROM users WHERE username = :username AND id != :id LIMIT 1');
            $chk->execute([
                ':username' => $username,
                ':id' => $userId,
            ]);
            if ($chk->fetch()) {
                http_response_code(409);
                echo json_encode(['ok' => false, 'message' => 'Username sudah digunakan akun lain.']);
                exit;
            }

            $upd = $pdo->prepare('UPDATE users SET name = :name, username = :username WHERE id = :id');
            $upd->execute([
                ':name' => $name,
                ':username' => $username,
                ':id' => $userId,
            ]);

            $_SESSION['user_name'] = $name;
            $_SESSION['user_username'] = $username;

            echo json_encode([
                'ok' => true,
                'message' => 'Profil berhasil diperbarui.',
                'profile' => [
                    'name' => $name,
                    'username' => $username,
                ],
            ]);
            exit;
        }

        if ($action === 'change_password') {
            $currentPassword = (string) ($_POST['current_password'] ?? '');
            $newPassword = (string) ($_POST['new_password'] ?? '');
            $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

            if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
                http_response_code(422);
                echo json_encode(['ok' => false, 'message' => 'Semua kolom password wajib diisi.']);
                exit;
            }

            if ($newPassword !== $confirmPassword) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'message' => 'Konfirmasi password baru tidak cocok.']);
                exit;
            }

            if (strlen($newPassword) < 8 || !preg_match('/[A-Za-z]/', $newPassword) || !preg_match('/\d/', $newPassword)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'message' => 'Password baru minimal 8 karakter kombinasi huruf dan angka.']);
                exit;
            }

            $colsStmt = $pdo->query('SHOW COLUMNS FROM users');
            $columns = array_column($colsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
            $passCol = in_array('password_hash', $columns, true)
                ? 'password_hash'
                : (in_array('password', $columns, true) ? 'password' : null);

            if ($passCol === null) {
                http_response_code(500);
                echo json_encode(['ok' => false, 'message' => 'Kolom password pada tabel users tidak ditemukan.']);
                exit;
            }

            $stmtPass = $pdo->prepare("SELECT {$passCol} AS pass_hash FROM users WHERE id = :id LIMIT 1");
            $stmtPass->execute([':id' => $userId]);
            $rowPass = $stmtPass->fetch(PDO::FETCH_ASSOC);

            $hash = (string) ($rowPass['pass_hash'] ?? '');
            if ($hash === '' || !password_verify($currentPassword, $hash)) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'message' => 'Password saat ini tidak sesuai.']);
                exit;
            }

            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $updPass = $pdo->prepare("UPDATE users SET {$passCol} = :hash WHERE id = :id");
            $updPass->execute([
                ':hash' => $newHash,
                ':id' => $userId,
            ]);

            echo json_encode(['ok' => true, 'message' => 'Password berhasil diperbarui.']);
            exit;
        }

        if ($action === 'delete_all_history') {
            $del = $pdo->prepare('DELETE FROM classifications WHERE user_id = :id');
            $del->execute([':id' => $userId]);

            echo json_encode([
                'ok' => true,
                'message' => 'Seluruh riwayat klasifikasi berhasil dihapus.',
                'deleted_count' => $del->rowCount(),
            ]);
            exit;
        }

        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Aksi tidak dikenali.']);
        exit;
    } catch (Throwable $e) {
        error_log('[settings.php] ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Terjadi kesalahan saat memproses permintaan.']);
        exit;
    }
}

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
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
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
                        <span id="headerName"
                            class="fw-semibold text-dark"><?= htmlspecialchars((string) $profile['name'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span id="headerUsername"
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
                        <form id="profileForm" method="post" action="settings.php">
                            <input type="hidden" name="csrf_token"
                                value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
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
                        <form id="passwordForm" method="post" action="settings.php">
                            <input type="hidden" name="csrf_token"
                                value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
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
    <script>
        (function () {
            const alertBox = document.getElementById('settingsAlert');
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            function showAlert(type, message) {
                if (!alertBox) return;
                alertBox.className = `alert alert-${type} mb-4 py-2 px-3 small rounded-3`;
                alertBox.textContent = message;
                alertBox.hidden = false;
            }

            async function postForm(formData) {
                const res = await fetch('settings.php', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken },
                    body: formData
                });
                const data = await res.json().catch(() => ({ ok: false, message: 'Respons server tidak valid.' }));
                if (!res.ok || !data.ok) {
                    throw new Error(data.message || 'Gagal menyimpan perubahan.');
                }
                return data;
            }

            const profileForm = document.getElementById('profileForm');
            if (profileForm) {
                profileForm.addEventListener('submit', async function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    try {
                        const data = await postForm(new FormData(profileForm));
                        const headerName = document.getElementById('headerName');
                        const headerUsername = document.getElementById('headerUsername');
                        if (headerName && data.profile?.name) headerName.textContent = data.profile.name;
                        if (headerUsername && data.profile?.username) headerUsername.textContent = '@' + data.profile.username;
                        showAlert('success', data.message || 'Profil berhasil diperbarui.');
                    } catch (err) {
                        showAlert('danger', err.message);
                    }
                }, true);
            }

            const passwordForm = document.getElementById('passwordForm');
            if (passwordForm) {
                passwordForm.addEventListener('submit', async function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    try {
                        const data = await postForm(new FormData(passwordForm));
                        passwordForm.reset();
                        showAlert('success', data.message || 'Password berhasil diperbarui.');
                    } catch (err) {
                        showAlert('danger', err.message);
                    }
                }, true);
            }

            const btnDeleteAll = document.getElementById('btnDeleteAllHistory');
            if (btnDeleteAll) {
                btnDeleteAll.addEventListener('click', async function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    if (!confirm('Hapus seluruh riwayat klasifikasi akun ini? Tindakan tidak bisa dibatalkan.')) return;
                    const fd = new FormData();
                    fd.append('action', 'delete_all_history');
                    fd.append('csrf_token', csrfToken);
                    try {
                        const data = await postForm(fd);
                        showAlert('success', data.message || 'Riwayat berhasil dihapus.');
                    } catch (err) {
                        showAlert('danger', err.message);
                    }
                }, true);
            }
        })();
    </script>
</body>

</html>