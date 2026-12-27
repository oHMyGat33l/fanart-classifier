<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once dirname(__DIR__) . '/config/db.php';

$stmtUser = $pdo->prepare(
    'SELECT id, name, username, role, is_active FROM users WHERE id = :id LIMIT 1'
);
$stmtUser->execute([':id' => (int) $_SESSION['user_id']]);
$currentUser = $stmtUser->fetch();

if (!$currentUser || (int) ($currentUser['is_active'] ?? 0) !== 1) {
    session_unset();
    session_destroy();
    header('Location: ../login.php');
    exit;
}

$_SESSION['user_name'] = (string) ($currentUser['name'] ?? ($_SESSION['user_name'] ?? 'User'));
$_SESSION['user_username'] = (string) ($currentUser['username'] ?? ($_SESSION['user_username'] ?? 'user'));
$_SESSION['user_role'] = (string) ($currentUser['role'] ?? ($_SESSION['user_role'] ?? 'user'));

function normalizeProbValue(float $val): float
{
    if ($val > 1.0) {
        return min(1.0, $val / 100.0);
    }
    if ($val < 0.0) {
        return 0.0;
    }
    return $val;
}

function renderUserSidebar(string $activeMenu): void
{
    $menus = [
        'beranda' => ['label' => 'Beranda', 'href' => 'dashboard.php'],
        'riwayat' => ['label' => 'Riwayat', 'href' => 'history.php'],
        'pengaturan' => ['label' => 'Pengaturan', 'href' => 'settings.php'],
    ];
    $userName = htmlspecialchars((string) ($_SESSION['user_name'] ?? 'User'), ENT_QUOTES, 'UTF-8');
    $userUsername = htmlspecialchars((string) ($_SESSION['user_username'] ?? 'user'), ENT_QUOTES, 'UTF-8');
    $isAdmin = strtolower((string) ($_SESSION['user_role'] ?? '')) === 'admin';
    $userInitial = htmlspecialchars(
        strtoupper(mb_substr($userName !== '' ? $userName : ($userUsername !== '' ? $userUsername : 'U'), 0, 1)),
        ENT_QUOTES,
        'UTF-8'
    );
    ?>
    <style>
        .user-shell {
            display: flex;
            min-height: 100vh;
            width: 100%;
            background: linear-gradient(180deg, #f7faff 0%, #eef3fc 100%);
        }

        .user-main {
            flex: 1 1 auto;
            min-width: 0;
            width: 100%;
            padding: 24px 28px;
        }

        .user-mobile-topbar {
            display: none;
        }

        .user-burger-btn {
            width: 34px;
            height: 34px;
            padding: 0;
            border-radius: 9px;
            border: 1px solid #e2e8f0;
            background-color: #ffffff;
            color: #334155;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, transform 0.15s ease;
        }

        .user-burger-btn:hover,
        .user-burger-btn:focus-visible {
            background-color: #f1f5f9;
            border-color: #cbd5e1;
            color: #0d6efd;
            box-shadow: 0 0 0 0.18rem rgba(13, 110, 253, 0.12);
        }

        .user-burger-btn:active {
            transform: scale(0.95);
        }

        .user-mobile-spacer {
            width: 34px;
            height: 34px;
            flex-shrink: 0;
        }

        .user-brand-link {
            text-decoration: none !important;
            color: inherit;
        }

        .user-mobile-offcanvas.offcanvas {
            width: min(220px, 85vw) !important;
            max-width: 100% !important;
            min-width: 0 !important;
            background: linear-gradient(180deg, #ffffff 0%, #f9fbff 100%);
            overflow-x: hidden !important;
        }

        .user-mobile-offcanvas .offcanvas-header {
            padding: 0.75rem 0.85rem !important;
            gap: 0.4rem;
        }

        .user-mobile-offcanvas .offcanvas-body {
            padding: 0.8rem 0.85rem 1.15rem !important;
            overflow-x: hidden !important;
        }

        .user-desktop-sidebar {
            width: 204px;
            min-width: 204px;
            max-width: 204px;
            min-height: 100vh;
            flex-shrink: 0;
            background: linear-gradient(180deg, #ffffff 0%, #f9fbff 100%);
            border-right: 1px solid rgba(15, 23, 42, 0.08);
            padding: 1rem 0.75rem;
        }

        .user-brand-card {
            background: radial-gradient(circle at 50% 0%, rgba(13, 110, 253, 0.12), transparent 70%), #f8faff;
            border: 1px solid rgba(13, 110, 253, 0.15);
            border-radius: 12px;
            padding: 0.75rem 0.6rem;
            margin-bottom: 0.95rem;
            transition: border-color 0.15s ease, transform 0.15s ease;
        }

        .user-brand-card:hover {
            border-color: rgba(13, 110, 253, 0.35);
            transform: translateY(-1px);
        }

        .user-brand-logo {
            width: 44px;
            height: 44px;
        }

        .user-sidebar-nav {
            display: flex !important;
            flex-direction: column !important;
            gap: 0.5rem !important;
            min-width: 0;
        }

        .user-nav-btn {
            display: flex !important;
            align-items: center !important;
            min-width: 0 !important;
            border-radius: 9px !important;
            padding: 0.55rem 0.7rem !important;
            font-size: 0.8125rem !important;
            line-height: 1.2 !important;
            font-weight: 600 !important;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            transition: transform 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
        }

        .user-mobile-offcanvas .user-nav-btn {
            width: 100% !important;
            height: 36px !important;
            min-height: 36px !important;
            max-height: 36px !important;
            padding: 0 0.65rem !important;
            border-radius: 9px !important;
            font-size: 0.78rem !important;
            line-height: 1.2 !important;
        }

        .user-nav-btn.btn-primary {
            box-shadow: 0 6px 14px -6px rgba(13, 110, 253, 0.55);
        }

        .user-nav-btn:not(.btn-primary):hover {
            background-color: #f1f5f9;
            border-color: #cbd5e1;
            transform: translateX(2px);
        }

        .user-profile-box {
            display: flex;
            align-items: center;
            gap: 8px;
            min-width: 0;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 0.5rem 0.6rem;
            margin-bottom: 0.65rem;
        }

        .user-avatar-pill {
            width: 28px;
            height: 28px;
            border-radius: 8px;
            background: rgba(13, 110, 253, 0.12);
            color: #0d6efd;
            font-weight: 700;
            font-size: 0.78rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .user-footer-actions {
            display: flex !important;
            flex-direction: column !important;
            gap: 0.55rem !important;
            min-width: 0;
        }

        .user-desktop-sidebar .user-footer-actions .btn,
        .user-mobile-offcanvas .user-footer-actions .btn {
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            width: 100% !important;
            min-width: 0 !important;
            padding-top: 0.42rem !important;
            padding-bottom: 0.42rem !important;
            font-size: 0.78rem !important;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        @media (max-width: 991.98px) {

            html,
            body {
                overflow-x: hidden !important;
                max-width: 100% !important;
            }

            .user-mobile-topbar {
                display: grid;
                grid-template-columns: auto minmax(0, 1fr) auto;
                align-items: center;
                gap: 0.5rem;
                background: rgba(255, 255, 255, 0.96);
                backdrop-filter: blur(10px);
                border-bottom: 1px solid rgba(15, 23, 42, 0.08);
                z-index: 1030;
            }

            .user-shell {
                flex-direction: column !important;
                overflow-x: hidden !important;
                width: 100% !important;
                max-width: 100% !important;
            }

            .user-main {
                width: 100% !important;
                max-width: 100% !important;
                min-width: 0 !important;
                padding: 1rem !important;
            }
        }
    </style>

    <!-- Topbar khusus mobile/tablet -->
    <div class="d-lg-none user-mobile-topbar bg-white border-bottom px-3 py-2 sticky-top shadow-2xs w-100">
        <button class="user-burger-btn" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar"
            aria-controls="mobileSidebar" aria-label="Buka menu navigasi">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <line x1="3" y1="6.5" x2="21" y2="6.5"></line>
                <line x1="3" y1="12" x2="21" y2="12"></line>
                <line x1="3" y1="17.5" x2="21" y2="17.5"></line>
            </svg>
        </button>

        <div class="d-flex align-items-center justify-content-center min-w-0 overflow-hidden text-center">
            <a href="dashboard.php"
                class="d-flex align-items-center justify-content-center gap-1.5 min-w-0 overflow-hidden user-brand-link"
                title="Kembali ke Beranda">
                <img src="../assets/img/logo-klasifikasi-ai.svg" alt="Logo AI vs Human Classifier" width="24" height="24"
                    class="flex-shrink-0">
                <span class="fw-bold small text-dark text-truncate">AI vs Human Classifier</span>
            </a>
        </div>

        <span class="user-mobile-spacer" aria-hidden="true"></span>
    </div>

    <!-- Offcanvas untuk layar kecil -->
    <div class="offcanvas offcanvas-start user-mobile-offcanvas border-0 shadow-lg" tabindex="-1" id="mobileSidebar"
        aria-labelledby="mobileSidebarLabel">
        <div class="offcanvas-header border-bottom">
            <a href="dashboard.php" class="d-flex align-items-center gap-2 min-w-0 user-brand-link" id="mobileSidebarLabel"
                title="Kembali ke Beranda">
                <img src="../assets/img/logo-klasifikasi-ai.svg" alt="Logo AI vs Human Classifier" width="26" height="26"
                    class="flex-shrink-0">
                <span class="offcanvas-title fw-bold text-dark text-truncate" style="font-size: 0.82rem;">AI vs Human
                    Classifier</span>
            </a>
            <button type="button" class="btn-close flex-shrink-0" data-bs-dismiss="offcanvas" aria-label="Tutup"
                style="width: 0.65rem; height: 0.65rem;"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column justify-content-between">
            <nav class="user-sidebar-nav" aria-label="Navigasi User Mobile">
                <?php foreach ($menus as $key => $menu): ?>
                    <?php $isActive = ($activeMenu === $key); ?>
                    <a href="<?= htmlspecialchars($menu['href'], ENT_QUOTES, 'UTF-8') ?>"
                        class="btn user-nav-btn fw-semibold text-start <?= $isActive ? 'btn-primary' : 'btn-light border text-secondary' ?>">
                        <?= htmlspecialchars($menu['label'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <div class="pt-2 mt-3 border-top small">
                <div class="user-profile-box">
                    <div class="user-avatar-pill"><?= $userInitial ?></div>
                    <div class="min-w-0">
                        <div class="fw-semibold text-dark text-truncate" style="font-size: 0.78rem;"><?= $userName ?></div>
                        <div class="text-secondary text-truncate" style="font-size: 0.68rem;">@<?= $userUsername ?></div>
                    </div>
                </div>
                <div class="user-footer-actions">
                    <?php if ($isAdmin): ?>
                        <a href="../admin/dashboard.php" class="btn btn-outline-primary btn-sm rounded-3 fw-semibold">Mode
                            Admin</a>
                    <?php endif; ?>
                    <a href="../logout.php" class="btn btn-outline-danger btn-sm rounded-3 fw-medium">Keluar</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Sidebar tetap untuk desktop -->
    <aside class="d-none d-lg-flex flex-column justify-content-between user-desktop-sidebar">
        <div>
            <div class="sidebar-brand-box user-brand-card">
                <a href="dashboard.php"
                    class="d-flex flex-column justify-content-center align-items-center text-center user-brand-link"
                    title="Kembali ke Beranda">
                    <img src="../assets/img/logo-klasifikasi-ai.svg" alt="Logo AI vs Human Classifier"
                        class="user-brand-logo flex-shrink-0 mb-1.5">
                    <span class="fw-bold text-dark lh-sm" style="font-size: 0.78rem; letter-spacing: -0.01em;">
                        AI vs Human Classifier
                    </span>
                    <span class="text-secondary" style="font-size: 0.68rem;">Fanart 2D &amp; XAI</span>
                </a>
            </div>

            <nav class="user-sidebar-nav" aria-label="Navigasi User">
                <?php foreach ($menus as $key => $menu): ?>
                    <?php $isActive = ($activeMenu === $key); ?>
                    <a href="<?= htmlspecialchars($menu['href'], ENT_QUOTES, 'UTF-8') ?>"
                        class="btn user-nav-btn fw-semibold text-start <?= $isActive ? 'btn-primary' : 'btn-light border text-secondary' ?>">
                        <?= htmlspecialchars($menu['label'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        </div>

        <div class="pt-3 mt-4 border-top small">
            <div class="user-profile-box">
                <div class="user-avatar-pill"><?= $userInitial ?></div>
                <div class="min-w-0">
                    <div class="fw-semibold text-dark text-truncate" style="font-size: 0.78rem;"><?= $userName ?></div>
                    <div class="text-secondary text-truncate" style="font-size: 0.7rem;">@<?= $userUsername ?></div>
                </div>
            </div>
            <div class="user-footer-actions">
                <?php if ($isAdmin): ?>
                    <a href="../admin/dashboard.php" class="btn btn-outline-primary btn-sm rounded-3 fw-semibold">Mode Admin</a>
                <?php endif; ?>
                <a href="../logout.php" class="btn btn-outline-danger btn-sm rounded-3 fw-medium">Keluar</a>
            </div>
        </div>

    </aside>
    <?php
}