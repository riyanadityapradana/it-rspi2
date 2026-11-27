<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$nip = isset($_SESSION['nip']) ? $_SESSION['nip'] : '';
$role = isset($_SESSION['role']) ? $_SESSION['role'] : '';
$id_user = isset($_SESSION['id_user']) ? $_SESSION['id_user'] : '';
$showUserDropdown = ($nip === '662.140725' && strtolower($role) === 'staff');
$selectedUser = $showUserDropdown && isset($_GET['user']) && is_string($_GET['user']) ? $_GET['user'] : $id_user;
$dariTanggal = isset($_GET['dari_tanggal']) && is_string($_GET['dari_tanggal']) ? $_GET['dari_tanggal'] : '';
$sampaiTanggal = isset($_GET['sampai_tanggal']) && is_string($_GET['sampai_tanggal']) ? $_GET['sampai_tanggal'] : '';
$filterError = '';
$validFilterDate = function ($value) {
    if ($value === '') return true;
    if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)) return false;
    return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
};
if ((isset($_GET['dari_tanggal']) && !is_string($_GET['dari_tanggal'])) ||
    (isset($_GET['sampai_tanggal']) && !is_string($_GET['sampai_tanggal'])) ||
    !$validFilterDate($dariTanggal) || !$validFilterDate($sampaiTanggal)) {
    $filterError = 'Tanggal filter tidak valid. Gunakan tanggal kalender yang benar.';
} elseif ($dariTanggal !== '' && $sampaiTanggal !== '' && $sampaiTanggal < $dariTanggal) {
    $filterError = 'Sampai Tanggal tidak boleh lebih awal daripada Dari Tanggal.';
}

$cutiConditions = array('1=1');
// Hak melihat pengguna lain tetap mengikuti aturan filter User yang sudah ada.
if (!$showUserDropdown || $selectedUser !== '') {
    $cutiConditions[] = "c.id_user = '" . mysqli_real_escape_string($config, $selectedUser) . "'";
}
if ($filterError !== '') {
    $cutiConditions[] = '1=0';
} else {
    // Ambil semua periode cuti yang beririsan dengan rentang, termasuk batas tanggalnya.
    if ($dariTanggal !== '') {
        $cutiConditions[] = "c.sampai_tanggal >= '" . mysqli_real_escape_string($config, $dariTanggal) . "'";
    }
    if ($sampaiTanggal !== '') {
        $cutiConditions[] = "c.mulai_tanggal <= '" . mysqli_real_escape_string($config, $sampaiTanggal) . "'";
    }
}
?>
<!-- Main content -->
<section class="content">
	<div class="container-fluid">
		<div class="row">
			<div class="col-12">
				<div class="card">
						<div class="card-header">
								<div class="card-tools" style="float: left; text-align: left;">
									<a href="?unit=create_cuti" class="btn btn-tool btn-sm" style="background:rgba(0, 123, 255, 1)">
										<i class="fas fa-plus-square" style="color: white;"> Tambah Data</i>
									</a>
								</div>
								<div class="card-tools" style="float: right; text-align: right;">
									<a href="#" class="btn btn-tool btn-sm" data-card-widget="collapse" style="background:rgba(69, 77, 85, 1)">
												<i class="fas fa-bars"></i>
									</a>
								</div>
						</div>
						<!-- /.card-header -->
						<div class="card-body">
								<form method="get" id="cutiFilterForm" class="row mb-3 align-items-end">
										<input type="hidden" name="unit" value="cuti">
										<?php if ($showUserDropdown): ?>
										<div class="col-md-3">
												<label for="filterUser">User</label>
												<select class="form-control" id="filterUser" name="user">
														<option value="">-- Pilih User --</option>
														<?php
														$queryUser = mysqli_query($config, "SELECT id_user, nama_lengkap FROM tb_user WHERE status = 'aktif' AND role = 'Staff' ORDER BY nama_lengkap");
														while ($user = mysqli_fetch_array($queryUser)) {
																$selected = ($selectedUser == $user['id_user']) ? 'selected' : '';
																echo '<option value="' . htmlspecialchars($user['id_user'], ENT_QUOTES, 'UTF-8') . '" ' . $selected . '>' . htmlspecialchars($user['nama_lengkap'], ENT_QUOTES, 'UTF-8') . '</option>';
														}
														?>
												</select>
										</div>
										<?php endif; ?>
										<div class="col-md-3">
												<label for="filterDariTanggal">Dari Tanggal</label>
												<input type="date" class="form-control" id="filterDariTanggal" name="dari_tanggal" value="<?= htmlspecialchars($dariTanggal, ENT_QUOTES, 'UTF-8') ?>">
										</div>
										<div class="col-md-3">
												<label for="filterSampaiTanggal">Sampai Tanggal</label>
												<input type="date" class="form-control" id="filterSampaiTanggal" name="sampai_tanggal" value="<?= htmlspecialchars($sampaiTanggal, ENT_QUOTES, 'UTF-8') ?>">
										</div>
										<div class="col-md-1">
												<button type="submit" class="btn btn-primary form-control" id="btnFilter">Filter</button>
										</div>
								</form>
								<?php if ($filterError !== ''): ?>
									<div class="alert alert-danger" role="alert"><?= htmlspecialchars($filterError, ENT_QUOTES, 'UTF-8') ?></div>
								<?php endif; ?>
								<hr>
								<table id="example1" class="table table-bordered table-striped">
										<thead style="background:rgb(129, 2, 0, 1)">
											<tr>
												<th style="text-align: center; color: white; font-size: 14px;" responsive>No</th>
												<th style="text-align: center; color: white; font-size: 14px;" responsive>NIP</th>
												<th style="text-align: center; color: white; font-size: 14px;" responsive>Banyak Hari</th>											
												<th style="text-align: center; color: white; font-size: 14px;" responsive>Jenis Cuti</th>												
												<th style="text-align: center; color: white; font-size: 14px;" responsive>Mulai Tanggal</th>
												<th style="text-align: center; color: white; font-size: 14px;" responsive>Sampai Tanggal</th>
												<th style="text-align: center; color: white; font-size: 14px;" responsive>Masuk Tanggal</th>
												<th style="text-align: center; color: white; font-size: 14px;" responsive>Status</th>
												<th style="text-align: center; color: white; font-size: 14px;" responsive>Action</th>
											</tr>
										</thead>
										<tbody>
										<?php
										$query = mysqli_query($config, "SELECT c.*, u.nama_lengkap, u.nip FROM tb_cuti c JOIN tb_user u ON c.id_user = u.id_user WHERE " . implode(' AND ', $cutiConditions) . " ORDER BY c.mulai_tanggal DESC") or die(mysqli_error($config));
										$n=1;
										while ($data=mysqli_fetch_array($query)) {
												$nn = $n++;
												$status = isset($data['status_lembur']) ? $data['status_lembur'] : 'Menunggu';
												if ($status == 'Diterima') {
														$badge = 'badge-success';
												} elseif ($status == 'Ditolak') {
														$badge = 'badge-danger';
												} else {
														$badge = 'badge-warning';
												}
										?>
											<tr>
												<td><?php echo $nn ?></td>
												<td><?php echo $data['nip'] ?></td>
												<td style="text-align: center;"><?php echo $data['banyak_hari'] ?> Hari</td>										
												<td><?php echo isset($data['jenis_cuti'])?htmlspecialchars($data['jenis_cuti']):'-' ?></td>												
												<td><?php echo $data['mulai_tanggal'] ?></td>
												<td><?php echo $data['sampai_tanggal'] ?></td>
												<td><?php echo $data['masuk_tanggal'] ?></td>
												<td><span class="badge <?php echo $badge; ?>"><?php echo $status; ?></span></td>
												<td style="text-align: center;">
													<?php
													if (!$showUserDropdown || $selectedUser == $id_user) {
														if ($status == 'Menunggu') {
															?>
															<a href="?unit=update_cuti&id=<?=$data['id_cuti']?>" class="btn btn-success"><i class="fa fa-pencil"></i> Edit</a>
															<a onclick="return confirm('Yakin hapus pengajuan cuti ini?')" href="?unit=delete_cuti&id=<?=$data['id_cuti']?>" class="btn btn-danger"><i class="fa fa-trash"></i> Hapus</a>
															<?php
														} elseif ($status == 'Diterima') {
															?>
															<a href="unit/cuti/cetak_cuti.php?id=<?= $data['id_cuti'] ?>" target="_blank" class="btn btn-primary"><i class="fa fa-print"></i> Print</a>
															<a onclick="return confirm('Yakin hapus pengajuan cuti ini?')" href="?unit=delete_cuti&id=<?=$data['id_cuti']?>" class="btn btn-danger"><i class="fa fa-trash"></i> Hapus</a>
															<?php
														} else {
															?>
															<a onclick="return confirm('Yakin hapus pengajuan cuti ini?')" href="?unit=delete_cuti&id=<?=$data['id_cuti']?>" class="btn btn-danger"><i class="fa fa-trash"></i> Hapus</a>
															<?php
														}
													}
													?>
												</td>
											</tr>
										<?php } ?>
										</tbody>
								</table>
						</div>
						<!-- /.card-body -->
				</div>
				<!-- /.card -->
			</div>
		</div>
	</div>
</section>

<script>
(function () {
	var form = document.getElementById('cutiFilterForm');
	var start = document.getElementById('filterDariTanggal');
	var end = document.getElementById('filterSampaiTanggal');
	function validateRange() {
		end.min = start.value;
		end.setCustomValidity(start.value && end.value && end.value < start.value
			? 'Sampai Tanggal tidak boleh lebih awal daripada Dari Tanggal.' : '');
	}
	[start, end].forEach(function (input) {
		input.addEventListener('input', validateRange);
		input.addEventListener('change', validateRange);
		input.addEventListener('click', function () {
			if (typeof input.showPicker === 'function') {
				try { input.showPicker(); } catch (e) { /* Kalender bawaan tetap tersedia. */ }
			}
		});
	});
	form.addEventListener('submit', function (event) {
		validateRange();
		if (!form.checkValidity()) {
			event.preventDefault();
			form.reportValidity();
		}
	});
	validateRange();
})();
</script>
