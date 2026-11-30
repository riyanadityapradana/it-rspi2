<?php
// Data disiapkan oleh beranda; tampilan ini tidak membuka koneksi tambahan.
if (!isset($portalTicketCounts, $portalTicketAvailable)) { http_response_code(404); return; }
$portalChartThemes = ['Menunggu Analisis' => 'waiting', 'Dikerjakan' => 'working', 'Selesai' => 'done'];
$portalChartTotal = array_sum($portalTicketCounts);
$portalChartPeak = max($portalTicketCounts);
$portalChartRoughStep = max(1, (int) ceil($portalChartPeak / 4));
$portalChartMagnitude = pow(10, floor(log10($portalChartRoughStep)));
foreach ([1, 2, 5, 10] as $factor) {
    $portalChartStep = (int) ($factor * $portalChartMagnitude);
    if ($portalChartStep >= $portalChartRoughStep) break;
}
$portalChartMax = $portalChartStep * 4;
?>
<link rel="stylesheet" href="../assets/dist/css/portal-ticket-dashboard.css">
<section class="card dashboard-card ptd-card" aria-labelledby="portal-ticket-chart-title">
  <div class="card-header ptd-header">
    <div class="ptd-heading">
      <span class="ptd-icon" aria-hidden="true"><i class="fas fa-ticket-alt"></i></span>
      <div>
        <h2 class="section-title" id="portal-ticket-chart-title">Portal Tiket</h2>
        <p class="section-subtitle">Pantau antrean dan penyelesaian layanan IT.</p>
      </div>
    </div>
    <?php if ($portalTicketAvailable): ?>
      <a href="dashboard_staff.php?unit=portal_tiket" class="ptd-open">Lihat tiket <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
    <?php endif; ?>
  </div>
  <div class="card-body">
    <?php if (!$portalTicketAvailable): ?>
      <div class="ptd-unavailable" role="status">
        <i class="fas fa-chart-bar" aria-hidden="true"></i>
        <strong>Ringkasan tiket belum tersedia</strong>
        <p>Silakan muat ulang halaman beberapa saat lagi.</p>
      </div>
    <?php else: ?>
      <div class="ptd-overview">
        <div class="ptd-total"><strong><?= number_format($portalChartTotal, 0, ',', '.') ?></strong><span>tiket pada tiga status di bawah</span></div>
        <span class="ptd-period"><i class="far fa-calendar-alt" aria-hidden="true"></i> Semua periode</span>
      </div>
      <div class="ptd-chart" role="group" aria-label="Grafik batang jumlah tiket per status">
        <div class="ptd-axis" aria-hidden="true">
          <?php for ($tick = 4; $tick >= 0; --$tick): ?>
            <span style="top:<?= (4 - $tick) * 25 ?>%">
              <?= number_format($tick * $portalChartStep, 0, ',', '.') ?>
            </span>
          <?php endfor; ?>
        </div>
        <div class="ptd-grid" aria-hidden="true"></div>
        <div class="ptd-columns">
          <?php foreach ($portalTicketCounts as $status => $count): ?>
            <a class="ptd-column ptd-<?= $portalChartThemes[$status] ?>"
               href="<?= htmlspecialchars('dashboard_staff.php?unit=portal_tiket&status=' . rawurlencode($status), ENT_QUOTES, 'UTF-8') ?>"
               aria-label="<?= htmlspecialchars($status . ': ' . number_format($count, 0, ',', '.') . ' tiket. Lihat daftar tiket.', ENT_QUOTES, 'UTF-8') ?>"
               style="--ptd-bar-height:<?= number_format($count / $portalChartMax * 100, 4, '.', '') ?>%">
              <span class="ptd-bar-slot" aria-hidden="true">
                <span class="ptd-bar"><strong class="ptd-value"><?= number_format($count, 0, ',', '.') ?></strong></span>
              </span>
              <span class="ptd-label" aria-hidden="true"><span class="ptd-dot"></span><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
      <p class="ptd-note"><i class="fas <?= $portalChartTotal ? 'fa-mouse-pointer' : 'fa-inbox' ?>" aria-hidden="true"></i>
        <?= $portalChartTotal ? 'Pilih batang untuk melihat tiket sesuai status.' : 'Belum ada tiket pada ketiga status ini.' ?>
      </p>
    <?php endif; ?>
  </div>
</section>
