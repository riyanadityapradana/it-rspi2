<?php
require_once __DIR__ . '/../../../config/koneksi.php';
require_once __DIR__ . '/report_helpers.php';
try {
    $reportFilters = barang_report_filters($_GET);
    $result = mysqli_query($config, barang_report_sql($config, $reportFilters));
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo barang_report_escape($e->getMessage());
    exit;
}
require __DIR__ . '/print_barang_view.php';
