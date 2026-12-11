# UAT — Trustindo Management System

**Tujuan:** panduan uji penerimaan perusahaan pada lingkungan lokal yang terisolasi.

**Status:** skenario siap dijalankan; UAT belum dimulai. Database `trustindo_ai_uat` ditemukan, tetapi schema, migration, hak tabel, dan record-nya belum dapat diverifikasi karena koneksi baca menggunakan kredensial lokal yang tersedia ditolak. Jangan jalankan migration atau seeder sebelum status ini ditinjau dan disetujui.

## 1. Kondisi yang sudah diperiksa

- PostgreSQL lokal mencantumkan `trustindo_ai_uat`, owner `trustindo_uat_app`, ukuran sekitar 12 MB. Ukuran ini bukan bukti jumlah record; data UAT tidak boleh dianggap kosong sebelum row count diperiksa.
- ACL database eksplisit bernilai NULL (hak default PostgreSQL); evaluasi privilege menunjukkan `trustindo_app` boleh CONNECT. Namun koneksi aplikasi melalui autentikasi lokal gagal. Kredensial `trustindo_uat_app` tidak tersedia pada konfigurasi UAT terpisah yang ditemukan. Nilai kredensial tidak dibaca atau ditampilkan.
- Karena koneksi gagal, jumlah migration, schema, owner tabel, grants, akun, dan isi data UAT **belum diverifikasi**.
- Source kandidat memiliki 72 migration. Development dan automated testing lokal tercatat 72 migration; ini tidak membuktikan status UAT.
- `WorkspaceSeeder` memanggil `RbacSeeder`, membuat role/permission bila belum ada, menandai role Super Admin sebagai system, dan menambahkan grant default tanpa mencabut grant. Dampaknya terhadap grants UAT yang sudah ada harus ditinjau sebelum dipakai.
- `DatabaseSeeder` membuat akun `test@example.com`; jangan gunakan pada UAT. Tidak ditemukan seeder/factory bisnis khusus untuk seluruh enam departemen. Test memakai factory dan helper per file serta beberapa test mereset database; jangan jalankan test suite terhadap UAT.
- AI Manager saat ini disembunyikan karena capability bersama bernilai `false`; route langsung tidak tersedia (404). Tetap di luar lingkup UAT.

Tidak ada perubahan database, source aplikasi, seeder, role, permission, atau data yang dilakukan saat menyiapkan dokumen ini.

## 2. Isolasi lingkungan lokal

Aktifkan hanya setelah akses baca UAT berhasil dan kondisi database disetujui. Gunakan checkout/worktree aplikasi terpisah dari proses development agar file `.env`, cache konfigurasi, build, log, dan `storage` tidak berbagi lokasi.

| Komponen         | Konfigurasi UAT yang disarankan                                                                                                                                                                                                                                       |
| ---------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Aplikasi         | `APP_ENV=uat`, `APP_DEBUG=false`, port berbeda dari development, misalnya `8001`. Untuk loopback HTTP saja, `APP_URL=http://127.0.0.1:8001`; set secure cookie sesuai protokol yang digunakan.                                                                        |
| Environment file | `.env.uat` lokal yang di-ignore Git; jangan masukkan nilainya ke dokumen, log, atau commit. Jangan menimpa `.env` development.                                                                                                                                        |
| Database         | PostgreSQL `trustindo_ai_uat` dengan kredensial role khusus UAT yang disediakan pemilik database. Jangan gunakan `trustindo_ai` atau `trustindo_ai_test`. Jangan membuat database/role baru.                                                                          |
| Session          | Database session pada UAT DB dan nama cookie unik, misalnya `trustindo_ai_uat_session`. Dengan demikian sesi UAT tidak bercampur dengan development.                                                                                                                  |
| Cache/queue      | Cache menggunakan tabel database UAT atau lokasi file UAT yang terpisah; queue `sync` untuk pengujian lokal tanpa worker bersama. Jangan arahkan ke cache/Redis development.                                                                                          |
| File             | Simpan public storage pada `storage` checkout UAT yang terpisah; gunakan symlink `public/storage` milik checkout tersebut. Logo aplikasi UAT tidak boleh menggunakan folder storage development.                                                                      |
| Authentication   | Untuk UAT privat tanpa SMTP, gunakan pemulihan `admin_assisted` dan konfigurasi email verification yang telah disepakati perusahaan. Jangan mengandalkan mailer `log` untuk pengiriman email sungguhan. Gunakan APP_KEY UAT yang stabil dan berbeda dari development. |

Jangan jalankan `migrate`, `db:seed`, atau buat akun sebelum pemeriksaan akses dan schema selesai serta perubahan database disetujui. Jika migration pending atau tabel/grants tidak sesuai, hentikan dan minta keputusan sebelum aktivasi.

## 3. Data sintetis yang dibutuhkan

Gunakan hanya identitas dan transaksi fiktif dengan prefix `UAT-` agar mudah dibedakan. Jangan salin data customer, supplier, pegawai, Medical, atau transaksi perusahaan yang sebenarnya.

- Akun sintetis Super Admin, Admin, dan User; minimal satu User untuk masing-masing Department, serta Admin dengan scope beberapa Department.
- Enam Department: Sales & Marketing, Purchasing, Operasional, HR & GA, Accounting, dan QMS.
- Customer dan Supplier/Vendor sintetis.
- Satu Trading Calculation dan satu Trucking Calculation beserta sumber biaya yang fiktif.
- Quotation dari kalkulasi yang valid, PO Customer, Vendor Quotation, dan Vendor PO.
- Unit, Schedule, dan Surat Jalan yang berhubungan dengan Quotation/dokumen yang sesuai.
- Purchase Request melalui status yang tersedia; Payment Request dan invoice sebagai data uji tanpa asumsi aturan finansial baru.
- Karyawan sintetis dan Company Asset; gunakan data Medical hanya jika skenario Medical memang disetujui dan akun penguji memiliki kewenangan.
- Internal Audit dan Problem Record sintetis.

Gunakan halaman aplikasi dan alur CRUD existing agar authorization dan audit log ikut teruji. Seeder Workspace hanya boleh dipakai setelah grants/role existing dibandingkan dan pemilik menyetujui dampaknya. Tidak ada mekanisme fixture lintas modul siap pakai yang terpisah dari suite automated tests.

## 4. Skenario UAT

Untuk tiap kasus, catat **Lulus / Gagal / Belum diuji**, nama penguji, tanggal, bukti, dan ID defect. Jangan menandai lulus berdasarkan automated regression saja.

| ID     | Area dan langkah                                                                                                                                                                                             | Hasil yang diharapkan                                                                                                                                          |
| ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| UAT-01 | Login sebagai Super Admin, Admin, dan User; buka Dashboard dan cari dokumen yang memang masuk scope.                                                                                                         | Ringkasan hanya memuat modul/Department/record yang boleh dilihat role tersebut; tidak ada data dummy atau informasi sensitif tanpa permission.                |
| UAT-02 | Buat customer, Trading Calculation dan Trucking Calculation sintetis; buat Quotation dari sumber sah, lalu PO Customer. Uji Quotation SALES dari akun User SALES dan akses silang dari User Department lain. | Nilai dan sumber dokumen konsisten; akses lintas Department ditolak; Quotation tanpa ownership/evidence yang sah tidak dibagikan.                              |
| UAT-03 | Buat Supplier, Vendor Quotation, Vendor PO, Goods Receipt, Vendor Invoice, dan relasi Purchase Request yang didukung.                                                                                        | Referensi dan status antar dokumen sesuai alur; penghapusan record yang masih direferensikan ditolak.                                                          |
| UAT-04 | Buat Schedule untuk unit dan sumber yang valid, lalu Surat Jalan dan rekonsiliasi bila tersedia.                                                                                                             | Department ownership, Customer, sumber Quotation, dan status tetap konsisten di daftar, detail, serta cetak.                                                   |
| UAT-05 | Ajukan Purchase Request, lakukan review/approval/rejection dengan akun berbeda, kemudian tautkan Payment Request/invoice sintetis.                                                                           | Otorisasi sesuai role; pemohon tidak menyetujui permintaan sendiri. Catat kemungkinan duplikasi untuk keputusan bisnis; jangan tetapkan aturan finansial baru. |
| UAT-06 | Buat karyawan, presensi, cuti, training, dan Company Asset. Uji akun tanpa permission Medical pada halaman/endpoint Medical.                                                                                 | Data HR mengikuti Department scope; Medical tetap tertutup tanpa permission khusus.                                                                            |
| UAT-07 | Buat Internal Audit dan Problem Record pada Department yang relevan; perbarui status/follow-up yang tersedia.                                                                                                | Record tampil pada role/scope yang tepat dan audit trail mencatat tindakan penting. Jangan mengasumsikan workflow CAPA yang belum tersedia.                    |
| UAT-08 | Uji Manajemen Pengguna: role, module access, Department scope, posisi/jabatan; gunakan Admin tanpa Department utama bila skenario tersebut disetujui.                                                        | Perubahan hanya oleh pihak berwenang; Department null tidak membuka akses global; User tetap dibatasi scope yang diberikan.                                    |
| UAT-09 | Uji Delete/Restore pada record sintetis yang belum direferensikan, record yang masih direferensikan, dan record di luar scope.                                                                               | Policy mengizinkan atau menolak sesuai role, referensi, dan Department; data yang dilindungi tetap utuh.                                                       |
| UAT-10 | Ubah teks pendamping, ikon aplikasi, favicon, serta logo dokumen secara independen; refresh dan login ulang.                                                                                                 | Sidebar memakai ikon/teks baru, favicon mengikuti upload, nama resmi perusahaan dan logo dokumen tidak ikut berubah. File berasal dari storage UAT.            |
| UAT-11 | Uji ganti password awal, reset administratif, logout, sesi perangkat, dan Audit Aktivitas.                                                                                                                   | Pengguna wajib mengganti password sesuai alur; sesi yang harus dicabut tidak dapat dipakai lagi; log tidak memuat password/token/session ID/payload sensitif.  |
| UAT-12 | Buka Settings → Integrasi & API serta akses `/ai` langsung.                                                                                                                                                  | Integrasi yang belum dikonfigurasi ditampilkan sebagai tidak aktif; AI Manager tetap disembunyikan/tidak tersedia.                                             |

## 5. Catatan hasil dan persetujuan

| Penguji / Department | Tanggal | Hasil (Lulus/Gagal/Belum diuji) | Bukti atau defect |
| -------------------- | ------- | ------------------------------- | ----------------- |
|                      |         |                                 |                   |
|                      |         |                                 |                   |
|                      |         |                                 |                   |

UAT baru dapat dinyatakan selesai setelah wakil perusahaan menjalankan skenario relevan, mencatat hasil aktual, dan menyetujui defect/pengecualian. Dokumen ini bukan bukti bahwa UAT atau deployment Beta telah lulus.
