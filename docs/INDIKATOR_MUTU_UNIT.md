# Indikator Mutu Unit IT

Menu **Indikator Mutu Unit** berada tepat setelah **Portal Tiket IT** pada sidebar Staff dan Kepala Ruangan. Pada dashboard Staff, menu berada di dalam **Master Data**.

- Staff: `staff/dashboard_staff.php?unit=indikator_mutu_unit`.
- Kepala Ruangan: `admin/dashboard_admin.php?unit=indikator_mutu_unit`.

Kedua rute menampilkan halaman utama bersama di `staff/unit/indikator-mutu-unit/page.php` melalui router dashboard. Saat rute aktif, menu mendapatkan kelas `active` dan `aria-current="page"`; grup Master Data pada Staff terbuka dan Dashboard tidak ikut tersorot. Parameter tambahan pada rute tidak mengubah penanda aktif.

Akses mengikuti autentikasi dan peran dashboard. Akses langsung ke file halaman ditolak dengan HTTP 403.

## IR-43: Halaman utama dengan navigasi tab

Judul halaman utama adalah **Rekapitulasi Indikator Mutu Unit IT**. Tepat di bawah judul terdapat dua tab horizontal:

- **Input Harian**: aktif secara default pada setiap pembukaan halaman, menampilkan pemilih tanggal dan area pencatatan harian.
- **Laporan Bulanan**: menampilkan pemilih bulan, area rekapitulasi bulanan, serta evaluasi dan tindak lanjut.

Perpindahan tab dilakukan oleh JavaScript lokal tanpa reload halaman atau permintaan jaringan. Panel tetap berada di DOM sehingga pilihan tanggal/bulan tidak hilang saat berpindah tab. Tab aktif menggunakan teks marun, latar merah muda, dan garis bawah marun.

Tab menggunakan atribut ARIA (`tablist`, `tab`, `tabpanel`, `aria-selected`, `aria-controls`) dan mendukung keyboard: Tab menuju tab aktif, panah kiri/kanan berpindah tab, Home ke Input Harian, End ke Laporan Bulanan, serta Enter/Space untuk memilih tombol. Panel yang tidak aktif disembunyikan. Tanpa JavaScript, Input Harian tetap terlihat dan pesan meminta pengguna mengaktifkan JavaScript.

Implementasi: `assets/dist/css/indikator-mutu-unit.css` dan `assets/dist/js/indikator-mutu-unit.js`, digunakan bersama oleh kedua dashboard.

IR-43 menyediakan halaman induk dan wadah antarmuka tab. Formulir penyimpanan harian, sumber data rekap, target indikator, rumus capaian, dan proses evaluasi belum ditentukan. Kedua panel menampilkan status ketersediaan fitur secara jelas; pemilih periode belum mengambil atau menyimpan data. Tidak ada perubahan database.

## IR-44: Instalasi skema database

Instalasi berhasil dijalankan pada **2 November 2026**, di **192.168.1.108:3306 / it-rspi**, MariaDB **10.4.32**. Keempat tabel menggunakan **InnoDB** dan `utf8mb4_general_ci`:

| Tabel | Constraint utama |
| --- | --- |
| `master_petugas` | `jabatan ENUM('PIC Data', 'Pengumpul Data', 'Kepala Unit IT')` |
| `master_indikator` | `target_operator ENUM('<', '<=', '=', '>=', '>')`, `target_nilai DECIMAL(5,2)` |
| `rekap_mutu_harian` | `unique_harian (id_indikator, tanggal)` dan FK ke indikator |
| `rekap_mutu_bulanan` | `unique_bulanan (id_indikator, periode_bulan, periode_tahun)`, satu FK indikator dan tiga FK petugas |

DDL mengikuti kolom, default, dan nullability yang diberikan pada IR-44. Tambahan eksplisit adalah engine/charset serta tiga CHECK yang mengikuti daftar ENUM. Saat pemeriksaan, mode SQL server tidak memuat `STRICT_TRANS_TABLES`/`STRICT_ALL_TABLES`; CHECK mencegah ENUM tidak valid disimpan sebagai nilai kosong meskipun koneksi tidak strict. Tidak ada perubahan konfigurasi server atau mode SQL global.

ID pengumpul, PIC, dan kepala unit merupakan referensi ke `master_petugas.id_petugas`, terpisah dan nullable sesuai spesifikasi. FK menjaga keberadaan ID; pencocokan jabatan dengan kolom penanggung jawab perlu dilakukan aplikasi saat fitur penyimpanan dibuat. FK menggunakan perilaku default RESTRICT; data master yang masih dirujuk tidak dapat dihapus. `unit_id` tetap VARCHAR tanpa FK tambahan.

Berkas instalasi: [2026-11-02_indikator_mutu_unit.sql](../Database/2026-11-02_indikator_mutu_unit.sql). Jalankan installer CLI dari root proyek:

```powershell
# Pemeriksaan target, tanpa DDL (juga menjadi perilaku default).
& C:\xampp\php\php.exe Database/install_indikator_mutu.php --preflight
# Instalasi pertama saja; sudah dijalankan untuk IR-44.
& C:\xampp\php\php.exe Database/install_indikator_mutu.php --apply
# Audit skema dan jumlah baris, tanpa menulis data.
& C:\xampp\php\php.exe Database/install_indikator_mutu.php --verify
```

Installer menetapkan host dan nama database sesuai IR-44, memakai kredensial dari konfigurasi lingkungan, dan memeriksa dukungan InnoDB serta validasi FK/CHECK sebelum DDL. Instalasi ditolak jika salah satu nama tabel sudah ada, termasuk kondisi parsial. Tidak ada `DROP TABLE`, `ALTER TABLE`, atau `IF NOT EXISTS` yang menyamarkan benturan skema. DDL tidak dapat di-rollback sebagai satu transaksi; bila terjadi kegagalan parsial, tabel yang sudah terbentuk dipertahankan untuk diperiksa, tanpa penghapusan otomatis.

Verifikasi: **54 pemeriksaan pada database lokal sementara** lulus, mencakup ENUM valid/tidak valid dalam mode strict dan non-strict, kelima FK, pencegahan duplikasi harian/bulanan, perlindungan master yang dirujuk, default, presisi desimal, serta penolakan instalasi parsial/ulang. Database pengujian dihapus setelah selesai. Jalankan ulang pengujian terisolasi dengan:

```powershell
& C:\xampp\php\php.exe docs/test_indikator_mutu_schema.php
```

Audit target dilakukan dengan pembacaan metadata dan jumlah baris; tidak ada INSERT data uji pada target. Saat instalasi selesai, keempat tabel memiliki **0 baris**. Bukti berisi definisi `SHOW CREATE TABLE`, relasi, indeks, CHECK, jumlah baris, dan hash SQL: [hasil instalasi IR-44](verifikasi/2026-11-02_IR-44_install.json).

Instalasi skema belum menghubungkan kedua tab IR-43 dengan proses penyimpanan atau pelaporan.
