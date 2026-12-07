<?php
require_once __DIR__ . '/includes/auth.php'; require_role(['admin','petugas']);
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf(); $id=(int)($_POST['id_peminjaman']??0); $aksi=$_POST['aksi']??''; $petugas=(int)$_SESSION['user']['id_user'];
 try {
   if($aksi==='setujui') db_call("CALL sp_setujui_peminjaman($id,$petugas)");
   elseif($aksi==='tolak'){ $cat=$db->real_escape_string(trim($_POST['catatan']??'Ditolak petugas')); db_call("CALL sp_tolak_peminjaman($id,$petugas,'$cat')"); }
   flash('success','Tindakan berhasil diproses.');
 } catch(Throwable $e){ flash('error',$e->getMessage()); }
 redirect('persetujuan.php');
}
$rows=db_rows("SELECT p.id_peminjaman,u.nama_lengkap,b.nama_barang,ub.kode_aset,p.tgl_pinjam,p.tgl_kembali_rencana,p.status FROM peminjaman p JOIN users u ON p.id_user=u.id_user JOIN unit_barang ub ON p.id_unit=ub.id_unit JOIN barang b ON ub.id_barang=b.id_barang WHERE p.status='menunggu' ORDER BY p.id_peminjaman");
page_header('Persetujuan Peminjaman');
echo '<section class="panel"><div class="table-wrap"><table><thead><tr><th>ID</th><th>Peminjam</th><th>Barang</th><th>Kode aset</th><th>Tanggal</th><th>Aksi</th></tr></thead><tbody>';
foreach($rows as $r){ echo '<tr><td>'.(int)$r['id_peminjaman'].'</td><td>'.e($r['nama_lengkap']).'</td><td>'.e($r['nama_barang']).'</td><td>'.e($r['kode_aset']).'</td><td>'.e($r['tgl_pinjam']).' s.d. '.e($r['tgl_kembali_rencana']).'</td><td><form method="post" class="inline-form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="id_peminjaman" value="'.(int)$r['id_peminjaman'].'"><button class="btn primary" name="aksi" value="setujui">Setujui</button><input name="catatan" placeholder="Alasan penolakan"><button class="btn danger" name="aksi" value="tolak">Tolak</button></form></td></tr>'; }
if(!$rows) echo '<tr><td colspan="6">Tidak ada pengajuan yang menunggu.</td></tr>';
echo '</tbody></table></div></section>'; page_footer();
