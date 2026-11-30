<?php
require_once("../config/koneksi.php");
require_once(__DIR__ . "/barang_helpers.php");
// Toastr
if (!function_exists('toastr_script')) {
function toastr_script($msg, $type = 'success') {
    echo "<script>toastr.$type('$msg');</script>";
}}
// ...existing code...
// Ambil lokasi
$lokasi_q = mysqli_query($config, "SELECT lokasi_id, kode_lokasi, nama_lokasi FROM tb_lokasi ORDER BY nama_lokasi ASC");
$lokasi_list = [];
while ($row = mysqli_fetch_assoc($lokasi_q)) {
  $lokasi_list[] = $row;
}
// Proses simpan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $pengajuan_id = isset($_POST['pengajuan_id']) ? intval($_POST['pengajuan_id']) : NULL;
  $kode_inventaris = trim($_POST['kode_inventaris']);
  $nama_barang = trim($_POST['nama_barang']);
  $jenis_barang = barang_normalize_jenis($_POST['jenis_barang'] ?? '', '');
  $input_nomor_seri = isset($_POST['nomor_seri']) ? trim($_POST['nomor_seri']) : '';
  if ($jenis_barang === '') {
    header('Location: dashboard_staff.php?unit=barang&err=Jenis barang tidak valid!');
    exit;
  }
  $kode_inventaris_safe = mysqli_real_escape_string($config, $kode_inventaris);
  if (!barang_is_data_lama($kode_inventaris)) {
    $cek_kode = mysqli_query($config, "SELECT 1 FROM tb_barang WHERE kode_inventaris='{$kode_inventaris_safe}' LIMIT 1");
    if ($cek_kode && mysqli_num_rows($cek_kode) > 0) {
      header('Location: dashboard_staff.php?unit=barang&err=Kode inventaris sudah digunakan!');
      exit;
    }
  }
  if ($input_nomor_seri === '') {
    $nomor_seri = '(Tidak ada S/N)';
    $skip_serial_duplicate_check = true;
  } else {
    $nomor_seri = $input_nomor_seri;
    $skip_serial_duplicate_check = barang_is_data_lama($nomor_seri);
  }
  // Jika jenis barang bukan Komputer & Laptop, ip_address = null
  if ($jenis_barang === 'Komputer & Laptop') {
    $ip_address = trim($_POST['ip_address']);
  } else {
    $ip_address = '';
  }
  $jumlah = intval($_POST['jumlah']);
  $spesifikasi = trim($_POST['spesifikasi']);
  $tanggal_terima = trim($_POST['tanggal_terima']);
  // Proses upload foto
  $foto_nama = NULL;
  if (isset($_FILES['foto']) && $_FILES['foto']['error'] == UPLOAD_ERR_OK) {
    $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg','jpeg','png','gif','webp'];
    if (in_array($ext, $allowed)) {
      $foto_nama = uniqid('barang_') . '.' . $ext;
      $tujuan = __DIR__ . '/foto-barang/' . $foto_nama;
      move_uploaded_file($_FILES['foto']['tmp_name'], $tujuan);
    }
  }
  $nomor_seri_safe = mysqli_real_escape_string($config, $nomor_seri);
  if (!empty($nomor_seri) && !$skip_serial_duplicate_check) {
    $cek = mysqli_query($config, "SELECT 1 FROM tb_barang WHERE nomor_seri='$nomor_seri_safe'");
    if (mysqli_num_rows($cek) > 0) {
      header('Location: dashboard_staff.php?unit=barang&err=Barang sudah terdaftar!');
      exit;
    }
  }
  $nomor_seri_value = "'$nomor_seri_safe'";
  $q = mysqli_query($config, "INSERT INTO tb_barang (pengajuan_id, kode_inventaris, nama_barang, jenis_barang, nomor_seri, ip_address, jumlah, spesifikasi, tanggal_terima, foto) VALUES (
      " . ($pengajuan_id ? "'$pengajuan_id'," : "NULL,") . "
      '$kode_inventaris_safe', '$nama_barang', '$jenis_barang', $nomor_seri_value, '$ip_address', $jumlah, '$spesifikasi', '$tanggal_terima', " . ($foto_nama ? "'$foto_nama'" : "''") . ")");
  if ($q) {
      $new_barang_id = mysqli_insert_id($config);
      header('Location: dashboard_staff.php?unit=barang&msg=Barang berhasil ditambahkan!&new_barang_id=' . urlencode($new_barang_id));
      exit;
    } else {
      header('Location: dashboard_staff.php?unit=barang&err=Gagal menambah barang!');
      exit;
    }
  }

$jenis_list = barang_get_jenis_options();
?>
<div class="content-header">
  <div class="container-fluid">
    <div class="row mb-2">
      <div class="col-sm-6">
        <h1 class="m-0">Tambah Barang</h1>
      </div>
    </div>
  </div>
</div>
<div class="content">
  <div class="container-fluid">
    <div class="card">
      <div class="card-body">
  <form method="post" enctype="multipart/form-data">
          <div class="form-group">
            <label>Tanggal Terima</label>
            <input type="date" name="tanggal_terima" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="form-group">
            <label>Kode Inventaris</label>
            <input type="text" name="kode_inventaris" id="kodeInventarisInput" class="form-control" required maxlength="50" placeholder="Contoh: 003/LOG/FAR/VI/2026">
            <small class="form-text text-muted">Untuk barang lama yang belum memiliki kode, isi Data Lama atau (Data Lama). Penanda ini boleh digunakan pada beberapa barang.</small>
            <div class="border rounded p-3 mt-2" style="background:#f8f9fa;">
              <div class="row align-items-end">
                <div class="col-md-4">
                  <label class="mb-1">Referensi Unit</label>
                  <select id="kodeUnitReference" class="form-control">
                    <?php foreach ($lokasi_list as $lokasi): ?>
                      <?php $kode_lokasi = trim($lokasi['kode_lokasi'] ?? '') !== '' ? trim($lokasi['kode_lokasi']) : barang_get_lokasi_kode($lokasi['nama_lokasi']); ?>
                      <option value="<?= htmlspecialchars($kode_lokasi) ?>"><?= htmlspecialchars($lokasi['nama_lokasi']) ?> (<?= htmlspecialchars($kode_lokasi) ?>)</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-4">
                  <label class="mb-1">Nomor Terakhir</label>
                  <input type="text" id="kodeInventarisLast" class="form-control" value="-" readonly>
                </div>
                <div class="col-md-4">
                  <label class="mb-1">Saran Berikutnya</label>
                  <div class="input-group">
                    <input type="text" id="kodeInventarisNext" class="form-control" value="-" readonly>
                    <div class="input-group-append">
                      <button type="button" id="pakaiKodeInventaris" class="btn btn-outline-primary">Pakai</button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <div class="form-group">
            <label>Nama Barang</label>
            <input type="text" name="nama_barang" class="form-control" required maxlength="150">
          </div>
          <div class="form-group">
            <label>Jenis Barang</label>
            <select name="jenis_barang" class="form-control select2" required>
              <option value="">-- Pilih Jenis --</option>
              <?php foreach ($jenis_list as $jenis): ?>
                <option value="<?= htmlspecialchars($jenis) ?>"><?= htmlspecialchars($jenis) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Nomor Seri</label>
            <input type="text" name="nomor_seri" class="form-control" maxlength="150"  placeholder="Contoh: SN123456789">
            <small class="form-text text-muted">Jika nomor seri barang lama tidak diketahui, isi Data Lama atau (Data Lama). Penanda ini boleh digunakan pada beberapa barang.</small>
          </div>
          <div class="form-group" id="ipAddressGroup" style="display:none;">
            <label>IP Address</label>
            <input type="text" name="ip_address" class="form-control" maxlength="50" placeholder="Contoh: 192.168.1.10">
          </div>
          <script>
          document.addEventListener('DOMContentLoaded', function() {
            var jenisSelect = document.querySelector('select[name="jenis_barang"]');
            var ipGroup = document.getElementById('ipAddressGroup');
            function toggleIp() {
              if (jenisSelect.value === 'Komputer & Laptop') {
                ipGroup.style.display = '';
              } else {
                ipGroup.style.display = 'none';
                ipGroup.querySelector('input').value = '';
              }
            }
            // Trigger on select2 change too
            $(jenisSelect).on('change', toggleIp);
            // Initial check
            setTimeout(toggleIp, 100);
          });
          </script>
          <script>
          document.addEventListener('DOMContentLoaded', function() {
            var tanggalInput = document.querySelector('input[name="tanggal_terima"]');
            var unitReference = document.getElementById('kodeUnitReference');
            var kodeInput = document.getElementById('kodeInventarisInput');
            var lastInput = document.getElementById('kodeInventarisLast');
            var nextInput = document.getElementById('kodeInventarisNext');
            var pakaiButton = document.getElementById('pakaiKodeInventaris');

            function refreshKodeReference() {
              var unitKode = unitReference.value;
              var tanggal = tanggalInput.value || '<?= date('Y-m-d') ?>';
              lastInput.value = 'Memuat...';
              nextInput.value = 'Memuat...';

              fetch('unit/barang/ajax_kode_inventaris.php?unit_kode=' + encodeURIComponent(unitKode) + '&tanggal=' + encodeURIComponent(tanggal))
                .then(function(response) {
                  return response.json();
                })
                .then(function(data) {
                  lastInput.value = data.last || '-';
                  nextInput.value = data.next || '-';
                })
                .catch(function() {
                  lastInput.value = 'Gagal memuat';
                  nextInput.value = '-';
                });
            }

            unitReference.addEventListener('change', refreshKodeReference);
            tanggalInput.addEventListener('change', refreshKodeReference);
            pakaiButton.addEventListener('click', function() {
              if (nextInput.value && nextInput.value !== '-' && nextInput.value !== 'Memuat...') {
                kodeInput.value = nextInput.value;
              }
            });

            refreshKodeReference();
          });
          </script>
          <div class="form-group">
            <label>Jumlah</label>
            <input type="number" name="jumlah" class="form-control" min="1" required>
          </div>
          <div class="form-group">
            <label>Spesifikasi</label>
            <textarea name="spesifikasi" class="form-control" rows="2"></textarea>
          </div>
          <!-- <div class="form-group"> 
            <label>Kondisi</label>
            <select name="kondisi" class="form-control" required>
              <option value="baru">Baru</option>
              <option value="bekas">Bekas</option>
              <option value="rusak">Rusak</option>
              <option value="dalam perbaikan">Dalam Perbaikan</option>
            </select>
          </div>
          <div class="form-group">
            <label>Lokasi</label>
            <select name="lokasi_id" class="form-control select2" required>
              <option value="">-- Pilih Lokasi --</option>
              <?php foreach ($lokasi_list as $lokasi): ?>
                <option value="<?= $lokasi['lokasi_id'] ?>"><?= htmlspecialchars($lokasi['nama_lokasi']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Keterangan</label>
            <textarea name="keterangan" class="form-control" rows="2"></textarea>
          </div>-->
          <div class="form-group">
            <label>Foto Barang</label>
            <input type="file" name="foto" class="form-control" accept="image/*">
          </div>
          <button type="submit" class="btn btn-primary">Simpan</button>
          <a href="dashboard_staff.php?unit=barang" class="btn btn-secondary">Kembali</a>
        </form>
      </div>
    </div>
  </div>
</div>
