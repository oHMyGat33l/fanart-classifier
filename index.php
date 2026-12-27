<?php
declare(strict_types=1);
session_start();

// Cegah akun yang sudah login mengakses halaman index.php
if (!empty($_SESSION['user_id'])) {
    $rawRole = $_SESSION['role']
        ?? $_SESSION['user_role']
        ?? $_SESSION['level']
        ?? '';

    $role = strtolower(trim((string) $rawRole));
    $isAdmin = ($role === 'admin')
        || (!empty($_SESSION['is_admin']))
        || (!empty($_SESSION['admin_id']));

    if ($isAdmin) {
        header('Location: admin/dashboard.php');
    } else {
        header('Location: user/dashboard.php');
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI vs Human Classifier — Deteksi Fanart 2D</title>
    <link rel="icon" href="favicon.ico" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        html,
        body {
            overflow-x: hidden;
            max-width: 100%;
        }

        .step-num-badge,
        .step-icon-box,
        .feature-icon-circle {
            flex-shrink: 0;
        }

        .step-card-mobile {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 1rem;
            padding: 1rem;
            height: 100%;
        }

        @media (min-width: 768px) {
            .step-card-mobile {
                padding: 1.25rem;
            }
        }
    </style>
</head>

<body class="bg-light text-dark">
    <nav class="navbar navbar-expand-lg bg-white border-bottom sticky-top">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2 fw-bold text-dark text-truncate" href="#beranda">
                <img src="assets/img/logo-klasifikasi-ai.svg" alt="Logo AI vs Human Classifier" width="32" height="32"
                    class="d-inline-block align-text-top flex-shrink-0">
                <span class="text-truncate">AI vs Human Classifier</span>
            </a>

            <button class="navbar-toggler flex-shrink-0" type="button" data-bs-toggle="collapse"
                data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mainNav">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-3">
                    <li class="nav-item"><a class="nav-link active fw-semibold text-primary" href="#beranda">Beranda</a>
                    </li>
                    <li class="nav-item"><a class="nav-link" href="#tentang">Tentang</a></li>
                    <li class="nav-item"><a class="nav-link" href="#cara-kerja">Cara Kerja</a></li>
                    <li class="nav-item"><a class="nav-link" href="#fitur">Fitur</a></li>
                </ul>
                <div class="d-flex align-items-center gap-2">
                    <a href="login.php" class="btn btn-outline-primary btn-sm px-3 rounded-3 fw-semibold">Masuk</a>
                    <a href="register.php" class="btn btn-primary btn-sm px-3 rounded-3 fw-semibold">Daftar</a>
                </div>
            </div>
        </div>
    </nav>

    <main>
        <section id="beranda" class="hero-section py-5">
            <div class="container">
                <div class="row align-items-center g-4 g-lg-5">
                    <div class="col-lg-6">
                        <span
                            class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary px-3 py-2 mb-3 fw-semibold">
                            ✦ Deteksi Fanart 2D
                        </span>
                        <h1 class="display-5 fw-bolder lh-sm mb-3">
                            Klasifikasi Gambar: Buatan Manusia atau <span class="text-primary">Buatan AI?</span>
                        </h1>
                        <p class="text-secondary mb-4">
                            Unggah gambar <span class="text-primary">fanart 2D</span> dan dapatkan hasil klasifikasi apakah gambar tersebut dibuat oleh
                            manusia atau AI.
                            Sistem ini menggunakan model <em>deep learning</em> untuk menganalisis berbagai
                            karakteristik visual pada gambar.
                        </p>

                        <form id="uploadForm" class="upload-box bg-white rounded-4 p-4 p-md-5 text-center shadow-sm"
                            enctype="multipart/form-data">
                            <div id="dropZone">
                                <div class="upload-icon-circle mx-auto mb-3">↑</div>
                                <h2 class="h6 fw-bold mb-1">Pilih atau seret gambar ke sini</h2>
                                <p class="small text-secondary mb-3">Format: JPG, PNG | Maks. 10MB • Otomatis
                                    klasifikasi</p>

                                <input type="file" id="imageInput" name="image"
                                    accept=".jpg,.jpeg,.png,image/jpeg,image/png" hidden>
                                <button type="button" id="btnChoose"
                                    class="btn btn-primary fw-semibold px-4 py-2 rounded-3">
                                    ↑ Pilih Gambar
                                </button>

                                <p id="fileInfo" class="small fw-medium text-dark mt-3 mb-0"></p>

                                <div id="processingBox"
                                    class="alert alert-primary d-inline-flex align-items-center gap-2 mt-3 mb-0 py-2 px-3 small fw-semibold"
                                    hidden>
                                    <div class="spinner-border spinner-border-sm text-primary" role="status"
                                        aria-hidden="true"></div>
                                    <span id="processingText">Sedang menganalisis gambar...</span>
                                </div>

                                <div id="errorBox" class="alert alert-danger mt-3 mb-0 py-2 px-3 small fw-medium"
                                    role="alert" hidden></div>
                            </div>
                        </form>
                    </div>

                    <div class="col-lg-6">
                        <div class="hero-showcase text-center">
                            <img src="assets/img/foto.webp" alt="Ilustrasi fanart 2D Buatan AI dan Buatan Manusia"
                                class="img-fluid hero-showcase-img" onerror="this.style.display='none'">
                        </div>
                    </div>
                </div>

                <div id="resultSection" class="mt-4" hidden>
                    <div class="card border-0 shadow-sm rounded-4">
                        <div class="card-body p-4 d-flex flex-column flex-sm-row align-items-sm-center gap-3">
                            <img id="resultThumb" src="" alt="Preview gambar" class="result-thumb rounded-3 border">
                            <div class="flex-grow-1">
                                <div class="small text-secondary fw-semibold">Hasil Deteksi</div>
                                <h2 id="resultHeadline" class="h5 fw-bold mb-1">-</h2>
                                <p id="resultConfidence" class="small text-secondary mb-0"></p>
                            </div>
                            <span id="resultPill" class="badge rounded-pill text-bg-primary px-3 py-2 fs-6">-</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section id="fitur" class="py-5 bg-light">
            <div class="container py-2">
                <div class="text-center mb-5">
                    <h2 class="fw-bold mb-2">Mengapa Menggunakan Kami?</h2>
                    <p class="text-secondary mb-0">Solusi cepat dan mudah untuk mengidentifikasi sumber pembuatan gambar
                        fanart 2D.</p>
                </div>

                <div class="row g-4 text-center">
                    <div class="col-12 col-sm-6 col-lg-3">
                        <div class="feature-icon-circle mx-auto mb-3">🛡</div>
                        <h3 class="h6 fw-bold">Akurat</h3>
                        <p class="small text-secondary mb-0">Menggunakan model deep learning terkini untuk hasil
                            klasifikasi yang lebih andal.</p>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <div class="feature-icon-circle mx-auto mb-3">⚡</div>
                        <h3 class="h6 fw-bold">Cepat</h3>
                        <p class="small text-secondary mb-0">Dapatkan hasil dalam hitungan detik setelah gambar
                            diunggah.</p>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <div class="feature-icon-circle mx-auto mb-3">🖼</div>
                        <h3 class="h6 fw-bold">Mudah Digunakan</h3>
                        <p class="small text-secondary mb-0">Cukup unggah gambar, tanpa perlu registrasi atau akun.</p>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <div class="feature-icon-circle mx-auto mb-3">🔓</div>
                        <h3 class="h6 fw-bold">Gratis</h3>
                        <p class="small text-secondary mb-0">Bisa digunakan kapan saja, tanpa biaya.</p>
                    </div>
                </div>
            </div>
        </section>

        <section id="cara-kerja" class="py-5 bg-white border-top">
            <div class="container py-2">
                <h2 class="h4 fw-bold mb-1">Cara Kerja</h2>
                <p class="small text-secondary mb-4">Proses klasifikasi gambar hanya dalam 3 langkah sederhana.</p>

                <div class="row g-3 g-md-4">
                    <div class="col-12 col-md-4">
                        <div class="step-card-mobile">
                            <div class="d-flex align-items-center gap-2 mb-3">
                                <span class="step-num-badge">1</span>
                                <div class="step-icon-box">↑</div>
                            </div>
                            <h3 class="h6 fw-bold mb-1">Unggah Gambar</h3>
                            <p class="small text-secondary mb-0">Pilih atau seret gambar fanart 2D ke area upload.</p>
                        </div>
                    </div>

                    <div class="col-12 col-md-4">
                        <div class="step-card-mobile">
                            <div class="d-flex align-items-center gap-2 mb-3">
                                <span class="step-num-badge">2</span>
                                <div class="step-icon-box">⚙</div>
                            </div>
                            <h3 class="h6 fw-bold mb-1">Analisis oleh Model</h3>
                            <p class="small text-secondary mb-0">Sistem akan menganalisis fitur visual dari gambar
                                menggunakan model deep learning.</p>
                        </div>
                    </div>

                    <div class="col-12 col-md-4">
                        <div class="step-card-mobile">
                            <div class="d-flex align-items-center gap-2 mb-3">
                                <span class="step-num-badge">3</span>
                                <div class="step-icon-box">📊</div>
                            </div>
                            <h3 class="h6 fw-bold mb-1">Lihat Hasil</h3>
                            <p class="small text-secondary mb-0">Dapatkan informasi apakah gambar tersebut buatan
                                manusia atau AI.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer id="tentang" class="bg-dark text-light py-4">
        <div
            class="container d-flex flex-column flex-md-row justify-content-between align-items-center gap-2 small text-center text-md-start">
            <div class="fw-bold">AI vs Human Classifier</div>
            <div class="text-secondary">Klasifikasi gambar fanart 2D dengan teknologi deep learning.</div>
            <div class="text-secondary">© 2026 AI vs Human Classifier. All rights reserved.</div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/app.js"></script>
</body>

</html>