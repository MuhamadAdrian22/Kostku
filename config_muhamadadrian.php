<?php
// Konfigurasi KostKu - ubah sesuai kredensial MySQL hosting/XAMPP.
declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta'); // agar "hari ini" dan batas tanggal survei sesuai WIB
$DB_HOST = 'localhost'; $DB_NAME = 'db_kost'; $DB_USER = 'root'; $DB_PASS = '';
if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ini_set('session.cookie_secure', '1');
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
}
try {
    $pdo = new PDO("mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4", $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) { http_response_code(500); exit('Koneksi database gagal. Periksa konfigurasi config_muhamadadrian.php dan import database_muhamadadrian.sql.'); }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function verify_csrf(): void { if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(419); exit('Sesi formulir tidak valid. Muat ulang halaman.'); } }
function user(): ?array { return $_SESSION['user'] ?? null; }
function go(string $url = 'index_muhamadadrian.php'): never { header('Location: ' . $url); exit; }
// Pesan sementara di atas halaman. $type: 'ok' (berhasil) atau 'err' (gagal). $items: daftar poin masalah.
function flash(string $msg, string $type = 'ok', array $items = []): void { $_SESSION['flash'] = ['msg' => $msg, 'type' => $type, 'items' => $items]; }
function require_role(string ...$roles): void {
    if (!user() || !in_array(user()['role'], $roles, true)) {
        flash('Silakan masuk dengan akun yang sesuai untuk membuka halaman itu.', 'err');
        go('index_muhamadadrian.php?page=login');
    }
}
