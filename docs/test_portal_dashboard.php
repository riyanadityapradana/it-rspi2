<?php
// Koneksi tiruan dan SQLite dalam memori; tidak membuka database aplikasi.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$project = dirname(__DIR__);
$root = sys_get_temp_dir() . '/itrspi-portal-dashboard-' . bin2hex(random_bytes(5));
mkdir($root . '/staff/unit/portal-tiket', 0700, true);
mkdir($root . '/config');
foreach (['dashboard_summary.php', 'access.php'] as $file) {
    copy($project . '/staff/unit/portal-tiket/' . $file, $root . '/staff/unit/portal-tiket/' . $file);
}
file_put_contents($root . '/config/portal_tiket.php', <<<'PHP'
<?php
function pt_connection() {
    ++$GLOBALS['connectionCalls'];
    if ($GLOBALS['connectionFails']) throw new RuntimeException('Fixture connection unavailable');
    return $GLOBALS['portalDb'];
}
PHP
);
class PtdResult {
    private $stmt;
    public function __construct($stmt) { $this->stmt = $stmt; }
    public function fetch_assoc() { return $this->stmt->fetch(PDO::FETCH_ASSOC); }
    public function free() { $this->stmt->closeCursor(); }
}
class PtdStatement {
    private $stmt;
    private $params;
    public function __construct($stmt) { $this->stmt = $stmt; }
    public function bind_param($types, &...$params) { $this->params = &$params; }
    public function execute() { $this->stmt->execute($this->params); }
    public function get_result() { return new PtdResult($this->stmt); }
    public function close() { $this->stmt->closeCursor(); }
}
class PtdDb {
    public $db;
    public $queries = [];
    public function __construct() { $this->db = new PDO('sqlite::memory:'); $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
    public function query($sql) { $this->queries[] = $sql; return new PtdResult($this->db->query($sql)); }
    public function prepare($sql) { return new PtdStatement($this->db->prepare($sql)); }
}
$authDb = new PtdDb();
$authDb->db->exec("CREATE TABLE tb_user (id_user INTEGER, nama_lengkap TEXT, role TEXT, status TEXT);
    INSERT INTO tb_user VALUES (1,'Fixture Staff','Staff','aktif'), (2,'Fixture Head','Kepala Ruangan','aktif'), (3,'Inactive','Staff','nonaktif')");
$portalDb = new PtdDb();
$portalDb->db->exec('CREATE TABLE tiket_pengajuan (id_tiket INTEGER PRIMARY KEY, status_tiket TEXT, tgl_pengajuan TEXT)');
$connectionCalls = 0; $connectionFails = false; $checks = 0;
require $root . '/staff/unit/portal-tiket/dashboard_summary.php';
function ptd_check($ok, $label) {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function ptd_render($counts, $available = true) {
    global $project;
    $portalTicketCounts = $counts; $portalTicketAvailable = $available;
    ob_start(); require $project . '/staff/unit/portal-tiket/dashboard_chart.php'; return ob_get_clean();
}
function ptd_render_year($activity, $available = true) {
    global $project;
    $portalYearActivity = $activity; $portalYearActivityAvailable = $available;
    ob_start(); require $project . '/admin/unit/portal-ticket-year-trend.php'; return ob_get_clean();
}
try {
    $empty = ['Menunggu Analisis'=>0, 'Dikerjakan'=>0, 'Selesai'=>0];
    ptd_check(pti_dashboard_counts($authDb, ['id_user'=>1,'role'=>'Staff']) === $empty, 'Empty database zero-fills all statuses');
    $insert = $portalDb->db->prepare('INSERT INTO tiket_pengajuan (status_tiket,tgl_pengajuan) VALUES (?,?)');
    foreach (['Menunggu Analisis'=>1, 'Dikerjakan'=>3, 'Selesai'=>5, 'Menunggu UAT'=>2, 'Ditolak'=>4] as $status=>$count) {
        for ($i=0; $i<$count; ++$i) $insert->execute([$status, $i%2 ? '2024-12-31' : '2026-11-28']);
    }
    $counts = pti_dashboard_counts($authDb, ['id_user'=>1,'role'=>'Staff']);
    ptd_check($counts === ['Menunggu Analisis'=>1, 'Dikerjakan'=>3, 'Selesai'=>5], 'Only requested statuses, across all periods');
    ptd_check(count($portalDb->queries) === 2 && strpos($portalDb->queries[1], 'JOIN') === false, 'One aggregate query without duplicated ticket detail joins');
    ptd_check(pti_dashboard_counts($authDb, ['id_user'=>2,'role'=>'Kepala Ruangan']) === $counts, 'Counts match authorized queue for both roles');
    foreach ([[], ['id_user'=>3,'role'=>'Staff'], ['id_user'=>1,'role'=>'Admin'], ['id_user'=>1,'role'=>'Kepala Ruangan'], ['id_user'=>999,'role'=>'Staff'], ['id_user'=>'1 OR 1=1','role'=>'Staff']] as $session) {
        $before = $connectionCalls; $denied = false;
        try { pti_dashboard_counts($authDb, $session); } catch (DomainException $e) { $denied = true; }
        ptd_check($denied && $connectionCalls === $before, 'Unauthorized identity rejected before Portal connection');
    }
    $connectionFails = true; $failed = false;
    try { pti_dashboard_counts($authDb, ['id_user'=>1,'role'=>'Staff']); } catch (RuntimeException $e) { $failed = true; }
    ptd_check($failed, 'Connection error propagated instead of reporting zero counts');
    $connectionFails = false;
    $html = ptd_render($counts);
    ptd_check(strpos($html, 'tiket pada tiga status di bawah') !== false && strpos($html, '<strong>9</strong>') !== false, 'Displayed total includes only chart statuses');
    ptd_check(strpos($html, 'Menunggu UAT') === false && strpos($html, 'Ditolak') === false, 'Other statuses absent from chart');
    $dom = new DOMDocument(); @$dom->loadHTML($html); $xpath = new DOMXPath($dom);
    $bars = $xpath->query('//a[contains(@class,"ptd-column")]');
    ptd_check($bars->length === 3, 'Exactly three linked bars');
    foreach ($bars as $i=>$bar) {
        $status = array_keys($counts)[$i]; $count = $counts[$status];
        ptd_check(strpos($bar->getAttribute('href'), 'status='.rawurlencode($status)) !== false, 'Link carries the exact status filter');
        ptd_check(strpos($bar->getAttribute('aria-label'), $status.': '.$count.' tiket.') === 0, 'Accessible name contains exact count and status');
        preg_match('/--ptd-bar-height:([0-9.]+)%/', $bar->getAttribute('style'), $height);
        ptd_check(abs((float)$height[1] - $count/8*100) < .001, 'Bar heights are proportional to a shared zero-based scale');
    }
    $zero = ptd_render($empty);
    ptd_check(substr_count($zero, '--ptd-bar-height:0.0000%') === 3 && strpos($zero, 'Belum ada tiket') !== false, 'Empty chart has no artificial bar height and shows empty state');
    $unavailable = ptd_render($empty, false);
    ptd_check(strpos($unavailable, 'Ringkasan tiket belum tersedia') !== false && strpos($unavailable, 'ptd-columns') === false, 'Unavailable data is distinct from zero tickets');
    ptd_check(strpos($unavailable, 'unit=portal_tiket') === false, 'Unavailable card does not offer access links');
    $single = ptd_render(['Menunggu Analisis'=>0,'Dikerjakan'=>1,'Selesai'=>0]);
    ptd_check(strpos($single, '--ptd-bar-height:25.0000%') !== false, 'Single ticket keeps integer grid and proportional height');
    $beranda = file_get_contents($project . '/staff/unit/beranda.php');
    ptd_check(strpos($beranda, 'Perbaikan Barang Service Luar') === false && strpos($beranda, "require __DIR__ . '/portal-tiket/dashboard_chart.php'") !== false, 'Target dashboard panel replaced');
    ptd_check(strpos($beranda, 'Aktivitas Pengajuan Terbaru') !== false && strpos($beranda, 'barangConditionChart') !== false, 'Adjacent activity and inventory chart retained');
    $portalDb->db->sqliteCreateFunction('MONTH', function ($date) { return (int) substr($date, 5, 2); }, 1);
    foreach (['2025-12-31 23:59:59','2026-01-01 00:00:00','2026-12-31 23:59:59','2027-01-01 00:00:00'] as $date) $insert->execute(['Menunggu Analisis', $date]);
    $activity = pti_dashboard_yearly_activity($authDb, ['id_user'=>2,'role'=>'Kepala Ruangan'], '2026');
    ptd_check($activity['year'] === 2026 && count($activity['months']) === 12, 'Yearly trend contains exactly twelve months');
    ptd_check($activity['months'][0] === 1 && $activity['months'][11] === 1, 'Year includes exact January and December boundaries');
    ptd_check($activity['months'][10] === 9 && $activity['total'] === 11, 'All ticket statuses count once by submission date');
    foreach ([1,2,3,4,5,6,7,8,9] as $index) ptd_check($activity['months'][$index] === 0, 'Missing monthly activity is zero-filled');
    ptd_check(pti_dashboard_yearly_activity($authDb, ['id_user'=>1,'role'=>'Staff'], 2025)['total'] === 1, 'Adjacent previous year excluded from current year');
    ptd_check(pti_dashboard_yearly_activity($authDb, ['id_user'=>2,'role'=>'Kepala Ruangan'], 2027)['total'] === 1, 'Adjacent next year counted independently');
    $emptyActivity = pti_dashboard_yearly_activity($authDb, ['id_user'=>2,'role'=>'Kepala Ruangan'], 2030);
    ptd_check($emptyActivity['total'] === 0 && $emptyActivity['months'] === array_fill(0,12,0), 'Empty year produces a stable twelve-month zero series');
    foreach ([null, '2026 OR 1=1', [], 0, 9999] as $badYear) {
        $before = $connectionCalls; $rejected = false;
        try { pti_dashboard_yearly_activity($authDb, ['id_user'=>2,'role'=>'Kepala Ruangan'], $badYear); } catch (DomainException $e) { $rejected = true; }
        ptd_check($rejected && $connectionCalls === $before, 'Invalid year rejected before Portal connection');
    }
    $before = $connectionCalls; $denied = false;
    try { pti_dashboard_yearly_activity($authDb, ['id_user'=>3,'role'=>'Staff'], 2026); } catch (DomainException $e) { $denied = true; }
    ptd_check($denied && $connectionCalls === $before, 'Inactive identity cannot read yearly trend');
    $connectionFails = true; $failed = false;
    try { pti_dashboard_yearly_activity($authDb, ['id_user'=>2,'role'=>'Kepala Ruangan'], 2026); } catch (RuntimeException $e) { $failed = true; }
    ptd_check($failed, 'Yearly connection failure is not presented as empty activity'); $connectionFails = false;
    $annualHtml = ptd_render_year($activity);
    preg_match('/<script type="application\/json" id="portalTicketYearData">(.*?)<\/script>/s', $annualHtml, $payload);
    $annualData = json_decode($payload[1],true);
    ptd_check($annualData['counts'] === $activity['months'] && count($annualData['labels']) === 12, 'Chart payload matches database aggregate and twelve labels');
    ptd_check(strpos($annualHtml, '<strong class="ptt-total">11</strong>') !== false && strpos($annualHtml, 'Bulan teraktif <strong>Nov</strong>') !== false, 'Annual total and peak month match plotted data');
    $annualEmpty = ptd_render_year($emptyActivity);
    ptd_check(strpos($annualEmpty, 'Belum ada tiket masuk') !== false, 'Yearly chart has explicit empty state');
    $annualUnavailable = ptd_render_year($emptyActivity, false);
    ptd_check(strpos($annualUnavailable, 'Tren tiket belum tersedia') !== false && strpos($annualUnavailable, '<canvas') === false, 'Yearly unavailable state does not show a zero chart');
    $adminBeranda = file_get_contents($project . '/admin/unit/beranda.php');
    ptd_check(strpos($adminBeranda, 'barangConditionChart') === false && strpos($adminBeranda, 'activityTrendChart') !== false, 'Admin inventory chart replaced while existing activity trend remains');
    if (in_array('--preview', $argv, true)) {
        $preview = sys_get_temp_dir() . '/itrspi-portal-dashboard-preview';
        if (!is_dir($preview)) mkdir($preview, 0700, true);
        preg_match('/<style>(.*?)<\/style>/s', $beranda, $dashboardStyle);
        foreach (['normal'=>$html, 'zero'=>$zero, 'unavailable'=>$unavailable,
            'large'=>ptd_render(['Menunggu Analisis'=>1250,'Dikerjakan'=>800,'Selesai'=>2450])] as $name=>$body) {
            $asset = 'file:///' . str_replace('\\', '/', $project) . '/assets/dist/';
            $body = str_replace('../assets/dist/', $asset, $body);
            $previewHtml = '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                . '<link rel="stylesheet" href="'.$asset.'css/adminlte.min.css"><link rel="stylesheet" href="'.$asset.'plugins/fontawesome-free/css/all.min.css">'
                . '<style>'.$dashboardStyle[1].' body{background:#f0f3f8;padding:24px;margin:0}.preview{max-width:700px;margin:0 auto} @media(max-width:575px){body{padding:12px}}</style>'
                . '</head><body><main class="beranda-shell preview">'.$body.'</main></body></html>';
            file_put_contents($preview . '/' . $name . '.html', $previewHtml);
        }
        preg_match('/<style>(.*?)<\/style>/s', $adminBeranda, $adminStyle);
        preg_match('/<script>\s*const bulanLabels[\s\S]*?<\/script>/', $adminBeranda, $activityScript);
        $namaBulan = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Ags','Sep','Okt','Nov','Des'];
        $trenPengajuan = [0,0,0,6,2,2,1,1,0,0,0,0]; $trenLembur = [0,0,2,1,10,3,8,1,8,5,0,0]; $trenCuti = [0,0,0,3,1,2,0,2,0,1,4,2];
        ob_start(); eval('?>' . $activityScript[0]); $renderedActivityScript = ob_get_clean();
        foreach (['annual-normal'=>$annualHtml,'annual-empty'=>$annualEmpty,'annual-unavailable'=>$annualUnavailable] as $name=>$body) {
            $body = str_replace('../assets/dist/', $asset, $body);
            $previewHtml = '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                . '<link rel="stylesheet" href="'.$asset.'css/adminlte.min.css"><link rel="stylesheet" href="'.$asset.'plugins/fontawesome-free/css/all.min.css">'
                . '<style>'.$adminStyle[1].'body{background:#f0f3f8;padding:24px;margin:0}.preview{max-width:1170px;margin:0 auto}@media(max-width:575px){body{padding:12px}}</style>'
                . '</head><body><main class="preview"><div class="row"><div class="col-lg-8 d-flex"><div class="card equal-card w-100"><div class="card-header">Tren Aktivitas Tahun 2026</div><div class="card-body chart-card-body"><canvas id="activityTrendChart"></canvas></div></div></div>'
                . '<div class="col-lg-4 d-flex">'.$body.'</div></div></main>'
                . '<script src="'.$asset.'js/chart4.js"></script>'.$renderedActivityScript
                . '<script src="'.$asset.'js/portal-ticket-year-trend.js"></script></body></html>';
            file_put_contents($preview . '/' . $name . '.html', $previewHtml);
        }
        echo 'PREVIEW ' . $preview . PHP_EOL;
    }
    echo 'PASS ' . $checks . ' isolated Portal dashboard checks. No live database accessed.' . PHP_EOL;
} finally {
    foreach (['staff/unit/portal-tiket/dashboard_summary.php','staff/unit/portal-tiket/access.php','config/portal_tiket.php'] as $file) unlink($root . '/' . $file);
    foreach (['staff/unit/portal-tiket','staff/unit','staff','config',''] as $dir) rmdir($root . '/' . $dir);
}
