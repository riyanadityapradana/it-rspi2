<?php
// Dipakai oleh daftar Data Barang Staff dan Admin.
$reportYears = barang_report_years($config);
?>
<div class="modal fade" id="modalPrint" tabindex="-1" role="dialog" aria-labelledby="modalPrintLabel" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <form id="formPrint" method="get" target="_blank" action="unit/barang/print_barang.php">
      <div class="modal-content">
        <div class="modal-header bg-primary">
          <h5 class="modal-title" id="modalPrintLabel">Laporan Data Barang</h5>
          <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body">
          <p class="small text-muted">Laporan menggunakan kondisi dan lokasi barang saat ini.</p>
          <div class="form-group">
            <label for="reportJenis">Jenis Barang</label>
            <select class="form-control" name="jenis" id="reportJenis">
              <option value="all">Semua Jenis Barang</option>
              <?php foreach (barang_get_jenis_options() as $option): ?>
                <option value="<?= barang_report_escape($option) ?>" <?= $jenis_filter === $option ? 'selected' : '' ?>><?= barang_report_escape($option) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="reportKondisi">Kondisi Barang</label>
            <select class="form-control" name="kondisi" id="reportKondisi">
              <option value="all">Semua Kondisi</option>
              <?php foreach (barang_get_kondisi_options() as $option): ?>
                <option value="<?= barang_report_escape($option) ?>" <?= $kondisi_filter === $option ? 'selected' : '' ?>><?= barang_report_escape($option) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="reportLokasi">Lokasi Saat Ini</label>
            <select class="form-control" name="lokasi_filter" id="reportLokasi">
              <option value="all">Semua Unit</option>
              <option value="unit_it">Unit IT Saja</option>
            </select>
          </div>
          <div class="form-group mb-0">
            <label for="reportTahun">Tahun Penerimaan</label>
            <select class="form-control" name="tahun" id="reportTahun">
              <option value="all">Semua Tahun</option>
              <?php foreach ($reportYears as $year): ?><option value="<?= $year ?>"><?= $year ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-info" formaction="unit/barang/export_barang.php">Excel</button>
          <button type="submit" class="btn btn-success">Cetak</button>
        </div>
      </div>
    </form>
  </div>
</div>
