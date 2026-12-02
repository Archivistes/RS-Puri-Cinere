# Dashboard Rawat Jalan RS Puri Cinere

Aplikasi Fase 4 memakai PHP native, PDO_PGSQL, PostgreSQL, dan antarmuka dari mockup Opus yang disetujui. Proses bisnis yang diimplementasikan adalah pencatatan laporan per poliklinik dan shift, dengan rincian praktik per dokter. Tampilan memakai foto RS Puri Cinere dan font lokal. Animasi ringan mengikuti preferensi perangkat.

## Penggunaan dan hak akses

- **Petugas Poli** masuk dengan akun bersama, memilih shift Pagi atau Sore, dan membuka poliklinik yang terjadwal. Petugas dapat mengisi, membaca, mengubah, atau menghapus laporan hari ini. Riwayat laporan dapat dibaca.
- **Admin** membaca daftar laporan dan rincian seluruh poli. Grafik Pasien Terlayani memakai empat periode kalender. Statistik kelengkapan dan kehadiran memperlihatkan kondisi tanggal yang dipilih.
- Formulir memvalidasi kehadiran, jam praktik, jumlah pasien, dan panjang catatan. Penghapusan meminta konfirmasi. PHP memakai prepared statement, token CSRF, transaksi PostgreSQL, dan pengecekan versi laporan.

## Menjalankan demo Windows

Dari folder proyek, jalankan skrip PowerShell berikut. Jika PHP dan PostgreSQL sudah ada di PATH, parameter lokasi dapat dihilangkan.

~~~powershell
.\Mulai-Demo.ps1 -Php 'C:\path\to\php.exe' -PgBin 'C:\Program Files\PostgreSQL\18\bin'
~~~

PHP memerlukan ekstensi PDO_PGSQL. Skrip membuat klaster demo lokal jika diperlukan dan menampilkan kata sandi demo. Buka [127.0.0.1:8795](http://127.0.0.1:8795/) dan gunakan akun **admin.demo** atau **petugas.poli**. Jika klaster demo sudah berjalan pada port 55437, tambahkan parameter `-UseRunningDemo` dan `-DemoDir` yang menunjuk ke direktori demo itu. Dengan opsi ini, kata sandi akun yang berjalan tetap berlaku. Gunakan `-WebPort` untuk memilih port PHP yang berbeda.

## Menyambungkan PostgreSQL secara manual

1. Buat database melalui `sql/00_database.sql`. Sambungkan ke database baru sebagai pemilik skema dan jalankan `sql/01_skema.sql` serta `sql/02_data_demo.sql`. Jika tersedia, salinan `sql/export_demo_fase4.sql` dapat dipakai sebagai pengganti kedua skrip itu untuk memulihkan snapshot demo.
2. Buat role LOGIN `dashboard_app` tanpa hak superuser, CREATEDB, atau CREATEROLE. Tetapkan kata sandi role dengan `\password dashboard_app` di psql. Jalankan `sql/04_hak_akses.sql`. Aktifkan kata sandi akun demo melalui `scripts/demo-password.php` memakai koneksi pemilik skema dan variabel `POLI_DEMO_PASSWORD`. Hash pada ekspor dinonaktifkan sebelum ekspor dibagikan.
3. Tetapkan `POLI_DSN`, `POLI_DB_USER`, dan `POLI_DB_PASSWORD` pada lingkungan PHP. `config/database.php` membaca variabel tersebut, dengan DSN standar `pgsql:host=127.0.0.1;port=5432;dbname=dashboard_poli`. Jalankan `php -S 127.0.0.1:8795 -t public`. Setel `POLI_DEMO=1` untuk menampilkan penanda pada data demo.

Untuk instalasi operasional, arahkan document root ke `public`, jalankan web server produksi melalui HTTPS, dan setel `POLI_HTTPS=1`. App memakai tabel Fase 3 yang sama. Saat laporan baru disimpan, PostgreSQL mengaitkan `laporan` dan `detail_kinerja` dengan `penugasan` yang sesuai dengan poli, tanggal, dan shift.
