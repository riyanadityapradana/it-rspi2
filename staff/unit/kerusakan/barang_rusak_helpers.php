<?php
function barang_rusak_filters(array $input)
{
    $filters = [];
    foreach (['unit', 'tanggal_mulai', 'tanggal_selesai'] as $key) {
        $filters[$key] = isset($input[$key]) && is_string($input[$key]) ? trim($input[$key]) : '';
    }
    return $filters;
}

function barang_rusak_sql($config, array $filters = [])
{
    $filters = barang_rusak_filters($filters);
    $where = ["LOWER(TRIM(b.kondisi)) = 'rusak'"];
    if ($filters['unit'] !== '') {
        $unit = filter_var($filters['unit'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        $where[] = $unit === false ? '1=0' : "COALESCE(u.lokasi_id, b.lokasi_id) = {$unit}";
    }
    if ($filters['tanggal_mulai'] !== '') {
        $start = mysqli_real_escape_string($config, $filters['tanggal_mulai']);
        $where[] = "DATE(p.tanggal_lapor) >= '{$start}'";
    }
    if ($filters['tanggal_selesai'] !== '') {
        $end = mysqli_real_escape_string($config, $filters['tanggal_selesai']);
        $where[] = "DATE(p.tanggal_lapor) <= '{$end}'";
    }
    // Kondisi saat ini menentukan daftar; satu laporan terakhir hanya melengkapi informasi.
    // LEFT JOIN mempertahankan barang yang belum pernah dilaporkan/diperbaiki.
    return "SELECT b.barang_id, b.kode_inventaris, b.nama_barang, b.jenis_barang,
            b.nomor_seri, b.kondisi, b.lokasi_id, l.nama_lokasi AS lokasi_barang,
            p.perbaikan_id, p.tanggal_lapor, p.unit_melapor, p.deskripsi_kerusakan,
            u.nama_lokasi AS unit_melapor_nama,
            COALESCE(u.lokasi_id, b.lokasi_id) AS unit_lokasi_id,
            COALESCE(u.nama_lokasi, l.nama_lokasi, 'Belum ada lokasi') AS unit_lokasi_nama
        FROM tb_barang b
        LEFT JOIN tb_perbaikan_barang p ON p.perbaikan_id = (
            SELECT latest.perbaikan_id FROM tb_perbaikan_barang latest
            WHERE latest.barang_id = b.barang_id
            ORDER BY latest.tanggal_lapor DESC, latest.perbaikan_id DESC LIMIT 1
        )
        LEFT JOIN tb_lokasi l ON l.lokasi_id = b.lokasi_id
        LEFT JOIN tb_lokasi u ON u.lokasi_id = p.unit_melapor
        WHERE " . implode(' AND ', $where) . "
        ORDER BY p.tanggal_lapor DESC, b.barang_id DESC";
}

function barang_rusak_chart_sql($config)
{
    return 'SELECT unit_lokasi_id AS lokasi_id, unit_lokasi_nama AS nama_lokasi,
            COUNT(*) AS jumlah_rusak FROM (' . barang_rusak_sql($config) . ') rusak
        GROUP BY unit_lokasi_id, unit_lokasi_nama
        ORDER BY jumlah_rusak DESC, nama_lokasi ASC LIMIT 10';
}

function barang_rusak_tanggal_label(array $row, $format = 'd-m-Y H:i')
{
    $date = (string) ($row['tanggal_lapor'] ?? '');
    $timestamp = $date !== '' && strpos($date, '0000-00-00') !== 0 ? strtotime($date) : false;
    if ($timestamp !== false) return date($format, $timestamp);
    return !empty($row['perbaikan_id']) ? 'Tanggal belum tercatat' : 'Belum ada laporan';
}
