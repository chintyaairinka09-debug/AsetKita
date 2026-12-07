<?php
require_once __DIR__ . '/includes/auth.php'; require_role(['admin']);
$prefixes=['PC','RTR','MON','SWT','KBD','PRJ','MSE','MTR','LPT','TLS'];
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 $nama=trim($_POST['nama_barang']??''); $kode=strtoupper(trim($_POST['kode_barang']??'')); $kategori=(int)($_POST['id_kategori']??0); $prefix=strtoupper(trim($_POST['prefix']??'')); $qty=(int)($_POST['jumlah_unit']??0); $barcode=trim($_POST['barcode_pabrik']??''); $tahun=(int)($_POST['tahun_perolehan']??0); $lokasi=trim($_POST['lokasi']??''); $kelompok=trim($_POST['kelompok_meja']??'');
 if($nama==='' || !preg_match('/^[A-Z0-9-]{3,20}$/',$kode) || !in_array($prefix,$prefixes,true) || $kategori<1 || $qty<1 || $qty>300){ flash('error','Periksa nama, kode barang, kategori, prefix, dan jumlah unit (1–300).'); redirect('barang.php'); }
 try {
  $db->begin_transaction();
  $stmt=$db->prepare('INSERT INTO barang(id_kategori,kode_barang,barcode_pabrik,nama_barang) VALUES(?,?,?,?)');
  $barcodeVal=$barcode===''?null:$barcode; $stmt->bind_param('isss',$kategori,$kode,$barcodeVal,$nama); $stmt->execute(); $newId=$db->insert_id; $stmt->close();
  $like=$prefix.'-%'; $q=$db->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(kode_aset,'-',-1) AS UNSIGNED)),0) AS max_no FROM unit_barang WHERE kode_aset LIKE ?"); $q->bind_param('s',$like); $q->execute(); $last=(int)$q->get_result()->fetch_assoc()['max_no']; $q->close();
  $ins=$db->prepare("INSERT INTO unit_barang(id_barang,kode_aset,tahun_perolehan,lokasi,kelompok_meja) VALUES(?,?,?,?,?)");
  $tahunVal=$tahun>0?$tahun:null;
  for($i=1;$i<=$qty;$i++){ $asset=sprintf('%s-%04d',$prefix,$last+$i); $ins->bind_param('isiss',$newId,$asset,$tahunVal,$lokasi,$kelompok); $ins->execute(); }
  $ins->close(); $db->commit(); flash('success',"Barang ditambahkan dengan $qty unit baru.");
 } catch(Throwable $e){ $db->rollback(); flash('error',$e->getMessage()); }
 redirect('barang.php');
}
$cats=db_rows("SELECT k.id_kategori,k.nama_kategori,COUNT(DISTINCT b.id_barang) jumlah_jenis,COUNT(u.id_unit) jumlah_unit FROM kategori k LEFT JOIN barang b ON k.id_kategori=b.id_kategori LEFT JOIN unit_barang u ON b.id_barang=u.id_barang GROUP BY k.id_kategori,k.nama_kategori ORDER BY k.nama_kategori");
$selected=isset($_GET['kategori'])?(int)$_GET['kategori']:0;
$sql="SELECT b.id_barang,b.kode_barang,b.nama_barang,k.nama_kategori,COUNT(u.id_unit) total_unit FROM barang b JOIN kategori k ON b.id_kategori=k.id_kategori LEFT JOIN unit_barang u ON b.id_barang=u.id_barang";
if($selected>0) $sql.=" WHERE k.id_kategori=".$selected;
$sql.=" GROUP BY b.id_barang,b.kode_barang,b.nama_barang,k.nama_kategori ORDER BY b.id_barang DESC";
$rows=db_rows($sql);
$icons=['Komputer'=>'💻','Jaringan'=>'🌐','Elektronika'=>'🔌','Presentasi'=>'📽️'];
page_header('Kategori & Barang');
echo '<section class="panel"><h2>🌈 Pilih kategori barang</h2><p style="color:#89839b;margin-top:-8px">Klik kartu kategori untuk melihat barang di dalamnya.</p><div class="category-grid">';
foreach($cats as $c){$active=$selected===(int)$c['id_kategori']?' active':'';$url='barang.php?kategori='.(int)$c['id_kategori'];$icon=$icons[$c['nama_kategori']]??'🧸';echo '<a class="category-card'.$active.'" href="'.e($url).'"><span class="cat-icon">'.$icon.'</span><strong>'.e($c['nama_kategori']).'</strong><small>'.(int)$c['jumlah_jenis'].' jenis barang · '.(int)$c['jumlah_unit'].' unit aset</small></a>';}
echo '<a class="category-card'.($selected===0?' active':'').'" href="barang.php"><span class="cat-icon">🪄</span><strong>Semua kategori</strong><small>Lihat seluruh jenis barang</small></a></div></section>';
echo '<section class="panel"><h2>➕ Tambah jenis barang dan unit fisik</h2><form method="post" class="form-grid"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><label>Nama barang<input name="nama_barang" required></label><label>Kode barang<input name="kode_barang" placeholder="BRG-009" required></label><label>Kategori<select name="id_kategori" required><option value="">Pilih kategori</option>';
foreach($cats as $c) echo '<option value="'.(int)$c['id_kategori'].'">'.e($c['nama_kategori']).'</option>';
echo '</select></label><label>Prefix kode aset<select name="prefix">'; foreach($prefixes as $p) echo '<option>'.e($p).'</option>'; echo '</select></label><label>Jumlah unit<input type="number" name="jumlah_unit" min="1" max="300" value="1" required></label><label>Barcode pabrik (opsional)<input name="barcode_pabrik" placeholder="Isi barcode asli produk"></label><label>Tahun perolehan<input type="number" name="tahun_perolehan" min="2000" max="2100" placeholder="Contoh: 2026"></label><label>Lokasi<input name="lokasi" placeholder="Contoh: Lab RPL"></label><label>Kelompok/meja<input name="kelompok_meja" placeholder="Contoh: RPL1-M07"></label><button class="btn primary">💾 Simpan barang dan buat kode aset</button></form></section>';
$title=$selected>0?'Barang dalam kategori terpilih':'Semua jenis barang';
echo '<section class="panel"><h2>🧸 '.$title.'</h2><div class="table-wrap"><table><thead><tr><th>Kode</th><th>Nama</th><th>Kategori</th><th>Total unit</th><th>Detail</th></tr></thead><tbody>';
foreach($rows as $r) echo '<tr><td>'.e($r['kode_barang']).'</td><td>'.e($r['nama_barang']).'</td><td>'.e($r['nama_kategori']).'</td><td>'.(int)$r['total_unit'].'</td><td><a class="btn" href="unit.php?barang='.(int)$r['id_barang'].'">🔎 Lihat unit</a></td></tr>';
if(!$rows) echo '<tr><td colspan="5"><div class="empty-state"><span>🧺</span>Belum ada barang di kategori ini.</div></td></tr>';
echo '</tbody></table></div></section>';
page_footer();
