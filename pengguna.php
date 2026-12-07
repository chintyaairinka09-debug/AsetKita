<?php
require_once __DIR__ . '/includes/auth.php'; require_role(['admin']);
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf(); $nama=trim($_POST['nama_lengkap']??''); $username=trim($_POST['username']??''); $password=$_POST['password']??''; $role=$_POST['role']??'peminjam'; $telp=trim($_POST['no_telp']??'');
 if($nama==='' || !preg_match('/^[a-zA-Z0-9_.-]{3,50}$/',$username) || strlen($password)<6 || !in_array($role,['admin','petugas','peminjam'],true)){ flash('error','Data tidak valid. Password minimal 6 karakter.'); redirect('pengguna.php'); }
 try { $hash=password_hash($password,PASSWORD_DEFAULT); $stmt=$db->prepare('INSERT INTO users(nama_lengkap,username,password,role,no_telp) VALUES(?,?,?,?,?)'); $stmt->bind_param('sssss',$nama,$username,$hash,$role,$telp); $stmt->execute(); $stmt->close(); flash('success','Pengguna berhasil dibuat.'); }
 catch(Throwable $e){ flash('error',$e->getMessage()); } redirect('pengguna.php');
}
$rows=db_rows('SELECT id_user,nama_lengkap,username,role,no_telp,status,created_at FROM users ORDER BY id_user');
page_header('Kelola Pengguna');
echo '<section class="panel"><h2>Tambah pengguna</h2><form method="post" class="form-grid"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><label>Nama lengkap<input name="nama_lengkap" required></label><label>Username<input name="username" required></label><label>Password awal<input type="password" name="password" minlength="6" required></label><label>Role<select name="role"><option value="peminjam">Peminjam</option><option value="petugas">Petugas</option><option value="admin">Admin</option></select></label><label>No. telepon<input name="no_telp"></label><button class="btn primary">Buat akun</button></form></section>';
echo '<section class="panel"><h2>Daftar pengguna</h2><div class="table-wrap"><table><thead><tr><th>Nama</th><th>Username</th><th>Role</th><th>Telepon</th><th>Status</th></tr></thead><tbody>'; foreach($rows as $r) echo '<tr><td>'.e($r['nama_lengkap']).'</td><td>'.e($r['username']).'</td><td>'.e($r['role']).'</td><td>'.e($r['no_telp']).'</td><td>'.e($r['status']).'</td></tr>'; echo '</tbody></table></div></section>';
page_footer();
