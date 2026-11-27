<?php
session_start();
ob_start();
require_once("../config/koneksi.php");
if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'Staff') {
    header('Location: ../main_login/form_login.php?error=Akses ditolak!');
    exit;
}
if (isset($_GET['unit'])){ $unit = $_GET['unit']; }
$masterDataActive = in_array($unit ?? '', ['monev', 'portal_tiket', 'indikator_mutu_unit'], true);

    $id 	= $_SESSION['id_user'];
	$query 	= "SELECT * FROM tb_user WHERE id_user = '$id'";
	$admin 	= mysqli_fetch_array(mysqli_query($config, $query));
	$nama 	= $admin['nama_lengkap'];
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard Staff | IT-RSPI</title>
    <link rel="icon" href="../assets/img/icon.png">
    <!-- Google Font: Source Sans Pro -->
	<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&display=fallback">
	<!-- Ionicons -->
	<link rel="stylesheet" href="https://code.ionicframework.com/ionicons/2.0.1/css/ionicons.min.css">
    <link rel="stylesheet" href="../assets/dist/plugins/fontawesome-free/css/all.min.css">
    <link rel="stylesheet" href="../assets/dist/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
    <link rel="stylesheet" href="../assets/dist/plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
    <link rel="stylesheet" href="../assets/dist/plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
    <!-- Tempusdominus Bootstrap 4 -->
    <link rel="stylesheet" href="../assets/dist/plugins/tempusdominus-bootstrap-4/css/tempusdominus-bootstrap-4.min.css">
    <link rel="stylesheet" href="../assets/dist/plugins/select2/css/select2.min.css">
    <link rel="stylesheet" href="../assets/dist/plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css">
    <link rel="stylesheet" href="../assets/dist/plugins/toastr/toastr.css">
    <link rel="stylesheet" href="../assets/dist/css/adminlte.min.css">

</head>
<body class="hold-transition sidebar-mini layout-fixed">
<div class="wrapper">
    <nav class="main-header navbar navbar-expand navbar-white" style="background:#800000">
        <ul class="navbar-nav">
            <li class="nav-item"><a class="nav-link" data-widget="pushmenu" href="#" role="button"><i class="fas fa-bars"></i></a></li>
            <li class="nav-item d-none d-sm-inline-block"><a href="#" class="nav-link">Home</a></li>
        </ul>
        <ul class="navbar-nav ml-auto">
            <li class="nav-item dropdown">
                <a class="nav-link" data-toggle="dropdown" href="#"><i class="far fa-user"></i></a>
                    <div class="dropdown-menu dropdown-menu-lg dropdown-menu-right">
                        <!-- <a href="dashboard_staff.php?unit=user" class="dropdown-item"><i class="fas fa-user mr-2"></i> Data User</a> -->
                        <div class="dropdown-divider"></div>
                        <a href="../main_login/form_login.php" class="dropdown-item"><i class="fas fa-sign-out-alt mr-2"></i> Logout</a>
                    </div>
            </li>
        </ul>
    </nav>
    <aside class="main-sidebar sidebar-dark-primary elevation-4" style="background:rgb(217, 221, 224, 1)">
        <a href="dashboard_staff.php?unit=beranda" class="brand-link" style="background:rgb(129, 2, 0, 1)">
            <img src="../assets/img/icon.png" alt="Logo" class="brand-image img-circle elevation-3" style="opacity: .8">
            <span class="brand-text font-weight-light">IT - RSPI</span>
        </a>
        <div class="sidebar">
            <div class="user-panel mt-3 pb-3 mb-3 d-flex">
                <div class="image">
                    <?php
                        $foto = isset($_SESSION['foto']) && $_SESSION['foto'] ? $_SESSION['foto'] : 'default-user.png';
                    ?>
                    <img src="../assets/img/<?= htmlspecialchars($foto) ?>" class="zoomable img-circle elevation-2" data-full="../assets/img/<?= htmlspecialchars($foto) ?>" alt="User Image" style="width: 47px; height: 52px; object-fit: cover;">
                </div>
                <div class="info ml-2">
                    <a href="#" class="d-block" style="color: black; font-size: 12px; color: black; white-space: normal; word-break: break-word; line-height: 1.2;"><?php echo htmlspecialchars($nama); ?></a>
                    <span class="text-muted small">STAFF IT</span>
                </div>
            </div>
            <nav class="mt-2">
                <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu">
                    <li class="nav-item menu-open">
                        <a href="dashboard_staff.php?unit=beranda" class="nav-link<?= $masterDataActive ? '' : ' active' ?>"<?= $masterDataActive ? ' style="color:black"' : '' ?>>
                            <i class="nav-icon fas fa-tachometer-alt"></i>
                            <p>Dashboard</p>
                        </a>
                    </li>
                    <!-- <?php if ($_SESSION['nip'] == '635.090125' || $_SESSION['nip'] == '12333'): ?>  
                    <li class="nav-item">
                        <a href="#" class="nav-link">
                            <i class="nav-icon fab fa-whatsapp" style="color: green;"></i><p style="color: black;">Grafik Pi-Care<i class="fas fa-angle-left right" style="color: black;"></i></p>
                        </a>
                        <ul class="nav nav-treeview">
                            <li class="nav-item">
                                <a href="dashboard_staff.php?unit=daftar" class="nav-link">
                                    <i class="nav-icon fas fa-caret-right" style="color: black;"></i><p style="color: black;">PENDAFTARAN</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="dashboard_staff.php?unit=batal" class="nav-link">
                                    <i class="nav-icon fas fa-caret-right" style="color: black;"></i><p style="color: black;">PEMBATALAN</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="dashboard_staff.php?unit=alasan" class="nav-link">
                                    <i class="nav-icon fas fa-caret-right" style="color: black;"></i><p style="color: black;">ALASAN PEMBATALAN</p>
                                </a>
                            </li>
                        </ul>
                    </li>
                    <li class="nav-item">
                        <a href="#" class="nav-link">
                            <i class="nav-icon fas fa-chart-bar" style="color: black;"></i>
                            <p style="color: black;">Rekap Kunjungan<i class="right fas fa-angle-left" style="color: black;"></i></p>
                        </a>
                        <ul class="nav nav-treeview">
                            <li class="nav-item">
                                <a href="dashboard_staff.php?unit=rekap_pasien_poli" class="nav-link">
                                    <i class="nav-icon fas fa-user-injured" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Rekap Pasien Rawat Jalan</p>
                                </a>
                                <a href="dashboard_staff.php?unit=rekap_pasien_ranap" class="nav-link">
                                    <i class="nav-icon fas fa-procedures" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Rekap Pasien Rawat Inap</p>
                                </a>
                                <a href="dashboard_staff.php?unit=rekap_px_usia_ranap" class="nav-link">
                                    <i class="nav-icon fas fa-user-injured" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Rkp px usia rawat inap</p>
                                </a>
                                <a href="dashboard_staff.php?unit=rekap_px_usia_ralan" class="nav-link">
                                    <i class="nav-icon fas fa-user-injured" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Rkp px usia rawat jalan</p>
                                </a>
                                <a href="dashboard_staff.php?unit=rekap_pasien_ranap_kabupaten" class="nav-link">
                                    <i class="nav-icon fas fa-user-injured" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Rkp px ranap per kabupaten</p>
                                </a>
                            </li>
                        </ul>
                    </li>
                    <?php endif; ?>-->
                    <li class="nav-item<?= $masterDataActive ? ' menu-open' : '' ?>">
                        <a href="#" class="nav-link<?= $masterDataActive ? ' active' : '' ?>">
                            <i class="nav-icon fas fa-folder" style="color:<?= $masterDataActive ? 'white' : 'black' ?>;"></i>
                            <p style="color:<?= $masterDataActive ? 'white' : 'black' ?>;">Master Data <i class="right fas fa-angle-left" style="color:<?= $masterDataActive ? 'white' : 'black' ?>;"></i></p>
                        </a>
                        <ul class="nav nav-treeview">
                            <?php require __DIR__ . '/unit/monev/menu.php'; ?>
                            <?php require __DIR__ . '/unit/portal-tiket/menu.php'; ?>
                            <?php require __DIR__ . '/unit/indikator-mutu-unit/menu.php'; ?>
                            <li class="nav-item">
                                <!-- <a href="dashboard_staff.php?unit=user" class="nav-link"> 
                                    <i class="nav-icon fas fa-user" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Data User</p>
                                </a>-->
                                <a href="dashboard_staff.php?unit=logbook" class="nav-link">
                                    <i class="nav-icon fas fa-book" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Data Logbook</p>
                                </a>
                                <a href="dashboard_staff.php?unit=lembur" class="nav-link">
                                    <i class="nav-icon fas fa-file" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Data Lembur</p>
                                </a>
                                <a href="dashboard_staff.php?unit=cuti" class="nav-link">
                                    <i class="nav-icon fas fa-file" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Data Cuti</p>
                                </a>
                                <a href="dashboard_staff.php?unit=remote" class="nav-link">
                                    <i class="nav-icon fas fa-laptop" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Remote Desktop</p>
                                </a>
                            </li>
                        </ul>
                    </li>
                    <li class="nav-item">
                        <a href="#" class="nav-link">
                            <i class="nav-icon fas fa-boxes" style="color: black;"></i>
                            <p style="color: black;">Master Barang <i class="right fas fa-angle-left" style="color: black;"></i></p>
                        </a>
                        <ul class="nav nav-treeview">
                            <li class="nav-item">
                                <a href="dashboard_staff.php?unit=pengajuan" class="nav-link">
                                    <i class="nav-icon fas fa-file-alt" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Pengajuan Barang</p>
                                </a>
                                <a href="dashboard_staff.php?unit=barang" class="nav-link">
                                    <i class="nav-icon fas fa-box" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Data Barang</p>
                                </a>
                                <a href="dashboard_staff.php?unit=pemindahan" class="nav-link">
                                    <i class="nav-icon fas fa-exchange-alt" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Pemindahan Barang</p>
                                </a>
                                <a href="dashboard_staff.php?unit=perbaikan" class="nav-link">
                                    <i class="nav-icon fas fa-tools" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Perbaikan Barang</p>
                                </a>
                                 <a href="dashboard_staff.php?unit=barang_rusak" class="nav-link">
                                    <i class="nav-icon fas fa-trash" style="color: black;"></i>
                                    <p style="font-size: 14px; color: black;">Barang Rusak</p>
                                 </a>
                            </li>
                        </ul>
                    </li>
                    <li class="nav-item">
                        <a href="dashboard_staff.php?unit=update_profile" class="nav-link">
                            <i class="nav-icon fas fa-user-edit" style="color: black;"></i>
                            <p style="font-size: 14px; color: black;">Update Profil</p>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
    </aside>
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
              <?php require_once ("content.php");?>
            </div>
        </div>
    </div>
    <!--Modal logout -->
    <div id="modallogout" class="modal fade" role="dialog">
        <div class="modal-dialog" align="center">
            <div class="modal-content">
                <div class="modal-body">
                    <form method="POST" action="logout.php">
                        <strong>Anda yakin ingin Logout Dari Aplikasi ?&nbsp;&nbsp;</strong>
                        <input type="submit" name="logout" class="btn btn-danger" style="width: 60px" value="Ya">
                        <button type="button" class="btn btn-warning" data-dismiss="modal" style="width: 60px">Batal</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <!-- Akhir Modal logout -->
</div>
<footer class="main-footer" style="position:fixed;bottom:0;width:100%;background:#d9dde0;color:#00070c;z-index:9999;padding:0;">
  <div style="overflow:hidden;white-space:nowrap;">
    <marquee behavior="scroll" direction="left" scrollamount="6" style="font-size:16px;padding:8px 0;">
      &copy; <?= date('Y') ?> IT-RSPI | Sistem Informasi Teknologi RSPI. Dikembangkan dengan ❤️ oleh Tim IT-RSPI. Seluruh hak cipta dilindungi undang-undang.
    </marquee>
  </div>
</footer>
<!-- Toastr Success Message -->
<?php if (isset($_GET['msg'])): ?>
  <script>
    toastr.success("<?= addslashes($_GET['msg']) ?>", "Sukses", {positionClass: "toast-top-right"});
  </script>
<?php endif; ?>
<script src="../assets/dist/plugins/jquery/jquery.min.js"></script>
<!-- jQuery UI 1.11.4 -->
<script src="../assets/dist/plugins/jquery-ui/jquery-ui.min.js"></script>
<!-- Resolve conflict in jQuery UI tooltip with Bootstrap tooltip -->
<script>
  $.widget.bridge('uibutton', $.ui.button)
</script>
<script src="../assets/dist/plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- Select2 -->
<script src="../assets/dist/plugins/select2/js/select2.full.min.js"></script>
<!-- Bootstrap4 Duallistbox -->
<script src="../assets/dist/plugins/bootstrap4-duallistbox/jquery.bootstrap-duallistbox.min.js"></script>
<!-- InputMask -->
<script src="../assets/dist/plugins/moment/moment.min.js"></script>
<script src="../assets/dist/plugins/inputmask/jquery.inputmask.min.js"></script>

<script src="../assets/dist/plugins/datatables/jquery.dataTables.min.js"></script>
<script src="../assets/dist/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
<script src="../assets/dist/plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
<script src="../assets/dist/plugins/datatables-responsive/js/responsive.bootstrap4.min.js"></script>
<script src="../assets/dist/plugins/datatables-buttons/js/dataTables.buttons.min.js"></script>
<script src="../assets/dist/plugins/datatables-buttons/js/buttons.bootstrap4.min.js"></script>
<script src="../assets/dist/plugins/toastr/toastr.min.js"></script>
<script src="../assets/dist/js/adminlte.min.js"></script>

<script>
    $(function() {
    // Select2 also creates SPAN.select2 containers; initialize only actual form controls.
    $('select.select2').select2();
    $('select.select2bs4').select2({ theme: 'bootstrap4' });
    });
</script>
<script>
    // Defer jQuery-dependent initialization until window.load (after scripts like jQuery are loaded)
    window.addEventListener('load', function() {
    if (typeof window.jQuery === 'undefined') return;
    var $ = window.jQuery;
    // Initialize Select2 when modal is shown — support both .select2 and .select2bs4
    $('#modalUpdateLokasi').on('shown.bs.modal', function () {
        var $modal = $(this);
        $modal.find('select').each(function() {
        var $s = $(this);
        if (!$s.hasClass('select2') && !$s.hasClass('select2bs4')) return;
        try { $s.select2('destroy'); } catch(e){}
        var opts = { width: '100%', dropdownParent: $modal };
        if ($s.hasClass('select2bs4')) opts.theme = 'bootstrap4';
        $s.select2(opts);
        });
        // focus search field if present after dropdown opens
        setTimeout(function(){
        var $search = $modal.find('.select2-container--open .select2-search__field').first();
        if ($search.length) $search.focus();
        }, 150);
    });

    // Also ensure Select2 inside other modals uses modal as dropdown parent
    $('#modalPerbaikan, #modalPindah').on('shown.bs.modal', function () {
        var $modal = $(this);
        $modal.find('select').each(function() {
        var $s = $(this);
        if (!$s.hasClass('select2') && !$s.hasClass('select2bs4')) return;
        try { $s.select2('destroy'); } catch(e){}
        var opts = { width: '100%', dropdownParent: $modal };
        if ($s.hasClass('select2bs4')) opts.theme = 'bootstrap4';
        $s.select2(opts);
        });
        setTimeout(function(){
        var $search = $modal.find('.select2-container--open .select2-search__field').first();
        if ($search.length) $search.focus();
        }, 150);
    });

    // Initialize non-modal selects on ready
    $('select.select2, select.select2bs4').each(function(){
        var $s = $(this);
        try { $s.select2('destroy'); } catch(e){}
        var opts = { width: '100%' };
        if ($s.hasClass('select2bs4')) opts.theme = 'bootstrap4';
        $s.select2(opts);
    });
    });
</script>

<script type="text/javascript">
$(document).ready(function() {
    // Inisialisasi DataTable dengan pengaturan custom
   $("#example1").DataTable({
        "responsive": true, "lengthChange": false, "autoWidth": false,
        "buttons": ["excel", "pdf", "print"]
    }).buttons().container().appendTo('#example1_wrapper .col-md-6:eq(0)');
    $('#example2').DataTable({
        "paging": true,
        "lengthChange": true,
        "searching": true,
        "ordering": true,
        "info": true,
        "autoWidth": false,
        "responsive": true,
    });
    // Toastr notification
    <?php if(isset($_GET['msg'])): ?>
        toastr.options = {"positionClass": "toast-top-right", "timeOut": "3000"};
        toastr.success("<?= htmlspecialchars($_GET['msg']) ?>");
    <?php endif; ?>
    <?php if(isset($_GET['err'])): ?>
        toastr.options = {"positionClass": "toast-top-right", "timeOut": "3000"};
        toastr.error("<?= htmlspecialchars($_GET['err']) ?>");
    <?php endif; ?>
    });
</script>
<!-- full-size image modal for zoomable images -->
<div class="modal fade" id="imageModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content" style="background:transparent; border:none;">
            <div class="modal-body text-center p-0">
                <img src="" id="modalImage" style="max-width:100%; height:auto;" />
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.zoomable').forEach(function(img) {
                img.style.cursor = 'pointer';
                img.addEventListener('click', function() {
                        var src = img.getAttribute('data-full') || img.src;
                        var modalImg = document.getElementById('modalImage');
                        if (modalImg) {
                                modalImg.src = src;
                                $('#imageModal').modal('show');
                        } else {
                                window.open(src, '_blank');
                        }
                });
        });
});
</script>
</body>
</html>
