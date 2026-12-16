<?php
if (!isset($result, $reportFilters)) { http_response_code(404); exit; }
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Laporan Data Barang</title>
  <style>
    *{box-sizing:border-box}body{margin:0;background:#f4f6f9;color:#17212d;font:13px Arial,sans-serif}
    .container{max-width:1220px;margin:24px auto;background:white;padding:24px;border:1px solid #dfe4ea;border-radius:10px}
    .kop-surat{display:flex;align-items:center;gap:18px;border-bottom:3px double #333;padding-bottom:16px}
    .kop-logo{width:110px;flex-shrink:0}.kop-logo img{max-width:100%;height:auto}.kop-text{flex:1;text-align:center}
    .kop-text h1{font-size:22px;margin:0 0 5px}.kop-text h2{font-size:19px;margin:0 0 8px}.kop-text p{font-size:11px;margin:4px 0;line-height:1.5}
    .report-title{text-align:center;margin:22px 0 16px}.report-title h3{margin:0;font-size:19px}
    .filter-info{display:flex;flex-wrap:wrap;gap:8px 18px;padding:12px;border:1px solid #dae1e9;border-radius:6px;background:#f8fafc;margin-bottom:16px;font-size:12px}
    .table-scroll{overflow-x:auto}table{width:100%;border-collapse:collapse;table-layout:fixed;min-width:950px}
    th,td{border:1px solid #bac3ce;padding:8px 6px;text-align:left;vertical-align:top;overflow-wrap:anywhere;line-height:1.45}
    th{background:#e8edf3;font-size:11px}td{font-size:11px}thead{display:table-header-group}tbody tr:nth-child(even){background:#f8fafc}
    .no{width:4%}.kode{width:12%}.nama{width:14%}.jenis{width:10%}.seri{width:10%}.jumlah{width:5%}.tanggal{width:8%}.kondisi{width:9%}.lokasi{width:10%}
    .footer{margin-top:18px;display:flex;justify-content:space-between;gap:12px;font-size:12px}.no-print{text-align:center;margin-top:24px}
    .btn{display:inline-block;border:0;border-radius:5px;padding:10px 18px;background:#1266b1;color:white;cursor:pointer;margin:4px}.btn-secondary{background:#626f7b}
    .empty{text-align:center;padding:24px;color:#586776}.status-rusak{color:#b42318;font-weight:bold}.status-perbaikan{color:#965900;font-weight:bold}
    @media(max-width:600px){.container{margin:8px;padding:14px}.kop-surat{gap:10px;align-items:flex-start}.kop-logo{width:64px}.kop-text h1{font-size:15px}.kop-text h2{font-size:14px}.kop-text p{font-size:10px}.footer{flex-wrap:wrap}}
    @page{size:A4 landscape;margin:10mm}
    @media print{body{background:white;color:black}.container{border:0;border-radius:0;max-width:none;padding:0;margin:0}.no-print{display:none}.table-scroll{overflow:visible}table{min-width:0}th,td{font-size:8pt;padding:5px;line-height:1.35}tbody tr{break-inside:avoid}.filter-info{background:white}.kop-logo{width:90px}.kop-text h1{font-size:17px}.kop-text h2{font-size:16px}}
  </style>
</head>
<body>
<main class="container">
  <header class="kop-surat">
    <div class="kop-logo"><img src="../../../assets/img/logo.jpg" alt="Logo RSPI"></div>
    <div class="kop-text">
      <h1>PT. PELITA INSANI MULIA</h1>
      <h2>RUMAH SAKIT PELITA INSANI MARTAPURA</h2>
      <p>Terakreditasi KARS Versi SNARS Edisi 1 Tingkat Madya</p>
      <p>Jl. Sekumpul No. 66 Martapura - Telp. (0511) 4722210, 4722220, Kalimantan Selatan</p>
      <p>Fax. (0511) 4722230, Emergency Call (0511) 4722222, Email: rs.pelitainsani@gmail.com</p>
      <p>Website: www.pelitainsani.com</p>
    </div>
  </header>
  <div class="report-title"><h3>LAPORAN DATA BARANG</h3></div>
  <div class="filter-info">
    <span>Jenis: <strong><?= barang_report_escape($reportFilters['jenis'] ?: 'Semua Jenis') ?></strong></span>
    <span>Kondisi: <strong><?= barang_report_escape($reportFilters['kondisi'] ?: 'Semua Kondisi') ?></strong></span>
    <span>Lokasi saat ini: <strong><?= $reportFilters['lokasi_filter'] === 'unit_it' ? 'Unit IT Saja' : 'Semua Unit' ?></strong></span>
    <span>Tahun penerimaan: <strong><?= barang_report_escape($reportFilters['tahun'] ?: 'Semua Tahun') ?></strong></span>
  </div>
  <div class="table-scroll">
    <table id="reportBarang">
      <thead><tr>
        <th class="no">No</th><th class="kode">Kode Inventaris</th><th class="nama">Nama Barang</th>
        <th class="jenis">Jenis Barang</th><th class="seri">Nomor Seri</th><th class="jumlah">Jumlah</th>
        <th>Spesifikasi</th><th class="tanggal">Tanggal Terima</th><th class="kondisi">Kondisi</th><th class="lokasi">Lokasi Saat Ini</th><th>Keterangan</th>
      </tr></thead>
      <tbody>
      <?php $reportCount = 0; while ($row = mysqli_fetch_assoc($result)): ++$reportCount; ?>
        <tr data-barang-id="<?= (int) $row['barang_id'] ?>">
          <td><?= $reportCount ?></td>
          <td><?= barang_report_escape($row['kode_inventaris']) ?></td>
          <td><?= barang_report_escape($row['nama_barang']) ?></td>
          <td><?= barang_report_escape($row['jenis_barang']) ?></td>
          <td><?= barang_report_escape($row['nomor_seri']) ?></td>
          <td><?= barang_report_escape($row['jumlah']) ?></td>
          <td><?= nl2br(barang_report_escape($row['spesifikasi'])) ?></td>
          <td><?= barang_report_escape(barang_report_date($row['tanggal_terima'])) ?></td>
          <td class="<?= strtolower(trim((string) $row['kondisi'])) === 'rusak' ? 'status-rusak' : (strtolower(trim((string) $row['kondisi'])) === 'dalam perbaikan' ? 'status-perbaikan' : '') ?>"><?= barang_report_escape(barang_normalize_kondisi($row['kondisi']) ?: '-') ?></td>
          <td><?= barang_report_escape($row['lokasi_saat_ini'] ?: 'Belum ada lokasi') ?></td>
          <td><?= nl2br(barang_report_escape($row['keterangan_penyerahan'] ?: $row['keterangan'])) ?></td>
        </tr>
      <?php endwhile; ?>
      <?php if ($reportCount === 0): ?><tr><td colspan="11" class="empty">Tidak ada data barang sesuai filter.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <footer class="footer"><span>Dicetak pada: <?= date('d/m/Y H:i:s') ?></span><strong>Total Data: <?= $reportCount ?> barang</strong></footer>
  <div class="no-print"><button type="button" class="btn" onclick="window.print()">Cetak</button><button type="button" class="btn btn-secondary" onclick="window.close()">Tutup</button></div>
</main>
<script>window.addEventListener('load', function () { window.print(); });</script>
</body>
</html>
