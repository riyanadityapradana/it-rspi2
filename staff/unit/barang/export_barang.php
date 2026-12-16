<?php
ob_start();
require_once __DIR__ . '/../../../config/koneksi.php';
require_once __DIR__ . '/../export_excel_helpers.php';
require_once __DIR__ . '/report_helpers.php';
try {
    $reportFilters = barang_report_filters($_GET);
    $result = mysqli_query($config, barang_report_sql($config, $reportFilters));
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo barang_report_escape($e->getMessage());
    exit;
}
excel_start((!empty($barangReportAdmin) ? 'data_barang_admin_' : 'data_barang_') . date('Ymd_His') . '.xls', 'Data Barang');
echo '<tr><td colspan="15">' . excel_text('Jenis: ' . ($reportFilters['jenis'] ?: 'Semua') . ' | Kondisi: ' . ($reportFilters['kondisi'] ?: 'Semua')
    . ' | Lokasi: ' . ($reportFilters['lokasi_filter'] === 'unit_it' ? 'Unit IT' : 'Semua Unit') . ' | Tahun penerimaan: ' . ($reportFilters['tahun'] ?: 'Semua')) . '</td></tr>';
?>
<tr>
    <th>No</th>
    <th>ID Barang</th>
    <th>Kode Inventaris</th>
    <th>Nama Barang</th>
    <th>Jenis Barang</th>
    <th>No. Seri / SN</th>
    <th>IP Address</th>
    <th>Jumlah</th>
    <th>Spesifikasi</th>
    <th>Tanggal Terima</th>
    <th>Kondisi</th>
    <th>Lokasi Saat Ini</th>
    <th>Lokasi Penyerahan Terakhir</th>
    <th>Kondisi Penyerahan</th>
    <th>Keterangan</th>
</tr>
<?php
$no = 1;
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $keterangan = $row['keterangan_penyerahan'] ?: $row['keterangan'];
        echo '<tr>';
        echo '<td>' . $no++ . '</td>';
        echo '<td class="text">' . excel_text($row['barang_id']) . '</td>';
        echo '<td class="text">' . excel_text($row['kode_inventaris']) . '</td>';
        echo '<td>' . excel_text($row['nama_barang']) . '</td>';
        echo '<td>' . excel_text($row['jenis_barang']) . '</td>';
        echo '<td class="text">' . excel_text($row['nomor_seri']) . '</td>';
        echo '<td class="text">' . excel_text($row['ip_address']) . '</td>';
        echo '<td>' . excel_text($row['jumlah']) . '</td>';
        echo '<td>' . excel_text($row['spesifikasi']) . '</td>';
        echo '<td>' . excel_text(excel_date($row['tanggal_terima'], 'd-m-Y')) . '</td>';
        echo '<td>' . excel_text($row['kondisi']) . '</td>';
        echo '<td>' . excel_text($row['lokasi_saat_ini']) . '</td>';
        echo '<td>' . excel_text($row['lokasi_penyerahan']) . '</td>';
        echo '<td>' . excel_text($row['kondisi_penyerahan']) . '</td>';
        echo '<td>' . excel_text($keterangan) . '</td>';
        echo '</tr>';
    }
}
if ($no === 1) echo '<tr><td colspan="15">Tidak ada data barang sesuai filter.</td></tr>';
echo '<tr><td colspan="15">Total Data: ' . ($no - 1) . ' barang</td></tr>';
excel_end();
