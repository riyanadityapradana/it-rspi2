<?php
require_once __DIR__ . '/edit_helpers.php';
$escapeEdit = static function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); };
if (empty($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'Staff') {
    http_response_code(403);
    echo '<div class="alert alert-danger">Form Edit Perbaikan hanya dapat digunakan oleh Staff.</div>';
    return;
}
$editId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>2147483647]]);
$r = $editId ? perbaikan_hasil_row($config, 'SELECT * FROM tb_perbaikan_barang WHERE perbaikan_id=?', [$editId]) : null;
if (!$r) {
    http_response_code(404);
    echo '<div class="alert alert-danger">Data perbaikan tidak ditemukan.</div>';
    return;
}
if (empty($_SESSION['perbaikan_edit_csrf'])) $_SESSION['perbaikan_edit_csrf'] = bin2hex(random_bytes(32));
$editError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        perbaikan_simpan_edit($config, $_SESSION, 'POST', $editId, $_POST, $_FILES);
        header('Location: dashboard_staff.php?unit=perbaikan&msg=' . rawurlencode('Data perbaikan dan kondisi barang terkait berhasil diperbarui.'), true, 303);
        exit;
    } catch (DomainException $e) {
        http_response_code($e->getCode() >= 400 && $e->getCode() <= 499 ? $e->getCode() : 422);
        $editError = $e->getMessage();
    } catch (Throwable $e) {
        http_response_code(500);
        error_log('Edit perbaikan gagal: ' . $e->getMessage());
        $editError = 'Perubahan gagal disimpan. Seluruh perubahan database dibatalkan. Silakan coba kembali.';
    }
}
$currentBarang = perbaikan_hasil_row($config, 'SELECT nama_barang FROM tb_barang WHERE barang_id=?', [$r['barang_id']]);
$currentUnit = !empty($r['unit_melapor']) ? perbaikan_hasil_row($config, 'SELECT nama_lokasi FROM tb_lokasi WHERE lokasi_id=?', [$r['unit_melapor']]) : null;
$latestRepair = perbaikan_hasil_row($config, 'SELECT perbaikan_id FROM tb_perbaikan_barang WHERE barang_id=? ORDER BY tanggal_lapor DESC,perbaikan_id DESC LIMIT 1', [$r['barang_id']]);
$serviceReady = perbaikan_service_keluar_ready($config);
$formEdit = $r;
foreach (['tanggal_lapor', 'tanggal_selesai', 'tanggal_service_keluar', 'status', 'tindakan_perbaikan', 'deskripsi_kerusakan', 'keterangan'] as $field) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_string($_POST[$field] ?? null)) $formEdit[$field] = $_POST[$field];
}
$versionEdit = $_SERVER['REQUEST_METHOD'] === 'POST' && is_string($_POST['original_version'] ?? null) ? $_POST['original_version'] : perbaikan_edit_version($r);
$statusOptionsEdit = ['diajukan', 'proses', 'service_keluar', 'selesai', 'tidak_dapat_diperbaiki'];
?>
<section class="content-header">
  <div class="container-fluid"><h1 class="h4">Edit Perbaikan Barang</h1></div>
</section>
<section class="content">
  <div class="container-fluid">
    <?php if ($editError !== null): ?>
      <div class="alert alert-danger" role="alert"><?= $escapeEdit($editError) ?>
        <a class="text-white ml-2" href="dashboard_staff.php?unit=update_perbaikan&amp;id=<?= (int) $editId ?>"><u>Muat ulang formulir</u></a>
      </div>
    <?php endif; ?>
    <div class="card card-outline card-primary">
      <div class="card-header"><h3 class="card-title">Koreksi Data dan Status Perbaikan</h3></div>
      <form method="post" enctype="multipart/form-data" id="form-edit-perbaikan">
        <input type="hidden" name="id" value="<?= (int) $editId ?>">
        <input type="hidden" name="barang_id" value="<?= (int) $r['barang_id'] ?>">
        <input type="hidden" name="csrf_token" value="<?= $escapeEdit($_SESSION['perbaikan_edit_csrf']) ?>">
        <input type="hidden" name="original_version" value="<?= $escapeEdit($versionEdit) ?>">
        <div class="card-body">
          <div class="row">
            <div class="form-group col-md-8">
              <label for="nama_barang">Nama Barang</label>
              <input type="text" class="form-control" id="nama_barang" readonly value="<?= $escapeEdit($currentBarang['nama_barang'] ?? '-') ?>">
            </div>
            <div class="form-group col-md-4">
              <label for="unit_melapor_display">Unit Melapor</label>
              <input type="text" class="form-control" id="unit_melapor_display" readonly value="<?= $escapeEdit($currentUnit['nama_lokasi'] ?? '-') ?>">
            </div>
          </div>
          <div class="rounded border p-3 mb-3 bg-light">
            <div class="row">
              <div class="form-group col-md-6 mb-md-0">
                <label for="status_perbaikan">Status Perbaikan <span class="text-danger">*</span></label>
                <select class="form-control" name="status" id="status_perbaikan" required aria-describedby="status-perbaikan-help">
                  <?php foreach ($statusOptionsEdit as $option): ?>
                    <option value="<?= $option ?>" <?= ($formEdit['status'] ?? '') === $option ? 'selected' : '' ?> <?= $option === 'service_keluar' && !$serviceReady ? 'disabled' : '' ?>><?= $escapeEdit(perbaikan_status_label($option)) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6 d-flex align-items-center">
                <div id="status-perbaikan-help" class="small text-muted" aria-live="polite"></div>
              </div>
            </div>
            <?php if ((int) $latestRepair['perbaikan_id'] !== (int) $editId): ?>
              <p class="small text-muted mt-2 mb-0">Ini laporan lama. Kondisi Data Barang tetap mengikuti laporan perbaikan terbaru.</p>
            <?php endif; ?>
          </div>
          <div class="row">
            <div class="form-group col-md-6">
              <label for="tanggal_lapor">Tanggal Lapor <span class="text-danger">*</span></label>
              <input type="datetime-local" step="1" class="form-control" id="tanggal_lapor" name="tanggal_lapor" value="<?= $escapeEdit(str_replace(' ', 'T', $formEdit['tanggal_lapor'] ?? '')) ?>" required>
            </div>
            <div class="form-group col-md-6">
              <label for="tindakan_perbaikan">Tindakan Perbaikan <span class="text-danger">*</span></label>
              <select class="form-control" name="tindakan_perbaikan" id="tindakan_perbaikan" required>
                <?php foreach (['-'=>'Belum ditentukan', 'Service sendiri'=>'Service sendiri', 'Service luar'=>'Service luar'] as $value=>$label): ?>
                  <option value="<?= $escapeEdit($value) ?>" <?= ($formEdit['tindakan_perbaikan'] ?? '-') === $value ? 'selected' : '' ?>><?= $escapeEdit($label) ?></option>
                <?php endforeach; ?>
              </select>
              <small class="text-muted">Service Keluar memakai Service luar. Jika diubah ke Service sendiri, tanggal Service Keluar dihapus saat disimpan.</small>
            </div>
          </div>
          <div class="form-group">
            <label for="deskripsi_kerusakan">Deskripsi Kerusakan <span class="text-danger">*</span></label>
            <textarea class="form-control" rows="3" id="deskripsi_kerusakan" name="deskripsi_kerusakan" required><?= $escapeEdit($formEdit['deskripsi_kerusakan']) ?></textarea>
          </div>
          <div class="row">
            <div class="form-group col-md-6" id="field_service_keluar">
              <label for="tanggal_service_keluar">Tanggal dan Jam Service Keluar</label>
              <input type="datetime-local" step="1" class="form-control" id="tanggal_service_keluar" name="tanggal_service_keluar" value="<?= $escapeEdit(str_replace(' ', 'T', $formEdit['tanggal_service_keluar'] ?? '')) ?>">
              <small class="text-muted">Wajib untuk status Service Keluar. Boleh kosong jika belum ada pengiriman.</small>
            </div>
            <div class="form-group col-md-6" id="field_selesai">
              <label for="tanggal_selesai">Tanggal dan Jam Hasil Perbaikan</label>
              <input type="datetime-local" step="1" class="form-control" id="tanggal_selesai" name="tanggal_selesai" value="<?= $escapeEdit(str_replace(' ', 'T', $formEdit['tanggal_selesai'] ?? '')) ?>">
              <small class="text-muted">Wajib untuk Selesai atau Tidak Dapat Diperbaiki.</small>
            </div>
          </div>
          <div class="form-group" id="field_teknisi">
            <label for="teknisi">Nama Teknisi</label>
            <input type="text" class="form-control" id="teknisi" readonly value="<?= $escapeEdit($r['teknisi'] ?? '') ?>">
          </div>
          <div class="form-group" id="field_bukti_struk">
            <label for="bukti_struk">Bukti Struk / Kuitansi</label>
            <input type="file" class="form-control-file" id="bukti_struk" name="bukti_struk" accept="image/jpeg,image/png,image/gif,image/bmp,image/webp">
            <small class="text-muted">Gambar maksimal 2 MB. Kosongkan untuk mempertahankan bukti sebelumnya.</small>
            <?php if (!empty($r['bukti_struk'])): ?>
              <div class="mt-2"><img src="unit/perbaikan/bukti_struk/<?= $escapeEdit(rawurlencode(basename($r['bukti_struk']))) ?>" alt="Bukti struk saat ini" class="img-thumbnail" style="max-width:200px;max-height:200px;"></div>
            <?php endif; ?>
          </div>
          <div class="form-group mb-0">
            <label for="keterangan">Keterangan</label>
            <textarea class="form-control" rows="2" id="keterangan" name="keterangan"><?= $escapeEdit($formEdit['keterangan'] ?? '') ?></textarea>
          </div>
        </div>
        <div class="card-footer">
          <div class="d-flex flex-wrap justify-content-between" style="gap:8px;">
            <a class="btn btn-secondary" href="dashboard_staff.php?unit=perbaikan">Kembali</a>
            <button class="btn btn-success" type="submit"><i class="fas fa-save mr-1"></i> Simpan Perubahan</button>
          </div>
        </div>
      </form>
    </div>
  </div>
</section>
<script>
(function () {
  const form = document.getElementById('form-edit-perbaikan');
  const status = document.getElementById('status_perbaikan');
  const action = document.getElementById('tindakan_perbaikan');
  const reported = document.getElementById('tanggal_lapor');
  const finished = document.getElementById('tanggal_selesai');
  const forwarded = document.getElementById('tanggal_service_keluar');
  const originalStatus = <?= json_encode((string) $r['status'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const serviceReady = <?= $serviceReady ? 'true' : 'false' ?>;
  const conditions = {diajukan:'Dalam Perbaikan',proses:'Dalam Perbaikan',service_keluar:'Dalam Perbaikan',selesai:'Bekas',tidak_dapat_diperbaiki:'Rusak'};
  function updateFields() {
    if (status.value === 'service_keluar') action.value = 'Service luar';
    Array.from(action.options).forEach(option => { option.disabled = status.value === 'service_keluar' && option.value !== 'Service luar'; });
    const external = action.value === 'Service luar';
    const final = ['selesai', 'tidak_dapat_diperbaiki'].includes(status.value);
    document.getElementById('field_selesai').hidden = !final;
    finished.disabled = !final;
    finished.required = final;
    document.getElementById('field_service_keluar').hidden = !external || !serviceReady;
    forwarded.disabled = !external || !serviceReady;
    forwarded.required = status.value === 'service_keluar';
    document.getElementById('field_bukti_struk').hidden = !external;
    document.getElementById('bukti_struk').disabled = !external;
    document.getElementById('field_teknisi').hidden = !document.getElementById('teknisi').value && external;
    forwarded.min = reported.value;
    forwarded.setCustomValidity(!forwarded.disabled && forwarded.value && forwarded.value < reported.value ? 'Tanggal Service Keluar tidak boleh sebelum tanggal lapor.' : '');
    let minimum = reported.value;
    if (external && forwarded.value > minimum) minimum = forwarded.value;
    finished.min = minimum;
    finished.setCustomValidity(final && finished.value && finished.value < minimum ? 'Tanggal hasil tidak boleh sebelum tanggal lapor atau Service Keluar.' : '');
    document.getElementById('status-perbaikan-help').textContent = 'Kondisi barang: ' + conditions[status.value] + '. ' + (final ? 'Tanggal hasil perbaikan wajib diisi.' : 'Tanggal selesai dikosongkan saat disimpan.');
  }
  [status, action, reported, finished, forwarded].forEach(input => input.addEventListener('change', updateFields));
  [reported, finished, forwarded].forEach(input => input.addEventListener('input', updateFields));
  form.addEventListener('submit', function (event) {
    updateFields();
    if (!form.reportValidity()) { event.preventDefault(); return; }
    if (status.value !== originalStatus && !window.confirm('Simpan koreksi status menjadi ' + status.options[status.selectedIndex].text + '? Kondisi barang dan penyerahan terkait akan disesuaikan dengan laporan terbaru.')) event.preventDefault();
  });
  updateFields();
})();
</script>
