<?php
// HTTP fixture SQLite. Seluruh query laporan hanya membaca data uji sementara.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$project=dirname(__DIR__);$root=sys_get_temp_dir().'/itrspi-report-test-'.bin2hex(random_bytes(5));
foreach(['config','staff/unit/barang','admin/unit/barang','sessions'] as $dir)mkdir($root.'/'.$dir,0700,true);
foreach(['staff','admin'] as $role) {
    foreach(glob($project.'/'.$role.'/unit/barang/*.php') as $file)copy($file,$root.'/'.$role.'/unit/barang/'.basename($file));
    copy($project.'/'.$role.'/unit/export_excel_helpers.php',$root.'/'.$role.'/unit/export_excel_helpers.php');
    file_put_contents($root.'/'.$role.'/dashboard_'.$role.'.php','<?php require __DIR__."/unit/barang/barang.php";');
}
file_put_contents($root.'/config/koneksi.php', <<<'PHP'
<?php
if(extension_loaded('mysqli'))throw new RuntimeException('Fixture must use php -n');
error_reporting(E_ALL & ~E_DEPRECATED);
date_default_timezone_set('Asia/Makassar');
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
$_SESSION=['id_user'=>1,'role'=>'Staff','nama_lengkap'=>'Fixture Staff'];
$config=new SQLite3(__DIR__.'/../fixture.sqlite');$config->enableExceptions(true);
class ReportFixtureResult {
    public $rows=[];public $index=0;
    public function __construct($result){while($row=$result->fetchArray(SQLITE3_ASSOC))$this->rows[]=$row;$result->finalize();}
}
function mysqli_query($db,$sql) {
    if(!preg_match('/^\s*SELECT\b/i',$sql))throw new RuntimeException('Report must be read only');
    $sql=str_replace("GROUP_CONCAT(CONCAT(l.nama_lokasi, ' (', p.kondisi, ')') SEPARATOR ', ')","GROUP_CONCAT(l.nama_lokasi || ' (' || p.kondisi || ')', ', ')",$sql);
    return new ReportFixtureResult($db->query($sql));
}
function mysqli_real_escape_string($db,$value){return SQLite3::escapeString($value);}
function mysqli_fetch_assoc($result){return $result->rows[$result->index++]??null;}
function mysqli_num_rows($result){return count($result->rows);}
function mysqli_data_seek($result,$offset){$result->index=$offset;return true;}
PHP
);
file_put_contents($root.'/router.php', <<<'PHP'
<?php
$file=realpath(__DIR__.parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH));
if(!$file || strpos($file,__DIR__.DIRECTORY_SEPARATOR)!==0 || pathinfo($file,PATHINFO_EXTENSION)!=='php'){http_response_code(404);exit;}
chdir(dirname($file));require $file;
PHP
);
$db=new PDO('sqlite:'.$root.'/fixture.sqlite');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE tb_lokasi(lokasi_id INTEGER PRIMARY KEY,nama_lokasi TEXT);
    INSERT INTO tb_lokasi VALUES(1,"IT"),(2,"Farmasi"),(3,"Sanitasi"),(4,"Unit IT");
    CREATE TABLE tb_barang(barang_id INTEGER PRIMARY KEY,kode_inventaris TEXT,nama_barang TEXT,jenis_barang TEXT,nomor_seri TEXT,
        ip_address TEXT,jumlah INTEGER,spesifikasi TEXT,tanggal_terima TEXT,kondisi TEXT,lokasi_id INTEGER,keterangan TEXT,foto TEXT);
    CREATE TABLE tb_penyerahan(penyerahan_id INTEGER PRIMARY KEY,barang_id INTEGER,lokasi_id INTEGER,kondisi TEXT,keterangan TEXT,tanggal_serah TEXT,nama_penerima TEXT);
    CREATE TABLE tb_mutasi_barang(mutasi_id INTEGER PRIMARY KEY,barang_id INTEGER,lokasi_tujuan INTEGER,tanggal_mutasi TEXT)');
$insert=$db->prepare('INSERT INTO tb_barang VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');
foreach([
    [1,'Rusak',1,'2026-11-01','Printer & Scanner'],[2,'Bekas',2,'2026-11-02','Printer & Scanner'],
    [3,'Baru',1,'2026-11-03','Komputer & Laptop'],[4,'Rusak',2,'2026-11-04','Komputer & Laptop'],
    [5,'Dalam Perbaikan',null,'2012-01-01','Komponen Network'],[6,' RuSaK ',1,'2019-12-31','Printer & Scanner'],
    [7,'Baru',3,'2026-11-07','Komputer & Laptop'],[8,'-',null,null,'Komponen Network'],
    [9,'Bekas',4,'2026-12-08','Printer & Scanner'],[10,'Baru',2,'0000-00-00','Komponen Network'],
] as [$id,$condition,$location,$date,$type]) {
    $insert->execute([$id,sprintf('REP-%03d',$id),'Fixture Barang '.$id,$type,'00000'.$id,'',$id===9?2:1,
        $id===1?"Spesifikasi <script>bad()</script>\nBaris kedua":'Spesifikasi',$date,$condition,$location,'Catatan master '.$id,'']);
}
$db->exec("INSERT INTO tb_penyerahan VALUES(10,1,2,'Bekas','Riwayat lama', '2026-01-01','Fixture'),
    (11,1,1,'Baru','Catatan terakhir', '2026-02-01','Fixture'),(20,2,1,'Baru','Pernah di IT','2026-01-01','Fixture'),
    (21,2,2,'Bekas','Kini di Farmasi','2026-02-01','Fixture'),(40,4,1,'Bekas','','2026-01-01','Fixture'),
    (41,4,2,'Baru','','2026-02-01','Fixture')");
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);
$log=$root.'/server.log';$server=proc_open([PHP_BINARY,'-n','-d','extension_dir='.ini_get('extension_dir'),'-d','extension=sqlite3',
    '-d','session.save_path='.$root.'/sessions','-S',$address,'-t',$root,$root.'/router.php'],
    [0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,$root);fclose($pipes[0]);
$base='http://'.$address;$checks=0;$failed=false;
function report_check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);++$checks;}
function report_request($path){global $base;$ch=curl_init($base.$path);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>10]);
    $raw=curl_exec($ch);if($raw===false)throw new RuntimeException(curl_error($ch));$size=curl_getinfo($ch,CURLINFO_HEADER_SIZE);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    return ['status'=>$status,'headers'=>substr($raw,0,$size),'body'=>substr($raw,$size)];}
function report_ids($html){preg_match_all('/REP-([0-9]{3})/',$html,$matches);return array_map('intval',$matches[1]);}
function report_dom($html){$doc=new DOMDocument();@$doc->loadHTML($html);return new DOMXPath($doc);}
try {
    for($i=0;$i<50;++$i){$probe=@stream_socket_client('tcp://'.$address,$errno,$error,.1);if($probe){fclose($probe);break;}usleep(50000);}
    $cases=[
        [[],[10,9,8,7,6,5,4,3,2,1]],
        [['kondisi'=>'Rusak'],[6,4,1]], [['jenis'=>'Printer & Scanner'],[9,6,2,1]],
        [['jenis'=>'Printer & Scanner','kondisi'=>'rusak'],[6,1]],
        [['lokasi_filter'=>'unit_it'],[9,6,3,1]],
        [['lokasi_filter'=>'unit_it','kondisi'=>'Rusak','tahun'=>'2026'],[1]],
        [['tahun'=>'2012'],[5]], [['tahun'=>'2019'],[6]], [['tahun'=>'2026'],[9,7,4,3,2,1]],
        [['kondisi'=>'Dalam Perbaikan'],[5]], [['tahun'=>'2027'],[]],
        [['kondisi'=>'all','jenis'=>'all','lokasi_filter'=>'all','tahun'=>'all'],[10,9,8,7,6,5,4,3,2,1]],
    ];
    foreach(['staff','admin'] as $role) {
        foreach($cases as [$filters,$expected]) {
            $params=http_build_query($filters);
            foreach(['print','export'] as $kind) {
                $page=report_request('/'.$role.'/unit/barang/'.$kind.'_barang.php?'.$params);
                report_check($page['status']===200 && report_ids($page['body'])===$expected,$role.' '.$kind.' filter selection '.json_encode($filters));
                report_check(strpos($page['body'],'Warning')===false && strpos($page['body'],'Fatal error')===false,'Report has no PHP errors');
                if($kind==='export')report_check(stripos($page['headers'],'Content-Disposition: attachment;')!==false && substr($page['body'],0,3)==="\xEF\xBB\xBF",'Excel download headers and UTF-8 workbook');
                if(!$expected)report_check(strpos($page['body'],'Tidak ada data barang sesuai filter.')!==false,'Empty selection gives a clear message');
            }
        }
        foreach([['tahun'=>"2026' OR 1=1--"],['tahun'=>['bad']],['kondisi'=>['bad']],['jenis'=>['bad']],['jenis'=>'unknown'],['kondisi'=>'unknown'],['lokasi_filter'=>'unknown']] as $filters) {
            foreach(['print','export'] as $kind) {
                $page=report_request('/'.$role.'/unit/barang/'.$kind.'_barang.php?'.http_build_query($filters));
                report_check($page['status']===400 && !report_ids($page['body']),'Invalid report cannot silently return all inventory: '.$role.' '.$kind.' '.json_encode($filters));
            }
        }
        $filtered=report_request('/'.$role.'/dashboard_'.$role.'.php?unit=barang&'.http_build_query(['jenis'=>'Printer & Scanner','kondisi'=>'Rusak']));
        report_check($filtered['status']===200,'Actual inventory page renders filtered list');
        $xpath=report_dom($filtered['body']);
        $table=$xpath->query('//table')->item(0);$listIds=[];
        foreach($xpath->query('./tbody/tr/td[2]',$table) as $cell)$listIds=array_merge($listIds,report_ids($cell->textContent));
        report_check($listIds===[6,1],'Inventory list matches default report selection');
        report_check($xpath->query('//form[@id="formPrint"]//select[@name="jenis"]/option[@selected][@value="Printer & Scanner"]')->length===1,'Report modal retains selected type');
        report_check($xpath->query('//form[@id="formPrint"]//select[@name="kondisi"]/option[@selected][@value="Rusak"]')->length===1,'Report modal retains selected condition');
        report_check($xpath->query('//form[@id="formPrint"]//select[@name="tahun"]/option[@value="2012"]')->length===1,'Report year choices include legacy inventory');
        report_check($xpath->query('//form[@id="filterForm"]/input[@name="kondisi"][@value="Rusak"]')->length===1 && $xpath->query('//form[@id="filterFormKondisi"]/input[@name="jenis"][@value="Printer & Scanner"]')->length===1,'Changing one list filter preserves the other');
        report_check($xpath->query('//form[@id="formPrint"]//button[@formaction="unit/barang/export_barang.php"]')->length===1,'Print modal exports the same four filters to Excel');
        $all=report_request('/'.$role.'/unit/barang/print_barang.php');
        report_check(substr_count($all['body'],'REP-001')===1 && strpos($all['body'],'Spesifikasi &lt;script&gt;bad()&lt;/script&gt;')!==false,'One row per item and escaped multiline specifications');
        report_check(strpos($all['body'],'Belum ada lokasi')!==false && strpos($all['body'],'Catatan master 3')!==false,'Missing handover/location keeps item and master notes visible');
        if(in_array('--preview',$argv,true)) {
            $preview=sys_get_temp_dir().'/itrspi-barang-report-preview';if(!is_dir($preview))mkdir($preview,0700,true);
            $assets='file:///'.str_replace('\\','/',$project).'/assets/dist/';
            $html='<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                .'<link rel="stylesheet" href="'.$assets.'css/adminlte.min.css"><link rel="stylesheet" href="'.$assets.'plugins/fontawesome-free/css/all.min.css">'
                .'<style>body{padding:12px;background:#f4f6f9}main{max-width:1170px;margin:auto}</style></head><body><main>'.$filtered['body'].'</main>'
                .'<script src="'.$assets.'plugins/jquery/jquery.min.js"></script><script src="'.$assets.'plugins/bootstrap/js/bootstrap.bundle.min.js"></script></body></html>';
            file_put_contents($preview.'/'.$role.'-modal.html',$html);
            file_put_contents($preview.'/'.$role.'-print.html',str_replace('../../../assets/','file:///'.str_replace('\\','/',$project).'/assets/',$all['body']));
        }
    }
    echo 'PASS '.$checks.' isolated inventory-report checks (list, print, Excel, filters, legacy dates, current state). No live database accessed.'.PHP_EOL;
} catch(Throwable $e) {$failed=true;fwrite(STDERR,'FAIL '.$e->getMessage().PHP_EOL.file_get_contents($log));}
finally {
    proc_terminate($server);proc_close($server);$db=null;$insert=null;
    $safe=realpath($root);$temp=rtrim(realpath(sys_get_temp_dir()),DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
    if($safe && strpos($safe,$temp)===0 && strpos(basename($safe),'itrspi-report-test-')===0) {
        $items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($safe,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($items as $item){if($item->isDir())rmdir($item->getPathname());else unlink($item->getPathname());}rmdir($safe);
    }
}
exit($failed?1:0);
