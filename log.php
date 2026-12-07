<?php
require_once __DIR__ . '/includes/auth.php'; require_role(['admin']);
$rows=db_rows('SELECT l.id_log,u.nama_lengkap,l.aktivitas,l.keterangan,l.waktu FROM log_aktivitas l LEFT JOIN users u ON l.id_user=u.id_user ORDER BY l.id_log DESC LIMIT 300');
page_header('Log Aktivitas');
echo '<section class="panel"><div class="table-wrap"><table><thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th><th>Keterangan</th></tr></thead><tbody>'; foreach($rows as $r) echo '<tr><td>'.e($r['waktu']).'</td><td>'.e($r['nama_lengkap']??'Pengguna dihapus').'</td><td>'.e($r['aktivitas']).'</td><td>'.e($r['keterangan']).'</td></tr>'; echo '</tbody></table></div></section>'; page_footer();
