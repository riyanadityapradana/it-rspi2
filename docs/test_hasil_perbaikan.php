<?php
// SQLite in-memory, tanpa koneksi/file database aplikasi.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (extension_loaded('mysqli')) {
    $worker = proc_open([PHP_BINARY,'-n','-d','extension_dir='.ini_get('extension_dir'),'-d','extension=sqlite3',__FILE__,...array_slice($argv,1)],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fclose($pipes[0]);echo stream_get_contents($pipes[1]);fclose($pipes[1]);
    fwrite(STDERR,stream_get_contents($pipes[2]));fclose($pipes[2]);exit(proc_close($worker));
}
require_once __DIR__.'/../staff/unit/perbaikan/hasil_helpers.php';
require_once __DIR__.'/../staff/unit/kerusakan/barang_rusak_helpers.php';
class HasilResult {
    public $rows=[]; public $index=0;
    public function __construct($result) { while($row=$result->fetchArray(SQLITE3_ASSOC))$this->rows[]=$row;$result->finalize(); }
    public function fetch_assoc() { return $this->rows[$this->index++]??null; }
    public function free() {}
}
class HasilStatement {
    private $db; private $sql; private $params=[]; private $result;
    public function __construct($db,$sql) { $this->db=$db;$this->sql=preg_replace('/\s+FOR UPDATE\s*$/i','',$sql); }
    public function bind_param($types,&...$params) { $this->params=&$params; }
    public function execute() {
        $this->db->queries[]=$this->sql;
        if($this->db->failOn && strpos($this->sql,$this->db->failOn)!==false)throw new RuntimeException('Fixture failure');
        $stmt=$this->db->sqlite->prepare($this->sql);
        foreach($this->params as $i=>$value)$stmt->bindValue($i+1,$value,is_int($value)?SQLITE3_INTEGER:SQLITE3_TEXT);
        $result=$stmt->execute();
        if(preg_match('/^SELECT/i',$this->sql))$this->result=new HasilResult($result);
        else {$result->finalize();++$this->db->writes;}
        return true;
    }
    public function get_result() { return $this->result; }
    public function close() {}
}
class HasilDb {
    public $sqlite; public $queries=[]; public $writes=0; public $failOn='';
    public function __construct() {
        $this->sqlite=new SQLite3(':memory:');$this->sqlite->enableExceptions(true);
        $this->sqlite->exec("CREATE TABLE tb_user(id_user INTEGER PRIMARY KEY,role TEXT,status TEXT);
            INSERT INTO tb_user VALUES(1,'Staff','aktif'),(2,'Kepala Ruangan','aktif'),(3,'Staff','nonaktif');
            CREATE TABLE tb_barang(barang_id INTEGER PRIMARY KEY,kode_inventaris TEXT,nama_barang TEXT,jenis_barang TEXT,nomor_seri TEXT,foto TEXT,ip_address TEXT,kondisi TEXT,lokasi_id INTEGER);
            INSERT INTO tb_barang VALUES(1,'KR-001','Fixture Laptop','Komputer & Laptop','SN-001','','','Dalam Perbaikan',1),
                (2,'KR-002','Barang Lain','Komputer & Laptop','SN-002','','','Baru',2);
            CREATE TABLE tb_lokasi(lokasi_id INTEGER PRIMARY KEY,nama_lokasi TEXT);
            INSERT INTO tb_lokasi VALUES(1,'IT'),(2,'Farmasi');
            CREATE TABLE tb_penyerahan(penyerahan_id INTEGER PRIMARY KEY,barang_id INTEGER,lokasi_id INTEGER,kondisi TEXT);
            INSERT INTO tb_penyerahan VALUES(10,1,1,'Dalam Perbaikan'),(20,2,2,'Baru');
            CREATE TABLE tb_perbaikan_barang(perbaikan_id INTEGER PRIMARY KEY,barang_id INTEGER,penyerahan_id INTEGER,status TEXT,tanggal_lapor TEXT,tanggal_selesai TEXT,
                deskripsi_kerusakan TEXT,tindakan_perbaikan TEXT,bukti_struk TEXT,teknisi TEXT,keterangan TEXT,unit_melapor INTEGER);
            INSERT INTO tb_perbaikan_barang VALUES(100,1,10,'proses','2026-11-30 08:00:00',NULL,'Fixture kerusakan','Service sendiri','','Fixture Staff','',1)");
    }
    public function prepare($sql) { return new HasilStatement($this,$sql); }
    public function rows($sql) { $result=new HasilResult($this->sqlite->query($sql));return $result->rows; }
    public function snapshot() { return [$this->rows('SELECT * FROM tb_perbaikan_barang ORDER BY perbaikan_id'),$this->rows('SELECT * FROM tb_barang ORDER BY barang_id'),$this->rows('SELECT * FROM tb_penyerahan ORDER BY penyerahan_id')]; }
}
if (!extension_loaded('mysqli')) {
function mysqli_begin_transaction($db) { return $db->sqlite->exec('BEGIN'); }
function mysqli_commit($db) { return $db->sqlite->exec('COMMIT'); }
function mysqli_rollback($db) { return $db->sqlite->exec('ROLLBACK'); }
function mysqli_real_escape_string($db,$value) { return SQLite3::escapeString($value); }
function mysqli_query($db,$sql) {
    $db->queries[]=$sql;
    if($db->failOn && strpos($sql,$db->failOn)!==false)throw new RuntimeException('Fixture failure');
    if(preg_match('/^\s*SELECT/i',$sql))return new HasilResult($db->sqlite->query($sql));
    ++$db->writes;return $db->sqlite->exec($sql);
}
function mysqli_fetch_assoc($result) { return $result->fetch_assoc(); }
function mysqli_num_rows($result) { return count($result->rows); }
}
if(in_array('--handler-fixture',$argv,true)) {
    $request=json_decode(stream_get_contents(STDIN),true);$config=new HasilDb();
    $_SESSION=$request['session'];$_POST=$request['input'];$_GET=[];$_SERVER['REQUEST_METHOD']='POST';
    ob_start();register_shutdown_function(function()use($config){$output=ob_get_clean();echo json_encode(['state'=>$config->snapshot(),'output'=>$output,'error'=>error_get_last()]);});
    require __DIR__.'/../staff/unit/perbaikan/perbaikan.php';exit;
}
$checks=0;
function hasil_check($ok,$label) { global $checks;if(!$ok)throw new RuntimeException($label);++$checks; }
$session=['id_user'=>1,'role'=>'Staff','perbaikan_hasil_csrf'=>'fixture-token'];
$input=['perbaikan_id'=>'100','hasil_perbaikan'=>'tidak_dapat_diperbaiki','tanggal_selesai'=>'2026-11-30','jam_selesai'=>'09:00','csrf_token'=>'fixture-token'];
foreach(['tidak_dapat_diperbaiki'=>'Rusak','selesai'=>'Bekas'] as $status=>$condition) {
    $db=new HasilDb();$payload=array_replace($input,['hasil_perbaikan'=>$status]);
    hasil_check(perbaikan_simpan_hasil($db,$session,'POST',$payload)===$status,'Selected result returned');
    $snapshot=$db->snapshot();
    hasil_check($snapshot[0][0]['status']===$status && $snapshot[0][0]['tanggal_selesai']==='2026-11-30 09:00:00','Result and outcome date saved');
    hasil_check($snapshot[1][0]['kondisi']===$condition && $snapshot[2][0]['kondisi']===$condition,'Item and related handover condition synchronized');
    hasil_check($snapshot[1][1]['kondisi']==='Baru' && $snapshot[2][1]['kondisi']==='Baru','Other item and handover unchanged');
    $damaged=$db->rows(barang_rusak_sql($db));
    hasil_check(count($damaged)===($condition==='Rusak'?1:0),'Result agrees with damaged-item menu query');
    $writes=$db->writes;perbaikan_simpan_hasil($db,$session,'POST',$payload);
    hasil_check($db->writes===$writes,'Repeated identical submission is idempotent');
}
$invalid=[['hasil_perbaikan'=>''],['hasil_perbaikan'=>'diajukan'],['hasil_perbaikan'=>['bad']],['perbaikan_id'=>'100 OR 1=1'],['perbaikan_id'=>0],
    ['csrf_token'=>'forged'],['csrf_token'=>['bad']],['tanggal_selesai'=>'2026-02-30'],['jam_selesai'=>'25:00'],['jam_selesai'=>'bad'],['tanggal_selesai'=>''],['tanggal_selesai'=>'2026-11-29']];
foreach($invalid as $change) {
    $db=new HasilDb();$before=$db->snapshot();$rejected=false;
    try{perbaikan_simpan_hasil($db,$session,'POST',array_replace($input,$change));}catch(DomainException $e){$rejected=true;}
    hasil_check($rejected && $db->snapshot()===$before,'Invalid request rejected without partial writes');
}
foreach([[],['id_user'=>1,'role'=>'Kepala Ruangan'],['id_user'=>3,'role'=>'Staff'],['id_user'=>999,'role'=>'Staff']] as $identity) {
    $db=new HasilDb();$before=$db->snapshot();$rejected=false;
    try{perbaikan_simpan_hasil($db,array_replace($identity,['perbaikan_hasil_csrf'=>'fixture-token']),'POST',$input);}catch(DomainException $e){$rejected=true;}
    hasil_check($rejected && $db->snapshot()===$before,'Unauthorized or inactive account cannot change results');
}
$db=new HasilDb();$rejected=false;
try{perbaikan_simpan_hasil($db,$session,'GET',$input);}catch(DomainException $e){$rejected=$e->getCode()===405;}
hasil_check($rejected && !$db->queries,'GET rejected before database queries');
foreach(['UPDATE tb_perbaikan_barang','UPDATE tb_penyerahan','UPDATE tb_barang'] as $failOn) {
    $db=new HasilDb();$before=$db->snapshot();$db->failOn=$failOn;$failed=false;
    try{perbaikan_simpan_hasil($db,$session,'POST',$input);}catch(RuntimeException $e){$failed=true;}
    hasil_check($failed && $db->snapshot()===$before,'All writes roll back if any result update fails');
}
$db=new HasilDb();perbaikan_simpan_hasil($db,$session,'POST',$input);$before=$db->snapshot();$rejected=false;
try{perbaikan_simpan_hasil($db,$session,'POST',array_replace($input,['hasil_perbaikan'=>'selesai']));}catch(DomainException $e){$rejected=$e->getCode()===409;}
hasil_check($rejected && $db->snapshot()===$before,'Final result cannot be overwritten by stale modal');
$db=new HasilDb();$db->sqlite->exec("INSERT INTO tb_perbaikan_barang(perbaikan_id,barang_id,penyerahan_id,status,tanggal_lapor) VALUES(101,1,10,'proses','2026-11-30 08:30:00')");$before=$db->snapshot();$rejected=false;
try{perbaikan_simpan_hasil($db,$session,'POST',$input);}catch(DomainException $e){$rejected=$e->getCode()===409;}
hasil_check($rejected && $db->snapshot()===$before,'Older report cannot override current item condition');
$db=new HasilDb();$before=$db->snapshot();$rejected=false;
try{perbaikan_simpan_hasil($db,$session,'POST',array_replace($input,['perbaikan_id'=>'999']));}catch(DomainException $e){$rejected=$e->getCode()===404;}
hasil_check($rejected && $db->snapshot()===$before,'Missing report leaves data unchanged');
foreach(['tidak_dapat_diperbaiki'=>'Rusak','selesai'=>'Bekas','bad-csrf'=>'Dalam Perbaikan'] as $case=>$condition) {
    $payload=$input;$payload['action']='set_selesai';
    if($case==='bad-csrf')$payload['csrf_token']='forged';else $payload['hasil_perbaikan']=$case;
    $worker=proc_open([PHP_BINARY,'-n','-d','extension_dir='.ini_get('extension_dir'),'-d','extension=sqlite3',__FILE__,'--handler-fixture'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fwrite($pipes[0],json_encode(['session'=>$session,'input'=>$payload]));fclose($pipes[0]);
    $response=json_decode(stream_get_contents($pipes[1]),true);fclose($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[2]);$exit=proc_close($worker);
    hasil_check($exit===0 && $error==='' && is_array($response) && $response['error']===null && $response['output']==='', 'Actual result-submit handler exits cleanly');
    hasil_check($response['state'][1][0]['kondisi']===$condition && $response['state'][2][0]['kondisi']===$condition,'Actual handler applies selected outcome or rejects invalid token');
}
if(in_array('--preview',$argv,true)) {
    $config=new HasilDb();$_SESSION=$session;$_GET=[];$_SERVER['REQUEST_METHOD']='GET';
    ob_start();require __DIR__.'/../staff/unit/perbaikan/perbaikan.php';$body=ob_get_clean();
    $assets='file:///'.str_replace('\\','/',dirname(__DIR__)).'/assets/dist/';
    $preview=sys_get_temp_dir().'/itrspi-hasil-preview';if(!is_dir($preview))mkdir($preview,0700,true);
    $html='<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<link rel="stylesheet" href="'.$assets.'css/adminlte.min.css"><link rel="stylesheet" href="'.$assets.'plugins/fontawesome-free/css/all.min.css">'
        .'<style>body{padding:14px;background:#f4f6f9}main{max-width:1170px;margin:auto}</style></head><body><main>'.$body.'</main>'
        .'<script src="'.$assets.'plugins/jquery/jquery.min.js"></script><script src="'.$assets.'plugins/bootstrap/js/bootstrap.bundle.min.js"></script></body></html>';
    file_put_contents($preview.'/hasil.html',$html);echo 'PREVIEW '.$preview.PHP_EOL;
}
echo 'PASS '.$checks.' isolated repair-result checks. No live database accessed.'.PHP_EOL;
