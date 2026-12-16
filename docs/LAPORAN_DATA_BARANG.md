# Laporan Data Barang

Print dan Excel pada Data Barang Staff/Admin menggunakan query bersama di
`staff/unit/barang/report_helpers.php`. Kondisi dan lokasi saat ini berasal dari
`tb_barang`, sama dengan tabel Data Barang. Riwayat penyerahan tidak menentukan
filter kondisi atau lokasi terkini. Penyerahan terakhir hanya melengkapi kolom
riwayat/keterangan; satu barang tetap tampil sekali, termasuk tanpa penyerahan.

Sebelumnya, cetak menggunakan kondisi/lokasi setiap penyerahan sehingga barang
dapat berulang, tersaring memakai kondisi lama, atau hilang ketika belum pernah
diserahkan. Modal Admin juga memilih tahun pertama dari daftar lima tahun serta
hanya mendukung Baik/Rusak. Pemilihan jenis dan kondisi pada daftar saling
menghapus parameter sehingga hasil Excel berbeda dari filter yang dimaksud.

Modal laporan sekarang mempertahankan jenis dan kondisi aktif. Lokasi dan tahun
secara awal mencakup semua data. Pilihan tahun diambil dari tahun penerimaan yang
tersedia, termasuk data lama. Tombol Cetak dan Excel memakai formulir dan empat
filter yang sama. Filter Unit IT memakai lokasi saat ini dengan nama IT, Unit IT,
Teknologi Informasi, atau Instalasi Teknologi Informasi; nama seperti Sanitasi
tidak ikut hanya karena mengandung huruf "it". Tahun mengacu ke tanggal terima.

Filter tidak valid ditolak HTTP 400; hasil kosong menampilkan pesan yang jelas.
Kode inventaris dan nomor seri di Excel dipertahankan sebagai teks. Hasil cetak
memakai A4 landscape, header tabel berulang, dan logo lokal. Tidak ada migrasi
atau perubahan data inventaris untuk perbaikan ini.

Verifikasi:

```powershell
C:\xampp\php\php.exe docs/test_barang_report.php --preview
node docs/test_barang_report_browser.cjs
```

Pengujian HTTP SQLite mencakup daftar, cetak, Excel kedua peran, kombinasi filter,
riwayat penyerahan ganda, perbedaan kondisi/lokasi lama dan terkini, barang tanpa
penyerahan/lokasi, tanggal kosong/nol, tahun lama, serta parameter tidak valid.
Browser memeriksa modal, retensi filter, unduhan melalui formulir yang sama,
logo dan perilaku cetak pada lebar 1440, 768, 390, dan 320 piksel.

Untuk menerapkan ke instalasi `it-rspi`, salin file berikut dengan struktur folder
yang sama. Folder `config` dan database tidak perlu diubah:

- `staff/unit/barang/barang.php`
- `staff/unit/barang/report_helpers.php`
- `staff/unit/barang/report_modal.php`
- `staff/unit/barang/print_barang.php`
- `staff/unit/barang/print_barang_view.php`
- `staff/unit/barang/export_barang.php`
- `admin/unit/barang/barang.php`
- `admin/unit/barang/print_barang.php`
- `admin/unit/barang/export_barang.php`

Helper barang yang sudah tersedia (`staff/unit/barang/barang_helpers.php`) tetap
diperlukan. Setelah file terpasang, muat ulang Data Barang dan buka Print.
