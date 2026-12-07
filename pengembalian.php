<?php
require_once __DIR__ . '/includes/auth.php'; require_role(['admin','petugas']);
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf(); $id=(int)($_POST['id_peminjaman']??0); $tanggal=$db->real_escape_string($_POST['tgl_kembali']??date('Y-m-d')); $kondisi=$_POST['kondisi']??'baik'; $petugas=(int)$_SESSION['user']['id_user'];
 if(!in_array($kondisi,['baik','rusak ringan','rusak berat'],true)){ flash('error','Kondisi tidak valid.'); redirect('pengembalian.php'); }
 try { db_call("CALL sp_proses_pengembalian($id,$petugas,'$tanggal','$kondisi')"); flash('success','Pengembalian berhasil diproses.'); }
 catch(Throwable $e){ flash('error',$e->getMessage()); }
 redirect('pengembalian.php');
}
$rows=db_rows("SELECT p.id_peminjaman,u.nama_lengkap,b.nama_barang,ub.kode_aset,p.tgl_kembali_rencana FROM peminjaman p JOIN users u ON p.id_user=u.id_user JOIN unit_barang ub ON p.id_unit=ub.id_unit JOIN barang b ON ub.id_barang=b.id_barang WHERE p.status='disetujui' ORDER BY p.tgl_kembali_rencana");
page_header('Proses Pengembalian');
echo '<section class="panel"><div class="table-wrap"><table><thead><tr><th>ID</th><th>Peminjam</th><th>Barang</th><th>Kode aset</th><th>Rencana kembali</th><th>Form pengembalian</th></tr></thead><tbody>';
foreach($rows as $r){ echo '<tr><td>'.(int)$r['id_peminjaman'].'</td><td>'.e($r['nama_lengkap']).'</td><td>'.e($r['nama_barang']).'</td><td>'.e($r['kode_aset']).'</td><td>'.e($r['tgl_kembali_rencana']).'</td><td><form method="post" class="inline-form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="id_peminjaman" value="'.(int)$r['id_peminjaman'].'"><input type="date" name="tgl_kembali" value="'.date('Y-m-d').'" required><select name="kondisi"><option>baik</option><option>rusak ringan</option><option>rusak berat</option></select><button class="btn primary">Proses</button></form></td></tr>'; }
if(!$rows) echo '<tr><td colspan="6">Tidak ada unit yang sedang dipinjam.</td></tr>';
echo '</tbody></table></div></section>'; page_footer();
