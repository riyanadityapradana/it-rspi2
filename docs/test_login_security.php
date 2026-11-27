<?php
// Jalankan melalui CLI. Seluruh sesi, penyimpanan, dan koneksi DB adalah fixture terisolasi.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = sys_get_temp_dir() . '/itrspi-login-test-' . bin2hex(random_bytes(6));
mkdir($root . '/main_login', 0777, true);
mkdir($root . '/config');
mkdir($root . '/sessions');
mkdir($root . '/storage/login-security', 0777, true);
foreach (['form_login.php', 'form_login_action.php', 'login_security.php', 'captcha.php'] as $file) {
    copy(__DIR__ . '/../main_login/' . $file, $root . '/main_login/' . $file);
}

file_put_contents($root . '/config/koneksi.php', <<<'PHP'
<?php
file_put_contents(__DIR__ . '/../db-opened', '1', FILE_APPEND);
// Meniru koneksi.php asli yang mendefinisikan kredensial database pada scope pemanggil.
$username = 'fixture-db-user';
$password = 'fixture-db-password';
class FixtureResult {
    private $user;
    public function __construct($user) { $this->user = $user; }
    public function fetch_assoc() { return $this->user; }
}
class FixtureStatement {
    private $params;
    public function bind_param($types, &...$params) { $this->params = &$params; }
    public function execute() {
        file_put_contents(__DIR__ . '/../bound-username', $this->params[0]);
    }
    public function get_result() {
        $roles = ['demo' => 'Staff', 'head' => 'Kepala Ruangan', 'unknown-role' => 'Unknown', 'spaced' => 'Staff'];
        $name = $this->params[0];
        if (!isset($roles[$name])) { return new FixtureResult(null); }
        return new FixtureResult(['id_user' => 17, 'nip' => '123456', 'username' => $name,
            'nama_lengkap' => 'Uji Login', 'email' => 'test@example.invalid', 'no_hp' => '080000000',
            'role' => $roles[$name], 'foto' => null, 'status' => 'Aktif',
            'password' => password_hash($name === 'spaced' ? ' correct-password ' : 'correct-password', PASSWORD_DEFAULT)]);
    }
    public function close() {}
}
class FixtureConnection {
    public function prepare($sql) {
        if ($sql !== 'SELECT * FROM tb_user WHERE username = ? LIMIT 1') {
            throw new RuntimeException('Query harus menggunakan parameter terikat');
        }
        return new FixtureStatement();
    }
}
$config = new FixtureConnection();
PHP
);
// Endpoint ini HANYA dibuat di direktori fixture sementara, tidak di aplikasi.
file_put_contents($root . '/fixture.php', <<<'PHP'
<?php
session_start();
header('Content-Type: application/json');
echo json_encode($_SESSION);
PHP
);

$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
$address = stream_socket_get_name($socket, false);
fclose($socket);
$log = $root . '/server.log';
$server = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $root . '/sessions', '-S', $address, '-t', $root],
    [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $root);
fclose($pipes[0]);
$base = 'http://' . $address;
$checks = 0;

function check($condition, $message)
{
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    $checks++;
    echo 'PASS ' . $message . PHP_EOL;
}

function request(&$cookie, $path, $fields = null, $headers = [])
{
    global $base;
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 10, CURLOPT_COOKIE => $cookie, CURLOPT_HTTPHEADER => $headers]);
    if ($fields !== null) {
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($fields));
    }
    $raw = curl_exec($curl);
    if ($raw === false) { throw new RuntimeException(curl_error($curl)); }
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $head = substr($raw, 0, curl_getinfo($curl, CURLINFO_HEADER_SIZE));
    $body = substr($raw, curl_getinfo($curl, CURLINFO_HEADER_SIZE));
    curl_close($curl);
    if (preg_match('/Set-Cookie: (PHPSESSID=[^;\r\n]+)/i', $head, $match)) { $cookie = $match[1]; }
    return ['status' => $status, 'headers' => $head, 'body' => $body];
}

function form(&$cookie)
{
    $page = request($cookie, '/main_login/form_login.php');
    preg_match('/name="csrf_token" value="([^"]+)"/', $page['body'], $csrf);
    return ['csrf_token' => $csrf[1],
        'username' => 'demo', 'password' => 'correct-password'];
}

function store()
{
    global $root;
    $db = new PDO('sqlite:' . $root . '/storage/login-security/attempts.sqlite');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $db;
}

function databaseOpens() {
    global $root;
    return file_exists($root . '/db-opened') ? strlen(file_get_contents($root . '/db-opened')) : 0;
}

function removeFixture($path)
{
    global $root;
    // Semua penghapusan terbatas pada fixture yang dibuat oleh proses ini.
    if (strpos($path, $root) !== 0) { throw new RuntimeException('Unsafe cleanup path'); }
    foreach (new FilesystemIterator($path) as $item) {
        if ($item->isDir()) { removeFixture($item->getPathname()); }
        else { unlink($item->getPathname()); }
    }
    rmdir($path);
}

$failed = false;
try {
    for ($i = 0; $i < 50; $i++) {
        $probe = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
        if ($probe) { fclose($probe); break; }
        usleep(100000);
    }
    // Simulasikan catatan blokir lama; login baru harus mengabaikannya.
    $db = store();
    $db->exec('CREATE TABLE login_attempts (ip_hash TEXT PRIMARY KEY, blocked_until INTEGER NOT NULL, lease TEXT NOT NULL)');
    $db->prepare('INSERT INTO login_attempts VALUES (?, ?, ?)')->execute([hash('sha256', '127.0.0.1'), time() + 300, 'old-lock']);
    $cookie = '';
    $a = form($cookie);
    $page = request($cookie, '/main_login/form_login.php');
    check($page['status'] === 200 && strpos($page['headers'], 'no-store') !== false, 'form dan token tidak di-cache');
    check(stripos($page['body'], 'captcha') === false && strpos($page['body'], 'loginCooldown') === false
        && strpos($page['body'], '30 detik') === false && strpos($page['body'], 'setInterval') === false,
        'form tanpa CAPTCHA, hitung mundur, atau keterangan jeda');
    check(strpos($page['body'], 'id="loginButton">Login') !== false, 'tombol login aktif meskipun ada blokir lama');
    check(!isset(json_decode(request($cookie, '/fixture.php')['body'], true)['itrspi_login_captchas']), 'form tidak membuat challenge CAPTCHA');
    check(request($cookie, '/main_login/form_login_action.php')['status'] === 302, 'GET handler tidak memproses login');
    $invalidCsrf = $a; $invalidCsrf['csrf_token'] = 'forged';
    request($cookie, '/main_login/form_login_action.php', $invalidCsrf);
    check(databaseOpens() === 0, 'CSRF palsu ditolak sebelum kueri kredensial');
    foreach ([['username'=>''], ['password'=>''], ['username'=>['invalid']], ['password'=>['invalid']],
        ['username'=>str_repeat('x', 256)], ['password'=>str_repeat('x', 4097)], ['csrf_token'=>['invalid']]] as $invalid) {
        $before = databaseOpens();
        $result = request($cookie, '/main_login/form_login_action.php', array_merge($a, $invalid));
        check($result['status'] === 303 && databaseOpens() === $before, 'input kosong, array, atau terlalu panjang ditolak sebelum kueri');
    }
    for ($i = 0; $i < 3; $i++) {
        $before = databaseOpens();
        $wrong = array_merge($a, ['password'=>'wrong-password']);
        $result = request($cookie, '/main_login/form_login_action.php', $wrong);
        check($result['status'] === 303 && stripos($result['headers'], 'Retry-After:') === false && databaseOpens() === $before + 1,
            'password salah dapat langsung dicoba ulang tanpa jeda, percobaan ' . ($i + 1));
    }
    check(file_get_contents($root . '/bound-username') === 'demo', 'username formulir tidak tertimpa kredensial koneksi database');
    check(empty(json_decode(request($cookie, '/fixture.php')['body'], true)['id_user']), 'password salah tidak membuat sesi login');
    $page = request($cookie, '/main_login/form_login.php');
    check(strpos($page['body'], 'Username atau password tidak valid.') !== false
        && strpos($page['body'], 'id="loginButton">Login') !== false && strpos($page['body'], 'value="demo"') !== false,
        'setelah gagal, pesan dan username ditampilkan dengan tombol aktif');
    $success = form($cookie); $oldCookie = $cookie;
    $result = request($cookie, '/main_login/form_login_action.php', $success);
    $session = json_decode(request($cookie, '/fixture.php')['body'], true);
    check(strpos($result['headers'], '../staff/dashboard_staff.php?unit=beranda') !== false && $cookie !== $oldCookie,
        'password benar langsung berhasil setelah salah tanpa CAPTCHA dan merotasi sesi');
    check($session['id_user'] === 17 && $session['role'] === 'Staff' && $session['nip'] === '123456'
        && $session['email'] === 'test@example.invalid' && array_key_exists('foto', $session) && $session['status'] === 'Aktif',
        'identitas dan hak akses Staff dipertahankan');
    check(!isset($session['itrspi_login_csrf'], $session['itrspi_login_error']), 'login berhasil membersihkan token dan pesan formulir');
    check(store()->query('SELECT lease FROM login_attempts')->fetchColumn() === 'old-lock', 'login tidak membaca atau mengubah reservasi pembatasan lama');

    $headCookie = ''; $head = form($headCookie); $head['username'] = 'head';
    $headResult = request($headCookie, '/main_login/form_login_action.php', $head);
    check(strpos($headResult['headers'], '../admin/dashboard_admin.php?unit=beranda') !== false
        && json_decode(request($headCookie, '/fixture.php')['body'], true)['role'] === 'Kepala Ruangan', 'Kepala Ruangan menuju dashboard admin');
    $roleCookie = ''; $role = form($roleCookie); $role['username'] = 'unknown-role';
    request($roleCookie, '/main_login/form_login_action.php', $role);
    check(empty(json_decode(request($roleCookie, '/fixture.php')['body'], true)['id_user']), 'role tidak dikenal ditolak sebelum membuat sesi');
    $spaceCookie = ''; $space = form($spaceCookie);
    $space['username'] = 'spaced'; $space['password'] = ' correct-password ';
    request($spaceCookie, '/main_login/form_login_action.php', $space);
    check(json_decode(request($spaceCookie, '/fixture.php')['body'], true)['username'] === 'spaced', 'spasi dalam password dipertahankan');
    $injectionCookie = ''; $injection = form($injectionCookie); $injection['username'] = "' OR 1=1 -- ";
    request($injectionCookie, '/main_login/form_login_action.php', $injection);
    check(empty(json_decode(request($injectionCookie, '/fixture.php')['body'], true)['id_user'])
        && file_get_contents($root . '/bound-username') === trim($injection['username']), 'payload SQL injection menjadi nilai parameter biasa');

    $db = null;
    rename($root . '/storage/login-security', $root . '/storage/unavailable');
    $noStorageCookie = ''; $withoutStorage = form($noStorageCookie);
    $noStoragePage = request($noStorageCookie, '/main_login/form_login.php');
    $withoutStorage['captcha'] = ['unused']; $withoutStorage['captcha_id'] = ['unused'];
    $result = request($noStorageCookie, '/main_login/form_login_action.php', $withoutStorage);
    check($noStoragePage['status'] === 200 && strpos($noStoragePage['body'], 'id="loginButton">Login') !== false
        && strpos($result['headers'], '../staff/dashboard_staff.php?unit=beranda') !== false,
        'form dan login bekerja tanpa penyimpanan pembatasan dan tanpa memproses field CAPTCHA lama');
    rename($root . '/storage/unavailable', $root . '/storage/login-security');

    // Helper CAPTCHA/pembatasan milik Portal Tiket tetap tersedia dan bekerja.
    // Proses tersendiri menutup handle SQLite sebelum fixture dibersihkan di Windows.
    file_put_contents($root . '/portal-helper.php', <<<'PHP'
<?php
require_once __DIR__ . '/main_login/login_security.php';
$_SESSION = []; $_SERVER['REMOTE_ADDR'] = '192.0.2.123';
$captchaId = itrspi_login_create_captcha('pt_access_captchas');
$code = $_SESSION['pt_access_captchas'][$captchaId]['code'];
$captchaOk = strlen($code) === 5 && itrspi_login_check_captcha($captchaId, strtolower($code), 'pt_access_captchas')
    && !itrspi_login_check_captcha($captchaId, $code, 'pt_access_captchas');
$portalStore = __DIR__ . '/storage/portal-attempts.sqlite';
$attempt = itrspi_login_reserve_attempt($portalStore);
$second = itrspi_login_reserve_attempt($portalStore);
$delayOk = $attempt['wait'] === 0 && $second['wait'] >= 29;
itrspi_login_clear_attempt($attempt['lease'], $portalStore);
echo json_encode([$captchaOk, $delayOk, itrspi_login_wait($portalStore) === 0]);
PHP
    );
    $worker = proc_open([PHP_BINARY, $root . '/portal-helper.php'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $log, 'a']], $workerPipes);
    fclose($workerPipes[0]);
    $portalChecks = json_decode(stream_get_contents($workerPipes[1]), true);
    fclose($workerPipes[1]);
    if (proc_close($worker) !== 0 || !is_array($portalChecks)) throw new RuntimeException('Portal helper fixture gagal');
    check($portalChecks[0], 'helper CAPTCHA portal tetap menerima kode sekali pakai');
    check($portalChecks[1], 'helper jeda portal tetap berlaku pada penyimpanan terpisah');
    check($portalChecks[2], 'helper jeda portal dapat dibersihkan setelah berhasil');
    echo 'Selesai: ' . $checks . ' pemeriksaan lulus. Database asli tidak diakses.' . PHP_EOL;
} catch (Throwable $e) {
    $failed = true;
    fwrite(STDERR, 'FAIL ' . $e->getMessage() . PHP_EOL);
    fwrite(STDERR, file_get_contents($log));
} finally {
    proc_terminate($server);
    proc_close($server);
    gc_collect_cycles();
    removeFixture($root);
}
exit($failed ? 1 : 0);
