<?php
if (!isset($portalYearActivity, $portalYearActivityAvailable)) { http_response_code(404); return; }
$pttMonths = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Ags','Sep','Okt','Nov','Des'];
$pttPeak = max($portalYearActivity['months']);
$pttPeakMonth = $pttPeak ? $pttMonths[array_search($pttPeak, $portalYearActivity['months'], true)] : null;
?>
<link rel="stylesheet" href="../assets/dist/css/portal-ticket-year-trend.css">
<section class="card equal-card w-100 portal-year-trend-card" aria-labelledby="portal-year-trend-title">
  <div class="card-header ptt-header">
    <div class="ptt-heading">
      <span class="ptt-icon" aria-hidden="true"><i class="fas fa-chart-line"></i></span>
      <div>
        <h2 id="portal-year-trend-title">Tren Aktivitas Per Tahun</h2>
        <p>Portal Tiket IT</p>
      </div>
    </div>
    <span class="ptt-year"><?= (int) $portalYearActivity['year'] ?></span>
  </div>
  <div class="card-body ptt-body">
    <?php if (!$portalYearActivityAvailable): ?>
      <div class="ptt-unavailable" role="status"><i class="fas fa-chart-line" aria-hidden="true"></i>
        <strong>Tren tiket belum tersedia</strong><p>Silakan muat ulang halaman beberapa saat lagi.</p>
      </div>
    <?php else: ?>
      <div class="ptt-overview">
        <div><strong class="ptt-total"><?= number_format($portalYearActivity['total'], 0, ',', '.') ?></strong><span class="ptt-total-label">tiket masuk tahun ini</span></div>
        <span class="ptt-legend"><span aria-hidden="true"></span>Tiket masuk</span>
      </div>
      <div class="ptt-plot">
        <canvas id="portalTicketYearChart" role="img" aria-label="Tren jumlah tiket masuk Januari sampai Desember <?= (int) $portalYearActivity['year'] ?>. Rincian tersedia pada tabel setelah grafik."></canvas>
      </div>
      <p class="ptt-chart-fallback" id="portalYearChartFallback" hidden>Grafik belum dapat ditampilkan. Rincian jumlah tiket tersedia pada tabel berikut.</p>
      <table class="sr-only ptt-data" id="portalYearChartTable">
        <caption>Jumlah tiket Portal Tiket IT per bulan tahun <?= (int) $portalYearActivity['year'] ?></caption>
        <thead><tr><th scope="col">Bulan</th><th scope="col">Tiket masuk</th></tr></thead>
        <tbody><?php foreach ($pttMonths as $index => $month): ?>
          <tr><th scope="row"><?= $month ?></th><td><?= (int) $portalYearActivity['months'][$index] ?></td></tr>
        <?php endforeach; ?></tbody>
      </table>
      <noscript><style>.portal-year-trend-card .ptt-plot { display:none; }.portal-year-trend-card .ptt-data { position:static;width:100%;height:auto;clip:auto;overflow:visible; }</style></noscript>
      <div class="ptt-footer">
        <?php if ($pttPeak): ?>
          <span><i class="fas fa-chart-line" aria-hidden="true"></i> Bulan teraktif <strong><?= $pttPeakMonth ?></strong><span class="ptt-peak-count"><?= number_format($pttPeak, 0, ',', '.') ?> tiket</span></span>
        <?php else: ?>
          <span><i class="fas fa-inbox" aria-hidden="true"></i> Belum ada tiket masuk pada tahun ini.</span>
        <?php endif; ?>
        <small>Berdasarkan tanggal pengajuan · Jan–Des</small>
      </div>
      <script type="application/json" id="portalTicketYearData"><?= json_encode(['labels' => $pttMonths, 'counts' => $portalYearActivity['months'], 'year' => $portalYearActivity['year']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <?php endif; ?>
  </div>
</section>
