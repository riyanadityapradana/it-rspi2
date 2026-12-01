<?php
require_once __DIR__ . '/hasil_helpers.php';

function perbaikan_edit_version(array $repair)
{
    $values = [];
    foreach (['perbaikan_id', 'barang_id', 'penyerahan_id', 'tanggal_lapor', 'status',
        'tanggal_selesai', 'tanggal_service_keluar', 'tindakan_perbaikan',
        'deskripsi_kerusakan', 'teknisi', 'keterangan', 'bukti_struk', 'unit_melapor'] as $key) {
        $values[] = isset($repair[$key]) ? (string) $repair[$key] : null;
    }
    return hash('sha256', serialize($values));
}

function perbaikan_edit_datetime($value, $label, $required = false)
{
    if ($value === '' && !$required) return null;
    if (!is_string($value) || !preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}(:[0-9]{2})?$/D', $value)) {
        throw new DomainException('Isi ' . $label . ' dengan benar.', 422);
    }
    $format = strlen($value) === 16 ? 'Y-m-d\TH:i' : 'Y-m-d\TH:i:s';
    $date = DateTime::createFromFormat('!' . $format, $value);
    if (!$date || $date->format($format) !== $value) throw new DomainException($label . ' tidak valid.', 422);
    return $date->format('Y-m-d H:i:s');
}

function perbaikan_edit_condition($status)
{
    $conditions = ['diajukan'=>'Dalam Perbaikan', 'proses'=>'Dalam Perbaikan',
        'service_keluar'=>'Dalam Perbaikan', 'selesai'=>'Bekas', 'tidak_dapat_diperbaiki'=>'Rusak'];
    if (!isset($conditions[$status])) throw new DomainException('Pilih status perbaikan yang valid.', 422);
    return $conditions[$status];
}

function perbaikan_edit_receipt(array $file, $id)
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) return null;
    if ($error !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
        throw new DomainException('Bukti struk gagal diunggah. Pilih ulang gambar.', 422);
    }
    $extension = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    $types = ['jpg'=>IMAGETYPE_JPEG, 'jpeg'=>IMAGETYPE_JPEG, 'png'=>IMAGETYPE_PNG,
        'gif'=>IMAGETYPE_GIF, 'bmp'=>IMAGETYPE_BMP, 'webp'=>IMAGETYPE_WEBP];
    $image = @getimagesize($file['tmp_name']);
    if (!isset($types[$extension]) || !$image || $image[2] !== $types[$extension] || filesize($file['tmp_name']) > 2 * 1024 * 1024) {
        throw new DomainException('Bukti struk harus berupa gambar JPG, PNG, GIF, BMP, atau WebP maksimal 2 MB.', 422);
    }
    $directory = __DIR__ . '/bukti_struk/';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) throw new RuntimeException('Folder bukti struk belum dapat dibuat.');
    $name = $id . '_' . bin2hex(random_bytes(12)) . '.' . $extension;
    if (!move_uploaded_file($file['tmp_name'], $directory . $name)) throw new RuntimeException('Bukti struk belum dapat disimpan.');
    return $name;
}

// Jalur koreksi eksplisit. Modal Hasil Perbaikan tetap menolak penimpaan hasil final.
function perbaikan_simpan_edit($db, array $session, $method, $id, array $input, array $files = [])
{
    $userId = filter_var($session['id_user'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$userId || ($session['role'] ?? '') !== 'Staff') throw new DomainException('Perbaikan hanya dapat diubah oleh Staff.', 403);
    if ($method !== 'POST') throw new DomainException('Gunakan formulir Edit Perbaikan.', 405);
    if (!is_string($session['perbaikan_edit_csrf'] ?? null) || $session['perbaikan_edit_csrf'] === '' ||
        !is_string($input['csrf_token'] ?? null) || !hash_equals($session['perbaikan_edit_csrf'], $input['csrf_token'])) {
        throw new DomainException('Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.', 403);
    }
    $id = filter_var($id, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>2147483647]]);
    if (!$id || !is_scalar($input['id'] ?? null) || (string) $id !== (string) $input['id']) throw new DomainException('Data perbaikan tidak valid.', 422);
    foreach (['status', 'tindakan_perbaikan', 'deskripsi_kerusakan', 'keterangan', 'original_version'] as $field) {
        if (!is_string($input[$field] ?? null)) throw new DomainException('Isian formulir perbaikan tidak valid.', 422);
    }
    $status = $input['status'];
    perbaikan_edit_condition($status);
    $action = $input['tindakan_perbaikan'];
    if (!in_array($action, ['Service sendiri', 'Service luar', '-'], true)) throw new DomainException('Pilih tindakan perbaikan yang valid.', 422);
    if ($status === 'service_keluar') $action = 'Service luar';
    $description = trim($input['deskripsi_kerusakan']);
    if ($description === '') throw new DomainException('Deskripsi kerusakan wajib diisi.', 422);
    $reportedAt = perbaikan_edit_datetime($input['tanggal_lapor'] ?? null, 'tanggal lapor', true);
    $final = in_array($status, ['selesai', 'tidak_dapat_diperbaiki'], true);
    $finishedAt = $final ? perbaikan_edit_datetime($input['tanggal_selesai'] ?? null, 'tanggal hasil perbaikan', true) : null;
    $forwardedAt = $action === 'Service luar'
        ? perbaikan_edit_datetime($input['tanggal_service_keluar'] ?? '', 'tanggal Service Keluar', $status === 'service_keluar') : null;
    if (($finishedAt !== null && $finishedAt < $reportedAt) || ($forwardedAt !== null && $forwardedAt < $reportedAt)) {
        throw new DomainException('Tanggal hasil dan Service Keluar tidak boleh sebelum tanggal lapor.', 422);
    }
    if ($finishedAt !== null && $forwardedAt !== null && $finishedAt < $forwardedAt) throw new DomainException('Tanggal hasil tidak boleh sebelum tanggal Service Keluar.', 422);
    $user = perbaikan_hasil_row($db, 'SELECT role,status FROM tb_user WHERE id_user=? LIMIT 1', [$userId]);
    if (!$user || $user['role'] !== 'Staff' || strtolower(trim($user['status'])) !== 'aktif') throw new DomainException('Akun Staff tidak aktif atau tidak berwenang.', 403);
    $serviceReady = perbaikan_service_keluar_ready($db);
    if (!$serviceReady && ($status === 'service_keluar' || $forwardedAt !== null)) throw new DomainException('Service Keluar belum aktif. Hubungi administrator.', 409);

    $newReceipt = null;
    if (!mysqli_begin_transaction($db)) throw new RuntimeException('Transaksi perbaikan belum dapat dimulai.');
    try {
        $repair = perbaikan_hasil_row($db, 'SELECT * FROM tb_perbaikan_barang WHERE perbaikan_id=? FOR UPDATE', [$id]);
        if (!$repair) throw new DomainException('Data perbaikan tidak ditemukan.', 404);
        if (!hash_equals(perbaikan_edit_version($repair), $input['original_version'])) throw new DomainException('Data telah diubah sejak formulir dibuka. Muat ulang halaman sebelum mengedit kembali.', 409);
        if (!is_scalar($input['barang_id'] ?? null) || (string) $input['barang_id'] !== (string) $repair['barang_id']) throw new DomainException('Barang pada laporan tidak boleh diganti melalui formulir ini.', 422);
        $item = perbaikan_hasil_row($db, 'SELECT barang_id,lokasi_id FROM tb_barang WHERE barang_id=? FOR UPDATE', [$repair['barang_id']]);
        if (!$item) throw new DomainException('Barang pada laporan tidak ditemukan.', 404);
        $latestBefore = perbaikan_hasil_row($db, 'SELECT perbaikan_id FROM tb_perbaikan_barang WHERE barang_id=? ORDER BY tanggal_lapor DESC,perbaikan_id DESC LIMIT 1 FOR UPDATE', [$repair['barang_id']]);
        if ($action === 'Service luar' && isset($files['bukti_struk'])) $newReceipt = perbaikan_edit_receipt($files['bukti_struk'], $id);
        $params = [$status, $reportedAt, $description, $action, $finishedAt, trim($input['keterangan']), $newReceipt ?? $repair['bukti_struk']];
        $sql = 'UPDATE tb_perbaikan_barang SET status=?,tanggal_lapor=?,deskripsi_kerusakan=?,tindakan_perbaikan=?,tanggal_selesai=?,keterangan=?,bukti_struk=?';
        if ($serviceReady) { $sql .= ',tanggal_service_keluar=?'; $params[] = $forwardedAt; }
        $sql .= ' WHERE perbaikan_id=?'; $params[] = $id;
        perbaikan_hasil_stmt($db, $sql, $params)->close();

        // Koreksi riwayat lama mengikuti laporan terakhir untuk setiap penyerahan.
        if ((int) $repair['penyerahan_id'] > 0) {
            $handoverLatest = perbaikan_hasil_row($db, 'SELECT status FROM tb_perbaikan_barang WHERE barang_id=? AND penyerahan_id=? ORDER BY tanggal_lapor DESC,perbaikan_id DESC LIMIT 1 FOR UPDATE', [$repair['barang_id'], $repair['penyerahan_id']]);
            perbaikan_hasil_stmt($db, 'UPDATE tb_penyerahan SET kondisi=? WHERE penyerahan_id=? AND barang_id=?',
                [perbaikan_edit_condition($handoverLatest['status']), $repair['penyerahan_id'], $repair['barang_id']])->close();
        }
        $latest = perbaikan_hasil_row($db, 'SELECT perbaikan_id,status FROM tb_perbaikan_barang WHERE barang_id=? ORDER BY tanggal_lapor DESC,perbaikan_id DESC LIMIT 1 FOR UPDATE', [$repair['barang_id']]);
        if ((int) $latest['perbaikan_id'] === $id || (int) $latestBefore['perbaikan_id'] === $id) {
            // Koreksi kondisi tidak memindahkan lokasi barang.
            perbaikan_hasil_stmt($db, 'UPDATE tb_barang SET kondisi=? WHERE barang_id=?',
                [perbaikan_edit_condition($latest['status']), $repair['barang_id']])->close();
        }
        if (!mysqli_commit($db)) throw new RuntimeException('Perubahan perbaikan belum dapat disimpan.');
    } catch (Throwable $e) {
        mysqli_rollback($db);
        if ($newReceipt !== null) @unlink(__DIR__ . '/bukti_struk/' . $newReceipt);
        throw $e;
    }
    if ($newReceipt !== null && !empty($repair['bukti_struk']) && basename($repair['bukti_struk']) === $repair['bukti_struk']) {
        @unlink(__DIR__ . '/bukti_struk/' . $repair['bukti_struk']);
    }
    return $status;
}
