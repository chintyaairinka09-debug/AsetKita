<?php
require_once __DIR__ . '/includes/auth.php'; require_role(['peminjam']);
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $idBarang=(int)($_POST['id_barang']??0); $jumlah=(int)($_POST['jumlah']??0);
    $tglPinjam=$_POST['tgl_pinjam']??''; $tglKembali=$_POST['tgl_kembali']??'';
    if($idBarang<1 || $jumlah<1 || !$tglPinjam || !$tglKembali || $tglKembali<$tglPinjam){ flash('error','Periksa barang, jumlah, dan tanggal peminjaman.'); redirect('pinjam.php'); }
    try {
        $userId=(int)$_SESSION['user']['id_user'];
        db_call("CALL sp_ajukan_peminjaman($userId,$idBarang,$jumlah,'".$db->real_escape_string($tglPinjam)."','".$db->real_escape_string($tglKembali)."')");
        flash('success','Pengajuan berhasil dikirim. Status awal: menunggu persetujuan.');
    } catch(Throwable $e) { flash('error',$e->getMessage()); }
    redirect('pinjam.php');
}
$items=db_rows("SELECT b.id_barang,b.nama_barang,k.nama_kategori,COUNT(ub.id_unit) tersedia FROM barang b JOIN kategori k ON b.id_kategori=k.id_kategori JOIN unit_barang ub ON ub.id_barang=b.id_barang WHERE ub.status_unit='tersedia' GROUP BY b.id_barang,b.nama_barang,k.nama_kategori HAVING COUNT(ub.id_unit)>0 ORDER BY b.nama_barang");
page_header('Ajukan Peminjaman');
echo '<section class="panel"><p>Batas maksimal adalah 3 unit berstatus menunggu atau disetujui pada waktu yang sama.</p><form method="post" class="form-grid"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><label>Jenis barang<select name="id_barang" required><option value="">Pilih barang</option>';
foreach($items as $i) echo '<option value="'.(int)$i['id_barang'].'">'.e($i['nama_barang']).' — tersedia '.(int)$i['tersedia'].' unit</option>';
echo '</select></label><label>Jumlah unit<input type="number" name="jumlah" min="1" max="3" value="1" required></label><label>Tanggal pinjam<input type="date" name="tgl_pinjam" value="'.date('Y-m-d').'" required></label><label>Rencana kembali<input type="date" name="tgl_kembali" min="'.date('Y-m-d').'" value="'.date('Y-m-d',strtotime('+2 day')).'" required></label><button class="btn primary" type="submit">Kirim pengajuan</button></form></section>';
page_footer();
