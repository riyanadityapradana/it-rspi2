<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../Database/install_indikator_mutu.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$schema = 'codex_ir44_' . bin2hex(random_bytes(6));
$checks = 0;
function ir44_check($ok, $label) {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function ir44_reject($db, $sql, $codes, $label) {
    try { $db->query($sql); } catch (mysqli_sql_exception $e) {
        ir44_check(in_array($e->getCode(), $codes, true), $label.' (error '.$e->getCode().')');
        return;
    }
    throw new RuntimeException('Input tidak ditolak: '.$label);
}
$db = mysqli_init();
$db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);
$db->real_connect('127.0.0.1', getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: '', null, 3306);
$db->set_charset('utf8mb4');
$created = false;
try {
    $db->query('CREATE DATABASE `'.$schema.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
    $created = true;
    $db->select_db($schema);
    $db->query('CREATE TABLE master_indikator (marker INT) ENGINE=InnoDB');
    try { imu_schema_install($db); throw new LogicException('Instalasi parsial tidak ditolak.'); }
    catch (RuntimeException $e) { ir44_check(strpos($e->getMessage(), 'sudah ada') !== false, 'Partial installation refused'); }
    ir44_check(count(imu_schema_existing($db)) === 1, 'No tables created when a table already exists');
    $db->query('DROP TABLE master_indikator'); // Owned sentinel in the freshly created test schema.
    imu_schema_install($db);
    $audit = imu_schema_audit($db);
    ir44_check(count($audit['tables']) === 4 && count($audit['foreign_keys']) === 5 && count($audit['unique_keys']) === 2, 'Engines, enums, foreign keys and unique key definitions verified');
    ir44_check(array_sum($audit['row_counts']) === 0, 'Fresh tables empty');
    $columns = $db->query("SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE,NUMERIC_PRECISION,NUMERIC_SCALE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME IN ('target_nilai','capaian_persen')")->fetch_all(MYSQLI_ASSOC);
    ir44_check(count($columns) === 2, 'Both decimal columns present');
    foreach ($columns as $column) ir44_check($column['DATA_TYPE'] === 'decimal' && (int)$column['NUMERIC_PRECISION'] === 5 && (int)$column['NUMERIC_SCALE'] === 2, $column['COLUMN_NAME'].' DECIMAL(5,2)');
    foreach (["STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION", 'NO_ENGINE_SUBSTITUTION'] as $sqlMode) {
        $db->query("SET SESSION sql_mode='$sqlMode'"); // Test connection only; no GLOBAL changes.
        foreach (['PIC Data','Pengumpul Data','Kepala Unit IT'] as $role) {
            $stmt = $db->prepare('INSERT INTO master_petugas(nip,nama_lengkap,jabatan) VALUES (?,?,?)');
            $nip = 'IR44-TEST'; $name = 'Petugas Uji';
            $stmt->bind_param('sss', $nip, $name, $role); $stmt->execute();
            ir44_check($stmt->affected_rows === 1, 'Allowed role '.$role.' under '.$sqlMode);
            $stmt->close();
        }
        foreach (['Tidak Valid','', '0'] as $invalid) ir44_reject($db, "INSERT INTO master_petugas(nip,nama_lengkap,jabatan) VALUES ('UJI','Uji','$invalid')", [1265,4025], 'Invalid jabatan under '.$sqlMode);
        foreach (['<','<=','=','>=','>'] as $operator) {
            $db->query("INSERT INTO master_indikator(nama_indikator,unit_id,target_operator,target_nilai) VALUES ('Uji','IT','$operator',95.50)");
            ir44_check($db->affected_rows === 1, 'Allowed target operator '.$operator.' under '.$sqlMode);
        }
        ir44_reject($db, "INSERT INTO master_indikator(nama_indikator,unit_id,target_operator,target_nilai) VALUES ('Uji','IT','!=',95.50)", [1265,4025], 'Invalid target operator under '.$sqlMode);
    }
    $db->query("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
    $db->query("INSERT INTO rekap_mutu_harian(id_indikator,tanggal) VALUES (1,'2026-11-01')");
    $row = $db->query('SELECT * FROM rekap_mutu_harian LIMIT 1')->fetch_assoc();
    ir44_check((int)$row['num'] === 0 && (int)$row['denum'] === 0 && $row['created_at'] !== null && $row['updated_at'] !== null, 'Daily defaults and timestamps');
    ir44_reject($db, "INSERT INTO rekap_mutu_harian(id_indikator,tanggal) VALUES (1,'2026-11-01')", [1062], 'Duplicate daily indicator/date');
    foreach (["(1,'2026-11-02')", "(2,'2026-11-01')"] as $value) {
        $db->query('INSERT INTO rekap_mutu_harian(id_indikator,tanggal) VALUES '.$value);
        ir44_check($db->affected_rows === 1, 'Other date or indicator allowed');
    }
    ir44_reject($db, "INSERT INTO rekap_mutu_harian(id_indikator,tanggal) VALUES (999999,'2026-11-01')", [1452], 'Daily orphan');
    $monthly = 'INSERT INTO rekap_mutu_bulanan(id_indikator,periode_bulan,periode_tahun,total_num,total_denum,capaian_persen,status_tercapai,id_pengumpul_data,id_pic,id_kepala_unit) VALUES ';
    $valid = "(1,11,2026,95,100,95.00,'Tercapai',2,1,3)";
    $db->query($monthly.$valid);
    ir44_check($db->affected_rows === 1, 'Monthly row with all snapshot IDs');
    $row = $db->query('SELECT * FROM rekap_mutu_bulanan LIMIT 1')->fetch_assoc();
    ir44_check((int)$row['id_pengumpul_data'] === 2 && (int)$row['id_pic'] === 1 && (int)$row['id_kepala_unit'] === 3, 'Three snapshot IDs retained separately');
    ir44_reject($db, $monthly.$valid, [1062], 'Duplicate monthly indicator/month/year');
    foreach (["(1,12,2026,0,0,0,'Tidak Tercapai',NULL,NULL,NULL)", "(1,11,2027,0,0,0,'Tidak Tercapai',NULL,NULL,NULL)", "(2,11,2026,0,0,0,'Tidak Tercapai',NULL,NULL,NULL)"] as $value) {
        $db->query($monthly.$value);
        ir44_check($db->affected_rows === 1, 'Other month/year/indicator and nullable snapshot IDs allowed');
    }
    foreach ([
        "(999999,1,2026,0,0,0,'Tercapai',2,1,3)",
        "(1,1,2026,0,0,0,'Tercapai',999999,1,3)",
        "(1,1,2026,0,0,0,'Tercapai',2,999999,3)",
        "(1,1,2026,0,0,0,'Tercapai',2,1,999999)"
    ] as $value) ir44_reject($db, $monthly.$value, [1452], 'Monthly orphan foreign key');
    foreach (['STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION','NO_ENGINE_SUBSTITUTION'] as $mode) {
        $db->query("SET SESSION sql_mode='$mode'");
        ir44_reject($db, $monthly."(1,1,2026,0,0,0,'Invalid',2,1,3)", [1265,4025], 'Invalid monthly status under '.$mode);
    }
    foreach (['master_indikator WHERE id_indikator=1','master_petugas WHERE id_petugas=1','master_petugas WHERE id_petugas=2','master_petugas WHERE id_petugas=3'] as $parent) {
        ir44_reject($db, 'DELETE FROM '.$parent, [1451], 'Referenced parent protected');
    }
    try { imu_schema_install($db); throw new LogicException('Reinstall tidak ditolak.'); }
    catch (RuntimeException $e) { ir44_check(strpos($e->getMessage(), 'sudah ada') !== false, 'Reinstall refused'); }
    ir44_check((int)$db->query('SELECT COUNT(*) n FROM rekap_mutu_bulanan')->fetch_assoc()['n'] === 4, 'Existing data preserved after refused reinstall');
    echo 'PASS '.$checks.' isolated IR-44 schema checks.'.PHP_EOL;
} finally {
    if ($created && preg_match('/^codex_ir44_[a-f0-9]{12}$/D', $schema)) $db->query('DROP DATABASE `'.$schema.'`');
    $db->close();
}
