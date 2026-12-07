<?php
require_once __DIR__ . '/includes/auth.php'; require_role(['peminjam']);
$id=(int)$_SESSION['user']['id_user'];
$rows=db_rows("SELECT p.id_peminjaman,b.nama_barang,ub.kode_aset,p.tgl_pinjam,p.tgl_kembali_rencana,pg.tgl_kembali,COALESCE(pg.denda,0) AS denda,p.status FROM peminjaman p JOIN unit_barang ub ON p.id_unit=ub.id_unit JOIN barang b ON ub.id_barang=b.id_barang LEFT JOIN pengembalian pg ON p.id_peminjaman=pg.id_peminjaman WHERE p.id_user=$id ORDER BY p.id_peminjaman DESC");
page_header('Riwayat Peminjaman');
echo '<section class="panel"><div class="table-wrap"><table><thead><tr><th>ID</th><th>Barang</th><th>Kode aset</th><th>Pinjam</th><th>Rencana kembali</th><th>Kembali</th><th>Denda</th><th>Status</th></tr></thead><tbody>';
foreach($rows as $r) echo '<tr><td>'.(int)$r['id_peminjaman'].'</td><td>'.e($r['nama_barang']).'</td><td>'.e($r['kode_aset']).'</td><td>'.e($r['tgl_pinjam']).'</td><td>'.e($r['tgl_kembali_rencana']).'</td><td>'.e($r['tgl_kembali']??'-').'</td><td>Rp'.number_format((float)$r['denda'],0,',','.').'</td><td>'.e($r['status']).'</td></tr>';
if(!$rows) echo '<tr><td colspan="8">Belum ada riwayat peminjaman.</td></tr>';
echo '</tbody></table></div></section>'; page_footer();
