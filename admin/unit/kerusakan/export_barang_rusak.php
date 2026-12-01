<?php
ob_start();
require_once('../../../config/koneksi.php');
require_once __DIR__ . '/../../../staff/unit/kerusakan/barang_rusak_helpers.php';
require_once(__DIR__ . '/../export_excel_helpers.php');

$filters = barang_rusak_filters($_GET);

$sql = barang_rusak_sql($config, $filters);

$result = mysqli_query($config, $sql);

excel_start('data_barang_rusak_admin_' . date('Ymd_His') . '.xls', 'Data Barang Rusak');
?>
<tr>
    <th>No</th>
    <th>ID Perbaikan</th>
    <th>ID Barang</th>
    <th>Kode Inventaris</th>
    <th>Nama Barang</th>
    <th>Jenis Barang</th>
    <th>No. Seri / SN</th>
    <th>Lokasi Barang</th>
    <th>Unit / Lokasi</th>
    <th>Tanggal Lapor</th>
    <th>Kondisi</th>
    <th>Deskripsi Kerusakan</th>
</tr>
<?php
$no = 1;
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        echo '<tr>';
        echo '<td>' . $no++ . '</td>';
        echo '<td class="text">' . excel_text($row['perbaikan_id'] ?? '-') . '</td>';
        echo '<td class="text">' . excel_text($row['barang_id']) . '</td>';
        echo '<td class="text">' . excel_text($row['kode_inventaris']) . '</td>';
        echo '<td>' . excel_text($row['nama_barang']) . '</td>';
        echo '<td>' . excel_text($row['jenis_barang']) . '</td>';
        echo '<td class="text">' . excel_text($row['nomor_seri']) . '</td>';
        echo '<td>' . excel_text($row['lokasi_barang']) . '</td>';
        echo '<td>' . excel_text($row['unit_lokasi_nama']) . '</td>';
        echo '<td>' . excel_text(barang_rusak_tanggal_label($row)) . '</td>';
        echo '<td>' . excel_text($row['kondisi']) . '</td>';
        echo '<td>' . excel_text($row['deskripsi_kerusakan'] ?? '-') . '</td>';
        echo '</tr>';
    }
}
excel_end();
