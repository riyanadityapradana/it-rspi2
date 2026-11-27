<?php
if (!defined('INDIKATOR_MUTU_UNIT_INTERNAL') || !INDIKATOR_MUTU_UNIT_INTERNAL
    || !isset($config) || session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['id_user'])
    || !in_array($_SESSION['role'] ?? '', ['Staff', 'Kepala Ruangan'], true)) {
    http_response_code(403);
    echo '<div class="alert alert-danger">Akses Indikator Mutu Unit ditolak.</div>';
    return;
}
?>
<link rel="stylesheet" href="../assets/dist/css/indikator-mutu-unit.css">
<section class="content imu" aria-labelledby="imu-heading" data-imu>
  <h1 id="imu-heading"><i class="fas fa-chart-line mr-2" aria-hidden="true"></i>Rekapitulasi Indikator Mutu Unit IT</h1>
  <div class="imu-tabs" role="tablist" aria-label="Navigasi Indikator Mutu Unit">
    <button type="button" id="imu-tab-harian" class="imu-tab active" role="tab" aria-selected="true" aria-controls="imu-panel-harian" tabindex="0">Input Harian</button>
    <button type="button" id="imu-tab-bulanan" class="imu-tab" role="tab" aria-selected="false" aria-controls="imu-panel-bulanan" tabindex="-1">Laporan Bulanan</button>
  </div>
  <div id="imu-panel-harian" class="imu-panel" role="tabpanel" aria-labelledby="imu-tab-harian" tabindex="0">
    <div class="card">
      <div class="card-header"><h2 class="card-title">Input Harian</h2></div>
      <div class="card-body">
        <div class="imu-period">
          <label for="imu-tanggal">Tanggal pencatatan</label>
          <input type="date" id="imu-tanggal" class="form-control" value="<?= date('Y-m-d') ?>">
        </div>
        <div class="imu-empty">
          <i class="far fa-edit" aria-hidden="true"></i>
          <h3>Pencatatan indikator harian</h3>
          <p class="mb-0">Formulir pencatatan indikator harian belum tersedia.</p>
        </div>
      </div>
    </div>
  </div>
  <div id="imu-panel-bulanan" class="imu-panel" role="tabpanel" aria-labelledby="imu-tab-bulanan" tabindex="0" hidden>
    <div class="card">
      <div class="card-header"><h2 class="card-title">Laporan Bulanan</h2></div>
      <div class="card-body">
        <div class="imu-period">
          <label for="imu-bulan">Periode laporan</label>
          <input type="month" id="imu-bulan" class="form-control" value="<?= date('Y-m') ?>">
        </div>
        <div class="imu-empty">
          <i class="far fa-chart-bar" aria-hidden="true"></i>
          <h3>Rekapitulasi bulanan</h3>
          <p class="mb-0">Rekap capaian indikator untuk periode bulanan belum tersedia.</p>
        </div>
        <div class="imu-evaluation">
          <h3>Evaluasi dan tindak lanjut</h3>
          <p class="mb-0">Evaluasi capaian dan tindak lanjut akan ditampilkan setelah data indikator dan aturan perhitungan tersedia.</p>
        </div>
      </div>
    </div>
  </div>
  <noscript><p class="alert alert-warning mt-3">Aktifkan JavaScript untuk berpindah tab Input Harian dan Laporan Bulanan.</p></noscript>
</section>
<script src="../assets/dist/js/indikator-mutu-unit.js" defer></script>
