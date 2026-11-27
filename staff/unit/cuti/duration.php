<?php
// Validasi bersama: jumlah hari yang disimpan mengikuti koreksi pemohon.
function cuti_validate_duration($mulai, $sampai, $banyak_hari)
{
    $start = DateTime::createFromFormat('!Y-m-d', $mulai);
    $end = DateTime::createFromFormat('!Y-m-d', $sampai);
    if (!$start || !$end || $start->format('Y-m-d') !== $mulai || $end->format('Y-m-d') !== $sampai || $end < $start) {
        return 'Rentang tanggal cuti tidak valid. Sampai Tanggal harus sama atau setelah Mulai Tanggal.';
    }

    $rentang_hari = $start->diff($end)->days + 1;
    if ($banyak_hari === false || $banyak_hari < 1 || $banyak_hari > $rentang_hari) {
        return 'Banyak Hari harus berupa bilangan bulat minimal 1 dan tidak melebihi rentang tanggal cuti (' . $rentang_hari . ' hari).';
    }

    return null;
}
