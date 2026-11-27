<?php
if (!isset($config) || session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['id_user'])
    || !in_array($_SESSION['role'] ?? '', ['Staff', 'Kepala Ruangan'], true)) {
    return;
}
$imuMenuActive = ($_GET['unit'] ?? '') === 'indikator_mutu_unit';
$imuMenuStaff = $_SESSION['role'] === 'Staff';
$imuMenuDashboard = $imuMenuStaff ? 'dashboard_staff.php' : 'dashboard_admin.php';
$imuMenuText = $imuMenuActive || !$imuMenuStaff ? '#fff' : '#000';
$imuMenuIcon = $imuMenuActive ? '#fff' : ($imuMenuStaff ? '#800000' : 'green');
?>
<li class="nav-item">
  <a href="<?= $imuMenuDashboard ?>?unit=indikator_mutu_unit" class="nav-link<?= $imuMenuActive ? ' active' : '' ?>"<?= $imuMenuActive ? ' aria-current="page" style="background-color:#800000;color:#fff"' : '' ?>>
    <i class="nav-icon fas fa-chart-line" style="color:<?= $imuMenuIcon ?>" aria-hidden="true"></i>
    <p style="color:<?= $imuMenuText ?>;white-space:normal">Indikator Mutu Unit</p>
  </a>
</li>
