<?php
// Default --preflight hanya membaca metadata. --apply harus diotorisasi terpisah.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/koneksi.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$args = getopt('', ['preflight','apply','verify','database:','server:']);
$target = mysqli_fetch_assoc(mysqli_query($config, 'SELECT DATABASE() AS db, @@hostname AS server, VERSION() AS version'));
function service_keluar_metadata($db)
{
    $columns = [];
    $result = mysqli_query($db, 'SHOW FULL COLUMNS FROM tb_perbaikan_barang');
    while ($row = mysqli_fetch_assoc($result)) $columns[$row['Field']] = $row;
    $table = mysqli_fetch_assoc(mysqli_query($db, "SHOW TABLE STATUS LIKE 'tb_perbaikan_barang'"));
    if (!$table || $table['Engine'] !== 'InnoDB') throw new RuntimeException('Tabel perbaikan harus tersedia dan memakai InnoDB.');
    $old = "enum('diajukan','proses','selesai','tidak_dapat_diperbaiki')";
    $new = "enum('diajukan','proses','selesai','tidak_dapat_diperbaiki','service_keluar')";
    $status = $columns['status'] ?? null;
    if (!$status || !in_array($status['Type'], [$old,$new], true) || $status['Null'] !== 'YES' || $status['Default'] !== 'diajukan' || ($status['Comment'] ?? '') !== '') {
        throw new RuntimeException('Definisi status berbeda dari kontrak migrasi. Audit manual diperlukan.');
    }
    $date = $columns['tanggal_service_keluar'] ?? null;
    if ($date && (strtolower($date['Type']) !== 'datetime' || $date['Null'] !== 'YES' || $date['Default'] !== null)) {
        throw new RuntimeException('Kolom tanggal_service_keluar sudah ada dengan definisi berbeda.');
    }
    $parts = [];
    if ($status['Type'] === $old) {
        $collation = $status['Collation'];
        if (!is_string($collation) || !preg_match('/^[a-z0-9_]+$/iD', $collation)) throw new RuntimeException('Collation status tidak dikenali.');
        $charset = explode('_', $collation)[0];
        $parts[] = "MODIFY COLUMN status ENUM('diajukan','proses','selesai','tidak_dapat_diperbaiki','service_keluar') CHARACTER SET {$charset} COLLATE {$collation} NULL DEFAULT 'diajukan'";
    }
    if (!$date) $parts[] = 'ADD COLUMN tanggal_service_keluar DATETIME NULL DEFAULT NULL AFTER tanggal_selesai';
    return ['ready'=>!$parts, 'sql'=>$parts ? 'ALTER TABLE tb_perbaikan_barang ' . implode(', ', $parts) : null,
        'status_type'=>$status['Type'], 'date_column'=>$date ? $date['Type'] : null];
}
try {
    $before = service_keluar_metadata($config);
    $countBefore = (int) mysqli_fetch_assoc(mysqli_query($config, 'SELECT COUNT(*) AS total FROM tb_perbaikan_barang'))['total'];
    $report = ['target'=>$target,'mode'=>isset($args['apply'])?'apply':(isset($args['verify'])?'verify':'preflight'),'before'=>$before,'rows_before'=>$countBefore];
    if (isset($args['apply'])) {
        if (($args['database'] ?? null) !== $target['db'] || ($args['server'] ?? null) !== $target['server']) {
            throw new RuntimeException('Isi --database dan --server persis seperti target preflight. Tidak ada DDL dijalankan.');
        }
        if ($before['sql']) {
            mysqli_query($config, $before['sql']);
            $warnings = mysqli_query($config, 'SHOW WARNINGS');
            if (mysqli_num_rows($warnings)) throw new RuntimeException('Migrasi menghasilkan warning. Periksa metadata sebelum melanjutkan.');
        }
    }
    $report['after'] = service_keluar_metadata($config);
    $report['rows_after'] = (int) mysqli_fetch_assoc(mysqli_query($config, 'SELECT COUNT(*) AS total FROM tb_perbaikan_barang'))['total'];
    if ((isset($args['apply']) || isset($args['verify'])) && !$report['after']['ready']) throw new RuntimeException('Migrasi belum lengkap.');
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'SERVICE_KELUAR_MIGRATION: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
