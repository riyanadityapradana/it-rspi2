# Login IT-RSPI

Form `main_login/form_login.php` menggunakan username/password dan token CSRF, tanpa CAPTCHA atau jeda setelah percobaan gagal. Jika password salah, pengguna menerima pesan kesalahan dan dapat langsung mencoba kembali. Form mempertahankan username, mengosongkan password, dan menampilkan tombol Login yang aktif.

Server tidak membuat atau membaca reservasi pembatasan login. Catatan blokir lama di `storage/login-security/attempts.sqlite` tidak menghalangi percobaan baru. Login tidak membutuhkan GD, PDO SQLite, atau direktori penyimpanan pembatasan.

Token CSRF, validasi input, query username dengan parameter terikat, dan `password_verify` tetap berlaku. Spasi yang menjadi bagian password dipertahankan. Variabel `$loginUsername` dan `$loginPassword` terpisah dari kredensial koneksi database agar tidak tertimpa saat `koneksi.php` dimuat.

Login berhasil merotasi ID sesi dan menyimpan identitas pengguna, lalu mengarahkan **Staff** ke dashboard staff dan **Kepala Ruangan** ke dashboard admin. Role lain ditolak sebelum sesi pengguna dibuat. Pesan username/password salah menggunakan pesan yang sama.

Form, token, dan respons login menggunakan header tanpa cache. Tombol dinonaktifkan hanya selama pengiriman formulir untuk mencegah klik ganda; halaman yang dimuat setelah kegagalan langsung mengaktifkannya kembali. Pendaftaran Staff dan calon pegawai tetap tersedia melalui modal registrasi.

## Portal Tiket publik

Portal Tiket tetap menggunakan helper CAPTCHA, renderer PNG, dan pembatasan percobaan dari `main_login/login_security.php`, dengan sesi dan penyimpanan terpisah di `storage/portal-security/`. Helper tersebut tetap memerlukan GD dan PDO SQLite untuk portal. Rincian alurnya ada di [dokumentasi portal](PORTAL_TIKET_LAYANAN_IT.md#captcha-sebelum-akses-portal-publik).

## Verifikasi

Jalankan dari direktori proyek:

```powershell
C:\xampp\php\php.exe docs/test_login_security.php
```

Pengujian memakai salinan sementara, sesi sendiri, penyimpanan SQLite terisolasi, dan koneksi pengguna simulasi; database aplikasi asli tidak diakses. Cakupannya meliputi form tanpa CAPTCHA, pengulangan password salah tanpa jeda, blokir lama yang diabaikan, CSRF, kedua role, rotasi sesi, password dengan spasi, SQL injection, login tanpa penyimpanan pembatasan, serta helper CAPTCHA dan jeda Portal Tiket.
