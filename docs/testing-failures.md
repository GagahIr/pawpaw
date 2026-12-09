# Catatan kegagalan pengujian PawPaw

Pembaruan: 10 Desember 2026. Branch: `testing/script-unit-e2e-dan-integration-testing`.

Identitas temuan menggunakan aktor, modul, ID TC, serta baris spreadsheet jika ID berulang. Acuan: [spreadsheet final](https://docs.google.com/spreadsheets/d/1RyzOjtuJfcQ0u6AIVS_Kiy4MBJ6ZEMR5dTGvDpikSG8/edit).

## Temuan terbuka

| Aktor | Modul | TC / skenario | Hasil gagal terakhir | Perilaku yang ditemukan | Batas kesimpulan |
| --- | --- | --- | --- | --- | --- |
| Owner | Registrasi | TC_REG_004 — kontak Owner sama dengan Mitra yang belum tersimpan | 2 unit dan 2 integration | Server menerima email/telepon yang sama sebelum data Mitra tersimpan. | UI tetap menampilkan konflik dan menonaktifkan tombol. Temuan sesi sebelumnya, tidak diuji ulang pada paket management. |
| Owner | Login | TC_LOG_007 — countdown dan tombol saat lockout | 1 E2E | Countdown tidak tampil dan tombol Masuk tetap aktif; browser mencatat `missing ) after argument list` dan `seconds is not defined`. | Server memblokir percobaan keenam dan login pulih setelah TTL habis. Temuan sesi sebelumnya, tidak diuji ulang pada paket management. |
| Owner | Dashboard | TC_DSBR_001 — baris 10, grafik bulanan pada tanggal kustom | 1 integration dan 1 E2E | Rentang kustom tanggal 1–4 bulan berjalan menghasilkan ringkasan Rp410.000, tetapi grafik bulanan memasukkan Rp100.000 dari bulan sebelumnya sehingga total Rp510.000. | Grafik bulanan memperluas rentang ke enam bulan. Terhadap spreadsheet, grafik seharusnya mengikuti rentang terpilih; keputusan desain perlu ditinjau saat penanganan. |
| Owner | Operations | TC_OPS_004 — jam terbalik, sama, buka kosong, tutup kosong | 4 integration dan 4 E2E | Jam terbalik/sama diterima tanpa error validasi. Waktu kosong mencapai query PostgreSQL dan memicu SQLSTATE 22007; browser menerima HTTP 500. | Dua integration tercatat sebagai error aplikasi, bukan assertion failure. Tidak ada skip atau penurunan ekspektasi. |

Total yang masih terbuka berdasarkan hasil terakhir tercatat: **15 skenario gagal/error pada 4 identitas TC**. Ini bukan hasil pengujian ulang seluruh suite atau website deploy. Source aplikasi tidak diubah dalam pekerjaan penyusunan script ini.

## Paket Dashboard, Operations, dan Services Owner

| Jenis | Jumlah | Lolos | Assertion gagal | Error aplikasi |
| --- | ---: | ---: | ---: | ---: |
| Unit terisolasi | 23 | 23 | 0 | 0 |
| Integration PostgreSQL | 26 | 21 | 3 | 2 |
| E2E Chromium + PostgreSQL | 24 | 19 | 5 | 0 |
| Total | 73 | 63 | 8 | 2 |

Integration memakai `pawpaw_priority_test`; E2E memakai `pawpaw_e2e_priority_test`. Database pengembangan tidak direset. Unit memakai metode/aturan/policy produksi dengan dependensi diisolasi; unit tidak membuktikan transaksi, query, persistensi sesi, atau UI browser.

Kendala script yang sudah diperbaiki dan lolos pada pengujian ulang:

- Owner Operations TC_OPS_002: memeriksa tanggal tutup disabled dan label Tutup, bukan mencoba memilih tanggal yang diblokir. Profil klinik Client juga diperiksa.
- Owner Services TC_SERV_003: mencari teks judul di dalam dialog Flux, bukan mengasumsikan judul ber-role heading. Edit, konfirmasi hapus, dan soft delete lolos.

## Menjalankan paket

Unit dan integration: `php vendor/bin/phpunit -c phpunit.owner-management.xml`.

E2E: set `PAWPAW_E2E_DATABASE=pgsql`, `PAWPAW_E2E_OWNER_MANAGEMENT=1`, dan kredensial tes PostgreSQL melalui `PAWPAW_TEST_PG_*` sesuai environment, lalu jalankan `node node_modules/@playwright/test/cli.js test -c playwright.owner-management.config.ts`. Harness E2E mereset hanya database tes yang namanya diperiksa oleh bootstrap. Gunakan aset hasil `npm run build`.

Eksekusi browser awal ada di `tests/e2e/.runtime/owner-management-run.log`; hasil akhir menggabungkan skenario awal dengan pengujian ulang terkait pada `test-results/owner-management-rerun-e2e.xml` dan `test-results/owner-management-hours-e2e.xml`. Ringkasan hasil browser tersimpan di `test-results/owner-management-final-e2e-summary.json`; laporan PHP final ada di `test-results/owner-management-final-php.xml`. File hasil runtime diabaikan Git dan dapat hilang ketika dibersihkan; catatan ini menyimpan rekap yang perlu dibawa ke sesi selanjutnya.
