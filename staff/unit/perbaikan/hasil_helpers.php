<?php
require_once __DIR__ . '/../barang/barang_helpers.php';
require_once __DIR__ . '/status_helpers.php';

function perbaikan_hasil_stmt($db, $sql, array $params)
{
    $stmt = $db->prepare($sql);
    if (!$stmt) throw new RuntimeException('Query hasil perbaikan belum dapat disiapkan.');
    if ($params) $stmt->bind_param(str_repeat('s', count($params)), ...$params);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Query hasil perbaikan belum dapat dijalankan.');
    }
    return $stmt;
}

function perbaikan_hasil_row($db, $sql, array $params)
{
    $stmt = perbaikan_hasil_stmt($db, $sql, $params);
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $result->free(); $stmt->close();
    return $row;
}

function perbaikan_simpan_hasil($db, array $session, $method, array $input)
{
    $userId = filter_var($session['id_user'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$userId || ($session['role'] ?? '') !== 'Staff') throw new DomainException('Hasil perbaikan hanya dapat disimpan oleh Staff.', 403);
    if ($method !== 'POST') throw new DomainException('Gunakan formulir hasil perbaikan.', 405);
    if (!is_string($session['perbaikan_hasil_csrf'] ?? null) || $session['perbaikan_hasil_csrf'] === '' ||
        !is_string($input['csrf_token'] ?? null) || !hash_equals($session['perbaikan_hasil_csrf'], $input['csrf_token'])) {
        throw new DomainException('Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.', 403);
    }
    $id = filter_var($input['perbaikan_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    $status = $input['hasil_perbaikan'] ?? null;
    if (!$id || !is_string($status) || !in_array($status, ['selesai', 'tidak_dapat_diperbaiki', 'service_keluar'], true)) {
        throw new DomainException('Pilih hasil perbaikan yang valid.', 422);
    }
    $date = $input['tanggal_selesai'] ?? null; $time = $input['jam_selesai'] ?? null;
    if (!is_string($date) || !is_string($time) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date) || !preg_match('/^[0-9]{2}:[0-9]{2}$/D', $time)) {
        throw new DomainException('Isi tanggal dan jam hasil perbaikan dengan benar.', 422);
    }
    $finished = DateTime::createFromFormat('!Y-m-d H:i', $date . ' ' . $time);
    if (!$finished || $finished->format('Y-m-d H:i') !== $date . ' ' . $time) throw new DomainException('Tanggal atau jam hasil perbaikan tidak valid.', 422);
    $finishedAt = $finished->format('Y-m-d H:i:s');
    $condition = ['tidak_dapat_diperbaiki'=>'Rusak', 'selesai'=>'Bekas', 'service_keluar'=>'Dalam Perbaikan'][$status];
    $user = perbaikan_hasil_row($db, 'SELECT role,status FROM tb_user WHERE id_user=? LIMIT 1', [$userId]);
    if (!$user || $user['role'] !== 'Staff' || strtolower(trim($user['status'])) !== 'aktif') throw new DomainException('Akun Staff tidak aktif atau tidak berwenang.', 403);
    $serviceReady = perbaikan_service_keluar_ready($db);
    if ($status === 'service_keluar' && !$serviceReady) throw new DomainException('Pilihan Service Keluar belum aktif. Hubungi administrator untuk mengaktifkannya.', 409);

    if (!mysqli_begin_transaction($db)) throw new RuntimeException('Transaksi hasil perbaikan belum dapat dimulai.');
    try {
        $repair = perbaikan_hasil_row($db, 'SELECT perbaikan_id,barang_id,penyerahan_id,status,tanggal_lapor,tanggal_selesai,' . perbaikan_service_date_sql($db, '') . ' AS tanggal_service_keluar FROM tb_perbaikan_barang WHERE perbaikan_id=? FOR UPDATE', [$id]);
        if (!$repair) throw new DomainException('Data perbaikan tidak ditemukan.', 404);
        $item = perbaikan_hasil_row($db, 'SELECT barang_id FROM tb_barang WHERE barang_id=? FOR UPDATE', [$repair['barang_id']]);
        if (!$item) throw new DomainException('Barang pada laporan perbaikan tidak ditemukan.', 404);
        $latest = perbaikan_hasil_row($db, 'SELECT perbaikan_id FROM tb_perbaikan_barang WHERE barang_id=? ORDER BY tanggal_lapor DESC,perbaikan_id DESC LIMIT 1 FOR UPDATE', [$repair['barang_id']]);
        if ((int) $latest['perbaikan_id'] !== (int) $id) throw new DomainException('Ada laporan perbaikan yang lebih baru untuk barang ini. Gunakan laporan terakhir.', 409);
        if (in_array($repair['status'], ['selesai', 'tidak_dapat_diperbaiki'], true) && !empty($repair['tanggal_selesai'])) {
            if ($repair['status'] !== $status || $repair['tanggal_selesai'] !== $finishedAt) throw new DomainException('Hasil perbaikan sudah ditetapkan. Muat ulang halaman untuk melihat hasilnya.', 409);
            if (!mysqli_commit($db)) throw new RuntimeException('Hasil perbaikan belum dapat diverifikasi.');
            return $status;
        }
        if (!empty($repair['tanggal_lapor']) && substr($repair['tanggal_lapor'], 0, 16) > $finished->format('Y-m-d H:i')) {
            throw new DomainException('Tanggal hasil tidak boleh sebelum tanggal laporan perbaikan.', 422);
        }
        if (!empty($repair['tanggal_service_keluar']) && $finishedAt < $repair['tanggal_service_keluar']) {
            throw new DomainException('Tanggal hasil tidak boleh sebelum waktu Service Keluar.', 422);
        }
        if ($status === 'service_keluar') {
            if ($repair['status'] === 'service_keluar' && !empty($repair['tanggal_service_keluar'])) {
                if ($repair['tanggal_service_keluar'] !== $finishedAt) throw new DomainException('Service Keluar sudah dicatat. Muat ulang halaman untuk melanjutkan hasil servis.', 409);
                if (!mysqli_commit($db)) throw new RuntimeException('Service Keluar belum dapat diverifikasi.');
                return $status;
            }
            $stmt = perbaikan_hasil_stmt($db, "UPDATE tb_perbaikan_barang SET status=?,tindakan_perbaikan='Service luar',tanggal_service_keluar=?,tanggal_selesai=NULL WHERE perbaikan_id=?", [$status, $finishedAt, $id]);
        } else {
            $stmt = perbaikan_hasil_stmt($db, 'UPDATE tb_perbaikan_barang SET status=?,tanggal_selesai=? WHERE perbaikan_id=?', [$status, $finishedAt, $id]);
        }
        $stmt->close();
        if ((int) $repair['penyerahan_id'] > 0) {
            $stmt = perbaikan_hasil_stmt($db, 'UPDATE tb_penyerahan SET kondisi=? WHERE penyerahan_id=? AND barang_id=?', [$condition, $repair['penyerahan_id'], $repair['barang_id']]);
            $stmt->close();
        }
        if (!barang_sync_snapshot($db, $repair['barang_id'], ['kondisi' => $condition])) throw new RuntimeException('Kondisi barang belum dapat diperbarui.');
        if (!mysqli_commit($db)) throw new RuntimeException('Hasil perbaikan belum dapat disimpan.');
        return $status;
    } catch (Throwable $e) {
        mysqli_rollback($db);
        throw $e;
    }
}
