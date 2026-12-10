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

Rekap sebelum paket Profile Mitra, Manage Staff, dan Booking Owner: **15 skenario gagal/error pada 4 identitas TC**. Temuan paket workflow berikut dicatat terpisah setelah eksekusi final. Ini bukan hasil pengujian ulang seluruh suite atau website deploy. Source aplikasi tidak diubah dalam pekerjaan penyusunan script ini.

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

Unit dan integration: `php vendor/bin/phpunit -c tests/Config/PHPUnit/owner-management.xml`.

E2E: set `PAWPAW_E2E_DATABASE=pgsql`, `PAWPAW_E2E_OWNER_MANAGEMENT=1`, dan kredensial tes PostgreSQL melalui `PAWPAW_TEST_PG_*` sesuai environment, lalu jalankan `node node_modules/@playwright/test/cli.js test -c tests/Config/Playwright/owner-management.config.ts`. Harness E2E mereset hanya database tes yang namanya diperiksa oleh bootstrap. Gunakan aset hasil `npm run build`.

Eksekusi browser awal ada di `tests/e2e/.runtime/owner-management-run.log`; hasil akhir menggabungkan skenario awal dengan pengujian ulang terkait pada `test-results/owner-management-rerun-e2e.xml` dan `test-results/owner-management-hours-e2e.xml`. Ringkasan hasil browser tersimpan di `test-results/owner-management-final-e2e-summary.json`; laporan PHP final ada di `test-results/owner-management-final-php.xml`. File hasil runtime diabaikan Git dan dapat hilang ketika dibersihkan; catatan ini menyimpan rekap yang perlu dibawa ke sesi selanjutnya.

## Temuan paket Profile Mitra, Staff, dan Booking Owner

| Aktor | Modul | TC / skenario | Hasil yang belum lolos | Perilaku dan batas kesimpulan |
| --- | --- | --- | --- | --- |
| Owner | Profile Mitra | TC_PROF_005 — upload PDF | 1 error integration + 1 E2E gagal | Komponen memanggil `temporaryUrl()` sebelum menolak file PDF, sehingga muncul `FileNotPreviewableException` dan HTTP 500. PNG/JPEG/WebP, batas ukuran, serta penjagaan Front Office diperiksa terpisah. |
| Owner | Booking Klinik | TC_BOOK_CLI_001 — badge pending | 1 integration + 1 E2E gagal | Satu pending + satu confirmed dihitung menjadi 2, padahal spreadsheet menyebut jumlah pending (seharusnya 1). Daftar/filter diuji terpisah. |
| Owner | Booking Klinik | TC_BOOK_CLI_002 — badge setelah konfirmasi | 1 integration + 1 E2E gagal | Setelah pending terakhir dikonfirmasi, action penghitung mengembalikan 2, seharusnya 0. Konfirmasi, penyelesaian, toast, DB, dan status Client tetap lolos. |
| Owner | Booking Pet Hotel | TC_BOOK_HTL_001 — badge pending | 1 integration + 1 E2E gagal | Penghitung memasukkan confirmed: hasil 2, seharusnya 1. |
| Owner | Booking Pet Hotel | TC_BOOK_HTL_002 — badge setelah konfirmasi | 1 integration + 1 E2E gagal | Penghitung masih 2, seharusnya 0; transisi booking dan tampilan Client lolos. |
| Owner | Booking Grooming | TC_BOOK_GRM_001 — badge pending | 1 integration + 1 E2E gagal | Penghitung memasukkan confirmed: hasil 2, seharusnya 1. |
| Owner | Booking Grooming | TC_BOOK_GRM_002 — badge setelah konfirmasi | 1 integration + 1 E2E gagal | Penghitung masih 2, seharusnya 0; transisi booking dan tampilan Client lolos. |
| Owner | Profile Mitra | TC_PROF_003 — sesi setelah ganti subdomain | 1 E2E gagal terkait environment | Slug dan URL redirect benar, tetapi cookie lokal host-only (`SESSION_DOMAIN` kosong/null) tidak berlaku pada subdomain baru sehingga berakhir di login. Tidak cukup bukti untuk menyebutnya bug website deploy. Ekspektasi tetap dipertahankan; akses ulang setelah login baru diperiksa. |

Temuan badge perlu ditinjau terhadap definisi pending pada spreadsheet: source saat ini menghitung pending **dan** confirmed. Ini bukan kegagalan transisi booking atau bukti double booking. Pada browser, badge juga tidak diperbarui langsung oleh perubahan tabel; integration di atas memastikan perbedaannya tetap ada pada penghitungan server.

Kendala script/environment yang sudah ditangani, bukan dicatat sebagai bug aplikasi:

- Model unit diberi format tanggal eksplisit agar casting tidak mengambil format dari koneksi database; larangan koneksi tetap aktif.
- Booking selesai diperiksa pada tab Riwayat di `/my-bookings`.
- Assertion delete staff disesuaikan dengan hard delete aktual; spreadsheet hanya mensyaratkan data terhapus.
- Fixture profil pribadi lama memakai Mitra approved dan subscription aktif agar memenuhi prasyarat akses halaman.
- Upload browser memakai disk lokal tes yang nyata; batas upload proses PHP dinaikkan agar validasi aplikasi maksimal 2 MB dapat diuji.
- Field `wire:model.blur` diselesaikan sebelum pemanggilan negatif; respons 403/404 tetap diperiksa tepat.
- Filter tanggal PowerGrid dikirim setelah kalender ditutup. Form profil pribadi mengisi nomor telepon wajib.

Seluruh temuan berasal dari source lokal yang diuji. Tidak ada perubahan source aplikasi atau penurunan ekspektasi untuk membuat suite hijau. Rincian cakupan/file per TC ada di `docs/owner-workflow-testing.md`.

Hasil akhir paket workflow: **164 skenario, 149 lolos, 15 gagal/error**. Rinciannya: unit 49/49 lolos; integration 66/73 lolos (6 assertion gagal, 1 error aplikasi); E2E 34/42 lolos (8 assertion gagal, termasuk 1 terkait environment sesi). Tidak ada skip.

Akumulasi temuan terbuka yang perlu dibawa ke sesi berikutnya: **29 skenario gagal/error aplikasi pada 11 identitas TC**, ditambah **1 E2E terkait environment pada 1 identitas TC**. Jumlah keseluruhan **30 skenario pada 12 identitas TC** mencakup hasil terakhir dari paket berbeda, bukan satu pengujian ulang seluruh suite. Empat identitas TC dari paket sebelumnya tetap terbuka dan tidak diuji ulang pada paket workflow.

## Super Admin: Login, Dashboard, Manage Users — 10 Desember 2026

Hasil terbaru per skenario dari beberapa eksekusi lokal: unit **20 lolos**; integration PostgreSQL **44 lolos, 2 assertion gagal, 1 error**; E2E Chromium/PostgreSQL **32 lolos, 3 gagal**. Total **102 tes otomatis pada 17 identitas TC**, tanpa skip. Ini bukan satu eksekusi atau bukti seluruh cakupan TC lengkap. Temuan Owner di atas tidak diuji ulang dan tetap merupakan hasil historis.

| Aktor | Modul | TC / skenario | Hasil terakhir belum lolos | Bukti dan batas kesimpulan |
| --- | --- | --- | --- | --- |
| Super Admin | Login | TC_LOG_004 — pesan percobaan kelima | 1 integration + 1 E2E | Percobaan kelima sudah menampilkan `auth.throttle`, sedangkan spreadsheet meminta `auth.failed` pada percobaan 1–5. Penolakan percobaan keenam, banner, countdown, dan login setelah TTL diperiksa terpisah dan lolos. |
| Super Admin | Manage Users | TC_USER_004 — akun tanpa booking | 1 integration + 1 E2E | Row akun hilang permanen, tidak tersisa dengan `deleted_at` seperti soft delete yang diminta spreadsheet. Browser menerima HTTP 404 setelah aksi; modal tetap terbuka, toast tidak tampil, dan tabel belum diperbarui. Akar HTTP 404 belum diisolasi; hard delete didukung inspeksi DB dan source `User` tanpa `SoftDeletes`. |
| Super Admin | Manage Users | TC_USER_004 — Client memiliki booking Pet Hotel | 1 error integration + 1 E2E | PostgreSQL menolak penghapusan karena FK `bookings_pet_hotel_user_client_id_foreign` (SQLSTATE 23503); browser menerima HTTP 500. Source aplikasi tidak diubah. |

Tambahan batch ini: **6 tes gagal/error pada 2 identitas TC**. Akumulasi lintas paket menjadi **35 tes gagal/error aplikasi pada 13 identitas TC**, ditambah **1 E2E environment pada 1 identitas TC**; angka ini menggabungkan hasil terakhir berbeda waktu, bukan pengujian ulang seluruh proyek.

Klarifikasi pengguna untuk Super Admin Login TC_LOG_006: cukup pesan middleware `Akses ditolak.` dan HTTP 403, tidak harus teks itu pada halaman 403. Unit pesan middleware dan keempat variasi integration role/akun terhapus lolos. Kegagalan assertion UI teks sebelumnya tidak dipertahankan sebagai bug aplikasi.

Bug script yang sudah diperbaiki dan diuji ulang: akses MessageBag; pembacaan token CSRF; menunggu hidrasi menu logout dan popover tanggal. Kendala environment awal: OPcache worker PHP dan lokasi cache Chromium; sudah ditangani dalam harness tes tanpa pemasangan dependensi. Riwayat eksekusi awal tetap disimpan dengan asalnya dalam HTML, bukan dihitung sebagai kegagalan aplikasi terbaru.

Batas cakupan: unit hanya metode/aturan produksi yang dependensinya diisolasi; sesi, query dan persistensi diperiksa integration/browser. TC_USER_006 hanya membuktikan larangan hapus diri serta suspend otomatis; aksi suspend manual belum tersedia sebagaimana catatan spreadsheet, sehingga cakupannya parsial. Pembayaran dashboard memakai fixture DB, tidak menguji Midtrans; hanya gambar avatar demo eksternal diblokir.

Laporan otomatis: `test-results/reports/super-admin/index.html`; data mesin: `report-data.json` di folder yang sama. Hasil mentah, metadata branch/commit/perubahan lokal, screenshot dan trace: `test-results/runs/<run-id>/`. Integration awal: `2026-12-09T20-21-23-051Z-super-admin-998b97bb`; pengujian ulang integration terkait: `2026-12-10T01-18-38-296Z-super-admin-dae005a8` dan `2026-12-10T01-19-49-678Z-super-admin-85e22af0`. Browser awal yang valid: `2026-12-10T01-20-17-871Z-super-admin-e67fef04`; pengujian ulang terkait: `2026-12-10T01-27-27-439Z-super-admin-d744ad66`, `2026-12-10T01-29-57-848Z-super-admin-9e3dd83d`, dan `2026-12-10T01-33-21-942Z-super-admin-0fa70508`. Setiap hasil menyimpan waktunya sendiri; file runtime diabaikan Git.

Jalankan tes dan render HTML meskipun gagal: `node tests/reporting/run.mjs --batch super-admin`. Render ulang hasil tersimpan tanpa menjalankan tes: `node tests/reporting/run.mjs --report-all --batch super-admin`. Exit code kegagalan tes dipertahankan; render HTML berhasil tidak mengubah tes menjadi lolos.

## Penataan suite dan migrasi Laravel Dusk - 10 Desember 2026

Suite aktif dikelompokkan mengikuti best practice Laravel berdasarkan `<Jenis>/<Stakeholder>/<Modul>`: `tests/Unit` (terisolasi tanpa DB), `tests/Feature` (integration Laravel/Livewire/PostgreSQL), dan `tests/Browser` (E2E Laravel Dusk), ditambah `tests/Frontend` (Node JS tests), `tests/Support`, `tests/Config/PHPUnit`, dan `tests/Reporting`. Seluruh skrip historis—termasuk arsip Playwright lama dan 9 file integration prarefactor (yang merujuk route `logout` lama, kolom `user_clients.remember_token`, migration autentikasi lama, serta perubahan pesan/layout)—dipisahkan tanpa dihapus ke `tests/script_lama/` (`Playwright/` dan `Integration/`). Seluruh 24 folder kosong sisa pemindahan dan artefak runtime lama di `test-results/` sudah dibersihkan. Inventaris `tests/Reporting/inventory.json` memuat 150 identitas TC yang telah diverifikasi 100% cocok dengan spreadsheet final; jumlah ini tidak menyatakan seluruh cakupan TC lengkap. Discovery Dusk aktif: 146 skenario (38 Client, 73 Owner, 35 Super Admin).

Hasil terverifikasi terbaru per lapisan dari beberapa eksekusi (bukan satu full run tunggal pada seluruh source terakhir):

| Jenis | Lolos | Assertion gagal | Error | Skip | Sumber |
| --- | ---: | ---: | ---: | ---: | --- |
| Unit (seluruh suite aktif) | 116 | 2 | 0 | 0 | `2026-12-10T06-09-46-313Z-all-eaf0c83f` |
| Integration (seluruh suite aktif) | 282 | 14 | 5 | 0 | `2026-12-10T06-09-46-313Z-all-eaf0c83f` |
| Dusk E2E — Client (38) | 36 | 0 | 2 | 0 | `6ff7af08` + `c43582cd` + `37bcdd47` + `e0bb9399` |
| Dusk E2E — Owner (73) | 59 | 14 | 0 | 0 | `6ff7af08` + `7a82d214` + `b69119ba` + `06cace25` + `e0bb9399` |
| Dusk E2E — Super Admin (35) | 32 | 3 | 0 | 0 | `2026-12-10T04-08-30-236Z-all-6ff7af08` |
| Dusk E2E — Gabungan (146) | 127 | 17 | 2 | 0 | Gabungan 7 run Dusk terverifikasi di atas |
| Node: kalender, animasi, renderer laporan | 25 | 0 | 0 | 0 | `node --test tests/Frontend/*.test.mjs` |

Catatan provenance dan pemisahan kegagalan:
- Run terputus (`cbbf8c55` dan `06e25a97`) tidak memiliki hasil final, tidak digabungkan, dan artefak lamanya sudah dibersihkan.
- **Unit (2 gagal)**: hanya temuan aplikasi `Owner · Registrasi · TC_REG_004` (kontak email/telepon Owner sama dengan Mitra sebelum tersimpan).
- **Integration aktif (19 non-pass dari 301)**: **seluruh 19 non-pass** (14 gagal, 5 error) terpetakan ke TC spreadsheet dan merupakan temuan aplikasi/skema nyata; **0 error skrip lama** (9 file integration historis dipisahkan ke `tests/script_lama/Integration/`).
- **Dusk E2E (19 non-pass dari 146)**: seluruh kegagalan/error skrip sudah diperbaiki dan diverifikasi ulang. Sisa 19 non-pass terdiri atas **18 temuan aplikasi/skema** (Client: `/history` tidak memuat expired pending dan constraint PostgreSQL menolak subscription `expired`; Owner: 6 badge booking CLI/HTL/GRM, grafik bulanan Dashboard pada tanggal kustom, countdown/tombol lockout Login, 4 kasus jam operasional Operations, upload PDF Profile Mitra; Super Admin: throttle percobaan ke-5 `TC_LOG_004` serta hard delete/FK `TC_USER_004`) dan **1 kendala environment** (sesi cookie lokal host-only setelah perubahan subdomain pada `Owner · Profile Mitra · TC_PROF_003`).
- **Pemetaan inventaris**: `tests/Reporting/inventory.json` menautkan **87 dari 150 identitas TC** (`46` Unit, `87` Integration, `87` E2E; `142` pasangan TC × lapisan selain N/A belum memiliki hasil otomatis).

Perbaikan infrastruktur/skrip & clean code yang diterapkan dan diverifikasi ulang: penataan 1-to-1 `<Jenis>/<Stakeholder>/<Modul>` (`FakeBookingLimitTest` ke `Unit/Client/Profile`, `PriorityReservationTest` ke `Feature/Client/Reservation/ReservationTest`, `BookingConcurrencyTest` ke `Feature/Client/Reservation`, `SpreadsheetProfileTest` ke `Feature/Client/Profile/ProfileManagementTest`, `Owner/Auth` ke `Owner/Login`, `Owner/PersonalProfile` ke `Owner/ManageStaff`, `SuperAdmin` ke subfolder `Dashboard`/`Login`/`ManageUsers`, 3 file lintas-aktor aktif ke `Feature/Shared`, dan 9 file prarefactor + Playwright ke `tests/script_lama`); ekstraksi helper `livewireGet()`/`livewireSetLocal()` dan perbaikan anotasi tipe pada `DuskTestCase`; pemecahan rantai one-liner panjang pada tes Dusk Browser; pemformatan ulang `tests/Reporting/template.html`; serta dukungan `--inventory` dan deduplikasi berbasis kelas/file di `tests/Reporting/report.php`. Tidak ada perubahan source aplikasi.

Laporan gabungan HTML terverifikasi: `test-results/reports/all/index.html` (data mesin: `test-results/reports/all/report-data.json`, 565 skenario unik tanpa penghitungan ganda, 192 lampiran bukti valid).

Renderer menghasilkan HTML disertai peringatan ketika JUnit belum lengkap akibat proses terputus. Fase tanpa hasil valid tidak dianggap lolos. Perubahan working tree selama fase dicatat sebagai peringatan provenance. Screenshot, source halaman, console browser, JUnit, dan metadata setiap eksekusi tetap tersimpan pada folder run yang berbeda. Hasil proses diagnostik yang dihentikan tidak menggantikan hasil eksekusi lengkap.

Perintah aktif: `node tests/Reporting/run.mjs --batch all`; pilih aktor dengan `--batch client`, `--batch owner`, atau `--batch super-admin`. Pilih lapisan dengan `--only unit,integration` atau `--only e2e`. Untuk menggabungkan hasil tersimpan dengan inventaris terbaru tanpa menjalankan ulang tes, ulangi `--report <folder-run>` beserta `--inventory tests/Reporting/inventory.json --output <index.html>`. Perintah config management/workflow di bagian historis di atas berasal dari penataan sebelumnya.

## Super Admin: Transaction, Manage Mitra, dan Verification Mitra — 10 Desember 2026

Seluruh 15 identitas TC tersisa untuk Super Admin (`ADM_MOD_04_Manage Transaction` `TC_TRANSC_001–005`, `ADM_MOD_05_Manage Mitra` `TC_MITR_001–005`, `ADM_MOD_06_Verification Mitra` `TC_VERIF_001–005`) telah dibuatkan script otomatis lintas Unit terisolasi, Integration PostgreSQL, dan Laravel Dusk E2E serta diverifikasi pada `2026-12-10T06-49-30-207Z-super-admin-fe609b6b` dan pengujian ulang `2026-12-10T09-49-33-031Z-super-admin-40a6c509` (keduanya `sourceChangedDuringPhase: false`):

| Lapisan | Lolos | Gagal | Error | Skip | Keterangan |
| --- | ---: | ---: | ---: | ---: | --- |
| Unit terisolasi | 25 | 0 | 0 | 0 | `TransactionRulesTest`, `ManageMitraRulesTest`, `VerificationRulesTest` (`TC_TRANSC_001/002/004`, `TC_MITR_001/002`, `TC_VERIF_002/003/004` berstatus `not_applicable` untuk unit) |
| Integration PostgreSQL | 27 | 0 | 0 | 0 | `SuperAdminTransactionTest`, `SuperAdminManageMitraTest`, `SuperAdminVerificationTest` |
| Dusk E2E | 17 | 0 | 0 | 0 | `ManageTransactionsTest`, `ManageMitraTest`, `VerificationMitraTest` |
| **Total 3 modul baru** | **69** | **0** | **0** | **0** | **15/15 TC terpetakan, 0 skip; tanpa panggilan Midtrans sungguhan** |

Catatan batas & observasi faktual:
- `TC_TRANSC_001–005`: kartu ringkasan dan tabel memakai data fixture DB (`vendor_payments`), tidak melakukan transaksi Midtrans nyata; status transaksi terverifikasi read-only.
- `TC_MITR_005`: validasi server menolak harga negatif (`-100`), durasi/kapasitas `0`, dan format jam `25:99` dengan error Livewire serta menjaga database tetap utuh; pada template Blade tab Layanan/Jam operasional saat ini `<flux:error>` hanya terpasang pada `items.*.name` (bukan pada input harga/durasi/kapasitas/jam).
- `TC_VERIF_002–003`: toggle PowerGrid membuka modal konfirmasi `Verifikasi Mitra?` sebelum mengubah status ke `approved`; halaman `/payment/subscription` Owner terverifikasi menampilkan banner `Menunggu verifikasi` dan tombol `Bayar Sekarang` `disabled` sebelum disetujui, lalu menghilangkan banner dan mengaktifkan tombol setelah disetujui (tanpa mengklik pembayaran Midtrans).
- `TC_VERIF_005`: halaman Verification Mitra hanya menyediakan toggle Pending/Approved; penolakan ke status `rejected` diverifikasi melalui `Manage Mitra -> Edit -> Status verifikasi` sesuai catatan QA pada spreadsheet.

Laporan gabungan seluruh aktor diperbarui di `test-results/reports/all/index.html` (10 run terverifikasi, 634 tes unik tanpa penghitungan ganda: **102/150 TC terpetakan**, termasuk **32/32 TC Super Admin**; 196/196 lampiran bukti valid). Ini merupakan hasil gabungan beberapa eksekusi, bukan satu full run tunggal pada source terakhir.

## Sinkronisasi 146 TC Aktif, Client Login (TC_LOG_001–012), dan Laporan Bug QA — 10 Desember 2026

Inventaris lokal `tests/Reporting/inventory.json` telah disinkronkan dengan **20 tab visible aktif** pada [spreadsheet final](https://docs.google.com/spreadsheets/d/1RyzOjtuJfcQ0u6AIVS_Kiy4MBJ6ZEMR5dTGvDpikSG8/edit), turun dari 150 TC lama menjadi **146 TC aktif**:
- **Client (6 tab, 58 TC)**: `[FIX] CL_MOD_01_Registrasi` (14, `TC_REG_015` dihapus), `[FIX] CL_MOD_02_Login` (12: `TC_LOG_001–012`), `[FIX] CL_MOD_03_Pencarian Klinik` (5), `[FIX] CL_MOD_04_Reservasi` (15), `[FIX] CL_MOD_05_Riwayat Klinik` (6), `[FIX] CL_MOD_06_Profile & Suspend Client` (6).
- **Owner (8 tab, 56 TC)**: `OWN_MOD_01_Registrasi` (7), `OWN_MOD_02_Login` (9), `[FIX] OWN_MOD_03_Dashboard` (6: `TC_DSBR_001–006`), `OWN_MOD_04_Mitra Operations` (5), `OWN_MOD_05_Mitra Services` (5), `[FIX] OWN_MOD_06_Profile Mitra` (5), `OWN_MOD_07_Manage Staff` (4), `OWN_MOD_08_Bookings` (15).
- **Super Admin (6 tab, 32 TC)**: `ADM_MOD_01_Login` (6), `ADM_MOD_02_Dashboard` (5), `ADM_MOD_03_Manage Users` (6), `ADM_MOD_04_Manage Transaction` (5), `ADM_MOD_05_Manage Mitra` (5), `ADM_MOD_06_Verification Mitra` (5).

### Verifikasi Client Login (`[FIX] CL_MOD_02_Login`, `TC_LOG_001–012`)

Seluruh 12 TC Client Login telah dipetakan dan dilengkapi lintas lapisan (`Tests\Unit\Client\Login\LoginRulesTest`, `Tests\Feature\Client\Login\ClientLoginTest`, `Tests\Feature\Client\Login\ClientLoginFlowsTest`, `Tests\Feature\Client\Login\ClientToastTest`, dan `Tests\Browser\Client\LoginPageTest`):

| Lapisan | Lolos | Gagal | Error | Skip | Run terverifikasi |
| --- | ---: | ---: | ---: | ---: | --- |
| Unit terisolasi | 17 | 0 | 0 | 0 | `2026-12-10T11-19-42-150Z-client-aa349b0d` |
| Integration PostgreSQL | 42 | 0 | 0 | 0 | `2026-12-10T11-19-42-150Z-client-aa349b0d` |
| Dusk E2E | 12 | 0 | 0 | 0 | `aa349b0d` (8) + `2d1f1618` (3) + `eaa84e6b` (1) |
| **Total Client Login** | **71** | **0** | **0** | **0** | **12/12 TC terpetakan, 0 skip** |

Catatan batas Client Login:
- `TC_LOG_003` & `TC_LOG_011`: alur Google OAuth lengkap (redirect PKCE, token exchange, linking/register akun, penolakan akun non-client & `google_id` berbeda) diverifikasi pada Integration menggunakan `Http::fake()` + `Http::preventStrayRequests()` tanpa kredensial/jaringan Google sungguhan; Dusk E2E memverifikasi pemicu tombol `Masuk dengan Google` (redirect ke `accounts.google.com` atau guard unconfigured) serta penolakan callback `state` tidak valid / `access_denied`.
- `TC_LOG_004`: reset password Dusk menggunakan mail transport `array` dengan notifikasi `ClientResetPassword` asli yang ditangkap harness terisolasi (`client-reset-links.jsonl`), tanpa mengirim email eksternal.

### Rekap Laporan Gabungan Terbaru (146 / 146 TC Aktif — 100% Tercakup)

Empat modul yang sebelumnya memiliki celah cakupan juga telah dilengkapi dan diverifikasi lintas Unit terisolasi, Integration PostgreSQL, dan Laravel Dusk E2E (`0` gagal, `0` error, `0` skip):
- `Client · Registrasi` (`TC_REG_001–014`): `RegistrationRulesTest` (12/12 Unit), `ClientRegistrationTest` + `RegistrationNameBoundaryTest` (19/19 Integration), `RegistrationTest` (14/14 Dusk) — run `9f1cca88` + `9193d086`.
- `Client · Reservasi` (`TC_RESV_001–015`): tambahan `TC_RESV_001, 005–008, 010–011, 014–015` pada `ReservationRulesAndPriceTest` (7/7 Unit baru), `ReservationTest` (9/9 Integration baru), dan `Browser\Client\ReservationTest` (11/11 Dusk baru) — run `2fcb381b` + `87ecef72`.
- `Owner · Registrasi` (`TC_REG_001–007`): tambahan `TC_REG_001–003, 005–006` pada `Owner\Registration\RegistrationRulesTest`, `OwnerRegistrationTest`, dan `Browser\Owner\RegistrationTest` — run `65c4b017`.
- `Owner · Login` (`TC_LOG_001–009`): tambahan `TC_LOG_001–002, 006, 008–009` pada `Owner\Login\LoginRulesTest`, `OwnerLoginTest`, dan `Browser\Owner\LoginTest` — run `61ac9caf` + `f5e323e5`.

Laporan HTML gabungan: `test-results/reports/all/index.html` (data mesin: `test-results/reports/all/report-data.json`). **Catatan provenance**: angka berikut adalah gabungan **20 run terverifikasi** (`6ff7af08`, `c43582cd`, `37bcdd47`, `7a82d214`, `b69119ba`, `06cace25`, `eaf0c83f`, `e0bb9399`, `fe609b6b`, `40a6c509`, `aa349b0d`, `2d1f1618`, `eaa84e6b`, `9f1cca88`, `9193d086`, `2fcb381b`, `87ecef72`, `65c4b017`, `61ac9caf`, `f5e323e5`) dengan deduplikasi tanpa penghitungan ganda — **bukan satu full run tunggal** pada seluruh source terakhir.

| Lapisan | Total unik | Lolos | Gagal | Error | Skip |
| --- | ---: | ---: | ---: | ---: | ---: |
| Unit terisolasi | 185 | 183 | 2 | 0 | 0 |
| Integration PostgreSQL | 369 | 350 | 14 | 5 | 0 |
| Dusk E2E | 209 | 190 | 17 | 2 | 0 |
| **Total PHP/Dusk gabungan** | **763** | **723** | **33** | **7** | **0** |
| Node frontend & renderer (`tests/Frontend/*.test.mjs`) | 3 suite / 25 tes | Lulus semua | 0 | 0 | 0 |

- **Cakupan inventaris**: **146 / 146 TC aktif (`100%`)**, `missingCoverage: 0`.
- **Duplikasi baris**: `0`; **lampiran bukti hilang**: `0`; **tes di luar 146 TC (shared/infrastruktur)**: `10` (`LandingPageTest`, `LandingNavigationTest`, `VendorSeederTest`, `VendorServiceCategoryMigrationTest`).
- **Seluruh 40 baris non-pass (33 gagal, 7 error)** terpetakan ke **15 TC temuan bug aplikasi/skema** dan **1 TC kendala environment lokal** (`0` bug skrip).

### Daftar Temuan Bug Aplikasi untuk Tim Developer (15 TC)

Seluruh temuan berikut dipertahankan sesuai ekspektasi spreadsheet (tidak ada penurunan assertion maupun perubahan source produksi):

| No | Aktor | Modul | ID TC | Perilaku Aktual | Ekspektasi Spreadsheet | Lapisan Terdampak |
| ---: | --- | --- | --- | --- | --- | --- |
| 1 | Client | Pencarian Klinik | `TC_SEARCH_005` | Penyimpanan status subscription `expired` ditolak constraint check PostgreSQL (`SQLSTATE[23514]`), walau enum aplikasi memiliki `expired`. | Klinik dengan status subscription `expired` dapat direpresentasikan & disembunyikan dari daftar pencarian aktif. | Integration (error), E2E (error) |
| 2 | Client | Riwayat Klinik | `TC_HISTORY_002` | Route `/history` tidak memuat booking `pending` yang sudah lewat tanggal (expired pending), sedangkan `/my-bookings` tab Riwayat memuatnya. | Tab/halaman Riwayat menampilkan riwayat selesai, dibatalkan, ditolak, termasuk pending kedaluwarsa secara konsisten. | Integration (failed), E2E (error) |
| 3 | Owner | Registrasi | `TC_REG_004` | Validasi server menerima email/nomor telepon Owner yang sama dengan Mitra ketika data Mitra belum tersimpan (hanya UI yang memblokir tombol). | Server menolak konflik email/kontak yang sama antara Mitra dan Pemilik sebelum tersimpan. | Unit (2 failed), Integration (2 failed) |
| 4 | Owner | Login | `TC_LOG_007` | Error JavaScript Alpine (`missing ) after argument list` / `seconds is not defined`) membuat banner countdown lockout tidak tampil & tombol Masuk tetap aktif (meski server memblokir percobaan ke-6 dan pulih setelah TTL). | Saat lockout aktif, tampil countdown sisa waktu blokir dan tombol submit dinonaktifkan hingga durasi berakhir. | E2E (failed) |
| 5 | Owner | Dashboard | `TC_DSBR_002` | Pada rentang tanggal kustom (mis. tanggal 1–4 bulan berjalan), grafik tren bulanan memperluas rentang ke 6 bulan dan memasukkan transaksi bulan sebelumnya (Rp510.000 vs ringkasan Rp410.000). | Grafik tren mengikuti rentang tanggal kustom yang dipilih pengguna. | Integration (failed), E2E (failed) |
| 6 | Owner | Operations | `TC_OPS_004` | Jam operasional terbalik/sama diterima tanpa error validasi; jam buka/tutup kosong pada hari buka lolos validasi ke query PostgreSQL dan memicu `SQLSTATE[22007]` / HTTP 500. | Sistem menolak jam buka ≥ jam tutup serta menolak jam buka/tutup kosong dengan pesan validasi tanpa HTTP 500. | Integration (2 failed, 2 error), E2E (4 failed) |
| 7 | Owner | Profile Mitra | `TC_PROF_005` | Upload file PDF pada logo Mitra memanggil `temporaryUrl()` sebelum validasi file sehingga memunculkan `FileNotPreviewableException` / HTTP 500. | File non-gambar (PDF) ditolak dengan pesan validasi yang rapi tanpa exception/HTTP 500. | Integration (error), E2E (failed) |
| 8 | Owner | Booking Klinik | `TC_BOOK_CLI_001` | Penghitung badge sidebar menjumlahkan `pending` + `confirmed` (hasil 2 untuk 1 pending + 1 confirmed). | Badge sidebar menampilkan jumlah pesanan berstatus `pending` saja (seharusnya 1). | Integration (failed), E2E (failed) |
| 9 | Owner | Booking Klinik | `TC_BOOK_CLI_002` | Setelah pesanan `pending` terakhir dikonfirmasi menjadi `confirmed`, badge tetap bernilai 2 (transisi status, DB, toast, & sisi Client tetap benar). | Badge berkurang menjadi 0 setelah tidak ada pesanan `pending` tersisa. | Integration (failed), E2E (failed) |
| 10 | Owner | Booking Pet Hotel | `TC_BOOK_HTL_001` | Penghitung badge sidebar memasukkan `confirmed` bersama `pending` (hasil 2, seharusnya 1). | Badge menampilkan jumlah pesanan `pending` saja (1). | Integration (failed), E2E (failed) |
| 11 | Owner | Booking Pet Hotel | `TC_BOOK_HTL_002` | Setelah `pending` terakhir dikonfirmasi, badge tetap bernilai 2 (transisi DB/UI tetap benar). | Badge berkurang menjadi 0 setelah tidak ada pesanan `pending`. | Integration (failed), E2E (failed) |
| 12 | Owner | Booking Grooming | `TC_BOOK_GRM_001` | Penghitung badge sidebar memasukkan `confirmed` bersama `pending` (hasil 2, seharusnya 1). | Badge menampilkan jumlah pesanan `pending` saja (1). | Integration (failed), E2E (failed) |
| 13 | Owner | Booking Grooming | `TC_BOOK_GRM_002` | Setelah `pending` terakhir dikonfirmasi, badge tetap bernilai 2 (transisi DB/UI tetap benar). | Badge berkurang menjadi 0 setelah tidak ada pesanan `pending`. | Integration (failed), E2E (failed) |
| 14 | Super Admin | Login | `TC_LOG_004` | Percobaan login gagal ke-5 sudah menampilkan pesan `auth.throttle`. | Percobaan gagal 1–5 menampilkan pesan `auth.failed`, lalu percobaan ke-6 yang terkena `auth.throttle`. | Integration (failed), E2E (failed) |
| 15 | Super Admin | Manage Users | `TC_USER_004` | Penghapusan user melakukan hard delete (tanpa `SoftDeletes`): akun tanpa booking hilang permanen & browser menerima HTTP 404; akun Client dengan booking Pet Hotel gagal FK `bookings_pet_hotel_user_client_id_foreign` (`SQLSTATE[23503]`) / HTTP 500. | Penghapusan user melakukan soft delete (`deleted_at` terisi) sehingga histori booking tetap aman tanpa HTTP 404/500. | Integration (1 failed, 1 error), E2E (2 failed) |

**Kendala Environment Lokal (bukan bug aplikasi — 1 TC)**:
- `Owner · Profile Mitra · TC_PROF_003` (1 E2E failed): slug dan URL redirect subdomain baru sudah benar, tetapi cookie sesi lokal bersifat host-only (`SESSION_DOMAIN` null/kosong) sehingga tidak terbawa ke subdomain baru.

### Status Cakupan 146 TC Aktif

- **Terpetakan & terverifikasi otomatis**: **146 / 146 TC (100%, `missingCoverage: 0`)** pada seluruh 20 modul aktif:
  - **Client (58/58 TC)**: Registrasi (14/14), Login (12/12), Pencarian Klinik (5/5), Reservasi (15/15), Riwayat Klinik (6/6), Profil & Suspend (6/6).
  - **Owner (56/56 TC)**: Registrasi (7/7), Login (9/9), Dashboard (6/6), Operations (5/5), Services (5/5), Profile Mitra (5/5), Manage Staff (4/4), Bookings (15/15).
  - **Super Admin (32/32 TC)**: Login (6/6), Dashboard (5/5), Manage Users (6/6), Manage Transaction (5/5), Manage Mitra (5/5), Verification Mitra (5/5).
- Catatan batas cakupan eksternal: Google OAuth (`CL_MOD_01 TC_REG_002`, `CL_MOD_02 TC_LOG_003/011`) menggunakan `Http::fake()` di Integration dan pemeriksaan redirect/guard lokal di Dusk tanpa akun Google nyata; reset password memakai mail transport `array`; WhatsApp memakai `about:blank`; transaksi pembayaran memakai fixture database, bukan Midtrans sungguhan.
