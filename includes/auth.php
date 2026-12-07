<?php
require_once __DIR__ . '/config.php';

function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
function redirect(string $path): void {
    global $BASE_URL;
    header('Location: ' . $BASE_URL . '/' . ltrim($path, '/'));
    exit;
}
function is_logged_in(): bool { return !empty($_SESSION['user']); }
function require_login(): void {
    if (!is_logged_in()) { flash('error', 'Silakan masuk terlebih dahulu.'); redirect('login.php'); }
}
function require_role(array $roles): void {
    require_login();
    if (!in_array($_SESSION['user']['role'], $roles, true)) {
        http_response_code(403);
        exit('Akses ditolak. Peran akun tidak memiliki izin membuka halaman ini.');
    }
}
function flash(string $key, ?string $message = null): ?string {
    if ($message !== null) { $_SESSION['flash'][$key] = $message; return null; }
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $value;
}
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function verify_csrf(): void {
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419); exit('Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}
function db_call(string $sql): void {
    global $db;
    $result = $db->query($sql);
    if ($result instanceof mysqli_result) $result->free();
    while ($db->more_results()) {
        $db->next_result();
        $extra = $db->store_result();
        if ($extra instanceof mysqli_result) $extra->free();
    }
}
function db_rows(string $sql): array {
    global $db;
    $result = $db->query($sql);
    $rows = $result->fetch_all(MYSQLI_ASSOC);
    $result->free();
    return $rows;
}
function db_one(string $sql): ?array {
    $rows = db_rows($sql);
    return $rows[0] ?? null;
}
function page_header(string $title): void {
    global $BASE_URL;
    $user = $_SESSION['user'] ?? null;
    $success = flash('success'); $error = flash('error');
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . ' - Peminjaman Aset</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link rel="stylesheet" href="' . e($BASE_URL) . '/assets/style.css"></head><body>';
    echo '<header class="topbar"><a class="brand" href="' . e($BASE_URL) . '/dashboard.php">AsetKita</a>'; 
    if ($user) echo '<div class="userbox">' . e($user['nama_lengkap']) . ' · ' . e(ucfirst($user['role'])) . ' <a href="' . e($BASE_URL) . '/logout.php">Keluar</a></div>';
    echo '</header><div class="layout">';
    if ($user) {
        echo '<aside class="sidebar"><a href="' . e($BASE_URL) . '/dashboard.php">🏠 Dashboard</a>';
        if ($user['role'] === 'peminjam') echo '<a href="' . e($BASE_URL) . '/pinjam.php">📝 Ajukan Peminjaman</a><a href="' . e($BASE_URL) . '/riwayat.php">📚 Riwayat Saya</a>';
        if (in_array($user['role'], ['admin','petugas'], true)) echo '<a href="' . e($BASE_URL) . '/persetujuan.php">💌 Persetujuan</a><a href="' . e($BASE_URL) . '/pengembalian.php">🎁 Pengembalian</a>';
        if ($user['role'] === 'admin') echo '<a href="' . e($BASE_URL) . '/barang.php">🧸 Kategori & Barang</a><a href="' . e($BASE_URL) . '/unit.php">🔖 Detail Unit Aset</a><a href="' . e($BASE_URL) . '/pengguna.php">👥 Kelola Pengguna</a><a href="' . e($BASE_URL) . '/log.php">🪄 Log Aktivitas</a>';
        echo '<a href="' . e($BASE_URL) . '/inventaris.php">📦 Inventaris</a><a href="' . e($BASE_URL) . '/label.php">🏷️ Cetak Label QR</a></aside>';
    }
    echo '<main class="content">';
    if ($success) echo '<div class="alert success">' . e($success) . '</div>';
    if ($error) echo '<div class="alert error">' . e($error) . '</div>';
    echo '<h1>' . e($title) . '</h1>';
}
function page_footer(): void { echo '</main></div></body></html>'; }
