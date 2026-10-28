# Frontend tahap 1: Login

## Pemeriksaan implementasi existing

- `FortifyServiceProvider` merender `auth/login` dengan props `status` dan `canResetPassword`.
- Form mengirim `email`, `password`, dan checkbox `remember` ke POST `/login` melalui Inertia Form dan route helper Wayfinder. Middleware `web` menangani session dan CSRF; frontend tidak menyimpan token autentikasi.
- Fortify memeriksa hash password dan status akun aktif. Login dibatasi 5 percobaan per menit per kombinasi email/IP. Redirect default `/dashboard`; akun dengan 2FA mengikuti challenge Fortify.
- Registrasi publik dinonaktifkan; akun disediakan admin. Tautan reset hanya ditampilkan jika backend mengaktifkan fitur tersebut.
- Pesan validasi berasal dari backend dan ditampilkan apa adanya. Penerjemahan pesan backend tidak termasuk perubahan ini.

## Perubahan frontend

- Kartu autentikasi responsif dengan logo resmi dan tema perusahaan. Layout bersama juga digunakan halaman reset, verifikasi, dan challenge.
- Label Indonesia, autocomplete, status proses, pencegahan submit ganda, pesan status, dan error yang terhubung ke input dengan ARIA.
- Urutan keyboard alami; tombol tampil/sembunyikan kata sandi kini dapat diakses keyboard. Komponen ini juga digunakan halaman reset, konfirmasi password, dan pengaturan keamanan.
- Field email kembali mendapat fokus ketika server menolak login. Password dikosongkan setelah sukses melalui mekanisme existing Inertia.
- Tidak ada perubahan PHP, database, route, konfigurasi Fortify, atau dependensi.

## Validasi

- `npm run check`, `npm run types:check`, dan `npm run build`.
- Browser Edge: kredensial salah menampilkan error server dan fokus input; kredensial demo valid menuju dashboard; tombol visibilitas berfungsi lewat Tab/Enter; tautan reset menuju halaman existing.
- Pemeriksaan desktop 1440px, mobile 390px tanpa overflow horizontal, serta mode gelap; tidak ditemukan JavaScript page error pada alur tersebut.
- Pengiriman email reset, challenge 2FA end-to-end, persistensi remember-me setelah browser ditutup, dan seluruh suite backend tidak diuji ulang pada tahap frontend ini.

Artefak pemeriksaan lokal tersimpan di `.local/login-stage1-*.png`; skrip browser `.local/check-login-stage1.cjs` memakai akun demo dari berkas lokal yang diabaikan Git.

## Step 3 — verifikasi integrasi backend (29 Oktober 2026)

Integrasi existing sudah memenuhi kontrak Fortify; tidak diperlukan perubahan kode frontend maupun backend pada tahap ini. Pemeriksaan browser menggunakan build lokal dan akun demo, melalui `.local/check-login-integration.cjs`:

- POST `/login` tanpa CSRF ditolak dengan HTTP 419; request Inertia mengirim header `X-XSRF-TOKEN`.
- Kredensial salah tetap berada di Login dan menampilkan error server.
- Request login ditahan sementara dalam pengujian: tombol disabled dan teks loading tampil; menekan Enter kembali menghasilkan total satu request login.
- Checkbox Remember Me dikirim ke Fortify dan menghasilkan cookie remember HttpOnly; cookie session juga HttpOnly.
- Mengakses `/perusahaan/profil` sebagai tamu membawa pengguna ke Login, lalu login sukses kembali ke `/perusahaan/profil` melalui intended redirect backend.
- Tombol Keluar melakukan POST `/logout`, menerima redirect, dan akses berikutnya ke `/dashboard` kembali diarahkan ke Login.
- Cookie session sebelum logout diuji ulang dalam browser context terpisah, tanpa cookie remember: backend menolaknya dan mengarahkan ke Login.
- Tidak ada JavaScript page error dalam alur pengujian.
- Tidak dibuat endpoint autentikasi, JWT, atau penyimpanan token pada localStorage. Penggunaan localStorage existing hanya menyimpan preferensi tampilan.

Pengujian ini tidak mencakup login 2FA atau persistensi Remember Me setelah browser ditutup; pemeriksaan cookie Remember Me tidak menggantikan pengujian persistensi tersebut.

## Step 4 — hasil testing (29 Oktober 2026)

- `npm run check`: formatting 78 file lolos; lint 69 file tanpa warning/error.
- `npm run types:check`: lolos.
- `npm run build`: lolos. Peringatan non-blocking mengenai dependensi opsional `fontaine` untuk optimasi font fallback tetap ada.
- Browser Microsoft Edge headless menggunakan backend Laravel lokal dan akun demo existing di PostgreSQL. Tidak membuat user baru atau memalsukan respons autentikasi. Penahanan request pada tes loading diteruskan ke backend asli dengan `route.continue()`.
- Halaman Login tampil; email/password kosong dan email tidak valid ditolak validasi browser tanpa POST login.
- Email akun existing dengan password salah ditolak backend; error tampil dan fokus kembali ke email.
- Show/hide password melalui keyboard, loading/disabled, pencegahan submit ganda, default dan intended redirect, CSRF, serta logout dan penolakan session lama: lolos.
- Desktop 1440×1000, mobile 390×844, dan mode gelap diperiksa melalui screenshot. Tidak ada overflow horizontal mobile atau JavaScript page error pada alur yang diuji. Screenshot gelap menunggu transisi warna selesai agar hasil tidak merekam keadaan transisi.
- Kedua skrip browser dijalankan terhadap aset build terbaru. Tidak ada perubahan business logic, validasi server, middleware, atau skema database.

Batas pengujian: viewport mobile merupakan emulasi browser desktop; belum diuji pada perangkat fisik, Safari/Firefox, pengiriman email reset, atau 2FA end-to-end. Akun demo digunakan sebagai akun pengujian nyata pada backend lokal, bukan bukti kesiapan deployment produksi.
