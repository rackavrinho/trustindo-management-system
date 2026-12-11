# Product Requirements Document — Trustindo Management System

**Versi:** 2.0

**Tanggal:** 8 Desember 2026

**Status:** Dokumentasi kondisi implementasi; bukan pernyataan UAT atau kesiapan produksi.

## 1. Latar belakang dan tujuan

Trustindo Management System (TMS) adalah aplikasi internal untuk mengelola informasi perusahaan, dokumen bisnis, pekerjaan enam departemen, dan akses karyawan. Sistem menghubungkan data pelanggan, kalkulasi dan quotation, dokumen pembelian dan operasional, administrasi HR & GA, QMS, serta pencatatan accounting dasar.

Tujuannya adalah menjaga dokumen dan relasi sumber tetap dapat ditelusuri, menyediakan tampilan sesuai kewenangan, serta merekam tindakan administratif penting. Snapshot pada dokumen menyimpan keadaan saat dokumen dibuat; relasi sumber tetap digunakan untuk integritas dan penelusuran.

## 2. Ruang lingkup

**Implemented:** autentikasi internal; role, permission, module access dan Department scope; pengelolaan pengguna; enam area departemen; Dashboard berbasis data; pencarian dan navigasi; soft delete/restore terkendali pada entity yang mendukung; audit log; profil perusahaan; template dokumen; serta penyimpanan lokal terpisah untuk ikon aplikasi, favicon, dan logo dokumen.

**Partially implemented:** sejumlah alur dokumen hanya mendukung draft, pencatatan, atau release terbatas; accounting belum menjadi buku besar; Settings Integrasi & API sebagian besar hanya menyajikan status bahwa konektor belum dikonfigurasi; dan dukungan file hanya untuk logo profil perusahaan.

**Planned / belum diimplementasikan:** integrasi eksternal yang belum dikonfigurasi, workflow yang memerlukan keputusan pemilik proses, dan kemampuan yang dinyatakan sebagai belum tersedia pada bagian terkait. Tidak ada klaim bahwa UAT telah selesai atau aplikasi siap produksi.

## 3. Arsitektur dan teknologi

**Implemented:** modular monolith Laravel 13, PHP, PostgreSQL, React 19, Inertia 3, Vite, Laravel Fortify untuk autentikasi, dan Laravel Filesystem untuk logo profil perusahaan. Authorization memakai role/permission, policy/authorization service, individual module allowlist, Department scope, kepemilikan record, dan aturan khusus seperti perlindungan Medical. Aplikasi memakai tabel session Laravel bila session driver database digunakan.

Source kandidat berisi 72 migration. Pemeriksaan lokal menemukan development `trustindo_ai` dan testing `trustindo_ai_test` masing-masing sudah mencatat 72 migration, termasuk migration branding. Migration tersebut belum termasuk dalam checkpoint source terdahulu; environment yang belum mengaktifkan source kandidat masih harus menjalankannya sebelum aplikasi yang baru digunakan. Neon Operational hash manifest tetap cakupan terpisah 66/66 dan tidak diperluas oleh pekerjaan ini.

## 4. Role dan akses

| Role        | Kewenangan implementasi                                                                                                                                                                                        |
| ----------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Super Admin | Administrasi pengguna dan konfigurasi yang diberikan permission; melihat lintas departemen sesuai policy dan permission. Department utama bersifat opsional.                                                   |
| Admin       | Akses modul berdasarkan gabungan permission role, module allowlist pengguna, Department scope eksplisit, dan policy record. Department utama dapat opsional; nilai kosong tidak memberikan akses tak terbatas. |
| User        | Menggunakan modul yang diizinkan di Department dan record scope yang berlaku. Department ditentukan melalui Position aktif dan wajib untuk role ini.                                                           |

Role bisnis aplikasi adalah Super Admin, Admin, dan User. Hak efektif juga dibatasi status akun dan permission. Pengelolaan role/permission mengikuti mekanisme RBAC yang tersedia; halaman editor role umum tidak menjadi bagian dari navigasi produk saat ini. Medical memiliki perlindungan akses khusus.

## 5. Kebutuhan fungsional enam departemen

Status di bawah menggambarkan fitur pada aplikasi, bukan kelengkapan proses kerja perusahaan.

| Departemen        | Implemented                                                                                                                                                                | Partially implemented / batasan                                                                                                                                                                                                                      |
| ----------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Sales & Marketing | Customer; Trading dan Trucking Calculation; Quotation; pencatatan Customer PO; Delivery Note; Service Completion; draft Customer Invoice.                                  | Quotation harus memiliki tepat satu sumber kalkulasi; ownership Department dan bukti sumber diberlakukan. Invoice pelanggan adalah dokumen draft/pencatatan, bukan posting jurnal atau penagihan eksternal.                                          |
| Purchasing        | Supplier; Vendor Quotation; Vendor PO beserta item; Goods Receipt dan item; hubungan ke PO Customer, Purchase Request, invoice vendor.                                     | Status beberapa dokumen dibatasi ke draft dan/atau release. Penerimaan terkait PO serta item PO dengan FK komposit.                                                                                                                                  |
| Operasional       | Fleet Unit; Schedule; Surat Jalan; Operational Reconciliation dan relasi dokumen.                                                                                          | Schedule dan beberapa dokumen masih bersifat draft/pencatatan; tidak ada GPS/live tracking atau bukti bahwa kendaraan sedang berjalan.                                                                                                               |

Monitoring Armada merangkum Master Unit, Schedule, dan Surat Jalan yang berelasi. Informasi jadwal dan Surat Jalan adalah catatan operasional, bukan bukti lokasi atau perjalanan aktual. Unit tanpa Schedule tidak dinyatakan tersedia secara fisik. Cartrack tidak digunakan dan konektornya nonaktif.
| HR & GA           | Employee, Position, Department, Presensi, Cuti, Training, Medical Administration, Company Asset.                                                                           | Medical dibatasi permission khusus dan data sensitif. Karyawan dihubungkan ke Department dan Position; penghapusan master data mengikuti relasi dan lifecycle yang tersedia.                                                                         |
| Accounting        | Purchase Request beserta item dan alur submit/review/approve/reject; Payment Request; Vendor Invoice; Customer Invoice; rekening bank perusahaan dan referensi pergerakan. | Bank movement berstatus referensi yang belum terverifikasi/tercocokkan. Tidak tersedia general ledger, posting jurnal, statement import, atau rekonsiliasi bank otoritatif. Potensi invoice/Payment Request ganda tetap memerlukan keputusan bisnis. |
| QMS               | Internal Audit dan Problem Record dengan Department, auditor/penanggung jawab, tanggal, scope/follow-up, dan status.                                                       | Status yang tersedia terbatas pada siklus pencatatan yang ada. Workflow CAPA atau multi-stage approval tidak diklaim tersedia.                                                                                                                       |

## 6. Kebutuhan nonfungsional

**Implemented:** route/controller/service memeriksa autentikasi dan authorization; query bisnis disaring menurut policy; ada validasi request, transaksi database untuk operasi terkait, foreign key dan constraint; status akun/session dapat dicabut melalui alur administrasi; tampilan responsif menggunakan design system; audit log mencatat aktivitas administratif dan bisnis yang dipilih.

**Partially implemented / perlu verifikasi lingkungan:** backup dan restore operasional, konfigurasi HTTPS/proxy/cookie, retensi log, observability, mail delivery, kapasitas penyimpanan persisten, pemulihan bencana, serta pemantauan produksi bergantung pada konfigurasi dan operasi deployment. Pengujian otomatis bukan pengganti penilaian keamanan dan UAT.

## 7. Business workflow dan hubungan antardepartemen

**Sales → Operasional → Accounting:** kalkulasi Trading/Trucking dapat menjadi sumber Quotation. Quotation yang dirilis dapat dirujuk Schedule. Customer PO menghubungkan Customer dan dapat ditautkan dengan Quotation, Purchase Request, dan Vendor PO. Pemenuhan dicatat sebagai Delivery Note atau Service Completion. Invoice pelanggan menghubungkan Customer dan satu atau lebih Customer PO; relasi ke Operational Reconciliation tersedia.

**Purchasing → Accounting:** Vendor Quotation dapat menjadi sumber Vendor PO; Vendor PO memiliki item, Goods Receipt merekam penerimaan item PO, dan Vendor Invoice dapat ditautkan dengan Vendor PO dan/atau Goods Receipt. Payment Request dapat ditautkan ke Purchase Request dan/atau Vendor Invoice. Pivot mencegah pasangan dokumen yang sama dimasukkan berulang. Relasi tersebut tidak dengan sendirinya membuktikan pembayaran telah dieksekusi.

**Purchase Request approval:** status yang tersimpan mencakup draft, submitted, approved, dan rejected dengan metadata pelaku/waktu yang berkaitan. Permission review, approval, rejection dan pemisahan tugas dibatasi melalui authorization existing. Jangan mengartikan approval PR sebagai persetujuan atau penyelesaian payment.

**Operational reconciliation:** menghubungkan Customer, Delivery Note dan Customer Invoice melalui relasi yang tersedia. Integritas referensi dijaga oleh foreign key dan unique pair constraint.

**HR & GA dan QMS:** catatan HR mengacu ke Employee, Department dan Position; QMS mencatat Internal Audit serta Problem Record per Department dengan relasi auditor/penanggung jawab bila diisi.

## 8. Rumus aktual Trading dan Trucking

Rumus berikut adalah implementasi saat ini. Persentase 25% dan 50% merupakan asumsi konfigurasi sementara yang perlu disahkan pemilik proses; bukan keputusan finansial final.

### Trading

`total_modal = Σ(item.quantity × item.capital_price) + Σ(additional_cost.quantity × additional_cost.amount)`

`markup = total_modal × markup_percent / 100`

`harga_jual = total_modal + markup`

Default konfigurasi markup adalah 25%. Dasarnya seluruh modal termasuk biaya tambahan, bukan hanya harga barang. Kuantitas dihitung hingga 4 desimal, harga hingga 2 desimal, perkalian nominal dibulatkan half-up ke sen, lalu hasil disimpan sebagai snapshot dan kolom nominal. Tidak ada tambahan pajak, diskon, atau kalkulasi margin terpisah pada service ini.

### Trucking

`total_modal = Σ(cost.amount × cost.quantity) + toll_cost`

`toll_cost` ditambahkan hanya jika positif dan tidak ada baris biaya berkode `toll`; jika baris tersebut tersedia, input `toll_cost` terpisah tidak ditambahkan lagi.

`markup = total_modal × markup_percent / 100`

`harga_jual = total_modal + markup`

Default konfigurasi markup adalah 50% dari total biaya. Harga bahan/barang tidak menjadi dasar tersendiri. `vehicle_unit`, `distance_km`, tujuan, serta `operational_parameters` disimpan sebagai referensi/snapshot tetapi tidak dihitung langsung oleh service kecuali nilainya dimasukkan ke daftar `costs`. Ketelitian, pembulatan, tidak adanya pajak/diskon/margin terpisah, dan penyimpanan mengikuti pola perhitungan integer-scaled Trading.

Kedua service memvalidasi rentang nilai dan mencegah overflow perhitungan; detail batas input juga ditentukan request validation dan tipe kolom PostgreSQL. Perubahan konfigurasi markup dapat memengaruhi kalkulasi baru/recalculation, sementara hasil lama tetap direkam pada snapshot kalkulasi.

## 9. Dashboard

**Implemented:** Dashboard memakai query model aktual untuk Customer, Quotation, PO Customer, Supplier, Vendor PO, Penerimaan Barang, Unit, Schedule, Surat Jalan, Employee, Presensi, Cuti, Purchase Request, Payment Request, Invoice, Internal Audit, dan Problem Record. Ringkasan dan aktivitas ditambahkan hanya bila `viewAny`/authorization terkait diizinkan; query menggunakan visible-query policy dan Department/module scope. Departemen yang ditampilkan dibatasi oleh module access dan department access pengguna. Dashboard tidak memakai fixture/dummy sebagai metrik.

Aktivitas terbaru adalah record bisnis yang terlihat, bukan seluruh audit event. Nilai Dashboard adalah hitungan record aktif yang memenuhi query masing-masing; soft-deleted tidak masuk melalui query normal. Widget sensitif tidak boleh memperlihatkan biaya internal, margin, atau Medical tanpa permission. Dashboard tidak dimaksudkan sebagai laporan keuangan atau analitik historis.

## 10. Manajemen Pengguna

**Implemented:** Super Admin yang berwenang membuat dan mengelola akun internal; input mencakup nama, email, password awal, Department/Position sesuai aturan role, jabatan manual, satu role bisnis, module allowlist, dan Department access scope. Role User membutuhkan Department utama yang sah; Admin dapat memiliki jabatan tanpa Department utama jika scope akses diberikan eksplisit; Super Admin Department opsional. Department null tidak berarti unrestricted access.

Terdapat aktivasi/nonaktivasi, reset password administratif dengan password sementara dan kewajiban ganti saat login, invalidasi sesi/token pada lifecycle terkait, soft delete dan restore dengan pemeriksaan akses sebelum reaktivasi. Email recovery mode dapat dikonfigurasi `admin_assisted` atau `email`; mode development dapat berbeda dari default lingkungan lain. Email verification adalah konfigurasi terpisah dan tidak boleh disimpulkan dari recovery mode. Registrasi publik bukan alur pembuatan akun.

**Partially implemented:** proses pemberian password sementara dan komunikasi kepada pengguna bergantung prosedur admin di luar pengiriman otomatis email; tidak ada portal permintaan reset/tiket pada alur admin-assisted.

## 11. Settings dan Profil Perusahaan

**Implemented:** profil perusahaan, tab Profil dan Tampilan, teks pendamping aplikasi, ikon aplikasi untuk sidebar, favicon browser, logo versi dokumen yang independen, pengaturan sistem berbentuk key/value yang didukung, versi template dokumen, Settings Integrasi & API, serta Keamanan & Audit. Path ikon, favicon, dan logo dokumen disimpan terpisah pada `company_profiles`; upload memakai Laravel `public` disk. Penggantian file membersihkan path lama setelah transaksi dan pemeriksaan referensi. Teks pendamping tidak mengubah nama resmi perusahaan dan fallback ke nama perusahaan ketika kosong. Favicon memakai versi URL untuk menghindari cache lama. `APP_NAME` tetap berasal dari konfigurasi dan tidak dapat diubah dari halaman Tampilan. Template dan versinya berada di `document_templates` dan `document_template_versions`.

Panel Integrasi menampilkan status implementasi. Kartu konektor yang belum berfungsi bukan koneksi aktif dan tidak mengklaim ada sinkronisasi.

## 12. Keamanan & Audit

**Implemented:** login Fortify, rate-limiting terkait, password hashing, opsi 2FA Fortify, password reset, initial password change, proteksi session/token, permission dan policy backend, Department ownership, proteksi medical, separation-of-duties untuk approval PR, audit log untuk aktivitas penting, dan tab Sesi & Perangkat serta Audit Aktivitas sesuai akses yang berwenang. Daftar sesi tidak dimaksudkan sebagai online monitoring; validitas mengikuti umur session.

**Partially implemented / risk:** CSP berjalan dalam mode Report-Only apabila konfigurasi demikian; ini bukan enforcement. Status security header, cookie, HSTS, trusted proxy dan APP_DEBUG bergantung runtime/deployment. Assessment dan automated checks tidak membuktikan seluruh OWASP Top 10 atau ASVS terpenuhi. Credential incident Vercel yang pernah dilaporkan tetap berstatus terbuka sampai pemilik melakukan remediasi dan bukti tersedia.

Audit tidak menyimpan password, token, session ID, credential, payload sensitif, atau isi medis. `audit_logs.subject_type/subject_id` adalah referensi polymorphic tanpa FK database langsung.

## 13. Penyimpanan File

**Implemented:** Laravel Local Storage (`public` disk) dipakai secara terpisah untuk ikon aplikasi (`company_profiles.app_icon_path`), favicon (`company_profiles.favicon_path`), dan logo dokumen (`company_profiles.document_logo_path`). File dilayani melalui `public/storage`; ikon aplikasi dipakai sidebar dan favicon dipakai tab browser serta shell dokumen cetak. Upload divalidasi berdasarkan tipe gambar, MIME, ukuran, dan batas dimensi. Penggantian file mempertahankan file yang direferensikan dan baru membersihkan file lama setelah transaksi berhasil.

**Partially implemented / limitation:** upload attachment dokumen bisnis tidak tersedia. Penyimpanan lokal tidak dijamin persisten antar-instance/ephemeral deployment seperti Vercel; konfigurasi media persisten untuk deployment belum diimplementasikan atau dibuktikan. Panel menyajikan driver dan status symlink aktual, bukan konfigurasi provider cloud.

## 14. Integrasi & API

**Implemented:** halaman status integrasi; Laravel local file storage untuk logo; autentikasi dan route internal aplikasi.

**Tidak digunakan:** Cartrack/GPS tidak dipakai oleh perusahaan dan tetap nonaktif. **Belum dikonfigurasi / planned:** LocationIQ, provider AI, SMTP operasional, Accurate Online, WhatsApp, OCR, webhook atau sistem eksternal lain belum boleh dianggap terhubung hanya karena ditampilkan sebagai kartu. API publik/integrasi terverifikasi, sinkronisasi, dan job data eksternal bukan kapabilitas yang diklaim tersedia.

## 15. Acceptance criteria

### Kriteria implementasi yang telah dipenuhi dalam source yang didokumentasikan

- Pengguna tanpa permission, module access, Department scope, atau record authorization tidak memperoleh data bisnis melalui UI maupun endpoint terkait.
- Super Admin, Admin dan User dibatasi pada kewenangan berbeda; Department utama kosong tidak memberikan scope tak terbatas.
- Foreign key, unique constraint, validasi, dan soft-delete policy mencegah penghapusan record yang masih dibutuhkan workflow.
- Kalkulasi merekam input, hasil, markup, dan snapshot secara konsisten dengan service backend.
- Dashboard menampilkan query bisnis aktual yang dapat dilihat pengguna.
- Reset password administratif mencabut sesi yang terkait dan mewajibkan perubahan password sesuai lifecycle.
- Aktivitas administratif dan workflow penting dicatat tanpa menyimpan credential atau data medis.
- Logo dapat disajikan dari public storage saat disk dan symlink tersedia.

### Kriteria penerimaan operasional yang masih harus dipenuhi

- UAT pemilik proses lintas role dan enam departemen selesai serta ditandatangani.
- Aturan markup, pajak, diskon, mata uang, approval, penomoran, invoice/Payment Request ganda, dan rekonsiliasi disahkan oleh perusahaan.
- Backup/restore, monitoring, retensi, pemulihan, dan storage persisten deployment diuji pada lingkungan target.
- Seluruh integrasi eksternal yang memang dipilih dikonfigurasi, diuji, dan diawasi.

## 16. Batasan dan risiko tersisa

- Aturan duplicate Customer/Vendor Invoice dan kemungkinan Payment Request ganda belum menjadi aturan finansial perusahaan yang disepakati; constraint unik yang ada pada invoice vendor menggunakan fingerprint, bukan bukti bahwa seluruh skenario duplikasi tertutup.
- Nominal Trading/Trucking mengikuti markup konfigurasi saat ini; basis dan persentase masih perlu pengesahan bisnis. Tidak ada pajak/diskon pada rumus service yang dijelaskan.
- Customer Invoice dan Payment Request tidak membentuk general ledger atau bukti transfer; bank movement reference belum merupakan feed bank terverifikasi.
- Sebagian dokumen memiliki siklus draft/release terbatas; persetujuan multi-tahap, pembatalan, reversal, dan workflow yang belum didukung tidak diasumsikan ada.
- Logo lokal saja tidak menyediakan persistent shared storage untuk deployment ephemeral.
- Hasil UAT dan kesiapan produksi belum ditetapkan oleh dokumen ini. Konfigurasi lingkungan, praktik operasi, backup, dan remediasi credential eksternal tetap membutuhkan verifikasi terpisah.

## Lampiran A — cakupan data ERD

ERD yang menyertai dokumen ini mencakup seluruh tabel pada schema PostgreSQL lokal yang diverifikasi, termasuk enam Department, master dan transaksi, role/permission/pivot akses, ownership Department, approval PR, relasi bisnis, audit, session, profil/settings, template, soft delete, dan tabel Laravel infrastructure. Kolom polymorphic, legacy tanpa FK, composite FK, dan unique-pair dijelaskan sebagai catatan. ERD tidak mengungkap data record perusahaan.
