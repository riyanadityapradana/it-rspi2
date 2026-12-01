<?php
// Fixture SQLite in-memory; tidak memuat konfigurasi/koneksi database aplikasi.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (extension_loaded('mysqli')) {
    $worker = proc_open([PHP_BINARY,'-n','-d','extension_dir='.ini_get('extension_dir'),'-d','extension=sqlite3',__FILE__,...array_slice($argv,1)],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fclose($pipes[0]);echo stream_get_contents($pipes[1]);fclose($pipes[1]);
    fwrite(STDERR,stream_get_contents($pipes[2]));fclose($pipes[2]);exit(proc_close($worker));
}
$argv[]='--fixture-library';
require __DIR__.'/test_hasil_perbaikan.php';
$checksEdit=0;
function edit_check($ok,$label) { global $checksEdit;if(!$ok)throw new RuntimeException($label);++$checksEdit; }
function edit_session() { return ['id_user'=>1,'role'=>'Staff','perbaikan_edit_csrf'=>'edit-token','perbaikan_hasil_csrf'=>'fixture-token']; }
function edit_payload($db,array $changes=[]) {
    $row=$db->rows('SELECT * FROM tb_perbaikan_barang WHERE perbaikan_id=100')[0];
    return array_replace(['id'=>'100','barang_id'=>'1','status'=>'proses','tanggal_lapor'=>'2026-11-30T08:00:00',
        'deskripsi_kerusakan'=>"Koreksi printer 'Farmasi' <aman>",'tindakan_perbaikan'=>'Service sendiri',
        'tanggal_selesai'=>'2026-12-01T10:00:00','tanggal_service_keluar'=>'2026-11-30T09:00:00',
        'keterangan'=>'Konfirmasi ulang dengan teknisi','csrf_token'=>'edit-token','original_version'=>perbaikan_edit_version($row)],$changes);
}
function edit_seed($db,$status) {
    if ($status==='proses')return;
    if ($status==='diajukan'){$db->sqlite->exec("UPDATE tb_perbaikan_barang SET status='diajukan'");return;}
    perbaikan_simpan_hasil($db,edit_session(),'POST',['perbaikan_id'=>'100','hasil_perbaikan'=>$status,
        'tanggal_selesai'=>'2026-11-30','jam_selesai'=>'09:00','csrf_token'=>'fixture-token']);
}
if (in_array('--edit-request',$argv,true)) {
    $request=json_decode(stream_get_contents(STDIN),true);$config=new HasilDb();
    edit_seed($config,$request['initial']??'selesai');
    $_SESSION=array_replace(edit_session(),$request['session']??[]);$_GET=['id'=>$request['route_id']??'100'];$_FILES=[];
    $_POST=edit_payload($config,$request['changes']??[]);$_SERVER['REQUEST_METHOD']=$request['method']??'POST';
    http_response_code(200);ob_start();register_shutdown_function(function()use($config){
        $body=ob_get_clean();echo json_encode(['state'=>$config->snapshot(),'body'=>$body,'code'=>http_response_code(),'error'=>error_get_last()]);
    });
    require __DIR__.'/../staff/unit/perbaikan/update.php';exit;
}
// Semua pasangan status diperiksa untuk koreksi dua arah, termasuk membuka hasil final.
foreach(['diajukan','proses','service_keluar','selesai','tidak_dapat_diperbaiki'] as $beforeStatus) {
    foreach(['diajukan'=>'Dalam Perbaikan','proses'=>'Dalam Perbaikan','service_keluar'=>'Dalam Perbaikan','selesai'=>'Bekas','tidak_dapat_diperbaiki'=>'Rusak'] as $status=>$condition) {
        $db=new HasilDb();edit_seed($db,$beforeStatus);
        $payload=edit_payload($db,['status'=>$status]);
        perbaikan_simpan_edit($db,edit_session(),'POST',100,$payload);
        $state=$db->snapshot();$row=$state[0][0];
        edit_check($row['status']===$status && $state[1][0]['kondisi']===$condition && $state[2][0]['kondisi']===$condition,"$beforeStatus to $status synchronizes all three records");
        $final=in_array($status,['selesai','tidak_dapat_diperbaiki'],true);
        edit_check($row['tanggal_selesai']===($final?'2026-12-01 10:00:00':null),'Final date is required only for final statuses; reopening clears it');
        edit_check($row['tindakan_perbaikan']===($status==='service_keluar'?'Service luar':'Service sendiri') && $row['tanggal_service_keluar']===($status==='service_keluar'?'2026-11-30 09:00:00':null),'Forward correction sets action/date; internal correction clears incorrect forwarding');
        edit_check(count($db->rows(barang_rusak_sql($db)))===($condition==='Rusak'?1:0),'Corrected record agrees with shared damaged-item report query');
        edit_check($row['teknisi']==='Fixture Staff' && $row['deskripsi_kerusakan']===$payload['deskripsi_kerusakan'] && $state[1][1]['kondisi']==='Baru' && $state[2][1]['kondisi']==='Baru','Technician and unrelated items retained; quoted text stored verbatim');
    }
}
$invalid=[['id'=>'101'],['id'=>'100 OR 1=1'],['barang_id'=>'2'],['barang_id'=>[]],['status'=>[]],['status'=>'disetujui'],
    ['csrf_token'=>'forged'],['original_version'=>'stale'],['tindakan_perbaikan'=>'bad'],['deskripsi_kerusakan'=>' '],
    ['keterangan'=>[]],['tanggal_lapor'=>'2026-02-30T08:00'],['tanggal_lapor'=>'2026-11-30T25:00'],['tanggal_lapor'=>[]],
    ['status'=>'selesai','tanggal_selesai'=>''],['status'=>'tidak_dapat_diperbaiki','tanggal_selesai'=>'2026-11-29T10:00'],
    ['status'=>'service_keluar','tanggal_service_keluar'=>''],['status'=>'service_keluar','tanggal_service_keluar'=>'2026-11-29T10:00'],
    ['status'=>'selesai','tindakan_perbaikan'=>'Service luar','tanggal_service_keluar'=>'2026-12-02T10:00']];
foreach($invalid as $changes) {
    $db=new HasilDb();$before=$db->snapshot();$rejected=false;
    try{perbaikan_simpan_edit($db,edit_session(),'POST',100,edit_payload($db,$changes));}catch(DomainException $e){$rejected=true;}
    edit_check($rejected && $db->snapshot()===$before,'Invalid correction leaves all records unchanged: '.json_encode($changes));
}
foreach([['id_user'=>999],['id_user'=>3],['role'=>'Kepala Ruangan'],['perbaikan_edit_csrf'=>'']] as $identity) {
    $db=new HasilDb();$before=$db->snapshot();$rejected=false;
    try{perbaikan_simpan_edit($db,array_replace(edit_session(),$identity),'POST',100,edit_payload($db));}catch(DomainException $e){$rejected=true;}
    edit_check($rejected && $db->snapshot()===$before,'Inactive, unauthorized, missing account or CSRF rejected');
}
$db=new HasilDb();$rejected=false;
try{perbaikan_simpan_edit($db,edit_session(),'GET',100,edit_payload($db));}catch(DomainException $e){$rejected=$e->getCode()===405;}
edit_check($rejected && $db->writes===0,'GET cannot save');
foreach(['UPDATE tb_perbaikan_barang','UPDATE tb_penyerahan','UPDATE tb_barang'] as $failure) {
    $db=new HasilDb();edit_seed($db,'selesai');$before=$db->snapshot();$db->failOn=$failure;$rejected=false;
    try{perbaikan_simpan_edit($db,edit_session(),'POST',100,edit_payload($db,['status'=>'tidak_dapat_diperbaiki']));}catch(RuntimeException $e){$rejected=true;}
    edit_check($rejected && $db->snapshot()===$before,'Rollback covers all records on failure: '.$failure);
}
$db=new HasilDb();$payload=edit_payload($db);edit_seed($db,'selesai');$before=$db->snapshot();$rejected=false;
try{perbaikan_simpan_edit($db,edit_session(),'POST',100,$payload);}catch(DomainException $e){$rejected=$e->getCode()===409;}
edit_check($rejected && $db->snapshot()===$before,'Stale Edit cannot overwrite a new result saved after form was opened');
$db=new HasilDb();$db->sqlite->exec("UPDATE tb_barang SET lokasi_id=2; UPDATE tb_penyerahan SET lokasi_id=1 WHERE penyerahan_id=10");
perbaikan_simpan_edit($db,edit_session(),'POST',100,edit_payload($db,['status'=>'selesai']));
edit_check($db->snapshot()[1][0]['lokasi_id']===2,'Correcting status preserves current item location');
// Laporan lama, penyerahan sama: laporan terbaru tetap menentukan kondisi.
$db=new HasilDb();$db->sqlite->exec("INSERT INTO tb_perbaikan_barang(perbaikan_id,barang_id,penyerahan_id,status,tanggal_lapor,tanggal_selesai) VALUES(101,1,10,'selesai','2026-12-02 08:00:00','2026-12-02 10:00:00'); UPDATE tb_barang SET kondisi='Bekas' WHERE barang_id=1; UPDATE tb_penyerahan SET kondisi='Bekas' WHERE penyerahan_id=10");
perbaikan_simpan_edit($db,edit_session(),'POST',100,edit_payload($db,['status'=>'tidak_dapat_diperbaiki']));$state=$db->snapshot();
edit_check($state[0][0]['status']==='tidak_dapat_diperbaiki' && $state[1][0]['kondisi']==='Bekas' && $state[2][0]['kondisi']==='Bekas','Correcting older report preserves newer report condition on same handover and item');
// Penyerahan berbeda: riwayat penyerahan lama dikoreksi, lokasi/kondisi barang terkini tetap.
$db->sqlite->exec("INSERT INTO tb_penyerahan VALUES(11,1,2,'Bekas'); UPDATE tb_perbaikan_barang SET penyerahan_id=11 WHERE perbaikan_id=101");
perbaikan_simpan_edit($db,edit_session(),'POST',100,edit_payload($db,['status'=>'tidak_dapat_diperbaiki']));$state=$db->snapshot();
edit_check($state[2][0]['kondisi']==='Rusak' && $state[2][1]['kondisi']==='Bekas' && $state[1][0]['kondisi']==='Bekas','Only matching historical handover is corrected; current item remains newer condition');
// Koreksi tanggal lapor yang mengubah urutan harus mengikuti laporan terakhir sesudah edit.
perbaikan_simpan_edit($db,edit_session(),'POST',100,edit_payload($db,['status'=>'proses','tanggal_lapor'=>'2026-12-03T08:00']));
edit_check($db->snapshot()[1][0]['kondisi']==='Dalam Perbaikan','Moving report to latest date updates current condition');
perbaikan_simpan_edit($db,edit_session(),'POST',100,edit_payload($db,['status'=>'proses']));
edit_check($db->snapshot()[1][0]['kondisi']==='Bekas','Moving current report into history restores newer report condition');
$db=new HasilDb();$db->serviceSchemaReady=false;
perbaikan_simpan_edit($db,edit_session(),'POST',100,edit_payload($db,['status'=>'selesai']));
edit_check($db->snapshot()[0][0]['status']==='selesai','Existing statuses remain editable before service migration');
$before=$db->snapshot();$rejected=false;
try{perbaikan_simpan_edit($db,edit_session(),'POST',100,edit_payload($db,['status'=>'service_keluar']));}catch(DomainException $e){$rejected=true;}
edit_check($rejected && $db->snapshot()===$before,'Unmigrated schema rejects Service Keluar without partial save');
$db=new HasilDb();$before=$db->snapshot();$rejected=false;
try{perbaikan_simpan_edit($db,edit_session(),'POST',100,edit_payload($db,['tindakan_perbaikan'=>'Service luar']),['bukti_struk'=>['error'=>UPLOAD_ERR_PARTIAL]]);}catch(DomainException $e){$rejected=true;}
edit_check($rejected && $db->snapshot()===$before,'Failed upload does not save status or metadata');
foreach([
    ['changes'=>['status'=>'proses'],'expected'=>'Dalam Perbaikan'],
    ['changes'=>['status'=>'tidak_dapat_diperbaiki'],'expected'=>'Rusak'],
    ['changes'=>['status'=>'service_keluar'],'expected'=>'Dalam Perbaikan'],
    ['initial'=>'service_keluar','changes'=>['status'=>'selesai','tindakan_perbaikan'=>'Service luar'],'expected'=>'Bekas'],
    ['changes'=>['csrf_token'=>'bad'],'code'=>403],
    ['changes'=>['status'=>'selesai','tanggal_selesai'=>''],'code'=>422],
    ['changes'=>['original_version'=>'stale'],'code'=>409],
    ['route_id'=>'100 OR 1=1','code'=>404],
] as $request) {
    $worker=proc_open([PHP_BINARY,'-n','-d','extension_dir='.ini_get('extension_dir'),'-d','extension=sqlite3',__FILE__,'--edit-request'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fwrite($pipes[0],json_encode($request));fclose($pipes[0]);$response=json_decode(stream_get_contents($pipes[1]),true);fclose($pipes[1]);
    $error=stream_get_contents($pipes[2]);fclose($pipes[2]);$exit=proc_close($worker);
    edit_check($exit===0 && $error==='' && is_array($response) && $response['error']===null,'Actual Edit handler has no PHP warnings or exceptions');
    if(isset($request['expected'])) {
        edit_check($response['code']===303 && $response['body']==='' && $response['state'][1][0]['kondisi']===$request['expected'] && $response['state'][2][0]['kondisi']===$request['expected'],'Actual Edit submits correction and redirects after synchronization');
    } else {
        edit_check($response['code']===$request['code'] && $response['state'][0][0]['status']==='selesai' && $response['state'][1][0]['kondisi']==='Bekas','Actual Edit rejects invalid or stale request without changing final status');
        if($request['code']!==404)edit_check(strpos($response['body'],'Koreksi printer &#039;Farmasi&#039; &lt;aman&gt;')!==false,'Validation error retains and escapes submitted text');
    }
}
foreach(['staff','admin'] as $role)foreach(['print','export'] as $kind) {
    $worker=proc_open([PHP_BINARY,'-n','-d','extension_dir='.ini_get('extension_dir'),'-d','extension=sqlite3',__DIR__.'/test_hasil_perbaikan.php','--report-fixture='.$role.'-'.$kind,'--correct-report'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fclose($pipes[0]);$response=json_decode(stream_get_contents($pipes[1]),true);fclose($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[2]);$exit=proc_close($worker);
    edit_check($exit===0 && $error==='' && is_array($response) && $response['error']===null && $response['read_only'],'Actual '.$role.' '.$kind.' renders corrected report without errors or writes');
    $flat=str_replace('/','-',strip_tags($response['body']));
    edit_check(strpos($flat,'Tidak Dapat Diperbaiki')!==false && strpos($flat,'KR-001')!==false && strpos($flat,'Koreksi hasil teknisi')!==false,'Report status filter includes corrected final result and item');
    edit_check(strpos($flat,'01-12-2026 11:00')!==false && strpos($flat,'30-11-2026 09:00')!==false,'Print/Excel show corrected result date and retained forwarding history');
}
if(in_array('--preview',$argv,true)) {
    $preview=sys_get_temp_dir().'/itrspi-hasil-preview';if(!is_dir($preview))mkdir($preview,0700,true);
    $assets='file:///'.str_replace('\\','/',dirname(__DIR__)).'/assets/dist/';
    foreach(['selesai','service_keluar','proses','tidak_dapat_diperbaiki','old-schema','history'] as $fixture) {
        $config=new HasilDb();if($fixture==='old-schema')$config->serviceSchemaReady=false;
        edit_seed($config,in_array($fixture,['old-schema','history'],true)?'selesai':$fixture);
        if($fixture==='history')$config->sqlite->exec("INSERT INTO tb_perbaikan_barang(perbaikan_id,barang_id,penyerahan_id,status,tanggal_lapor) VALUES(101,1,10,'proses','2026-12-02 08:00:00')");
        $_SESSION=edit_session();$_GET=['id'=>'100'];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
        ob_start();require __DIR__.'/../staff/unit/perbaikan/update.php';$body=ob_get_clean();
        file_put_contents($preview.'/edit-'.$fixture.'.html','<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            .'<link rel="stylesheet" href="'.$assets.'css/adminlte.min.css"><link rel="stylesheet" href="'.$assets.'plugins/fontawesome-free/css/all.min.css">'
            .'<style>body{padding:14px;background:#f4f6f9}main{max-width:1170px;margin:auto}</style></head><body><main>'.$body.'</main></body></html>');
    }
    echo 'PREVIEW '.$preview.PHP_EOL;
}
echo 'PASS '.$checksEdit.' isolated repair-edit checks. No live database accessed.'.PHP_EOL;
