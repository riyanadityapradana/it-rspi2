<?php
require_once __DIR__ . '/barang_helpers.php';

function barang_report_filters(array $input)
{
    $filters = [];
    foreach (['jenis', 'kondisi', 'lokasi_filter', 'tahun'] as $key) {
        $value = $input[$key] ?? '';
        if (!is_string($value)) throw new InvalidArgumentException('Parameter laporan tidak valid.', 400);
        $filters[$key] = trim($value);
        if (strcasecmp($filters[$key], 'all') === 0) $filters[$key] = '';
    }
    if ($filters['jenis'] !== '') {
        $normalized = barang_normalize_jenis($filters['jenis']);
        if ($normalized === '') throw new InvalidArgumentException('Jenis barang tidak valid.', 400);
        $filters['jenis'] = $normalized;
    }
    if ($filters['kondisi'] !== '') {
        $normalized = barang_normalize_kondisi($filters['kondisi']);
        if (!in_array($normalized, array_merge(barang_get_kondisi_options(), ['-']), true)) throw new InvalidArgumentException('Kondisi barang tidak valid.', 400);
        $filters['kondisi'] = $normalized;
    }
    if (!in_array($filters['lokasi_filter'], ['', 'unit_it'], true)) throw new InvalidArgumentException('Pilihan lokasi tidak valid.', 400);
    if ($filters['tahun'] !== '' && !preg_match('/^[1-9][0-9]{3}$/D', $filters['tahun'])) throw new InvalidArgumentException('Tahun laporan tidak valid.', 400);
    return $filters;
}

function barang_report_sql($db, array $filters)
{
    $where = [];
    if ($filters['jenis'] !== '') $where[] = "b.jenis_barang='" . mysqli_real_escape_string($db, $filters['jenis']) . "'";
    if ($filters['kondisi'] !== '') $where[] = "LOWER(TRIM(b.kondisi))=LOWER('" . mysqli_real_escape_string($db, $filters['kondisi']) . "')";
    if ($filters['tahun'] !== '') {
        $year = $filters['tahun'];
        $where[] = "b.tanggal_terima >= '{$year}-01-01' AND b.tanggal_terima <= '{$year}-12-31'";
    }
    if ($filters['lokasi_filter'] === 'unit_it') {
        $where[] = "LOWER(TRIM(ls.nama_lokasi)) IN ('it','unit it','teknologi informasi','instalasi teknologi informasi')";
    }
    return "SELECT b.barang_id,b.kode_inventaris,b.nama_barang,b.jenis_barang,b.nomor_seri,
        b.ip_address,b.jumlah,b.spesifikasi,b.tanggal_terima,b.kondisi,b.keterangan,
        ls.nama_lokasi AS lokasi_saat_ini,lp.nama_lokasi AS lokasi_penyerahan,
        p.kondisi AS kondisi_penyerahan,p.keterangan AS keterangan_penyerahan
        FROM tb_barang b
        LEFT JOIN tb_lokasi ls ON b.lokasi_id=ls.lokasi_id
        LEFT JOIN tb_penyerahan p ON p.penyerahan_id=(
            SELECT p2.penyerahan_id FROM tb_penyerahan p2 WHERE p2.barang_id=b.barang_id
            ORDER BY p2.penyerahan_id DESC LIMIT 1)
        LEFT JOIN tb_lokasi lp ON p.lokasi_id=lp.lokasi_id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY b.barang_id DESC';
}

function barang_report_years($db)
{
    $years = [(int) date('Y')];
    $result = mysqli_query($db, 'SELECT DISTINCT SUBSTR(tanggal_terima,1,4) AS tahun FROM tb_barang WHERE tanggal_terima IS NOT NULL ORDER BY tahun DESC');
    while ($row = mysqli_fetch_assoc($result)) {
        if (preg_match('/^[1-9][0-9]{3}$/D', $row['tahun'])) $years[] = (int) $row['tahun'];
    }
    $years = array_unique($years);
    rsort($years, SORT_NUMERIC);
    return $years;
}

function barang_report_escape($value)
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function barang_report_date($value)
{
    if (!$value || substr($value, 0, 10) === '0000-00-00') return '-';
    $timestamp = strtotime($value);
    return $timestamp === false ? '-' : date('d/m/Y', $timestamp);
}
