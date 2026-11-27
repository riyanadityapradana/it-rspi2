
<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/duration.php';
if (!isset($_SESSION['id_user'])) {
		echo '<script>window.location="?unit=login";</script>';
		exit;
}

if (!isset($_GET['id'])) {
		echo '<script>window.location="?unit=cuti";</script>';
		exit;
}

$id = intval($_GET['id']);

$query = mysqli_query($config, "SELECT c.*, u.nip, u.nama_lengkap FROM tb_cuti c JOIN tb_user u ON c.id_user=u.id_user WHERE c.id_cuti='$id'") or die(mysqli_error($config));
$data = mysqli_fetch_array($query);
if (!$data) {
		echo '<script>window.location="?unit=cuti&msg=notfound";</script>';
		exit;
}

$id_user = isset($_SESSION['id_user']) ? $_SESSION['id_user'] : '';
$allowEdit = ($data['id_user'] == $id_user) || (isset($_SESSION['nip']) && $_SESSION['nip'] === '662.140725' && strtolower($_SESSION['role']) === 'staff');
if (!$allowEdit) {
		echo '<script>alert("Anda tidak berwenang mengubah data ini.");window.location="?unit=cuti";</script>';
		exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save'])) {
	$mulai_tanggal = mysqli_real_escape_string($config, $_POST['mulai_tanggal']);
	$sampai_tanggal = mysqli_real_escape_string($config, $_POST['sampai_tanggal']);
	$masuk_tanggal = mysqli_real_escape_string($config, $_POST['masuk_tanggal']);
	$alasan = mysqli_real_escape_string($config, isset($_POST['alasan'])?$_POST['alasan']:'');
	$jenis_cuti = mysqli_real_escape_string($config, isset($_POST['jenis_cuti'])?$_POST['jenis_cuti']:'');;

	// Pertahankan penyesuaian pemohon saat pengajuan diubah.
	$banyak_hari = filter_var(isset($_POST['banyak_hari']) ? $_POST['banyak_hari'] : '', FILTER_VALIDATE_INT);
	$duration_error = cuti_validate_duration($mulai_tanggal, $sampai_tanggal, $banyak_hari);

	if ($duration_error !== null) {
		$error = $duration_error;
	} elseif (empty($masuk_tanggal)) {
		$error = 'Lengkapi semua field dengan benar.';
	} else {
		$sql = "UPDATE tb_cuti SET banyak_hari='{$banyak_hari}', mulai_tanggal='{$mulai_tanggal}', sampai_tanggal='{$sampai_tanggal}', masuk_tanggal='{$masuk_tanggal}', alasan='{$alasan}', jenis_cuti='{$jenis_cuti}' WHERE id_cuti='{$id}'";

		$update = mysqli_query($config, $sql) or die(mysqli_error($config));
		if ($update) {
			echo '<script>window.location.href="?unit=cuti&msg=updated";</script>';
			exit;
		} else {
			$error = 'Gagal memperbarui data.';
		}
	}
	// Tampilkan kembali koreksi pemohon jika validasi gagal.
	foreach (array('banyak_hari', 'mulai_tanggal', 'sampai_tanggal', 'masuk_tanggal', 'alasan', 'jenis_cuti') as $field) {
		$data[$field] = isset($_POST[$field]) ? $_POST[$field] : '';
	}
}
?>

<!-- Content Header -->
<section class="content-header">
	<div class="container-fluid">
		<div class="row mb-2">
			<div class="col-sm-6"><h1>Ubah Pengajuan Cuti</h1></div>
			<div class="col-sm-6">
				<ol class="breadcrumb float-sm-right">
					<li class="breadcrumb-item"><a href="?unit=cuti">Cuti</a></li>
					<li class="breadcrumb-item active">Ubah</li>
				</ol>
			</div>
		</div>
	</div>
</section>

<section class="content">
	<div class="container-fluid">
		<div class="card card-default">
			<div class="card-header">
				<h3 class="card-title">Silahkan Ubah Data Pengajuan Cuti</h3>
			</div>
			<form method="post" enctype="multipart/form-data">
				<div class="card-body">
					<?php if (isset($error)): ?>
						<div class="alert alert-danger"><?php echo $error; ?></div>
					<?php endif; ?>
							<div class="form-group">
						<label>NIP</label>
						<input type="text" class="form-control" value="<?php echo htmlspecialchars($data['nip']); ?>" readonly>
					</div>
					<div class="form-group">
						<label for="banyak_hari">Banyak Hari</label>
						<input type="number" id="banyak_hari" name="banyak_hari" class="form-control bg-white text-dark" min="1" step="1" value="<?php echo htmlspecialchars($data['banyak_hari']); ?>" aria-describedby="banyak_hari_help" required>
						<small id="banyak_hari_help" class="form-text text-muted">Dihitung otomatis saat tanggal mulai atau selesai diubah. Sesuaikan manual untuk hari libur yang tidak memotong kuota cuti.</small>
					</div>
					<div class="row">
						<div class="col-md-4">
							<div class="form-group">
								<label>Mulai Tanggal</label>
								<input type="date" name="mulai_tanggal" class="form-control" value="<?php echo htmlspecialchars($data['mulai_tanggal']); ?>" required>
							</div>
						</div>
						<div class="col-md-4">
							<div class="form-group">
								<label>Sampai Tanggal</label>
								<input type="date" name="sampai_tanggal" class="form-control" value="<?php echo htmlspecialchars($data['sampai_tanggal']); ?>" required>
							</div>
						</div>
						<div class="col-md-4">
							<div class="form-group">
								<label>Masuk Tanggal</label>
								<input type="date" name="masuk_tanggal" class="form-control" value="<?php echo htmlspecialchars($data['masuk_tanggal']); ?>" required>
							</div>
						</div>
					</div>
					<div class="form-group">
						<label>Jenis Cuti</label>
						<select name="jenis_cuti" id="jenis_cuti" class="form-control select2" required>
							<option value="">-- Pilih Jenis Cuti --</option>
							<option value="Izin Cuti Melahirkan" <?php echo (isset($data['jenis_cuti']) && $data['jenis_cuti']=='Izin Cuti Melahirkan')?'selected':''; ?>>Izin Cuti Melahirkan</option>
							<option value="Izin Cuti Tahunan" <?php echo (isset($data['jenis_cuti']) && $data['jenis_cuti']=='Izin Cuti Tahunan')?'selected':''; ?>>Izin Cuti Tahunan</option>
							<option value="Izin Cuti Menikah" <?php echo (isset($data['jenis_cuti']) && $data['jenis_cuti']=='Izin Cuti Menikah')?'selected':''; ?>>Izin Cuti Menikah</option>
						</select>
					</div>
					<div class="form-group">
						<label>Alasan</label>
						<textarea name="alasan" class="form-control" rows="3"><?php echo htmlspecialchars(isset($data['alasan'])?$data['alasan']:''); ?></textarea>
					</div>
				</div>
				<div class="card-footer">
					<a class="btn btn-app bg-warning float-left" href="?unit=cuti">
						<i class="fas fa-reply"></i> Kembali
					</a>
					<button class="btn btn-app bg-success float-right" type="submit" name="save">
						<i class="fas fa-save"></i> SIMPAN
					</button>
				</div>
			</form>
		</div>
	</div>
</section>
<script>
function calcDaysUpdate(){
	var mulai = document.querySelector('input[name="mulai_tanggal"]').value;
	var sampai = document.querySelector('input[name="sampai_tanggal"]').value;
	var banyak = document.getElementById('banyak_hari');
	if (mulai && sampai){
		var d1 = new Date(mulai);
		var d2 = new Date(sampai);
		var diff = Math.floor((d2 - d1)/(1000*60*60*24)) + 1;
		if (isNaN(diff) || diff < 0) diff = 0;
		banyak.value = diff;
	} else {
		banyak.value = 0;
	}
}
var sIn = document.querySelector('input[name="mulai_tanggal"]');
var eIn = document.querySelector('input[name="sampai_tanggal"]');
if (sIn && eIn){
	sIn.addEventListener('change', calcDaysUpdate);
	eIn.addEventListener('change', calcDaysUpdate);
}
$(document).ready(function() {
	$('#jenis_cuti').select2({
		placeholder: '-- Pilih Jenis Cuti --',
		allowClear: true
	});
});
</script>
