<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = (string) $_SESSION['csrf_token'];

$displayName = (string) ($_SESSION['user_name'] ?? 'Admin');
$displayUser = (string) ($_SESSION['user_username'] ?? 'admin');
$currentAdminId = (int) ($_SESSION['user_id'] ?? 0);
$flashMsg = '';
$flashType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string) ($_POST['csrf_token'] ?? '');
    $action = (string) ($_POST['action'] ?? '');

    if (!hash_equals($csrfToken, $postedCsrf)) {
        $flashMsg = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
        $flashType = 'danger';
    } elseif ($action === 'update_user') {
        $targetUserId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $newRole = strtolower(trim((string) ($_POST['role'] ?? 'user')));
        $newActive = isset($_POST['is_active']) && (string) $_POST['is_active'] === '1' ? 1 : 0;

        if (!$targetUserId || $targetUserId <= 0 || !in_array($newRole, ['user', 'admin'], true)) {
            $flashMsg = 'Data pengguna atau peran tidak valid.';
            $flashType = 'danger';
        } elseif ($targetUserId === $currentAdminId && ($newActive === 0 || $newRole !== 'admin')) {
            $flashMsg = 'Kamu tidak bisa menonaktifkan atau menurunkan peran akun admin yang sedang dipakai.';
            $flashType = 'warning';
        } else {
            $upd = $pdo->prepare('UPDATE users SET role = :role, is_active = :is_active WHERE id = :id');
            $upd->execute([
                ':role' => $newRole,
                ':is_active' => $newActive,
                ':id' => $targetUserId,
            ]);
            $flashMsg = 'Status dan peran pengguna berhasil diperbarui.';
            $flashType = 'success';
        }
    } elseif ($action === 'delete_user') {
        $targetUserId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if (!$targetUserId || $targetUserId <= 0) {
            $flashMsg = 'ID pengguna tidak valid untuk dihapus.';
            $flashType = 'danger';
        } elseif ($targetUserId === $currentAdminId) {
            $flashMsg = 'Kamu tidak bisa menghapus akun admin yang sedang digunakan.';
            $flashType = 'warning';
        } else {
            try {
                $pdo->beginTransaction();

                // Hapus data turunan jika foreign key belum ON DELETE CASCADE.
                // Jika ingin mempertahankan riwayat uji, ubah menjadi:
                // UPDATE classifications SET user_id = NULL WHERE user_id = :id
                $delClassifications = $pdo->prepare('DELETE FROM classifications WHERE user_id = :id');
                $delClassifications->execute([':id' => $targetUserId]);

                $delUser = $pdo->prepare('DELETE FROM users WHERE id = :id');
                $delUser->execute([':id' => $targetUserId]);

                $pdo->commit();

                if ($delUser->rowCount() > 0) {
                    $flashMsg = 'Akun pengguna berhasil dihapus.';
                    $flashType = 'success';
                } else {
                    $flashMsg = 'Akun pengguna tidak ditemukan.';
                    $flashType = 'warning';
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $flashMsg = 'Gagal menghapus akun pengguna.';
                $flashType = 'danger';
            }
        }
    }
}

$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') {
    $escapedQ = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
    $likeQ = '%' . $escapedQ . '%';

    $stmtUsers = $pdo->prepare(
        'SELECT u.id, u.name, u.username, u.role, u.is_active, u.created_at,
                COUNT(c.id) AS total_classifications
         FROM users u
         LEFT JOIN classifications c ON c.user_id = u.id
         WHERE u.name LIKE :q_name OR u.username LIKE :q_username
         GROUP BY u.id, u.name, u.username, u.role, u.is_active, u.created_at
         ORDER BY u.id ASC'
    );
    $stmtUsers->execute([
        ':q_name' => $likeQ,
        ':q_username' => $likeQ,
    ]);
} else {
    $stmtUsers = $pdo->query(
        'SELECT u.id, u.name, u.username, u.role, u.is_active, u.created_at,
                COUNT(c.id) AS total_classifications
         FROM users u
         LEFT JOIN classifications c ON c.user_id = u.id
         GROUP BY u.id, u.name, u.username, u.role, u.is_active, u.created_at
         ORDER BY u.id ASC'
    );
}
$usersList = $stmtUsers->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen User — Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/user_sidebar.css">
    <style>
        :root {
            --surface-card: #ffffff;
            --surface-border: rgba(15, 23, 42, 0.08);
            --panel-radius: clamp(16px, 2vw, 20px);
            --panel-pad: clamp(1rem, 2.2vw, 1.35rem);
        }

        .users-panel {
            background: var(--surface-card);
            border: 1px solid var(--surface-border);
            border-radius: var(--panel-radius);
            padding: var(--panel-pad);
            box-shadow: 0 12px 30px -20px rgba(15, 23, 42, 0.2);
        }

        .users-panel .form-control,
        .users-panel .form-select {
            border-radius: 10px;
            border-color: #cbd5e1;
            min-height: 38px;
            font-size: 0.85rem;
            background-color: #ffffff;
        }

        .users-panel .form-control:focus,
        .users-panel .form-select:focus {
            border-color: #0d6efd;
            box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.14);
        }

        .users-select-role.is-admin {
            background-color: #eff6ff;
            border-color: #bfdbfe;
            color: #1d4ed8;
            font-weight: 600;
        }

        .users-select-role.is-user {
            background-color: #f8fafc;
            border-color: #e2e8f0;
            color: #334155;
            font-weight: 500;
        }

        .users-select-status.is-active {
            background-color: #f0fdf4;
            border-color: #bbf7d0;
            color: #15803d;
            font-weight: 600;
        }

        .users-select-status.is-inactive {
            background-color: #fef2f2;
            border-color: #fecaca;
            color: #b91c1c;
            font-weight: 600;
        }

        .users-table {
            min-width: 820px;
        }

        .users-table thead th {
            background-color: #f8fafc;
            color: #475569;
            font-weight: 700;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            border-bottom: 1px solid #e2e8f0;
            padding: 0.8rem 0.9rem;
            white-space: nowrap;
        }

        .users-table tbody td {
            padding: 0.85rem 0.9rem;
            border-color: #f1f5f9;
            vertical-align: middle;
        }

        .users-table tbody tr {
            transition: background-color 0.15s ease;
        }

        .users-table tbody tr:hover {
            background-color: #f8fbff;
        }

        .users-avatar {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            background: rgba(13, 110, 253, 0.1);
            color: #0d6efd;
            font-weight: 700;
            font-size: 0.88rem;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .users-meta-name {
            line-height: 1.25;
        }

        .users-meta-sub {
            line-height: 1.25;
            font-size: 0.78rem;
        }

        .users-actions {
            display: inline-flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
        }

        .btn-action-save,
        .btn-action-delete {
            min-height: 36px;
            padding-inline: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .mobile-users-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 0.85rem;
        }

        @media (min-width: 640px) and (max-width: 991.98px) {
            .mobile-users-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 1rem;
            }
        }

        .user-mobile-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 1rem;
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
            box-shadow: 0 6px 18px -14px rgba(15, 23, 42, 0.25);
        }

        .user-mobile-controls {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.65rem;
        }

        .user-mobile-actions {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.65rem;
            padding-top: 0.2rem;
        }

        .user-mobile-actions .btn-action-save,
        .user-mobile-actions .btn-action-delete {
            width: 100%;
            min-height: 38px;
        }

        .search-form-modern {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.6rem;
        }

        .search-actions-group {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        @media (max-width: 575.98px) {
            .search-actions-group {
                width: 100%;
            }

            .search-actions-group .btn {
                flex: 1 1 0;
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
        <?php renderAdminSidebar('pengguna'); ?>

        <main class="user-main">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-4 border-bottom">
                <div class="d-flex align-items-center">
                    <span
                        class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary px-3 py-1.5 fw-semibold nowrap-pill">
                        ✦ Manajemen Pengguna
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
                        Manajemen Pengguna
                    </h1>
                    <p class="small text-secondary mb-0">
                        Kelola status aktif akun dan peran (<code>user</code> / <code>admin</code>) pada tabel
                        <code>users</code>
                    </p>
                </div>
                <span id="usersCountBadge"
                    class="badge rounded-pill text-bg-light border text-secondary px-3 py-2 fw-semibold nowrap-pill">
                    Total: <?= number_format(count($usersList)) ?> akun
                </span>
            </div>

            <?php if ($flashMsg !== ''): ?>
                <div id="usersFlashAlert"
                    class="alert alert-<?= htmlspecialchars($flashType, ENT_QUOTES, 'UTF-8') ?> flash-auto-dismiss py-2.5 px-3 small rounded-3 shadow-sm mb-4"
                    role="alert">
                    <?= htmlspecialchars($flashMsg, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <div class="wire-panel users-panel py-3 px-3 px-sm-4 mb-4">
                <form id="usersSearchForm" method="get" class="search-form-modern">
                    <div class="flex-grow-1" style="min-width: 220px;">
                        <input type="text" id="usersSearchInput" name="q" class="form-control form-control-sm"
                            placeholder="Ketik nama, username, ID, atau peran untuk filter otomatis..."
                            autocomplete="off" value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>"
                            style="height: 38px;">
                    </div>
                    <div class="search-actions-group">
                        <a id="usersResetBtn" href="users.php"
                            class="btn btn-outline-secondary btn-sm rounded-3 fw-medium d-inline-flex align-items-center justify-content-center nowrap-pill"
                            style="height: 38px; padding-inline: 14px;">
                            Reset
                        </a>
                    </div>
                </form>
            </div>

            <!-- Desktop Table View (>= 992px) -->
            <div class="wire-panel users-panel d-none d-lg-block">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 users-table">
                        <thead>
                            <tr>
                                <th style="width: 68px;">ID</th>
                                <th>Nama &amp; Username</th>
                                <th class="text-center" style="width: 125px;">Jumlah Uji</th>
                                <th style="width: 140px;">Peran</th>
                                <th style="width: 140px;">Status</th>
                                <th class="text-end" style="width: 185px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($usersList)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-secondary py-5 small">
                                        Tidak ada data pengguna.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($usersList as $u): ?>
                                    <?php
                                    $userId = (int) $u['id'];
                                    $formId = 'userForm_' . $userId;
                                    $uName = (string) $u['name'];
                                    $uUsername = (string) $u['username'];
                                    $uRole = strtolower((string) $u['role']);
                                    $uActive = (int) $u['is_active'] === 1;
                                    $isSelf = $userId === $currentAdminId;
                                    $initial = strtoupper(mb_substr($uName !== '' ? $uName : ($uUsername !== '' ? $uUsername : 'U'), 0, 1));
                                    $roleClass = $uRole === 'admin' ? 'is-admin' : 'is-user';
                                    $statusClass = $uActive ? 'is-active' : 'is-inactive';
                                    $searchHaystack = strtolower('#' . $userId . ' ' . $userId . ' ' . $uName . ' ' . $uUsername . ' ' . $uRole . ' ' . ($uActive ? 'aktif' : 'nonaktif'));
                                    ?>
                                    <tr data-search-text="<?= htmlspecialchars($searchHaystack, ENT_QUOTES, 'UTF-8') ?>">
                                        <td class="small fw-semibold font-monospace text-secondary nowrap-pill">
                                            #<?= $userId ?>
                                        </td>
                                        <td class="small">
                                            <div class="d-flex align-items-center gap-3">
                                                <div class="users-avatar">
                                                    <?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                                <div class="min-w-0">
                                                    <div class="d-flex align-items-center gap-2 users-meta-name">
                                                        <span class="fw-bold text-dark text-truncate">
                                                            <?= htmlspecialchars($uName, ENT_QUOTES, 'UTF-8') ?>
                                                        </span>
                                                        <?php if ($isSelf): ?>
                                                            <span
                                                                class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary fw-semibold px-2 py-0.5 nowrap-pill"
                                                                style="font-size: 0.7rem;">
                                                                Akun Anda
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="text-secondary text-truncate users-meta-sub mt-0.5">
                                                        @<?= htmlspecialchars($uUsername, ENT_QUOTES, 'UTF-8') ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="small text-center">
                                            <span
                                                class="badge rounded-pill text-bg-light border text-dark fw-semibold px-2.5 py-1.5 nowrap-pill">
                                                <?= number_format((int) $u['total_classifications']) ?> uji
                                            </span>
                                        </td>
                                        <td>
                                            <select name="role" form="<?= $formId ?>"
                                                class="form-select form-select-sm users-select-role <?= $roleClass ?>"
                                                onchange="this.classList.toggle('is-admin', this.value === 'admin'); this.classList.toggle('is-user', this.value !== 'admin');">
                                                <option value="user" <?= $uRole === 'user' ? 'selected' : '' ?>>user</option>
                                                <option value="admin" <?= $uRole === 'admin' ? 'selected' : '' ?>>admin</option>
                                            </select>
                                        </td>
                                        <td>
                                            <select name="is_active" form="<?= $formId ?>"
                                                class="form-select form-select-sm users-select-status <?= $statusClass ?>"
                                                onchange="this.classList.toggle('is-active', this.value === '1'); this.classList.toggle('is-inactive', this.value !== '1');">
                                                <option value="1" <?= $uActive ? 'selected' : '' ?>>Aktif</option>
                                                <option value="0" <?= !$uActive ? 'selected' : '' ?>>Nonaktif</option>
                                            </select>
                                        </td>
                                        <td class="text-end">
                                            <div class="users-actions">
                                                <form id="<?= $formId ?>" method="post" class="d-inline m-0">
                                                    <input type="hidden" name="csrf_token"
                                                        value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="action" value="update_user">
                                                    <input type="hidden" name="id" value="<?= $userId ?>">
                                                    <button type="submit"
                                                        class="btn btn-primary btn-sm rounded-3 fw-semibold shadow-sm nowrap-pill btn-action-save">
                                                        Simpan
                                                    </button>
                                                </form>

                                                <?php if (!$isSelf): ?>
                                                    <form method="post" class="d-inline m-0"
                                                        onsubmit="return confirm('Hapus akun <?= htmlspecialchars($uName, ENT_QUOTES, 'UTF-8') ?> (@<?= htmlspecialchars($uUsername, ENT_QUOTES, 'UTF-8') ?>)? Tindakan ini tidak bisa dibatalkan.');">
                                                        <input type="hidden" name="csrf_token"
                                                            value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="action" value="delete_user">
                                                        <input type="hidden" name="id" value="<?= $userId ?>">
                                                        <button type="submit"
                                                            class="btn btn-outline-danger btn-sm rounded-3 fw-semibold nowrap-pill btn-action-delete">
                                                            Hapus
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <button type="button"
                                                        class="btn btn-outline-secondary btn-sm rounded-3 fw-semibold nowrap-pill btn-action-delete"
                                                        disabled title="Akun yang sedang digunakan tidak bisa dihapus">
                                                        Hapus
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="desktopEmptyFilterRow" class="d-none">
                                    <td colspan="6" class="text-center text-secondary py-5 small">
                                        Tidak ada pengguna yang cocok dengan pencarian.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Mobile & Tablet Card View (< 992px) -->
            <div class="d-lg-none">
                <?php if (empty($usersList)): ?>
                    <div class="wire-panel users-panel text-center text-secondary py-5 small">
                        Tidak ada data pengguna.
                    </div>
                <?php else: ?>
                    <div class="mobile-users-grid">
                        <?php foreach ($usersList as $u): ?>
                            <?php
                            $userId = (int) $u['id'];
                            $mobileFormId = 'userFormMobile_' . $userId;
                            $uName = (string) $u['name'];
                            $uUsername = (string) $u['username'];
                            $uRole = strtolower((string) $u['role']);
                            $uActive = (int) $u['is_active'] === 1;
                            $isSelf = $userId === $currentAdminId;
                            $initial = strtoupper(mb_substr($uName !== '' ? $uName : ($uUsername !== '' ? $uUsername : 'U'), 0, 1));
                            $roleClass = $uRole === 'admin' ? 'is-admin' : 'is-user';
                            $statusClass = $uActive ? 'is-active' : 'is-inactive';
                            $searchHaystack = strtolower('#' . $userId . ' ' . $userId . ' ' . $uName . ' ' . $uUsername . ' ' . $uRole . ' ' . ($uActive ? 'aktif' : 'nonaktif'));
                            ?>
                            <article class="user-mobile-card"
                                data-search-text="<?= htmlspecialchars($searchHaystack, ENT_QUOTES, 'UTF-8') ?>">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div class="d-flex align-items-center gap-2.5 min-w-0">
                                        <div class="users-avatar">
                                            <?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="d-flex align-items-center gap-1.5 flex-wrap users-meta-name">
                                                <span class="fw-bold text-dark text-truncate">
                                                    <?= htmlspecialchars($uName, ENT_QUOTES, 'UTF-8') ?>
                                                </span>
                                                <?php if ($isSelf): ?>
                                                    <span
                                                        class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary fw-semibold px-2 py-0.5 nowrap-pill"
                                                        style="font-size: 0.68rem;">
                                                        Akun Anda
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-secondary text-truncate users-meta-sub mt-0.5">
                                                @<?= htmlspecialchars($uUsername, ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="d-flex flex-column align-items-end gap-1 flex-shrink-0">
                                        <span class="small font-monospace text-secondary fw-semibold">#<?= $userId ?></span>
                                        <span
                                            class="badge rounded-pill text-bg-light border text-dark fw-semibold px-2 py-1 nowrap-pill"
                                            style="font-size: 0.72rem;">
                                            <?= number_format((int) $u['total_classifications']) ?> uji
                                        </span>
                                    </div>
                                </div>

                                <div class="user-mobile-controls">
                                    <div>
                                        <label class="form-label text-secondary fw-semibold mb-1"
                                            style="font-size: 0.72rem;">PERAN</label>
                                        <select name="role" form="<?= $mobileFormId ?>"
                                            class="form-select form-select-sm users-select-role <?= $roleClass ?>"
                                            onchange="this.classList.toggle('is-admin', this.value === 'admin'); this.classList.toggle('is-user', this.value !== 'admin');">
                                            <option value="user" <?= $uRole === 'user' ? 'selected' : '' ?>>user</option>
                                            <option value="admin" <?= $uRole === 'admin' ? 'selected' : '' ?>>admin</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="form-label text-secondary fw-semibold mb-1"
                                            style="font-size: 0.72rem;">STATUS</label>
                                        <select name="is_active" form="<?= $mobileFormId ?>"
                                            class="form-select form-select-sm users-select-status <?= $statusClass ?>"
                                            onchange="this.classList.toggle('is-active', this.value === '1'); this.classList.toggle('is-inactive', this.value !== '1');">
                                            <option value="1" <?= $uActive ? 'selected' : '' ?>>Aktif</option>
                                            <option value="0" <?= !$uActive ? 'selected' : '' ?>>Nonaktif</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="user-mobile-actions">
                                    <form id="<?= $mobileFormId ?>" method="post" class="m-0">
                                        <input type="hidden" name="csrf_token"
                                            value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="update_user">
                                        <input type="hidden" name="id" value="<?= $userId ?>">
                                        <button type="submit"
                                            class="btn btn-primary btn-sm rounded-3 fw-semibold shadow-sm nowrap-pill btn-action-save">
                                            Simpan
                                        </button>
                                    </form>

                                    <?php if (!$isSelf): ?>
                                        <form method="post" class="m-0"
                                            onsubmit="return confirm('Hapus akun <?= htmlspecialchars($uName, ENT_QUOTES, 'UTF-8') ?> (@<?= htmlspecialchars($uUsername, ENT_QUOTES, 'UTF-8') ?>)? Tindakan ini tidak bisa dibatalkan.');">
                                            <input type="hidden" name="csrf_token"
                                                value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="delete_user">
                                            <input type="hidden" name="id" value="<?= $userId ?>">
                                            <button type="submit"
                                                class="btn btn-outline-danger btn-sm rounded-3 fw-semibold nowrap-pill btn-action-delete">
                                                Hapus
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <button type="button"
                                            class="btn btn-outline-secondary btn-sm rounded-3 fw-semibold nowrap-pill btn-action-delete"
                                            disabled title="Akun yang sedang digunakan tidak bisa dihapus">
                                            Hapus
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    <div id="mobileEmptyFilterCard"
                        class="wire-panel users-panel text-center text-secondary py-5 small d-none mt-2">
                        Tidak ada pengguna yang cocok dengan pencarian.
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function () {
            const flashEl = document.getElementById('usersFlashAlert');
            if (flashEl) {
                setTimeout(function () {
                    flashEl.classList.add('is-hiding');
                    setTimeout(function () {
                        flashEl.classList.add('d-none');
                    }, 450);
                }, 3000);
            }

            const searchForm = document.getElementById('usersSearchForm');
            const input = document.getElementById('usersSearchInput');
            const resetBtn = document.getElementById('usersResetBtn');
            const countBadge = document.getElementById('usersCountBadge');

            if (!input) return;

            const desktopRows = Array.from(document.querySelectorAll('.users-table tbody tr[data-search-text]'));
            const mobileCards = Array.from(document.querySelectorAll('.mobile-users-grid .user-mobile-card[data-search-text]'));
            const desktopEmptyRow = document.getElementById('desktopEmptyFilterRow');
            const mobileEmptyCard = document.getElementById('mobileEmptyFilterCard');

            let urlTimer = null;

            function syncQueryUrl(rawValue) {
                if (!window.history || typeof window.history.replaceState !== 'function') return;
                const url = new URL(window.location.href);
                if (rawValue === '') {
                    url.searchParams.delete('q');
                } else {
                    url.searchParams.set('q', rawValue);
                }
                window.history.replaceState({}, '', url.toString());
            }

            function applyFilter(updateUrl) {
                const raw = input.value.trim();
                const keyword = raw.toLowerCase();

                let desktopMatch = 0;
                desktopRows.forEach((row) => {
                    const hay = (row.dataset.searchText || '').toLowerCase();
                    const match = keyword === '' || hay.includes(keyword);
                    row.classList.toggle('d-none', !match);
                    if (match) desktopMatch++;
                });

                let mobileMatch = 0;
                mobileCards.forEach((card) => {
                    const hay = (card.dataset.searchText || '').toLowerCase();
                    const match = keyword === '' || hay.includes(keyword);
                    card.classList.toggle('d-none', !match);
                    if (match) mobileMatch++;
                });

                if (desktopEmptyRow && desktopRows.length > 0) {
                    desktopEmptyRow.classList.toggle('d-none', desktopMatch > 0);
                }
                if (mobileEmptyCard && mobileCards.length > 0) {
                    mobileEmptyCard.classList.toggle('d-none', mobileMatch > 0);
                }

                const totalShown = desktopRows.length > 0 ? desktopMatch : mobileMatch;
                if (countBadge) {
                    countBadge.textContent = `Total: ${totalShown.toLocaleString('id-ID')} akun`;
                }

                if (updateUrl) {
                    clearTimeout(urlTimer);
                    urlTimer = setTimeout(() => syncQueryUrl(raw), 250);
                }
            }

            input.addEventListener('input', function () {
                applyFilter(true);
            });

            if (searchForm) {
                searchForm.addEventListener('submit', function (e) {
                    e.preventDefault();
                    clearTimeout(urlTimer);
                    applyFilter(false);
                    syncQueryUrl(input.value.trim());
                });
            }

            if (resetBtn) {
                resetBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    clearTimeout(urlTimer);
                    input.value = '';
                    applyFilter(false);
                    syncQueryUrl('');
                    input.focus();
                });
            }

            if (input.value.trim() !== '') {
                applyFilter(false);
            }
        })();
    </script>
</body>

</html>