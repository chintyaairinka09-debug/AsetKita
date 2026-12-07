<?php
require_once __DIR__ . '/includes/auth.php'; require_login();
$rows=db_rows('SELECT * FROM v_inventaris_barang ORDER BY nama_kategori,nama_barang');
page_header('Inventaris Barang');
echo '<section class="panel"><div class="table-wrap"><table><thead><tr><th>Kode</th><th>Nama barang</th><th>Kategori</th><th>Tersedia</th><th>Menunggu</th><th>Dipinjam</th><th>Perbaikan</th><th>Total unit</th></tr></thead><tbody>';
foreach($rows as $r) echo '<tr><td>'.e($r['kode_barang']).'</td><td>'.e($r['nama_barang']).'</td><td>'.e($r['nama_kategori']).'</td><td>'.(int)$r['stok_tersedia'].'</td><td>'.(int)$r['menunggu_persetujuan'].'</td><td>'.(int)$r['sedang_dipinjam'].'</td><td>'.(int)$r['dalam_perbaikan'].'</td><td>'.(int)$r['total_aset'].'</td></tr>';
echo '</tbody></table></div></section>'; page_footer();
