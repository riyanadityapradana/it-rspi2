<?php
require_once("../../../config/koneksi.php");
require_once __DIR__ . '/../../../staff/unit/kerusakan/barang_rusak_helpers.php';

$filters = barang_rusak_filters($_POST);
$unit = $filters['unit'];
$tanggal_mulai = $filters['tanggal_mulai'];
$tanggal_selesai = $filters['tanggal_selesai'];

$unit_name = '';
if ($unit !== '') {
    $unit_esc = mysqli_real_escape_string($config, $unit);
    $qname = mysqli_query($config, "SELECT nama_lokasi FROM tb_lokasi WHERE lokasi_id = '{$unit_esc}' LIMIT 1");
    if ($qname && ($row = mysqli_fetch_assoc($qname))) $unit_name = $row['nama_lokasi'];
}
$query = barang_rusak_sql($config, $filters);

$result = mysqli_query($config, $query);
if (!$result) {
    die('Query Error: '.mysqli_error($config));
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Print Barang Rusak</title>
    <style>
        body{font-family: Arial, sans-serif; font-size:13px}
        table{width:100%;border-collapse:collapse}
        th,td{border:1px solid #ccc;padding:6px;text-align:left}
        th{background:#f0f0f0}
        .filter{margin-bottom:12px}
    </style>
</head>
<body>
    <h3>Daftar Barang Rusak</h3>
    <div class="filter">
        <?php if (!empty($unit)): ?>
            <strong>Unit / Lokasi:</strong> <?= htmlspecialchars($unit_name ?: $unit) ?>
        <?php endif; ?>
        <?php if (!empty($tanggal_mulai)): ?>
            &nbsp; <strong>Dari:</strong> <?= htmlspecialchars(date('d/m/Y', strtotime($tanggal_mulai))) ?>
        <?php endif; ?>
        <?php if (!empty($tanggal_selesai)): ?>
            &nbsp; <strong>Sampai:</strong> <?= htmlspecialchars(date('d/m/Y', strtotime($tanggal_selesai))) ?>
        <?php endif; ?>
    </div>

    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Tanggal Lapor</th>
                <th>Unit / Lokasi</th>
                <th>Nama Barang</th>
                <th>Jenis</th>
                <th>No. Seri</th>
                <th>Deskripsi</th>
            </tr>
        </thead>
        <tbody>
            <?php $no=1; while($row = mysqli_fetch_assoc($result)): ?>
            <tr>
                <td><?= $no++ ?></td>
                <td><?= barang_rusak_tanggal_label($row, 'd/m/Y H:i') ?></td>
                <td><?= htmlspecialchars($row['unit_lokasi_nama']) ?></td>
                <td><?= htmlspecialchars($row['nama_barang']) ?><br><small>Kode: <?= htmlspecialchars($row['kode_inventaris'] ?? '-') ?></small></td>
                <td><?= htmlspecialchars($row['jenis_barang']) ?></td>
                <td><?= htmlspecialchars($row['nomor_seri'] ?? '-') ?></td>
                <td><?= htmlspecialchars($row['deskripsi_kerusakan'] ?? '-') ?></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>

    <script>
        window.onload = function(){ setTimeout(function(){ window.print(); }, 500); }
    </script>
</body>
</html>
