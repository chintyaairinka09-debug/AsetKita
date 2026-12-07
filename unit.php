<?php
require_once __DIR__ . '/includes/auth.php';
require_role(['admin']);

$icons = [
    'Komputer' => '💻',
    'Jaringan' => '🌐',
    'Elektronika' => '🔌',
    'Presentasi' => '📽️'
];

$selectedCategory = isset($_GET['kategori']) ? (int)$_GET['kategori'] : 0;
$selectedBarang = isset($_GET['barang']) ? (int)$_GET['barang'] : 0;

// Simpan detail unit, lalu kembali ke kategori/barang yang sedang dibuka.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int)($_POST['id_unit'] ?? 0);
    $serial = trim($_POST['nomor_seri'] ?? '');
    $tahun = (int)($_POST['tahun_perolehan'] ?? 0);
    $lokasi = trim($_POST['lokasi'] ?? '');
    $kelompok = trim($_POST['kelompok_meja'] ?? '');
    $returnCategory = (int)($_POST['kategori'] ?? 0);
    $returnBarang = (int)($_POST['barang'] ?? 0);

    try {
        $stmt = $db->prepare('UPDATE unit_barang SET nomor_seri=?, tahun_perolehan=?, lokasi=?, kelompok_meja=? WHERE id_unit=?');
        $serialVal = $serial === '' ? null : $serial;
        $tahunVal = $tahun > 0 ? $tahun : null;
        $stmt->bind_param('sissi', $serialVal, $tahunVal, $lokasi, $kelompok, $id);
        $stmt->execute();
        $stmt->close();
        flash('success', 'Detail unit berhasil diperbarui.');
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
    }

    $url = 'unit.php';
    if ($returnCategory > 0) $url .= '?kategori=' . $returnCategory;
    if ($returnBarang > 0) $url .= ($returnCategory > 0 ? '&' : '?') . 'barang=' . $returnBarang;
    redirect($url);
}

// Kartu kategori: setiap kategori menampilkan jumlah jenis barang dan unit fisiknya.
$categories = db_rows("SELECT k.id_kategori, k.nama_kategori,
    COUNT(DISTINCT b.id_barang) AS jumlah_jenis,
    COUNT(DISTINCT ub.id_unit) AS jumlah_unit
    FROM kategori k
    LEFT JOIN barang b ON b.id_kategori = k.id_kategori
    LEFT JOIN unit_barang ub ON ub.id_barang = b.id_barang
    GROUP BY k.id_kategori, k.nama_kategori
    ORDER BY k.nama_kategori");

// Pastikan barang yang dipilih memang berada di kategori yang sedang dibuka.
if ($selectedBarang > 0) {
    $belong = db_one('SELECT id_kategori FROM barang WHERE id_barang=' . $selectedBarang . ' LIMIT 1');
    if ($belong) {
        if ($selectedCategory === 0) $selectedCategory = (int)$belong['id_kategori'];
        if ((int)$belong['id_kategori'] !== $selectedCategory) $selectedBarang = 0;
    } else {
        $selectedBarang = 0;
    }
}

page_header('Detail Unit Aset');

echo '<section class="panel">';
echo '<h2>🗂️ Pilih kategori aset</h2>';
echo '<p style="color:#89839b;margin-top:-8px">Pilih kategori untuk melihat jenis barang, lalu pilih barang untuk membuka daftar unit aset satu per satu.</p>';
echo '<div class="category-grid">';
foreach ($categories as $category) {
    $idCategory = (int)$category['id_kategori'];
    $active = ($selectedCategory === $idCategory) ? ' active' : '';
    $icon = $icons[$category['nama_kategori']] ?? '🧸';
    $url = 'unit.php?kategori=' . $idCategory;
    echo '<a class="category-card' . $active . '" href="' . e($url) . '">';
    echo '<span class="cat-icon">' . $icon . '</span>';
    echo '<strong>' . e($category['nama_kategori']) . '</strong>';
    echo '<small>' . (int)$category['jumlah_jenis'] . ' jenis barang · ' . (int)$category['jumlah_unit'] . ' unit aset</small>';
    echo '</a>';
}
echo '<a class="category-card' . ($selectedCategory === 0 ? ' active' : '') . '" href="unit.php"><span class="cat-icon">🪄</span><strong>Semua kategori</strong><small>Lihat semua jenis barang</small></a>';
echo '</div></section>';

// Setelah kategori dipilih, tampilkan kartu barang yang termasuk kategori tersebut.
if ($selectedCategory > 0) {
    $categoryName = db_one('SELECT nama_kategori FROM kategori WHERE id_kategori=' . $selectedCategory . ' LIMIT 1');
    $products = db_rows("SELECT b.id_barang, b.nama_barang, b.kode_barang,
        COUNT(ub.id_unit) AS jumlah_unit,
        SUM(CASE WHEN ub.status_unit='tersedia' THEN 1 ELSE 0 END) AS tersedia,
        SUM(CASE WHEN ub.status_unit='menunggu' THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN ub.status_unit='dipinjam' THEN 1 ELSE 0 END) AS dipinjam,
        SUM(CASE WHEN ub.status_unit='perbaikan' THEN 1 ELSE 0 END) AS perbaikan
        FROM barang b
        LEFT JOIN unit_barang ub ON ub.id_barang=b.id_barang
        WHERE b.id_kategori=" . $selectedCategory . "
        GROUP BY b.id_barang, b.nama_barang, b.kode_barang
        ORDER BY b.nama_barang");

    echo '<section class="panel">';
    echo '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">';
    echo '<h2>📦 Barang dalam kategori ' . e($categoryName['nama_kategori'] ?? 'Terpilih') . '</h2>';
    echo '<a class="btn" href="unit.php">← Kembali ke semua kategori</a>';
    echo '</div>';
    echo '<p style="color:#89839b;margin-top:-8px">Klik kartu barang untuk melihat kode aset dan detail setiap unit fisik.</p>';
    echo '<div class="category-grid">';
    foreach ($products as $product) {
        $idBarang = (int)$product['id_barang'];
        $active = ($selectedBarang === $idBarang) ? ' active' : '';
        $productIcon = '🧰';
        $name = strtolower($product['nama_barang']);
        if (str_contains($name, 'laptop') || str_contains($name, 'komputer') || str_contains($name, 'pc')) $productIcon = '💻';
        elseif (str_contains($name, 'router') || str_contains($name, 'switch')) $productIcon = '🌐';
        elseif (str_contains($name, 'proyektor')) $productIcon = '📽️';
        elseif (str_contains($name, 'mouse')) $productIcon = '🖱️';
        elseif (str_contains($name, 'multimeter') || str_contains($name, 'solder')) $productIcon = '🔌';
        $url = 'unit.php?kategori=' . $selectedCategory . '&barang=' . $idBarang;
        echo '<a class="category-card' . $active . '" href="' . e($url) . '">';
        echo '<span class="cat-icon">' . $productIcon . '</span>';
        echo '<strong>' . e($product['nama_barang']) . '</strong>';
        echo '<small>' . e($product['kode_barang']) . ' · ' . (int)$product['jumlah_unit'] . ' unit aset</small>';
        echo '<small>✅ ' . (int)$product['tersedia'] . ' tersedia · 💌 ' . (int)$product['menunggu'] . ' menunggu</small>';
        echo '<small>📤 ' . (int)$product['dipinjam'] . ' dipinjam · 🛠️ ' . (int)$product['perbaikan'] . ' perbaikan</small>';
        echo '</a>';
    }
    if (!$products) echo '<div class="empty-state"><span>🧺</span>Belum ada barang pada kategori ini.</div>';
    echo '</div></section>';
}

// Setelah kartu barang dipilih, tampilkan tabel unit fisik milik barang tersebut.
if ($selectedBarang > 0) {
    $selectedProduct = db_one('SELECT nama_barang, kode_barang FROM barang WHERE id_barang=' . $selectedBarang . ' LIMIT 1');
    $rows = db_rows("SELECT ub.id_unit, ub.kode_aset, ub.nomor_seri, ub.tahun_perolehan,
        ub.lokasi, ub.kelompok_meja, ub.status_unit, ub.kondisi
        FROM unit_barang ub
        WHERE ub.id_barang=" . $selectedBarang . "
        ORDER BY ub.kode_aset");

    echo '<section class="panel">';
    echo '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">';
    echo '<div><h2>🔖 Unit fisik: ' . e($selectedProduct['nama_barang'] ?? '') . '</h2><p style="color:#89839b;margin:0">Kode barang: ' . e($selectedProduct['kode_barang'] ?? '') . '</p></div>';
    echo '<a class="btn" href="unit.php?kategori=' . $selectedCategory . '">← Kembali ke daftar barang</a>';
    echo '</div>';
    echo '<p style="color:#89839b">Lengkapi nomor seri, tahun perolehan, lokasi, dan kelompok/meja. Kode aset dibuat unik untuk setiap unit dan tidak dapat diubah dari halaman ini.</p>';
    echo '<div class="table-wrap"><table><thead><tr><th>Kode aset</th><th>Status</th><th>Kondisi</th><th>Nomor seri</th><th>Tahun</th><th>Lokasi</th><th>Kelompok/meja</th><th>Simpan</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $formId = 'unitform' . (int)$r['id_unit'];
        echo '<tr><td><form id="' . $formId . '" method="post">';
        echo '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
        echo '<input type="hidden" name="id_unit" value="' . (int)$r['id_unit'] . '">';
        echo '<input type="hidden" name="kategori" value="' . $selectedCategory . '">';
        echo '<input type="hidden" name="barang" value="' . $selectedBarang . '">';
        echo '</form>' . e($r['kode_aset']) . '</td>';
        echo '<td><span class="pill">' . e($r['status_unit']) . '</span></td>';
        echo '<td>' . e($r['kondisi'] ?? '-') . '</td>';
        echo '<td><input form="' . $formId . '" name="nomor_seri" value="' . e($r['nomor_seri']) . '" placeholder="Nomor seri"></td>';
        echo '<td><input form="' . $formId . '" type="number" name="tahun_perolehan" min="2000" max="2100" value="' . e($r['tahun_perolehan']) . '" style="width:100px"></td>';
        echo '<td><input form="' . $formId . '" name="lokasi" value="' . e($r['lokasi']) . '" placeholder="Lab RPL"></td>';
        echo '<td><input form="' . $formId . '" name="kelompok_meja" value="' . e($r['kelompok_meja']) . '" placeholder="RPL1-M07"></td>';
        echo '<td><button form="' . $formId . '" class="btn primary">💾 Simpan</button></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="8"><div class="empty-state"><span>🧺</span>Belum ada unit fisik untuk barang ini.</div></td></tr>';
    echo '</tbody></table></div></section>';
}

if ($selectedCategory === 0) {
    echo '<section class="panel"><div class="empty-state"><span>👆</span>Pilih salah satu kategori di atas untuk mulai melihat detail unit aset.</div></section>';
}

page_footer();
