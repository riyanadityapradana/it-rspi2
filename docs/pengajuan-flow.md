# Peta Alur Modul Pengajuan

## Alur sederhana
1. Staff membuka menu pengajuan barang.
2. Staff membuat data pengajuan baru ke `tb_pengajuan` dengan status `diajukan`.
3. Admin membuka daftar pengajuan dan memverifikasi pengajuan.
4. Jika admin menolak, status menjadi `ditolak` dan proses berhenti.
5. Jika admin menyetujui, status menjadi `disetujui` dan tanggal ACC terisi.
6. Staff dapat menginput realisasi barang ke `tb_barang` berdasarkan pengajuan yang sudah disetujui.
7. Jumlah pada `tb_pengajuan` akan berkurang sesuai jumlah barang yang sudah direalisasikan.
8. Admin dapat mencetak surat permintaan barang (SPB) dari data pengajuan.

## Tabel yang terlibat
- `tb_pengajuan`: menyimpan permintaan barang.
- `tb_user`: menyimpan data staff pengaju.
- `tb_barang`: menyimpan barang inventaris hasil realisasi pengajuan.

## Status utama
- `diajukan`: baru diajukan staff, masih bisa diedit atau dihapus oleh staff.
- `disetujui`: sudah di-ACC admin, siap direalisasikan menjadi barang.
- `ditolak`: ditolak admin.
- `selesai`: sudah tersedia di schema, tetapi belum dipakai konsisten di alur kode saat ini.

## Barang berkondisi Rusak

Menu **Barang Rusak** pada Staff dan Admin menampilkan seluruh barang yang
kondisi saat ini pada `tb_barang` adalah **Rusak**. Barang tidak harus mempunyai
riwayat perbaikan atau hasil **Tidak Dapat Diperbaiki**. Setelah Staff mengubah
**Edit Info Barang → Kondisi Barang → Rusak → Update Barang**, barang tampil
pada daftar, cetak, Excel, dan grafik barang rusak. Bila kondisinya kemudian
berubah menjadi Bekas/Baru/Dalam Perbaikan, barang keluar dari daftar Rusak.

Setiap barang tampil sekali. Informasi tambahan diambil dari laporan perbaikan
terakhir menurut `tanggal_lapor`, lalu `perbaikan_id` terbesar bila tanggal sama.
Tanpa laporan, tanggal ditampilkan **Belum ada laporan**; laporan yang belum
mempunyai tanggal ditandai **Tanggal belum tercatat**. Tidak dibuat laporan,
tanggal kerusakan, atau hasil perbaikan buatan untuk melengkapi tampilan.

**Unit / Lokasi** menggunakan unit pelapor laporan terakhir, atau lokasi barang
jika unit pelapor belum tercatat. Barang tanpa lokasi tetap tampil dalam kelompok
**Belum ada lokasi**. Filter tanggal tetap berdasarkan tanggal laporan terakhir;
kosongkan filter tanggal untuk menyertakan barang yang belum memiliki tanggal
laporan. Nilai filter aktif otomatis terbawa ke modal cetak dan tautan Excel.

Query bersama berada di `staff/unit/kerusakan/barang_rusak_helpers.php` dan
digunakan kedua dashboard beserta cetak, Excel, serta grafik 10 unit teratas.
Verifikasi tanpa menulis database aplikasi:
`C:\xampp\php\php.exe docs/test_barang_rusak.php`.

## Mencatat hasil Tidak Dapat Diperbaiki

Melalui akun **Staff**, buka **Master Barang → Perbaikan Barang**, cari laporan
yang bersangkutan, lalu klik **Hasil Perbaikan**. Pilih **Tidak Dapat Diperbaiki**,
isi tanggal dan jam penetapan hasil, klik **Simpan Hasil Perbaikan**, dan konfirmasi.
Jika belum ada laporan, buat dahulu melalui **Data Barang → Perbaikan**.

Hasil disimpan pada laporan yang dipilih sebagai `tidak_dapat_diperbaiki` dan
`tanggal_selesai` mencatat waktu penetapan hasil. Kondisi barang dan penyerahan
terkait menjadi **Rusak**, sehingga tetap termasuk menu Barang Rusak. Pilihan
**Berhasil Diperbaiki** menyimpan status `selesai` dan kondisi **Bekas**, mengikuti
alur selesai yang sudah ada. Ketiga perubahan memakai satu transaksi InnoDB;
kegagalan salah satunya membatalkan seluruh perubahan.

Pengisian hasil memerlukan akun Staff aktif, token CSRF, hasil yang valid, serta
tanggal/jam tidak sebelum laporan. Gunakan laporan terakhir untuk barang tersebut.
Hasil final tidak ditimpa oleh modal lama; pengiriman ulang dengan hasil dan waktu
yang identik tidak membuat perubahan tambahan. Dashboard Admin/Kepala Ruangan
tetap dapat melihat hasil melalui daftar perbaikan dan Barang Rusak.

Implementasi: `staff/unit/perbaikan/hasil_helpers.php` dan modal hasil pada
`staff/unit/perbaikan/perbaikan.php`. Verifikasi terisolasi:
`C:\xampp\php\php.exe docs/test_hasil_perbaikan.php`.

## Service Keluar setelah pemeriksaan teknisi IT

Pada modal **Hasil Perbaikan**, Staff dapat memilih **Service Keluar** saat barang
harus diteruskan ke tempat servis luar. Status laporan menjadi `service_keluar`,
tindakan menjadi **Service luar**, dan kondisi barang/penyerahan terkait tetap
**Dalam Perbaikan**. Waktu pengiriman disimpan pada `tanggal_service_keluar`;
`tanggal_selesai` tetap NULL. Nama teknisi internal yang sebelumnya menangani
barang dipertahankan.

Setelah barang kembali, gunakan tombol **Hasil Perbaikan** yang sama untuk memilih
**Berhasil Diperbaiki** atau **Tidak Dapat Diperbaiki**. Hasil akhir harus dicatat
pada atau setelah waktu Service Keluar. Tanggal pengiriman tetap tersedia pada
detail, daftar, cetak, dan Excel. Filter status Service Keluar tersedia pada
Staff dan Admin. Edit metadata selama Service Keluar tidak boleh mengisi tanggal
selesai atau menghapus nama teknisi awal. Bukti struk dapat diunggah melalui
tindakan Service luar seperti alur sebelumnya.

Fitur Service Keluar membutuhkan migrasi aditif pada `tb_perbaikan_barang`:
menambahkan `service_keluar` pada urutan terakhir ENUM status dan kolom nullable
`tanggal_service_keluar DATETIME`. Tidak mengubah status atau hasil laporan lama.
Sebelum migrasi, pilihan baru dinonaktifkan dan hasil lama tetap dapat disimpan.

Preflight berikut hanya membaca metadata dan jumlah baris:

```powershell
C:\xampp\php\php.exe Database/migrate_service_keluar.php --preflight
```

Setelah mendapat persetujuan perubahan struktur database, jalankan `--apply`
dengan `--database` dan `--server` yang persis sama dengan keluaran preflight,
lalu jalankan `--verify`. Migrasi menolak definisi kolom yang berbeda dari kontrak
dan tidak menjalankan ulang DDL jika skema sudah siap. Tidak diperlukan restart.

## Mengoreksi status melalui Edit Perbaikan

Staff dapat membuka **Perbaikan Barang → Edit → Status Perbaikan** untuk
mengoreksi komunikasi atau hasil yang salah. Pilih Diajukan, Proses, Service
Keluar, Selesai, atau Tidak Dapat Diperbaiki, sesuaikan tanggal yang ditampilkan,
lalu **Simpan Perubahan** dan konfirmasi perubahan status.

Kondisi barang dan penyerahan terkait mengikuti hasil koreksi:

| Status | Kondisi barang |
| --- | --- |
| Diajukan / Proses / Service Keluar | Dalam Perbaikan |
| Selesai | Bekas |
| Tidak Dapat Diperbaiki | Rusak |

Status terbuka mengosongkan `tanggal_selesai`. Status final mewajibkan tanggal
dan jam hasil yang tidak mendahului laporan atau pengiriman Service Keluar.
Service Keluar menetapkan tindakan Service luar dan mewajibkan waktu pengiriman.
Jika tindakan dikoreksi menjadi Service sendiri, tanggal Service Keluar dihapus;
jika tetap Service luar, tanggal pengiriman dapat dipertahankan atau dikoreksi.
Nama teknisi, unit pelapor, lokasi barang, dan bukti struk sebelumnya dipertahankan,
kecuali pengguna mengunggah bukti pengganti. Bukti baru divalidasi sebagai gambar
maksimal 2 MB dan dibuang bila transaksi database gagal.

Perubahan laporan, kondisi penyerahan, dan kondisi master barang memakai satu
transaksi. Menu Barang Rusak, detail/list Staff dan Admin, cetak, Excel, dan
ringkasan terkait membaca status/kondisi yang sudah dikoreksi. Formulir yang
dibuka sebelum perubahan oleh pengguna lain ditolak agar tidak menimpa hasil baru.
Modal Hasil Perbaikan tetap tidak menimpa hasil final; koreksi dilakukan melalui Edit.

Riwayat lama juga boleh dikoreksi. Kondisi setiap penyerahan mengikuti laporan
terakhir untuk penyerahan tersebut. Data Barang hanya disinkronkan bila laporan
yang diedit merupakan laporan terbaru sebelum atau sesudah koreksi tanggal;
kondisinya mengikuti laporan terbaru sesudah edit (`tanggal_lapor`, lalu
`perbaikan_id` terbesar). Dengan demikian koreksi riwayat tidak menimpa kondisi
dari laporan yang lebih baru atau memindahkan lokasi barang.

Verifikasi terisolasi: `C:\xampp\php\php.exe docs/test_edit_perbaikan.php`.
Untuk preview dan pengujian browser desktop/tablet/ponsel:
`C:\xampp\php\php.exe docs/test_edit_perbaikan.php --preview`, lalu
`node docs/test_edit_perbaikan_browser.cjs`. Tidak ada penulisan database aplikasi.
