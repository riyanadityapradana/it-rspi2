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
require_once __DIR__.'/../staff/unit/perbaikan/edit_helpers.php';
require_once __DIR__.'/../staff/unit/kerusakan/barang_rusak_helpers.php';
class HasilResult {
    public $rows=[]; public $index=0;
    public function __construct($result) { if(is_array($result)){$this->rows=$result;return;}while($row=$result->fetchArray(SQLITE3_ASSOC))$this->rows[]=$row;$result->finalize(); }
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
    public $sqlite; public $queries=[]; public $writes=0; public $failOn=''; public $serviceSchemaReady=true;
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
                deskripsi_kerusakan TEXT,tindakan_perbaikan TEXT,bukti_struk TEXT,teknisi TEXT,keterangan TEXT,unit_melapor INTEGER,tanggal_service_keluar TEXT);
            INSERT INTO tb_perbaikan_barang VALUES(100,1,10,'proses','2026-11-30 08:00:00',NULL,'Fixture kerusakan','Service sendiri','','Fixture Staff','',1,NULL)");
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
    if(strpos($sql,'SHOW COLUMNS')===0){
        $rows=[['Field'=>'status','Type'=>$db->serviceSchemaReady?"enum('diajukan','proses','selesai','tidak_dapat_diperbaiki','service_keluar')":"enum('diajukan','proses','selesai','tidak_dapat_diperbaiki')",'Null'=>'YES']];
        if($db->serviceSchemaReady)$rows[]=['Field'=>'tanggal_service_keluar','Type'=>'datetime','Null'=>'YES'];
        return new HasilResult($rows);
    }
    if($db->failOn && strpos($sql,$db->failOn)!==false)throw new RuntimeException('Fixture failure');
    if(preg_match('/^\s*SELECT/i',$sql))return new HasilResult($db->sqlite->query($sql));
    ++$db->writes;return $db->sqlite->exec($sql);
}
function mysqli_fetch_assoc($result) { return $result->fetch_assoc(); }
function mysqli_fetch_array($result) { return $result->fetch_assoc(); }
function mysqli_num_rows($result) { return count($result->rows); }
}
if(in_array('--fixture-library',$argv,true))return;
$reportArg=null;foreach($argv as $arg)if(strpos($arg,'--report-fixture=')===0)$reportArg=substr($arg,17);
if($reportArg!==null) {
    [$role,$kind]=explode('-',$reportArg);
    if(!in_array($role,['staff','admin'],true)||!in_array($kind,['export','print'],true))throw new RuntimeException('Invalid report fixture');
    $config=new HasilDb();$identity=['id_user'=>1,'role'=>'Staff','perbaikan_hasil_csrf'=>'fixture-token'];
    perbaikan_simpan_hasil($config,$identity,'POST',['perbaikan_id'=>'100','hasil_perbaikan'=>'service_keluar','tanggal_selesai'=>'2026-11-30','jam_selesai'=>'09:00','csrf_token'=>'fixture-token']);
    $correctReport=in_array('--correct-report',$argv,true);
    if($correctReport) {
        perbaikan_simpan_hasil($config,$identity,'POST',['perbaikan_id'=>'100','hasil_perbaikan'=>'selesai','tanggal_selesai'=>'2026-12-01','jam_selesai'=>'10:00','csrf_token'=>'fixture-token']);
        $identity['perbaikan_edit_csrf']='edit-token';
        perbaikan_simpan_edit($config,$identity,'POST',100,['id'=>'100','barang_id'=>'1','status'=>'tidak_dapat_diperbaiki',
            'tanggal_lapor'=>'2026-11-30T08:00:00','deskripsi_kerusakan'=>'Koreksi hasil teknisi','tindakan_perbaikan'=>'Service luar',
            'tanggal_service_keluar'=>'2026-11-30T09:00:00','tanggal_selesai'=>'2026-12-01T11:00:00','keterangan'=>'Hasil dikoreksi',
            'csrf_token'=>'edit-token','original_version'=>perbaikan_edit_version($config->snapshot()[0][0])]);
    }
    $root=sys_get_temp_dir().'/itrspi-service-report-'.bin2hex(random_bytes(5));
    foreach(['staff/unit/perbaikan','admin/unit/perbaikan','config'] as $dir)mkdir($root.'/'.$dir,0700,true);
    file_put_contents($root.'/config/koneksi.php','<?php // Isolated DB supplied by fixture.');
    file_put_contents($root.'/staff/unit/perbaikan/status_helpers.php','<?php // Production helpers already loaded.');
    $filename=$kind.'_perbaikan.php';
    copy(dirname(__DIR__).'/'.$role.'/unit/perbaikan/'.$filename,$root.'/'.$role.'/unit/perbaikan/'.$filename);
    copy(dirname(__DIR__).'/'.$role.'/unit/export_excel_helpers.php',$root.'/'.$role.'/unit/export_excel_helpers.php');
    $_GET=['status'=>$correctReport?'tidak_dapat_diperbaiki':'service_keluar'];chdir($root.'/'.$role.'/unit/perbaikan');$writesBefore=$config->writes;
    ob_start();register_shutdown_function(function()use($config,$root,$writesBefore){
        $body=ob_get_clean();$error=error_get_last();
        $safe=realpath($root);$temp=rtrim(realpath(sys_get_temp_dir()),DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        if($safe&&strpos($safe,$temp)===0&&strpos(basename($safe),'itrspi-service-report-')===0){
            chdir(sys_get_temp_dir());$items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($safe,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
            foreach($items as $item){if($item->isDir())rmdir($item->getPathname());else unlink($item->getPathname());}rmdir($safe);
        }
        echo json_encode(['body'=>$body,'error'=>$error,'read_only'=>$config->writes===$writesBefore]);
    });
    require $root.'/'.$role.'/unit/perbaikan/'.$filename;exit;
}
if(in_array('--handler-fixture',$argv,true) || in_array('--edit-fixture',$argv,true)) {
    $request=json_decode(stream_get_contents(STDIN),true);$config=new HasilDb();
    $_SESSION=$request['session'];$_POST=$request['input'];$_GET=[];$_SERVER['REQUEST_METHOD']='POST';
    ob_start();register_shutdown_function(function()use($config){$output=ob_get_clean();echo json_encode(['state'=>$config->snapshot(),'output'=>$output,'error'=>error_get_last()]);});
    if(in_array('--edit-fixture',$argv,true)) {
        perbaikan_simpan_hasil($config,$_SESSION,'POST',$_POST);
        $_GET=['id'=>'100'];
        $_SESSION['perbaikan_edit_csrf']='edit-token';$_FILES=[];
        $_POST=['id'=>'100','barang_id'=>'1','tanggal_lapor'=>'2026-11-30T08:00:00','deskripsi_kerusakan'=>'Fixture Edited',
            'status'=>'service_keluar','tindakan_perbaikan'=>'Service luar','tanggal_selesai'=>'2026-12-01T10:00:00',
            'tanggal_service_keluar'=>'2026-11-30T09:00:00','teknisi'=>'Changed','keterangan'=>'Receipt updated',
            'csrf_token'=>'edit-token','original_version'=>perbaikan_edit_version($config->snapshot()[0][0])];
        require __DIR__.'/../staff/unit/perbaikan/update.php';exit;
    }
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
$forward=array_replace($input,['hasil_perbaikan'=>'service_keluar']);
$db=new HasilDb();hasil_check(perbaikan_simpan_hasil($db,$session,'POST',$forward)==='service_keluar','Service Keluar is accepted');
$snapshot=$db->snapshot();$repair=$snapshot[0][0];
hasil_check($repair['status']==='service_keluar' && $repair['tindakan_perbaikan']==='Service luar','Forwarding changes current status and service action');
hasil_check($repair['tanggal_service_keluar']==='2026-11-30 09:00:00' && $repair['tanggal_selesai']===null,'Forward time stored separately without closing report');
hasil_check($repair['teknisi']==='Fixture Staff','Original in-house technician retained');
hasil_check($snapshot[1][0]['kondisi']==='Dalam Perbaikan' && $snapshot[2][0]['kondisi']==='Dalam Perbaikan','Forwarded item and handover remain in repair');
hasil_check(count($db->rows(barang_rusak_sql($db)))===0,'Forwarded item is not treated as irreparable damage');
$writes=$db->writes;perbaikan_simpan_hasil($db,$session,'POST',$forward);hasil_check($db->writes===$writes,'Repeated same forward operation is idempotent');
foreach(['selesai'=>'Bekas','tidak_dapat_diperbaiki'=>'Rusak'] as $final=>$condition) {
    $db=new HasilDb();perbaikan_simpan_hasil($db,$session,'POST',$forward);
    perbaikan_simpan_hasil($db,$session,'POST',array_replace($input,['hasil_perbaikan'=>$final,'tanggal_selesai'=>'2026-12-01','jam_selesai'=>'10:00']));
    $snapshot=$db->snapshot();$repair=$snapshot[0][0];
    hasil_check($repair['status']===$final && $repair['tanggal_selesai']==='2026-12-01 10:00:00','External service can transition to either final result');
    hasil_check($repair['tanggal_service_keluar']==='2026-11-30 09:00:00' && $repair['teknisi']==='Fixture Staff','Final result preserves forwarding history and technician');
    hasil_check($snapshot[1][0]['kondisi']===$condition && $snapshot[2][0]['kondisi']===$condition,'External final result synchronizes conditions');
}
$db=new HasilDb();perbaikan_simpan_hasil($db,$session,'POST',$forward);$before=$db->snapshot();$rejected=false;
try{perbaikan_simpan_hasil($db,$session,'POST',array_replace($input,['jam_selesai'=>'08:59']));}catch(DomainException $e){$rejected=$e->getCode()===422;}
hasil_check($rejected && $db->snapshot()===$before,'Final result cannot precede forwarding time');
$db=new HasilDb();$db->serviceSchemaReady=false;$before=$db->snapshot();$rejected=false;
try{perbaikan_simpan_hasil($db,$session,'POST',$forward);}catch(DomainException $e){$rejected=$e->getCode()===409;}
hasil_check($rejected && $db->snapshot()===$before,'Unmigrated schema refuses new status without partial changes');
perbaikan_simpan_hasil($db,$session,'POST',$input);hasil_check($db->snapshot()[0][0]['status']==='tidak_dapat_diperbaiki','Original outcomes work before migration');
foreach(['UPDATE tb_perbaikan_barang','UPDATE tb_penyerahan','UPDATE tb_barang'] as $failOn) {
    $db=new HasilDb();$before=$db->snapshot();$db->failOn=$failOn;$failed=false;
    try{perbaikan_simpan_hasil($db,$session,'POST',$forward);}catch(RuntimeException $e){$failed=true;}
    hasil_check($failed && $db->snapshot()===$before,'Forward operation rolls back completely on update failure');
}
foreach(['tidak_dapat_diperbaiki'=>'Rusak','selesai'=>'Bekas','service_keluar'=>'Dalam Perbaikan','bad-csrf'=>'Dalam Perbaikan','edit-forward'=>'Dalam Perbaikan'] as $case=>$condition) {
    $payload=$input;$payload['action']='set_selesai';
    if($case==='bad-csrf')$payload['csrf_token']='forged';else $payload['hasil_perbaikan']=$case==='edit-forward'?'service_keluar':$case;
    $worker=proc_open([PHP_BINARY,'-n','-d','extension_dir='.ini_get('extension_dir'),'-d','extension=sqlite3',__FILE__,$case==='edit-forward'?'--edit-fixture':'--handler-fixture'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fwrite($pipes[0],json_encode(['session'=>$session,'input'=>$payload]));fclose($pipes[0]);
    $response=json_decode(stream_get_contents($pipes[1]),true);fclose($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[2]);$exit=proc_close($worker);
    hasil_check($exit===0 && $error==='' && is_array($response) && $response['error']===null && $response['output']==='', 'Actual result-submit handler exits cleanly');
    hasil_check(strtolower($response['state'][1][0]['kondisi'])===strtolower($condition) && strtolower($response['state'][2][0]['kondisi'])===strtolower($condition),'Actual handler applies selected outcome or rejects invalid token: '.$case);
    if($case==='edit-forward')hasil_check($response['state'][0][0]['status']==='service_keluar' && $response['state'][0][0]['tanggal_selesai']===null && $response['state'][0][0]['tanggal_service_keluar']==='2026-11-30 09:00:00' && $response['state'][0][0]['teknisi']==='Fixture Staff','Editing metadata cannot close forwarding or erase original technician');
}
foreach(['staff','admin'] as $role)foreach(['print','export'] as $kind) {
    $worker=proc_open([PHP_BINARY,'-n','-d','extension_dir='.ini_get('extension_dir'),'-d','extension=sqlite3',__FILE__,'--report-fixture='.$role.'-'.$kind],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fclose($pipes[0]);$response=json_decode(stream_get_contents($pipes[1]),true);fclose($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[2]);$exit=proc_close($worker);
    hasil_check($exit===0&&$error===''&&is_array($response)&&$response['error']===null&&$response['read_only'],'Print/export use production query without writes or warnings');
    hasil_check(strpos($response['body'],'KR-001')!==false&&strpos($response['body'],'Fixture Staff')!==false,'Service Keluar filter includes correct ticket and original technician');
    $flat=str_replace('/','-',strip_tags($response['body']));
    hasil_check(strpos($flat,'Service Keluar')!==false&&strpos($flat,'30-11-2026 09:00')!==false,'Reports show readable status and forwarding timestamp');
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
    file_put_contents($preview.'/hasil.html',$html);
    foreach(['pending','old-schema','admin'] as $state) {
        $config=new HasilDb();$_SESSION=$session;$_GET=[];$_SERVER['REQUEST_METHOD']='GET';
        if($state==='old-schema')$config->serviceSchemaReady=false;
        else perbaikan_simpan_hasil($config,$session,'POST',$forward);
        if($state==='admin')$_SESSION=['id_user'=>2,'role'=>'Kepala Ruangan'];
        ob_start();require __DIR__.'/../'.($state==='admin'?'admin':'staff').'/unit/perbaikan/perbaikan.php';$stateBody=ob_get_clean();
        file_put_contents($preview.'/'.$state.'.html',str_replace($body,$stateBody,$html));
    }
    echo 'PREVIEW '.$preview.PHP_EOL;
}
echo 'PASS '.$checks.' isolated repair-result checks. No live database accessed.'.PHP_EOL;
