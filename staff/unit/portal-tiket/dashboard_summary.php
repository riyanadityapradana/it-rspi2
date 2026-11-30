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
