<?php
// HTTP fixture lokal: seluruh penulisan hanya pada SQLite sementara, tanpa DB aplikasi.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$project = dirname(__DIR__);
$root = sys_get_temp_dir() . '/itrspi-rusak-test-' . bin2hex(random_bytes(5));
foreach (['config','staff/unit/kerusakan','admin/unit/kerusakan','staff/unit/barang'] as $dir) mkdir($root.'/'.$dir,0700,true);
foreach (['staff','admin'] as $role) {
    foreach (glob($project.'/'.$role.'/unit/kerusakan/*.php') as $file) copy($file,$root.'/'.$role.'/unit/kerusakan/'.basename($file));
    copy($project.'/'.$role.'/unit/export_excel_helpers.php',$root.'/'.$role.'/unit/export_excel_helpers.php');
    file_put_contents($root.'/'.$role.'/dashboard_'.$role.'.php', '<?php $route=$_GET["unit"]??"barang_rusak"; if($route==="update_barang") require __DIR__."/unit/barang/update.php"; elseif($route==="grafik_barang") require __DIR__."/unit/kerusakan/grafik_barang.php"; else require __DIR__."/unit/kerusakan/barang_rusak.php";');
}
foreach (['update.php','barang_helpers.php'] as $file) copy($project.'/staff/unit/barang/'.$file,$root.'/staff/unit/barang/'.$file);
file_put_contents($root.'/config/koneksi.php', <<<'PHP'
<?php
if (extension_loaded('mysqli')) throw new RuntimeException('Fixture must use php -n');
error_reporting(E_ALL);
$config = new SQLite3(__DIR__.'/../fixture.sqlite');
$config->enableExceptions(true);
class RusakFixtureResult {
    public $rows=[]; public $index=0;
    public function __construct($result) { while($row=$result->fetchArray(SQLITE3_ASSOC)) $this->rows[]=$row; }
}
function mysqli_query($db,$sql) {
    if(preg_match('/^\s*SELECT\b/i',$sql)) return new RusakFixtureResult($db->query($sql));
    return $db->exec($sql);
}
function mysqli_real_escape_string($db,$value) { return SQLite3::escapeString($value); }
function mysqli_fetch_assoc($result) { return $result->rows[$result->index++]??null; }
function mysqli_num_rows($result) { return count($result->rows); }
function mysqli_error($db) { return $db->lastErrorMsg(); }
PHP
);
file_put_contents($root.'/router.php', <<<'PHP'
<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$file=realpath(__DIR__.$path);
if(!$file || strpos($file,__DIR__.DIRECTORY_SEPARATOR)!==0 || pathinfo($file,PATHINFO_EXTENSION)!=='php') { http_response_code(404); exit; }
chdir(dirname($file)); require $file;
PHP
);
$db = new PDO('sqlite:'.$root.'/fixture.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE tb_lokasi(lokasi_id INTEGER PRIMARY KEY,nama_lokasi TEXT);
    CREATE TABLE tb_barang(barang_id INTEGER PRIMARY KEY,kode_inventaris TEXT,nama_barang TEXT,jenis_barang TEXT,nomor_seri TEXT,
        kondisi TEXT,lokasi_id INTEGER,jumlah INTEGER,foto TEXT,ip_address TEXT,spesifikasi TEXT,tanggal_terima TEXT);
    CREATE TABLE tb_perbaikan_barang(perbaikan_id INTEGER PRIMARY KEY,barang_id INTEGER,tanggal_lapor TEXT,unit_melapor INTEGER,status TEXT,deskripsi_kerusakan TEXT);
    CREATE TABLE tb_penyerahan(penyerahan_id INTEGER,barang_id INTEGER,lokasi_id INTEGER);
    INSERT INTO tb_lokasi VALUES(1,"IT"),(2,"Farmasi"),(3,"Poliklinik")');
$insert=$db->prepare('INSERT INTO tb_barang VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
foreach ([1=>['Rusak',1],2=>['rusak',1],3=>['rusak',1],4=>['rusak',2],5=>['bekas',2],6=>['rusak',1],7=>['rusak',null],8=>[' RuSaK ',3],9=>['baru',2],10=>['dalam perbaikan',1],11=>['rusak',3],12=>['rusak',1]] as $id=>$values) {
    $insert->execute([$id,'KR-'.str_pad($id,3,'0',STR_PAD_LEFT),'Fixture Barang '.$id,'Komputer & Laptop',null,$values[0],$values[1],1,'','','','2026-01-01']);
}
$insert=$db->prepare('INSERT INTO tb_perbaikan_barang VALUES (?,?,?,?,?,?)');
foreach ([[20,2,'2026-11-10 08:00:00',2,'proses','Proses'],[30,3,'2026-11-11 09:00:00',1,'selesai','Selesai lama'],
    [40,4,'2026-11-12 10:00:00',2,'tidak_dapat_diperbaiki','Tidak dapat diperbaiki'],[50,5,'2026-11-13 11:00:00',2,'tidak_dapat_diperbaiki','Barang sudah pulih'],
    [60,6,'2026-11-20 12:00:00',1,'proses','Laporan Terakhir'],[61,6,'2026-11-01 12:00:00',2,'tidak_dapat_diperbaiki','Laporan Lama'],
    [110,11,null,0,'proses','Tanggal kosong'],[121,12,'2026-11-30 08:00:00',1,'proses','Tie Lama'],[122,12,'2026-11-30 08:00:00',2,'proses','Tie Terbaru <script>bad()</script>']] as $row) $insert->execute($row);
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);
$log=$root.'/server.log';
$server=proc_open([PHP_BINARY,'-n','-d','extension_dir='.ini_get('extension_dir'),'-d','extension=sqlite3','-S',$address,'-t',$root,$root.'/router.php'],
    [0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,$root);fclose($pipes[0]);
$base='http://'.$address;$checks=0;$failed=false;
function rusak_check($ok,$label) { global $checks; if(!$ok)throw new RuntimeException($label);++$checks; }
function rusak_request($path,$post=null) {
    global $base;
    $ch=curl_init($base.$path);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>10]);
    if($post!==null)curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);
    $raw=curl_exec($ch);if($raw===false)throw new RuntimeException(curl_error($ch));
    $size=curl_getinfo($ch,CURLINFO_HEADER_SIZE);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    return ['status'=>$status,'headers'=>substr($raw,0,$size),'body'=>substr($raw,$size)];
}
function rusak_ids($html) { preg_match_all('/KR-([0-9]{3})/',$html,$matches);$ids=array_map('intval',$matches[1]);sort($ids);return $ids; }
try {
    for($i=0;$i<50;++$i){$probe=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($probe){fclose($probe);break;}usleep(50000);}
    $expected=[1,2,3,4,6,7,8,11,12];
    $cases=[
        [[], $expected], [['unit'=>'1'],[1,3,6]], [['unit'=>'2'],[2,4,12]], [['unit'=>'3'],[8,11]],
        [['tanggal_mulai'=>'2026-11-10','tanggal_selesai'=>'2026-11-20'],[2,3,4,6]],
        [['tanggal_mulai'=>'2026-11-20'],[6,12]], [['tanggal_selesai'=>'2026-11-11'],[2,3]],
        [['unit'=>'1','tanggal_mulai'=>'2026-11-10','tanggal_selesai'=>'2026-11-20'],[3,6]],
        [['tanggal_mulai'=>'2030-01-01'],[]], [['tanggal_mulai'=>'2026-11-30','tanggal_selesai'=>'2026-11-30'],[12]]
    ];
    foreach(['staff','admin'] as $role) {
        $dashboard='/'.$role.'/dashboard_'.$role.'.php?unit=barang_rusak';
        foreach($cases as [$filters,$ids]) {
            $page=rusak_request($dashboard,$filters);
            rusak_check($page['status']===200 && rusak_ids($page['body'])===$ids,'List selection: '.$role.' '.json_encode($filters));
            $export=rusak_request('/'.$role.'/unit/kerusakan/export_barang_rusak.php?'.http_build_query($filters));
            rusak_check($export['status']===200 && rusak_ids($export['body'])===$ids,'Excel matches list: '.$role);
            rusak_check(stripos($export['headers'],'Content-Disposition: attachment;')!==false && substr($export['body'],0,3)==="\xEF\xBB\xBF",'Excel download headers and clean workbook start');
            $print=rusak_request('/'.$role.'/unit/kerusakan/print_barang_rusak.php',$filters);
            rusak_check($print['status']===200 && rusak_ids($print['body'])===$ids,'Print matches list: '.$role);
        }
        $page=rusak_request($dashboard,[]);
        rusak_check(substr_count($page['body'],'KR-006')===1 && strpos($page['body'],'Laporan Terakhir')!==false && strpos($page['body'],'Laporan Lama')===false,'Latest report by date, one row per item');
        rusak_check(strpos($page['body'],'Tie Terbaru &lt;script&gt;')!==false && strpos($page['body'],'Tie Lama')===false,'Timestamp tie uses highest report ID and escapes HTML');
        rusak_check(strpos($page['body'],'Belum ada laporan')!==false && strpos($page['body'],'Tanggal belum tercatat')!==false,'Missing report differs from unknown report date');
        rusak_check(strpos($page['body'],'Belum ada lokasi')!==false,'No-location item remains visible');
        $page=rusak_request($dashboard,['unit'=>'2','tanggal_mulai'=>'2026-11-10','tanggal_selesai'=>'2026-11-20']);
        $doc=new DOMDocument();@$doc->loadHTML($page['body']);$xpath=new DOMXPath($doc);
        rusak_check($xpath->query('//select[@name="unit"]/option[@value="2"][@selected]')->length===2,'Print modal preserves active location filter');
        rusak_check($xpath->query('//input[@name="tanggal_mulai"][@value="2026-11-10"]')->length===2,'Print modal preserves active date filter');
        $chart=rusak_request('/'.$role.'/dashboard_'.$role.'.php?unit=grafik_barang&ajax=1');$data=json_decode($chart['body'],true);
        rusak_check($chart['status']===200 && is_array($data),'Chart AJAX returns JSON');
        rusak_check(array_sum($data['datasets'][0]['data'])===count($expected),'Chart count matches all damaged items without duplicate history');
        $byUnit=array_combine($data['labels'],$data['datasets'][0]['data']);
        rusak_check($byUnit===['Farmasi'=>3,'IT'=>3,'Poliklinik'=>2,'Belum ada lokasi'=>1],'Chart groups same location fallbacks as list');
    }
    $post=['kode_inventaris'=>'KR-009','nama_barang'=>'Fixture Barang 9','jenis_barang'=>'Komputer & Laptop','nomor_seri'=>'',
        'ip_address'=>'','spesifikasi'=>'','tanggal_terima'=>'2026-01-01','kondisi'=>'Rusak'];
    $update=rusak_request('/staff/dashboard_staff.php?unit=update_barang&id=9',$post);
    rusak_check($update['status']===302,'Actual Edit Info Barang handler accepts damaged condition');
    rusak_check((int)$db->query('SELECT COUNT(*) FROM tb_perbaikan_barang WHERE barang_id=9')->fetchColumn()===0,'Marking item damaged does not invent a repair report');
    foreach(['staff','admin'] as $role) {
        $ids=rusak_ids(rusak_request('/'.$role.'/dashboard_'.$role.'.php?unit=barang_rusak',[])['body']);
        rusak_check(in_array(9,$ids,true) && count($ids)===10,'Newly marked item immediately appears: '.$role);
        rusak_check(in_array(9,rusak_ids(rusak_request('/'.$role.'/unit/kerusakan/export_barang_rusak.php')['body']),true),'Newly marked item included in Excel');
        rusak_check(in_array(9,rusak_ids(rusak_request('/'.$role.'/unit/kerusakan/print_barang_rusak.php',[])['body']),true),'Newly marked item included in print');
    }
    $post['kondisi']='Bekas';rusak_request('/staff/dashboard_staff.php?unit=update_barang&id=9',$post);
    rusak_check(rusak_ids(rusak_request('/staff/dashboard_staff.php?unit=barang_rusak',[])['body'])===$expected,'Recovered item exits list according to current condition');
    if(in_array('--preview',$argv,true)) {
        $preview=sys_get_temp_dir().'/itrspi-rusak-preview';if(!is_dir($preview))mkdir($preview,0700,true);
        $assets='file:///'.str_replace('\\','/',$project).'/assets/dist/';
        foreach(['staff','admin'] as $role) {
            foreach(['all'=>[], 'filtered'=>['unit'=>'2','tanggal_mulai'=>'2026-11-10','tanggal_selesai'=>'2026-11-20']] as $label=>$filters) {
                $page=rusak_request('/'.$role.'/dashboard_'.$role.'.php?unit=barang_rusak',$filters);
                $html='<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                    .'<link rel="stylesheet" href="'.$assets.'css/adminlte.min.css"><link rel="stylesheet" href="'.$assets.'plugins/fontawesome-free/css/all.min.css">'
                    .'<style>body{background:#f4f6f9;padding:12px}main{max-width:1170px;margin:auto}</style></head><body><main>'.$page['body'].'</main>'
                    .'<script src="'.$assets.'plugins/jquery/jquery.min.js"></script><script src="'.$assets.'plugins/bootstrap/js/bootstrap.bundle.min.js"></script></body></html>';
                file_put_contents($preview.'/'.$role.'-'.$label.'.html',$html);
            }
        }
        echo 'PREVIEW '.$preview.PHP_EOL;
    }
    echo 'PASS '.$checks.' isolated damaged-inventory checks (HTTP list, Excel, print, chart, actual edit). No live database writes.'.PHP_EOL;
} catch(Throwable $e) {
    $failed=true;fwrite(STDERR,'FAIL '.$e->getMessage().PHP_EOL.file_get_contents($log));
} finally {
    proc_terminate($server);proc_close($server);$db=null;$insert=null;
    // Hanya hapus path fixture yang dibuat proses ini, di bawah direktori temp.
    $basePath=realpath($root);$tempPath=rtrim(realpath(sys_get_temp_dir()),DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
    if($basePath && strpos($basePath,$tempPath)===0 && strpos(basename($basePath),'itrspi-rusak-test-')===0) {
        $items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($basePath,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($items as $item){if($item->isDir())rmdir($item->getPathname());else unlink($item->getPathname());}rmdir($basePath);
    }
}
exit($failed?1:0);
