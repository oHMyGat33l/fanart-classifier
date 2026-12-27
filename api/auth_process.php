<?php
declare(strict_types=1);

session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Metode tidak diizinkan.']);
    exit;
}

$action = $_POST['action'] ?? '';

if ($action === 'register') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($name === '' || mb_strlen($name) < 2) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Nama lengkap minimal 2 karakter.']);
        exit;
    }

    if ($username === '' || !preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Username 3-50 karakter (hanya huruf, angka, titik, underscore, atau strip).',
        ]);
        exit;
    }

    if (strlen($password) < 6) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Password minimal 6 karakter.']);
        exit;
    }

    if ($password !== $confirmPassword) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Konfirmasi password tidak cocok.']);
        exit;
    }

    try {
        $checkStmt = $pdo->prepare('SELECT id FROM users WHERE username = :username LIMIT 1');
        $checkStmt->execute([':username' => $username]);
        if ($checkStmt->fetch()) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Username sudah terdaftar. Silakan gunakan yang lain.']);
            exit;
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $insertStmt = $pdo->prepare(
            "INSERT INTO users (name, username, password, role, is_active)
             VALUES (:name, :username, :password, 'user', 1)"
        );
        $insertStmt->execute([
            ':name' => $name,
            ':username' => $username,
            ':password' => $passwordHash,
        ]);

        echo json_encode([
            'success' => true,
            'message' => 'Registrasi berhasil! Mengarahkan ke halaman login...',
            'redirect' => 'login.php?registered=1',
        ]);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan saat menyimpan data akun.']);
        exit;
    }
}

if ($action === 'login') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Username dan password wajib diisi.']);
        exit;
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT id, name, username, password, role, is_active
             FROM users
             WHERE username = :username
             LIMIT 1'
        );
        $stmt->execute([':username' => $username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string) $user['password'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Username atau password salah.']);
            exit;
        }

        if ((int) $user['is_active'] !== 1) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Akun Anda sedang nonaktif.']);
            exit;
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_name'] = (string) $user['name'];
        $_SESSION['user_username'] = (string) $user['username'];
        $_SESSION['user_role'] = (string) $user['role'];

        echo json_encode([
            'success' => true,
            'message' => 'Login berhasil! Mengalihkan ke dashboard...',
            'redirect' => 'dashboard.php',
        ]);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan saat proses login.']);
        exit;
    }
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenali.']);