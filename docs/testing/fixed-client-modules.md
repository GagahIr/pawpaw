# Laporan script pengujian modul Client 3, 5, dan 6

Acuan: [FIX_Test Case_PawPaw](https://docs.google.com/spreadsheets/d/1RyzOjtuJfcQ0u6AIVS_Kiy4MBJ6ZEMR5dTGvDpikSG8/edit), tab CL_MOD_03_Pencarian Klinik, CL_MOD_05_Riwayat Klinik, dan CL_MOD_06_Profile & Suspend Client. Disusun 7 Desember 2026.

Branch: `testing/script-unit-e2e-dan-integration-testing`. Dasar pekerjaan adalah commit `75a03d4` dari branch tujuan yang sudah berisi perubahan tampilan. Script menggunakan implementasi terbaru pada branch ini, bukan tampilan lama di `test/client-clinic-booking-history`.

## Ringkasan berdasarkan jenis

| Jenis | File | Jumlah kasus termasuk dataset | Cakupan |
| --- | --- | ---: | --- |
| Unit / PHPUnit | `tests/Unit/Client/FakeBookingLimitTest.php` | 6 | Middleware batas fake booking: 0, 2, 3, 4 diizinkan; 5, 6 diblokir. Request, redirect, dan next diisolasi tanpa aplikasi/database. |
| Integration / PHPUnit | `tests/Feature/Client/FixedModules/ClinicSearchTest.php` | 11 | SEARCH_001–005: kartu, pencarian nama/alamat, kategori, empty state, seluruh status mitra tidak layak. |
| Integration / PHPUnit | `tests/Feature/Client/FixedModules/BookingHistoryTest.php` | 17 | HISTORY_001–006: daftar aktif, tiap status riwayat di kedua halaman, detail, gabungan filter, pembatalan dan kepemilikan. |
| Integration / PHPUnit | `tests/Feature/Client/FixedModules/ProfileTest.php` | 9 | PROF_001–004: simpan profil+avatar, password dan login ulang, validasi data duplikat/telepon/file, password salah/konfirmasi berbeda. |
| Integration / PHPUnit | `tests/Feature/Client/FixedModules/FakeBookingRestrictionTest.php` | 15 | PROF_005–006: batas banner 2/3/4 dan blokir 5/6 pada enam rute operasional. |
| E2E / Playwright | `tests/e2e/client/clinic-search.spec.ts` | 6 | SEARCH_001–005 melalui browser, termasuk pencarian nama dan alamat terpisah. |
| E2E / Playwright | `tests/e2e/client/booking-history.spec.ts` | 7 | HISTORY_001–006, dengan tab dan halaman riwayat sebagai tes terpisah. |
| E2E / Playwright | `tests/e2e/client/profile-restrictions.spec.ts` | 13 | PROF_001–006, termasuk avatar navbar tanpa reload, login ulang, validasi file/data, banner dan blokir. |

Total rancangan: **6 unit, 52 integration, dan 26 E2E**. Angka PHPUnit dihitung dari metode dan dataset sumber; belum merupakan jumlah tes yang berhasil dieksekusi. Playwright telah mengonfirmasi penemuan 26 tes.

Unit test tidak dipaksakan untuk modul 3/5: logika pencarian dan riwayat saat ini terhubung dengan Eloquent/database. Memanggil Action yang memakai database tetap diklasifikasikan sebagai integration. Tes Unit/ExampleTest.php dan tests/e2e/example.spec.ts bawaan tidak dihitung sebagai cakupan PawPaw; konfigurasi Playwright menjalankan folder client saja.

## Pemetaan acuan

| ID | Pemeriksaan yang ditambahkan |
| --- | --- |
| SEARCH_001 | Nama, alamat, kategori, jumlah hasil, tautan detail klinik aktif/terverifikasi. |
| SEARCH_002 | Nama dan alamat; ringkasan kata kunci; pembatasan hasil. |
| SEARCH_003 | Grooming/Pet Hotel dan kembali ke Semua. Expected result registrasi dalam sheet diperlakukan sebagai salah salin; tidak mengubah spreadsheet. |
| SEARCH_004 | Kata kunci tidak ada, pesan Klinik belum ditemukan, tanpa kartu hasil. |
| SEARCH_005 | Pending, rejected, inactive, suspended, status expired, tanggal berlangganan kedaluwarsa. Setiap vendor memiliki layanan aktif agar penolakan bukan disebabkan layanan tidak tersedia. |
| HISTORY_001 | Pending/confirmed milik sendiri; informasi kartu, jadwal dan harga; tanpa booking akun lain. |
| HISTORY_002 | Completed/cancelled/rejected/pending kedaluwarsa di tab Riwayat dan /history. |
| HISTORY_003 | Informasi klinik, layanan, jadwal, harga dan status dalam detail; buka/tutup modal diuji lewat browser. |
| HISTORY_004 | Gabungan kata kunci/status/jenis/tanggal/urutan; badge empat filter lanjutan; membalik urutan hasil. |
| HISTORY_005 | Modal konfirmasi, toast sukses persis, status database cancelled, perpindahan ke riwayat dan persistensi setelah refresh. |
| HISTORY_006 | UI confirmed tanpa tombol batal; pemanggilan langsung confirmed/completed/booking akun lain ditolak dan status tidak berubah. Pengujian aksi langsung berada di integration. |
| PROF_001 | Nama/username/telepon/avatar disimpan; file WebP ada; toast sukses; browser memeriksa avatar navbar tanpa reload dan persistensi. |
| PROF_002 | Hash bcrypt berubah; password lama tidak cocok, password baru cocok; logout dan login aktual memakai password baru. |
| PROF_003 | Email/username duplikat, telepon pendek, PDF dan gambar 3 MB; pesan spesifik; data lama tetap. |
| PROF_004 | Password saat ini salah dan konfirmasi berbeda, pesan spesifik, hash tidak berubah/login lama tetap berhasil. |
| PROF_005 | Banner pada hitungan 3/4; tidak muncul pada 2; dashboard tetap terbuka, password tetap. Post-condition password lama pada sheet diverifikasi meskipun tidak terkait langsung dengan banner. |
| PROF_006 | Batas 5/6, dashboard/clinic/booking/my-bookings/history/profile ditolak; halaman blokir menampilkan alasan dan kontak banding; tidak ada booking yang dibuat. |

## Menjalankan

Prasyarat: PHP 8.5, Composer, ekstensi SQLite/GD/mbstring, Node, dan dependensi dari lockfile proyek. Dependensi aplikasi tidak diubah.

```bash
composer install
npm ci
vendor/bin/phpunit --testsuite Unit --group fixed-modules
vendor/bin/phpunit --testsuite Feature --group fixed-modules
npm run build
npx playwright install chromium
npx playwright test --project=chromium
```

Windows dapat memakai `php vendor/phpunit/phpunit/phpunit` sebagai pengganti `vendor/bin/phpunit`. Lihat daftar E2E tanpa server melalui `npx playwright test --list`.

Workflow `.github/workflows/fixed-client-tests.yml` tersedia untuk **Run workflow** secara manual di GitHub Actions. Workflow menyiapkan PHP 8.5, dependensi, aset, Chromium, lalu menjalankan unit/integration/E2E dan menyimpan laporan browser. Workflow tidak menerbitkan aplikasi.

## Isolasi data E2E

Playwright selalu menjalankan server sendiri di `127.0.0.1:8765`, tanpa memakai ulang server yang sedang berjalan. Environment database menunjuk hanya ke `tests/e2e/.runtime/database.sqlite`. Guard PHP memeriksa APP_ENV=testing, koneksi SQLite, path database tepat, dan DB_URL kosong sebelum migrasi/pembuatan fixture. Seluruh storage E2E juga diarahkan ke `.runtime/storage`. Folder runtime diabaikan Git.

Pembuatan fixture hanya melalui CLI; tidak ada endpoint pengaturan data pada rute aplikasi. Fixture membuat akun baru per tes dan memakai login browser sesungguhnya. Reset memakai migrate:fresh hanya pada database E2E khusus, setelah guard konfigurasi lolos. Integration memakai RefreshDatabase dan konfigurasi SQLite in-memory dari phpunit.xml.

## Validasi dan batas hasil saat ini

- `npm ci --ignore-scripts`: berhasil.
- `npx playwright test --list`: berhasil, 26 tes dalam tiga file.
- Pemeriksaan parser sintaks PHP (php-parser dengan grammar PHP 8.4) pada sepuluh file PHP baru: berhasil. Ini bukan `php -l` atau eksekusi PHPUnit.
- Pemeriksaan sintaks Node pada berkas .mjs dan pemeriksaan path runtime: berhasil.
- Pemeriksaan tipe TypeScript pada konfigurasi dan seluruh script E2E baru: berhasil; sintaks workflow YAML juga valid.
- `git diff --check`: berhasil.
- PHPUnit, route:list, dan Laravel Pint belum dapat dijalankan: PHP/Composer/vendor belum tersedia pada lingkungan pengerjaan.
- `npm run build`: gagal karena aset Flux dan PowerGrid dari vendor Composer belum tersedia.
- Eksekusi E2E: berhenti saat startup karena manifest build belum ada. Belum ada hasil browser PASS/FAIL untuk fitur aplikasi.
- Push: percobaan dry-run ditolak karena autentikasi GitHub belum tersedia. Commit lokal dan patch pengiriman disiapkan; hasil ini belum berarti kode sudah ada di GitHub.

### Ketidaksesuaian aplikasi yang sengaja tetap diuji

GetHistoryBookingsAction pada dasar branch hanya mengambil completed/cancelled/rejected, sedangkan HISTORY_002 menuntut kedaluwarsa juga muncul di /history. Dataset pending kedaluwarsa pada tes /history sengaja mempertahankan ekspektasi spreadsheet dan diperkirakan gagal sampai implementasi diperbaiki. Tes tidak di-skip atau diubah agar sesuai perilaku lama. Source aplikasi tidak diubah dalam pekerjaan penyusunan script ini.

Semua ID telah dipetakan ke script, tetapi klaim kesesuaian akhir dan status PASS memerlukan eksekusi PHPUnit serta browser pada runtime yang lengkap.
