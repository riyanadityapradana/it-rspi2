<?php
function perbaikan_status_label($status)
{
    return ['diajukan'=>'Diajukan','proses'=>'Proses','selesai'=>'Selesai',
        'tidak_dapat_diperbaiki'=>'Tidak Dapat Diperbaiki','service_keluar'=>'Service Keluar'][$status]
        ?? ucwords(str_replace('_', ' ', (string) $status));
}

function perbaikan_status_badge($status)
{
    $color = ['service_keluar'=>'#6f42c1','diajukan'=>'#b77908','proses'=>'#007bff','selesai'=>'#28a745','tidak_dapat_diperbaiki'=>'#dc3545'][$status] ?? '#6c757d';
    return '<span class="badge" style="background:'.$color.';color:#fff;padding:6px 10px;white-space:normal;">'.htmlspecialchars(perbaikan_status_label($status), ENT_QUOTES, 'UTF-8').'</span>';
}

function perbaikan_service_keluar_ready($db)
{
    static $cache;
    if (!$cache) $cache = new SplObjectStorage();
    if ($cache->contains($db)) return $cache[$db];
    $statusReady = false; $dateReady = false;
    try {
        $result = mysqli_query($db, "SHOW COLUMNS FROM tb_perbaikan_barang WHERE Field IN ('status','tanggal_service_keluar')");
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                if ($row['Field'] === 'status') $statusReady = strpos($row['Type'], "'service_keluar'") !== false;
                if ($row['Field'] === 'tanggal_service_keluar') $dateReady = strtolower($row['Type']) === 'datetime' && $row['Null'] === 'YES';
            }
            $result->free();
        }
    } catch (Throwable $e) { /* Alur lama tetap dapat dipakai sebelum migrasi tersedia. */ }
    return $cache[$db] = $statusReady && $dateReady;
}

function perbaikan_service_date_sql($db, $prefix = 'p.')
{
    return perbaikan_service_keluar_ready($db) ? $prefix . 'tanggal_service_keluar' : 'NULL';
}
