<?php
require_once __DIR__ . '/includes/auth.php';
if (is_logged_in()) redirect('dashboard.php');
$error = flash('error');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $stmt = $db->prepare("SELECT id_user,nama_lengkap,username,password,role,status FROM users WHERE username=? LIMIT 1");
    $stmt->bind_param('s', $username); $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc(); $stmt->close();
    $valid = false;
    if ($user && $user['status'] === 'aktif') {
        $stored = (string)$user['password'];
        if (preg_match('/^[a-f0-9]{64}$/i', $stored)) $valid = hash_equals(strtolower($stored), hash('sha256', $password));
        else $valid = password_verify($password, $stored);
    }
    if ($valid) {
        if (preg_match('/^[a-f0-9]{64}$/i', (string)$user['password'])) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $up = $db->prepare('UPDATE users SET password=? WHERE id_user=?');
            $up->bind_param('si', $newHash, $user['id_user']); $up->execute(); $up->close();
        }
        session_regenerate_id(true);
        $_SESSION['user'] = ['id_user'=>(int)$user['id_user'], 'nama_lengkap'=>$user['nama_lengkap'], 'username'=>$user['username'], 'role'=>$user['role']];
        redirect('dashboard.php');
    }
    $error = 'Username, password, atau status akun tidak sesuai.';
}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login - Peminjaman Aset</title><link rel="stylesheet" href="assets/style.css"></head><body class="login-page"><form class="login-card" method="post"><h1>Login Peminjaman Aset</h1><p>Masuk menggunakan akun yang terdaftar.</p><?php if ($error): ?><div class="alert error"><?=e($error)?></div><?php endif; ?><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><label>Username<input name="username" required autocomplete="username"></label><label>Password<input type="password" name="password" required autocomplete="current-password"></label><button class="btn primary" type="submit">Masuk</button><small>Akun awal: admin / admin123 · petugas1 / petugas123 · siswa1 atau siswa2 / siswa123</small></form></body></html>
