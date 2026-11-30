<?php
// Jalankan via CLI. Semua penulisan hanya menuju SQLite fixture di direktori temp.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$project = dirname(__DIR__);
$root = sys_get_temp_dir() . '/itrspi-barang-legacy-' . bin2hex(random_bytes(5));
foreach (['staff/unit/barang','config'] as $dir) mkdir($root . '/' . $dir, 0700, true);
foreach (['create.php','update.php','barang_helpers.php'] as $file) copy($project . '/staff/unit/barang/' . $file, $root . '/staff/unit/barang/' . $file);
$db = new PDO('sqlite:' . $root . '/fixture.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE tb_barang (barang_id INTEGER PRIMARY KEY AUTOINCREMENT, pengajuan_id INTEGER,
    kode_inventaris TEXT, nama_barang TEXT, jenis_barang TEXT, nomor_seri TEXT, ip_address TEXT,
    jumlah INTEGER, spesifikasi TEXT, tanggal_terima TEXT, foto TEXT, kondisi TEXT, lokasi_id INTEGER);
    CREATE TABLE tb_lokasi (lokasi_id INTEGER, kode_lokasi TEXT, nama_lokasi TEXT);
    CREATE TABLE tb_penyerahan (penyerahan_id INTEGER, barang_id INTEGER, lokasi_id INTEGER);
    INSERT INTO tb_barang (kode_inventaris,nomor_seri,nama_barang,jenis_barang,jumlah,foto,kondisi)
    VALUES ('INV-001','SN-001','Fixture Existing','Komputer & Laptop',1,'','Baik'),
           ('Data Lama','Data Lama','Fixture Legacy','Komputer & Laptop',1,'','Baik')");
file_put_contents($root . '/config/koneksi.php', <<<'PHP'
<?php
$config = new SQLite3(__DIR__ . '/../fixture.sqlite');
class BarangFixtureResult {
    public $rows = []; public $index = 0;
    public function __construct($result) { while ($row = $result->fetchArray(SQLITE3_ASSOC)) $this->rows[] = $row; }
}
function mysqli_real_escape_string($db, $value) { return SQLite3::escapeString($value); }
function mysqli_query($db, $sql) {
    if (preg_match('/^\s*SELECT\b/i', $sql)) return new BarangFixtureResult($db->query($sql));
    return $db->exec($sql);
}
function mysqli_fetch_assoc($result) { return $result->rows[$result->index++] ?? null; }
function mysqli_num_rows($result) { return count($result->rows); }
function mysqli_insert_id($db) { return $db->lastInsertRowID(); }
function mysqli_error($db) { return $db->lastErrorMsg(); }
PHP
);
file_put_contents($root . '/fixture.php', <<<'PHP'
<?php
if (extension_loaded('mysqli')) throw new RuntimeException('Run with php -n');
$request = json_decode(stream_get_contents(STDIN), true);
chdir(__DIR__ . '/staff');
$_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = $request['post']; $_GET = ['id'=>$request['id']]; $_FILES = [];
ob_start();
register_shutdown_function(function () {
    $output = ob_get_clean();
    echo json_encode(['output'=>$output, 'error'=>error_get_last()]);
});
require __DIR__ . '/staff/unit/barang/' . $request['form'] . '.php';
PHP
);
$checks = 0;
function legacy_check($condition, $label) {
    global $checks;
    if (!$condition) throw new RuntimeException($label);
    ++$checks;
}
function legacy_request($form, $code, $serial, $id = 1) {
    global $root;
    $post = ['kode_inventaris'=>$code,'nomor_seri'=>$serial,'nama_barang'=>'Fixture Legacy',
        'jenis_barang'=>'Komputer & Laptop','ip_address'=>'','jumlah'=>'1','spesifikasi'=>'Fixture',
        'tanggal_terima'=>'2026-11-30','kondisi'=>'Baik'];
    $worker = proc_open([PHP_BINARY,'-n','-d','extension_dir='.ini_get('extension_dir'),'-d','extension=sqlite3',$root.'/fixture.php'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fwrite($pipes[0],json_encode(['form'=>$form,'post'=>$post,'id'=>$id])); fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $error = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $exit = proc_close($worker); $response = json_decode($output,true);
    if ($exit !== 0 || $error !== '' || !is_array($response) || $response['error'] !== null || $response['output'] !== '') {
        throw new RuntimeException('Handler fixture failed: '.$output.' '.$error);
    }
}
function legacy_row($id) {
    global $db;
    $stmt = $db->prepare('SELECT * FROM tb_barang WHERE barang_id=?'); $stmt->execute([$id]); return $stmt->fetch(PDO::FETCH_ASSOC);
}
try {
    require_once $project . '/staff/unit/barang/barang_helpers.php';
    foreach (['Data Lama','(Data Lama)','data lama',' (DATA LAMA) ','( Data   Lama )'] as $value) legacy_check(barang_is_data_lama($value), 'Legacy marker accepted');
    foreach (['','INV-001','SN-001','Data Lama 2','Data Lama-001','(Data Lama','Data Lama)', '((Data Lama))'] as $value) legacy_check(!barang_is_data_lama($value), 'Real or malformed value is not a bypass');
    foreach ([['Data Lama','Data Lama'],['(Data Lama)','(Data Lama)'],['(Data Lama)','(Data Lama)'],[' (DATA LAMA) ',' data lama ']] as $values) {
        $before = (int)$db->query('SELECT COUNT(*) FROM tb_barang')->fetchColumn();
        legacy_request('create',$values[0],$values[1]);
        legacy_check((int)$db->query('SELECT COUNT(*) FROM tb_barang')->fetchColumn() === $before+1, 'Repeated legacy markers saved as new items');
        $saved = $db->query('SELECT * FROM tb_barang ORDER BY barang_id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        legacy_check($saved['kode_inventaris'] === trim($values[0]) && $saved['nomor_seri'] === trim($values[1]), 'Both marker texts preserved in saved columns');
    }
    foreach ([['INV-001','Data Lama'],['Data Lama','SN-001']] as $values) {
        $before = (int)$db->query('SELECT COUNT(*) FROM tb_barang')->fetchColumn();
        legacy_request('create',$values[0],$values[1]);
        legacy_check((int)$db->query('SELECT COUNT(*) FROM tb_barang')->fetchColumn() === $before, 'Real duplicate still rejected even when the other field is a marker');
    }
    legacy_request('create','INV-002','SN-002');
    $realId = (int)$db->query('SELECT MAX(barang_id) FROM tb_barang')->fetchColumn();
    legacy_check(legacy_row($realId)['nomor_seri'] === 'SN-002', 'New real identifiers still save');
    $before = (int)$db->query('SELECT COUNT(*) FROM tb_barang')->fetchColumn();
    legacy_request('create','INV-003','SN-002');
    legacy_check((int)$db->query('SELECT COUNT(*) FROM tb_barang')->fetchColumn() === $before, 'Real serial duplicate remains rejected');
    legacy_request('create','Data Lama','');
    $saved = $db->query('SELECT * FROM tb_barang ORDER BY barang_id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    legacy_check($saved['nomor_seri'] === '(Tidak ada S/N)', 'Empty serial retains existing fallback');
    legacy_request('update','(Data Lama)','(Data Lama)',1);
    legacy_check(legacy_row(1)['kode_inventaris'] === '(Data Lama)' && legacy_row(1)['nomor_seri'] === '(Data Lama)', 'Edit accepts marker shared with other items');
    legacy_request('update','INV-002','Data Lama',1);
    legacy_check(legacy_row(1)['kode_inventaris'] === '(Data Lama)', 'Edit still rejects another item real inventory code');
    legacy_request('update','INV-002','SN-002',$realId);
    legacy_check(legacy_row($realId)['kode_inventaris'] === 'INV-002', 'Editing own real inventory code is still allowed');
    legacy_request('update','INV-NEW','SN-NEW',1);
    legacy_check(legacy_row(1)['kode_inventaris'] === 'INV-NEW' && legacy_row(1)['nomor_seri'] === 'SN-NEW', 'Legacy marker can later be replaced with real identifiers');
    echo 'PASS '.$checks.' isolated legacy inventory checks. No live database writes.'.PHP_EOL;
} finally {
    $db = null;
    foreach (['staff/unit/barang/create.php','staff/unit/barang/update.php','staff/unit/barang/barang_helpers.php','config/koneksi.php','fixture.php','fixture.sqlite'] as $file) unlink($root.'/'.$file);
    foreach (['staff/unit/barang','staff/unit','staff','config',''] as $dir) rmdir($root.'/'.$dir);
}
