<?php
require_once("../config/koneksi.php");
require_once(__DIR__ . "/barang_helpers.php");
if (!isset($_GET['id'])) {
  header('Location: dashboard_staff.php?unit=barang&err=Barang tidak ditemukan!');
  exit;
}
$barang_id = $_GET['id'];
// Ambil data barang
$q = mysqli_query($config, "SELECT * FROM tb_barang WHERE barang_id='".mysqli_real_escape_string($config, $barang_id)."'");
$data = mysqli_fetch_assoc($q);
if (!$data) {
  header('Location: dashboard_staff.php?unit=barang&err=Barang tidak ditemukan!');
  exit;
}
// Ambil data penyerahan
$penyerahan_list = [];
$penyerahan_q = mysqli_query($config, "SELECT p.*, l.nama_lokasi FROM tb_penyerahan p LEFT JOIN tb_lokasi l ON p.lokasi_id = l.lokasi_id WHERE p.barang_id='$barang_id' ORDER BY p.penyerahan_id ASC");
while ($row = mysqli_fetch_assoc($penyerahan_q)) {
  $penyerahan_list[] = $row;
}
$unit_index = isset($_GET['next_unit']) ? intval($_GET['next_unit']) : 0;
$all_delivered = count($penyerahan_list) >= $data['jumlah'];
$jenis_list = barang_get_jenis_options();
$kondisi_list = barang_get_kondisi_options();
// Pilihan lokasi
$lokasi_q = mysqli_query($config, "SELECT lokasi_id, nama_lokasi FROM tb_lokasi ORDER BY nama_lokasi ASC");
$lokasi_list = [];
while ($row = mysqli_fetch_assoc($lokasi_q)) {
  $lokasi_list[] = $row;
}
// Proses update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (isset($_POST['penyerahan_id'])) {
    mysqli_begin_transaction($config);
    $hasError = false;
    for ($i = 0; $i < count($_POST['penyerahan_id']); $i++) {
      $penyerahan_id = intval($_POST['penyerahan_id'][$i]);
      $lokasi_id = intval($_POST['lokasi_id'][$i]);
      $kondisi = barang_normalize_kondisi($_POST['kondisi'][$i], trim($_POST['kondisi'][$i]));
      $keterangan = trim($_POST['keterangan_unit'][$i]);
      $ok = mysqli_query($config, "UPDATE tb_penyerahan SET lokasi_id='$lokasi_id', kondisi='$kondisi', keterangan='$keterangan' WHERE penyerahan_id='$penyerahan_id'");
      if (!$ok) {
        $hasError = true;
        break;
      }
    }
    if (!$hasError) {
      $hasError = !barang_sync_snapshot($config, $barang_id);
    }
    if ($hasError) {
      mysqli_rollback($config);
      header('Location: dashboard_staff.php?unit=barang&err=Gagal update penyerahan: ' . mysqli_error($config));
      exit;
    }
    mysqli_commit($config);
    header('Location: dashboard_staff.php?unit=barang&msg=Penyerahan berhasil diupdate!');
    exit;
  } elseif (isset($_POST['nama_barang'])) {
    // Update barang
    $kode_inventaris = trim($_POST['kode_inventaris']);
    $nama_barang   = trim($_POST['nama_barang']);
    $jenis_barang  = barang_normalize_jenis($_POST['jenis_barang'] ?? '', '');
    $nomor_seri    = trim($_POST['nomor_seri']);
    $ip_address    = trim($_POST['ip_address']);
    $spesifikasi   = trim($_POST['spesifikasi']);
    $kondisi       = barang_normalize_kondisi($_POST['kondisi'] ?? '', '');
    $tanggal_terima= trim($_POST['tanggal_terima']);
    if ($jenis_barang === '') {
      header('Location: dashboard_staff.php?unit=barang&err=Jenis barang tidak valid!');
      exit;
    }
    if ($kondisi === '') {
      header('Location: dashboard_staff.php?unit=barang&err=Kondisi barang tidak valid!');
      exit;
    }
    $kode_inventaris_safe = mysqli_real_escape_string($config, $kode_inventaris);
    $barang_id_int = intval($barang_id);
    if (!barang_is_data_lama($kode_inventaris)) {
      $cek_kode = mysqli_query($config, "SELECT 1 FROM tb_barang WHERE kode_inventaris='{$kode_inventaris_safe}' AND barang_id <> '{$barang_id_int}' LIMIT 1");
      if ($cek_kode && mysqli_num_rows($cek_kode) > 0) {
        header('Location: dashboard_staff.php?unit=barang&err=Kode inventaris sudah digunakan!');
        exit;
      }
    }
    // Proses upload foto
    $foto_nama = $data['foto'];
    if (isset($_FILES['foto']) && $_FILES['foto']['error'] == UPLOAD_ERR_OK) {
      $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
      $allowed = ['jpg','jpeg','png','gif','webp'];
      if (in_array($ext, $allowed)) {
        // Hapus foto lama jika ada
        if (!empty($data['foto']) && file_exists(__DIR__ . '/foto-barang/' . $data['foto'])) {
          unlink(__DIR__ . '/foto-barang/' . $data['foto']);
        }
        $foto_nama = uniqid('barang_') . '.' . $ext;
        $tujuan = __DIR__ . '/foto-barang/' . $foto_nama;
        move_uploaded_file($_FILES['foto']['tmp_name'], $tujuan);
      }
    }
    $nama_barang_safe = mysqli_real_escape_string($config, $nama_barang);
    $nomor_seri_safe = mysqli_real_escape_string($config, $nomor_seri);
    $ip_address_safe = mysqli_real_escape_string($config, $ip_address);
    $spesifikasi_safe = mysqli_real_escape_string($config, $spesifikasi);
    $tanggal_terima_safe = mysqli_real_escape_string($config, $tanggal_terima);
    $jenis_barang_safe = mysqli_real_escape_string($config, $jenis_barang);
    $kondisi_safe = mysqli_real_escape_string($config, $kondisi);
    $foto_nama_safe = mysqli_real_escape_string($config, $foto_nama);
    $q = mysqli_query($config, "UPDATE tb_barang SET kode_inventaris='$kode_inventaris_safe', nama_barang='$nama_barang_safe', jenis_barang='$jenis_barang_safe', nomor_seri='$nomor_seri_safe' , kondisi='$kondisi_safe', ip_address='$ip_address_safe', spesifikasi='$spesifikasi_safe', tanggal_terima='$tanggal_terima_safe', foto=" . ($foto_nama ? "'$foto_nama_safe'" : "''") . " WHERE barang_id='$barang_id_int'");
    if ($q) {
      header('Location: dashboard_staff.php?unit=barang&msg=Barang berhasil diupdate!');
      exit;
    } else {
      header('Location: dashboard_staff.php?unit=barang&err=Gagal update barang: ' . mysqli_error($config));
      exit;
    }
  } else {
    // Insert new penyerahan for current unit
    $lokasi_id = intval($_POST['lokasi_id'][0]);
    $kondisi = barang_normalize_kondisi($_POST['kondisi'][0], trim($_POST['kondisi'][0]));
    $keterangan = trim($_POST['keterangan_unit'][0]);
    $current_unit = intval($_POST['unit_index']) + 1;
    mysqli_begin_transaction($config);
    $query = mysqli_query($config, "INSERT INTO tb_penyerahan (barang_id, lokasi_id, kondisi, keterangan) VALUES ('$barang_id', '$lokasi_id', '$kondisi', '$keterangan')");
    if ($query && barang_sync_snapshot($config, $barang_id, ['lokasi_id' => $lokasi_id, 'kondisi' => $kondisi])) {
      mysqli_commit($config);
      $next_unit = $current_unit;
      if ($next_unit < $data['jumlah']) {
        header('Location: dashboard_staff.php?unit=barang&msg=Unit ' . $current_unit . ' berhasil diserahkan, lanjut unit ' . ($next_unit + 1) . '&continue_barang_id=' . $barang_id . '&next_unit=' . $next_unit);
        exit;
      } else {
        header('Location: dashboard_staff.php?unit=barang&msg=Semua unit berhasil diserahkan!');
        exit;
      }
    } else {
      mysqli_rollback($config);
      header('Location: dashboard_staff.php?unit=barang&err=Gagal menyerahkan unit ' . $current_unit . ': ' . mysqli_error($config));
      exit;
    }
  }
}
?>
<div class="content-header">
  <div class="container-fluid">
    <div class="row mb-2">
      <div class="col-sm-6">
        <h1 class="m-0">Edit Penyerahan Barang</h1>
      </div>
    </div>
  </div>
</div>
<div class="content">
  <div class="container-fluid">
    <div class="card">
      <div class="card-body">
        <ul class="nav nav-tabs" id="myTab" role="tablist">
          <li class="nav-item">
            <a class="nav-link active" id="penyerahan-tab" data-toggle="tab" href="#penyerahan" role="tab" aria-controls="penyerahan" aria-selected="true">Edit Penyerahan</a>
          </li>
          <li class="nav-item">
            <a class="nav-link" id="barang-tab" data-toggle="tab" href="#barang" role="tab" aria-controls="barang" aria-selected="false">Edit Info Barang</a>
          </li>
        </ul>
        <div class="tab-content" id="myTabContent">
          <div class="tab-pane fade show active" id="penyerahan" role="tabpanel" aria-labelledby="penyerahan-tab">
            <form method="post" enctype="multipart/form-data">
              <input type="hidden" name="barang_id" value="<?= $barang_id ?>">
              <input type="hidden" name="unit_index" value="<?= $unit_index ?>">
              <h4>Edit Penyerahan Barang</h4>
          <?php if ($all_delivered): ?>
            <?php foreach ($penyerahan_list as $index => $p): ?>
              <div class="card mb-3">
                <div class="card-header">
                  <h5 class="card-title">Unit <?= $index + 1 ?> - Saat Ini: <?= htmlspecialchars($p['nama_lokasi']) ?> (<?= htmlspecialchars($p['kondisi']) ?>)</h5>
                </div>
                <div class="card-body">
                  <div class="row">
                    <div class="col-md-6">
                      <div class="form-group">
                        <label>Lokasi Baru:</label>
                        <select name="lokasi_id[]" class="form-control select2" required>
                          <option value="">-- Pilih Lokasi --</option>
                          <?php foreach ($lokasi_list as $lokasi): ?>
                            <option value="<?= $lokasi['lokasi_id'] ?>" <?= $p['lokasi_id']==$lokasi['lokasi_id']?'selected':'' ?>><?= htmlspecialchars($lokasi['nama_lokasi']) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div class="form-group">
                        <label>Kondisi:</label>
                        <select name="kondisi[]" class="form-control" required>
                          <option value="baru" <?= strtolower($p['kondisi'])=='baru'?'selected':'' ?>>Baru</option>
                          <option value="bekas" <?= strtolower($p['kondisi'])=='bekas'?'selected':'' ?>>Bekas</option>
                          <option value="rusak" <?= strtolower($p['kondisi'])=='rusak'?'selected':'' ?>>Rusak</option>
                          <option value="dalam perbaikan" <?= strtolower($p['kondisi'])=='dalam perbaikan'?'selected':'' ?>>Dalam Perbaikan</option>
                        </select>
                      </div>
                    </div>
                    <div class="col-md-6">
                      <div class="form-group">
                        <label>Keterangan:</label>
                        <textarea name="keterangan_unit[]" class="form-control" rows="4"><?= htmlspecialchars($p['keterangan']) ?></textarea>
                      </div>
                    </div>
                  </div>
                  <input type="hidden" name="penyerahan_id[]" value="<?= $p['penyerahan_id'] ?>">
                </div>
              </div>
            <?php endforeach; ?>
             <button type="submit" class="btn btn-primary">Update Penyerahan</button>
             <a href="dashboard_staff.php?unit=barang" class="btn btn-secondary">Kembali</a>
          <?php else: ?>
            <div class="card mb-3">
              <div class="card-header">
                <h5 class="card-title">Unit <?= $unit_index + 1 ?> - Belum Diserahkan</h5>
              </div>
              <div class="card-body">
                <div class="row">
                  <div class="col-md-6">
                    <div class="form-group">
                      <label>Lokasi:</label>
                      <select name="lokasi_id[]" class="form-control select2" required>
                        <option value="">-- Pilih Lokasi --</option>
                        <?php foreach ($lokasi_list as $lokasi): ?>
                          <option value="<?= $lokasi['lokasi_id'] ?>"><?= htmlspecialchars($lokasi['nama_lokasi']) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="form-group">
                      <label>Kondisi:</label>
                      <select name="kondisi[]" class="form-control" required>
                        <option value="baru">Baru</option>
                        <option value="bekas">Bekas</option>
                        <option value="rusak">Rusak</option>
                        <option value="dalam perbaikan">Dalam Perbaikan</option>
                      </select>
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="form-group">
                      <label>Keterangan:</label>
                      <textarea name="keterangan_unit[]" class="form-control" rows="4"></textarea>
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <button type="submit" class="btn btn-primary">Serahkan Unit <?= $unit_index + 1 ?></button>
            <?php endif; ?>
            </form>
          </div>
          <div class="tab-pane fade" id="barang" role="tabpanel" aria-labelledby="barang-tab">
            <form method="post" enctype="multipart/form-data">
              <h4>Edit Info Barang</h4>
              <div class="row">
                <div class="col-md-6">
                  <div class="form-group">
                    <label>Kode Inventaris</label>
                    <input type="text" name="kode_inventaris" class="form-control" value="<?= htmlspecialchars($data['kode_inventaris']) ?>" required maxlength="50">
                    <small class="form-text text-muted">Data Lama atau (Data Lama) boleh digunakan pada beberapa barang jika kode lama belum diketahui.</small>
                  </div>
                  <div class="form-group">
                    <label>Nama Barang</label>
                    <input type="text" name="nama_barang" class="form-control" value="<?= htmlspecialchars($data['nama_barang']) ?>" required maxlength="150">
                  </div>
                  <div class="form-group">
                    <label>Jenis Barang</label>
                    <select name="jenis_barang" class="form-control select2" required>
                      <option value="">-- Pilih Jenis --</option>
                      <?php foreach ($jenis_list as $jenis): ?>
                        <option value="<?= htmlspecialchars($jenis) ?>" <?= $data['jenis_barang'] == $jenis ? 'selected' : '' ?>><?= htmlspecialchars($jenis) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="form-group">
                    <label>Kondisi Barang</label>
                    <select name="kondisi" class="form-control select2" required>
                      <option value="">-- Pilih Kondisi --</option>
                      <?php foreach ($kondisi_list as $kond): ?>
                        <option value="<?= htmlspecialchars($kond) ?>" <?= strtolower($data['kondisi']) == strtolower($kond) ? 'selected' : '' ?>><?= htmlspecialchars($kond) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="form-group">
                    <label>Nomor Seri</label>
                    <input type="text" name="nomor_seri" class="form-control" value="<?= htmlspecialchars($data['nomor_seri']) ?>" maxlength="150">
                    <small class="form-text text-muted">Isi Data Lama atau (Data Lama) jika nomor seri barang lama tidak diketahui.</small>
                  </div>
                  <div class="form-group">
                    <label>IP Address</label>
                    <input type="text" name="ip_address" class="form-control" value="<?= htmlspecialchars($data['ip_address']) ?>" maxlength="50">
                  </div>
                </div>
                <div class="col-md-6">
                  <div class="form-group">
                    <label>Jumlah</label>
                    <input type="number" name="jumlah" class="form-control" value="<?= htmlspecialchars($data['jumlah']) ?>" readonly>
                  </div>
                  <div class="form-group">
                    <label>Spesifikasi</label>
                    <textarea name="spesifikasi" class="form-control" rows="2"><?= htmlspecialchars($data['spesifikasi']) ?></textarea>
                  </div>
                  <div class="form-group">
                    <label>Tanggal Terima</label>
                    <input type="date" name="tanggal_terima" class="form-control" value="<?= htmlspecialchars($data['tanggal_terima']) ?>" required>
                  </div>
                  <div class="form-group">
                    <label>Foto Barang</label>
                    <input type="file" name="foto" class="form-control" accept="image/*">
                    <?php if (!empty($data['foto'])): ?>
                      <br><img src="/it-rspi/staff/unit/barang/foto-barang/<?= htmlspecialchars($data['foto']) ?>" alt="Foto Barang" style="max-width:120px;max-height:120px;">
                    <?php else: ?>
                      <br><span style="color: #888; font-style: italic;">Belum ada foto barang</span>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
              <button type="submit" class="btn btn-primary">Update Barang</button>
              <a href="dashboard_staff.php?unit=barang" class="btn btn-secondary">Kembali</a>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
