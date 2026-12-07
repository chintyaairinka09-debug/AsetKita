<?php
require_once __DIR__ . '/includes/auth.php'; require_login();
$search=trim($_GET['q']??'');
$sql='SELECT * FROM v_label_aset';
if($search!=='') $sql.=" WHERE kode_aset LIKE '%".$db->real_escape_string($search)."%' OR nama_barang LIKE '%".$db->real_escape_string($search)."%' OR lokasi LIKE '%".$db->real_escape_string($search)."%'";
$sql.=' ORDER BY kode_aset'; $rows=db_rows($sql);
$size=$_GET['size']??'medium';
if(!in_array($size,['medium','small','cable'],true)) $size='medium';
page_header('Cetak Label QR Aset');
echo '<section class="panel no-print"><form method="get" class="inline-form">';
echo '<input name="q" placeholder="Cari kode aset, barang, lokasi" value="'.e($search).'">';
echo '<button class="btn">Cari</button><a class="btn" href="label.php">Reset</a>';
echo '<select name="size">';
foreach(['medium'=>'50 x 25 mm','small'=>'30 x 15 mm','cable'=>'20 x 50 mm (flag kabel)'] as $key=>$label){
    echo '<option value="'.e($key).'"'.($size===$key?' selected':'').'>'.e($label).'</option>';
}
echo '</select><button class="btn primary" type="button" onclick="window.print()">Cetak semua hasil</button></form>';
echo '<p>QR Code setiap label berisi <strong>kode_aset</strong> saja. Barcode pabrik tetap menjadi identitas model barang.</p></section>';
echo '<div class="label-grid size-'.e($size).'">';
foreach($rows as $r){
    $code=e($r['kode_aset']);
    echo '<article class="asset-label"><div class="school-name">SMK PGRI 2 PONOROGO</div><div class="label-body"><div class="qr" data-code="'.$code.'"></div><div class="label-info"><strong>'.$code.'</strong><span>'.e($r['nama_barang']).'</span><small>'.e($r['lokasi'] ?: 'Lokasi belum diisi').'</small><small>'.e($r['kelompok_meja'] ?: 'Kelompok belum diisi').'</small></div></div><div class="label-foot">'.e($r['nama_kategori']).' · '.e($r['kondisi']).'</div></article>';
}
if(!$rows) echo '<p>Tidak ada data unit aset.</p>';
echo '</div><script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script><script>document.querySelectorAll(".qr").forEach(el=>{if(window.QRCode){new QRCode(el,{text:el.dataset.code,width:76,height:76,correctLevel:QRCode.CorrectLevel.M});}else{el.textContent="QR perlu koneksi internet";}});</script>';
page_footer();
