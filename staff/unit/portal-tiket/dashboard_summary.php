<?php
require_once __DIR__ . '/access.php';
require_once __DIR__ . '/../../../config/portal_tiket.php';

function pti_dashboard_counts($authDb, $session)
{
    if (!pti_internal_user($authDb, $session)) {
        throw new DomainException('Akses ringkasan Portal Tiket ditolak.');
    }

    $counts = ['Menunggu Analisis' => 0, 'Dikerjakan' => 0, 'Selesai' => 0];
    // Hitung header tiket sekali, dari koneksi yang sama dengan antrean Portal Tiket.
    $result = pt_connection()->query("SELECT status_tiket, COUNT(*) AS total
        FROM tiket_pengajuan
        WHERE status_tiket IN ('Menunggu Analisis', 'Dikerjakan', 'Selesai')
        GROUP BY status_tiket");
    while ($row = $result->fetch_assoc()) {
        if (array_key_exists($row['status_tiket'], $counts)) {
            $counts[$row['status_tiket']] = (int) $row['total'];
        }
    }
    $result->free();
    return $counts;
}

function pti_dashboard_yearly_activity($authDb, $session, $year)
{
    if (!pti_internal_user($authDb, $session)) {
        throw new DomainException('Akses tren Portal Tiket ditolak.');
    }
    $year = filter_var($year, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1000, 'max_range' => 9998]]);
    if ($year === false) throw new DomainException('Tahun tren Portal Tiket tidak valid.');
    $start = $year . '-01-01 00:00:00';
    $end = ($year + 1) . '-01-01 00:00:00';
    $months = array_fill(0, 12, 0);
    // Satu header = satu tiket, seluruh jenis dan status, berdasarkan tanggal masuk.
    $stmt = pt_connection()->prepare('SELECT MONTH(tgl_pengajuan) AS bulan, COUNT(*) AS total
        FROM tiket_pengajuan WHERE tgl_pengajuan >= ? AND tgl_pengajuan < ?
        GROUP BY MONTH(tgl_pengajuan)');
    $stmt->bind_param('ss', $start, $end);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $index = (int) $row['bulan'] - 1;
        if ($index >= 0 && $index < 12) $months[$index] = (int) $row['total'];
    }
    $result->free();
    $stmt->close();
    return ['year' => $year, 'months' => $months, 'total' => array_sum($months)];
}
