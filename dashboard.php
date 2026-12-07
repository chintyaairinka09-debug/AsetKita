<?php
require_once __DIR__ . '/includes/auth.php'; require_login();
$role = $_SESSION['user']['role'];
$stats = db_one("SELECT COUNT(*) total_unit, SUM(status_unit='tersedia') tersedia, SUM(status_unit='dipinjam') dipinjam, SUM(status_unit='menunggu') menunggu FROM unit_barang");
$loans = db_rows("SELECT p.id_peminjaman,u.nama_lengkap,b.nama_barang,ub.kode_aset,p.tgl_kembali_rencana,p.status FROM peminjaman p JOIN users u ON p.id_user=u.id_user JOIN unit_barang ub ON p.id_unit=ub.id_unit JOIN barang b ON ub.id_barang=b.id_barang ORDER BY p.id_peminjaman DESC LIMIT 8");
page_header('Dashboard');
echo '<div class="stats"><div class="stat"><span>🧸 Total unit</span><strong>'.(int)$stats['total_unit'].'</strong></div><div class="stat"><span>🌷 Tersedia</span><strong>'.(int)$stats['tersedia'].'</strong></div><div class="stat"><span>🎒 Dipinjam</span><strong>'.(int)$stats['dipinjam'].'</strong></div><div class="stat"><span>💌 Menunggu</span><strong>'.(int)$stats['menunggu'].'</strong></div></div>';
echo '<section class="panel"><h2>✨ Aktivitas peminjaman terbaru</h2><div class="table-wrap"><table><thead><tr><th>ID</th><th>Peminjam</th><th>Barang</th><th>Kode aset</th><th>Rencana kembali</th><th>Status</th></tr></thead><tbody>';
foreach($loans as $r) echo '<tr><td>'.(int)$r['id_peminjaman'].'</td><td>'.e($r['nama_lengkap']).'</td><td>'.e($r['nama_barang']).'</td><td>'.e($r['kode_aset']).'</td><td>'.e($r['tgl_kembali_rencana']).'</td><td><span class="pill">'.e($r['status']).'</span></td></tr>';
if(!$loans) echo '<tr><td colspan="6">Belum ada peminjaman.</td></tr>';
echo '</tbody></table></div></section>';
if($role==='peminjam') echo '<p><a class="btn primary" href="pinjam.php">Buat pengajuan peminjaman</a></p>';
page_footer();
