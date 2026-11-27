<?php
// CLI only. Default: read-only preflight. --apply: fresh installation. --verify: read-only audit.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/portal_tiket.php'; // Loads credentials, without opening a connection.

function imu_schema_statements()
{
    $sql = file_get_contents(__DIR__ . '/2026-11-02_indikator_mutu_unit.sql');
    $sql = preg_replace('/^--[^\r\n]*$/m', '', $sql);
    $statements = array_values(array_filter(array_map('trim', explode(';', $sql))));
    if (array_shift($statements) !== 'USE `it-rspi`' || count($statements) !== 4) {
        throw new RuntimeException('Isi berkas instalasi IR-44 tidak sesuai.');
    }
    return $statements;
}

function imu_schema_tables()
{
    return ['master_petugas', 'master_indikator', 'rekap_mutu_harian', 'rekap_mutu_bulanan'];
}

function imu_schema_existing($db)
{
    return $db->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME IN ('master_petugas','master_indikator','rekap_mutu_harian','rekap_mutu_bulanan') ORDER BY TABLE_NAME")->fetch_all(MYSQLI_ASSOC);
}

function imu_schema_install($db)
{
    // Reject every existing-table case, including partial installations, before executing DDL.
    if (imu_schema_existing($db)) throw new RuntimeException('Tabel IR-44 sudah ada; instalasi dibatalkan tanpa perubahan. Gunakan --verify dan migrasi terpisah.');
    foreach (imu_schema_statements() as $index => $sql) {
        $db->query($sql);
        if ($db->warning_count) throw new RuntimeException('DDL menghasilkan warning pada tabel ' . imu_schema_tables()[$index]);
    }
}

function imu_schema_audit($db)
{
    $audit = ['tables'=>imu_schema_existing($db), 'create'=>[], 'row_counts'=>[]];
    if (count($audit['tables']) !== 4) throw new RuntimeException('Empat tabel IR-44 belum lengkap.');
    foreach ($audit['tables'] as $table) {
        $name = $table['TABLE_NAME'];
        if ($table['ENGINE'] !== 'InnoDB') throw new RuntimeException('Engine tidak sesuai: ' . $name);
        $audit['create'][$name] = $db->query('SHOW CREATE TABLE `'.$name.'`')->fetch_assoc()['Create Table'];
        $audit['row_counts'][$name] = (int)$db->query('SELECT COUNT(*) n FROM `'.$name.'`')->fetch_assoc()['n'];
    }
    $audit['foreign_keys'] = $db->query("SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME
        FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
        AND TABLE_NAME IN ('rekap_mutu_harian','rekap_mutu_bulanan') ORDER BY TABLE_NAME,COLUMN_NAME")->fetch_all(MYSQLI_ASSOC);
    $actual = [];
    foreach ($audit['foreign_keys'] as $fk) $actual[] = implode('.', array_values($fk));
    $expected = [
        'rekap_mutu_harian.id_indikator.master_indikator.id_indikator',
        'rekap_mutu_bulanan.id_indikator.master_indikator.id_indikator',
        'rekap_mutu_bulanan.id_pengumpul_data.master_petugas.id_petugas',
        'rekap_mutu_bulanan.id_pic.master_petugas.id_petugas',
        'rekap_mutu_bulanan.id_kepala_unit.master_petugas.id_petugas'
    ];
    sort($actual); sort($expected);
    if ($actual !== $expected) throw new RuntimeException('Relasi foreign key tidak sesuai IR-44.');
    $audit['unique_keys'] = $db->query("SELECT TABLE_NAME,INDEX_NAME,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) columns_list
        FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND NON_UNIQUE=0
        AND ((TABLE_NAME='rekap_mutu_harian' AND INDEX_NAME='unique_harian')
          OR (TABLE_NAME='rekap_mutu_bulanan' AND INDEX_NAME='unique_bulanan')) GROUP BY TABLE_NAME,INDEX_NAME ORDER BY TABLE_NAME")->fetch_all(MYSQLI_ASSOC);
    $keys = [];
    foreach ($audit['unique_keys'] as $key) $keys[$key['INDEX_NAME']] = $key['columns_list'];
    if (($keys['unique_harian'] ?? '') !== 'id_indikator,tanggal'
        || ($keys['unique_bulanan'] ?? '') !== 'id_indikator,periode_bulan,periode_tahun') throw new RuntimeException('Unique key tidak sesuai IR-44.');
    $audit['enum_columns'] = $db->query("SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='master_petugas' AND COLUMN_NAME='jabatan')
        OR (TABLE_NAME='master_indikator' AND COLUMN_NAME='target_operator')
        OR (TABLE_NAME='rekap_mutu_bulanan' AND COLUMN_NAME='status_tercapai')) ORDER BY TABLE_NAME,COLUMN_NAME")->fetch_all(MYSQLI_ASSOC);
    $enums = [];
    foreach ($audit['enum_columns'] as $column) $enums[$column['COLUMN_NAME']] = $column['COLUMN_TYPE'];
    if (($enums['jabatan'] ?? '') !== "enum('PIC Data','Pengumpul Data','Kepala Unit IT')"
        || ($enums['target_operator'] ?? '') !== "enum('<','<=','=','>=','>')"
        || ($enums['status_tercapai'] ?? '') !== "enum('Tercapai','Tidak Tercapai')") throw new RuntimeException('ENUM tidak sesuai IR-44.');
    $audit['check_constraints'] = $db->query("SELECT TABLE_NAME,CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN ('chk_master_petugas_jabatan','chk_master_indikator_operator','chk_rekap_mutu_bulanan_status') ORDER BY TABLE_NAME")->fetch_all(MYSQLI_ASSOC);
    if (count($audit['check_constraints']) !== 3) throw new RuntimeException('CHECK pendukung ENUM belum lengkap.');
    return $audit;
}

// Allow local isolated tests to use the same installer and audit without a target connection.
if (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) return;
try {
    $mode = $argv[1] ?? '--preflight';
    if (count($argv) > 2 || !in_array($mode, ['--preflight','--apply','--verify'], true)) throw new RuntimeException('Gunakan --preflight, --apply, atau --verify.');
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = mysqli_init();
    $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);
    // Target fixed by IR-44, independent of the dashboard DB_SERVER/DB_DATABASE settings.
    $db->real_connect('192.168.1.108', getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: '', 'it-rspi', 3306);
    $db->set_charset('utf8mb4');
    $server = $db->query('SELECT DATABASE() db,VERSION() version,@@hostname hostname,@@session.sql_mode sql_mode,@@foreign_key_checks foreign_key_checks,@@check_constraint_checks check_constraint_checks')->fetch_assoc();
    if ($server['db'] !== 'it-rspi' || strpos($server['version'], 'MariaDB') === false
        || version_compare($server['version'], '10.2.1', '<') || $server['foreign_key_checks'] !== '1'
        || $server['check_constraint_checks'] !== '1') throw new RuntimeException('Prasyarat target/validasi constraint tidak terpenuhi.');
    $engine = $db->query("SELECT SUPPORT FROM information_schema.ENGINES WHERE ENGINE='InnoDB'")->fetch_assoc();
    if (!in_array($engine['SUPPORT'] ?? '', ['YES','DEFAULT'], true)) throw new RuntimeException('InnoDB tidak tersedia.');
    $report = ['ticket'=>'IR-44', 'host'=>'192.168.1.108', 'database'=>'it-rspi', 'verified_at'=>date(DATE_ATOM),
        'mode'=>$mode, 'sql_sha256'=>hash_file('sha256', __DIR__.'/2026-11-02_indikator_mutu_unit.sql'), 'server'=>$server];
    if ($mode === '--apply') imu_schema_install($db);
    $report['schema'] = $mode === '--preflight' ? ['existing_tables'=>imu_schema_existing($db)] : imu_schema_audit($db);
    echo json_encode($report, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES), PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'IR44_ERROR: '.$e->getMessage().PHP_EOL);
    fwrite(STDERR, 'DDL tidak dibungkus transaksi. Jika gagal di tengah instalasi, periksa --verify; tabel yang sudah dibuat tidak dihapus otomatis.'.PHP_EOL);
    exit(1);
}
