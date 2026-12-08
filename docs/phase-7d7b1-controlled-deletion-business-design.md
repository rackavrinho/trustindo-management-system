# TRUSTINDO AI — Phase 7D.7B.1 Controlled Deletion Business Design

**Tanggal:** 7 Desember 2026
**Branch / HEAD:** `raska` / `98fed5278434e58cbf6f7dd13178a3d71dbde369`
**Status dokumen:** usulan desain teknis internal untuk ditinjau; belum merupakan persetujuan formal business owner.

## Ringkasan keputusan rancangan

1. **Quotation dan kedua jenis Calculation menyimpan Department owner eksplisit.** `created_by` tetap mengidentifikasi pembuat; Department pada record menjadi identitas scope bisnis yang tidak berubah saat creator pindah, dinonaktifkan, atau soft-deleted.
2. **Quotation tidak dapat memiliki Department yang berbeda dari Calculation sumbernya.** Department Calculation harus terisi dan tervalidasi sebelum dipakai pada Quotation baru. Validasi dilakukan dalam transaksi sambil mengunci source row.
3. **Historical rows tidak di-backfill massal.** Kolom baru nullable; setiap row diklasifikasi A/B/C. Row tanpa bukti kontemporer tetap null, tidak dibagi ke Admin/User lintas creator dan tidak boleh dipakai sebagai source Quotation baru sampai ditinjau.
4. **Customer, Supplier, Fleet Unit dan Calculation hanya dapat Soft Delete bila belum memiliki referensi/dependency.** Jika pernah dipakai, gunakan deactivation/archival dan pertahankan historical reference. Tidak ada hard delete dari website.
5. **Transaksi `recorded`, dokumen yang sudah di-issue/post/paid, HR/Medical, dan QMS tidak masuk CRUD Delete umum.** Cancellation/reversal memerlukan lifecycle serta persetujuan bisnis tersendiri.
6. Lifecycle existing lima tipe tetap memakai `BusinessDraftDataLifecycle`. Perluasan harus menggunakan registry/guard entity-specific, feature flags per tipe, permissions terpisah, row locks, dan dependency checks; tidak membuat service duplikat untuk entity shared.

## Baseline dan pemisahan repository

- Repository `/home/raskuy/Projects/trust-indo-am/trustindo-ai`; branch `raska`; HEAD `98fed5278434e58cbf6f7dd13178a3d71dbde369`.
- Index bersih. Local ref `origin/raska`: ahead 7, behind 0.
- PostgreSQL `trustindo_ai`, role `trustindo_app`, socket `/var/run/postgresql`; metadata/runtime config diperiksa read-only, `DB_URL` kosong.
- Development migration **68/68 Ran**; Neon Operational manifest lokal **66/66**. Tidak ada akses Neon.
- Runtime grants tetap Super Admin/Admin/User **112/79/58**. Controlled Delete/Restore aktif dan saat ini hanya untuk lima entity Draft existing.
- Credential incident Vercel tetap **OPEN**. Expiry lokal yang dilaporkan bukan bukti revokasi provider.
- Perubahan QMS lokal dan tiga ERD/PRD tetap tersedia dan tidak diubah. Laporan 7D.7A tetap untracked. Fase ini hanya menambah dokumen desain ini; tidak mengubah source, migration, permission, database, atau data.

Rancangan memakai inventory aktual laporan [Phase 7D.7A](/home/raskuy/Projects/trust-indo-am/trustindo-ai/docs/phase-7d7a-remaining-module-deletion-audit.md): 33 leaf submenu, 28 tabel entity persisten; submenu invoice dan Purchase Request mempunyai shared views; Monitoring Armada adalah projection.

## Prinsip bisnis dan data ownership

- Department ownership adalah atribut dokumen bisnis. Jangan menurunkannya terus-menerus dari Department creator saat ini.
- `created_by`, `created_at`, dan audit history tetap menunjukkan siapa yang membuat record; tidak diganti saat assignment atau perubahan organisasi.
- Department owner ditetapkan sekali pada pembuatan record. Perubahan assignment setelah tersimpan hanya sebagai koreksi terotorisasi dan tercatat lengkap; perpindahan creator tidak mengubah Department record.
- Department aktif dan cocok dengan module dipilih/ditetapkan untuk record baru. Department lama tetap direferensikan meski dinonaktifkan; data lama tidak dipindah atau dihapus otomatis.
- Soft Delete hanya menyembunyikan record dari active selection; FK, identifier, snapshot, child rows dan audit tetap dipertahankan. Website tidak menyediakan hard Delete.
- Delete bukan pengganti cancellation, reversal, koreksi, atau proses retensi.
- Semua operasi melewati permission, module allowlist, Department scope, record policy, status dan dependency validation. Super Admin tidak melewati validasi bisnis.

## Explicit Department ownership: Quotation dan Calculation

### Schema yang diusulkan

Tambahkan kolom nullable pada tahap rollout transisi:

| Table                   | Kolom dan relasi yang diusulkan                                                                                      | Index                                 |
| ----------------------- | -------------------------------------------------------------------------------------------------------------------- | ------------------------------------- |
| `quotations`            | `department_id` FK ke `departments.id`, `ON DELETE RESTRICT`; `department_name_snapshot`, `department_code_snapshot` | `(department_id, status, created_at)` |
| `trucking_calculations` | `department_id` FK `RESTRICT`; snapshot nama/kode Department                                                         | `(department_id, status, created_at)` |
| `trading_calculations`  | `department_id` FK `RESTRICT`; snapshot nama/kode Department                                                         | `(department_id, status, created_at)` |

Tidak ada default/backfill otomatis. Nullable diperlukan untuk historical records yang belum terverifikasi. Semua record baru saat ownership feature aktif wajib menyimpan Department. Snapshot dibuat dari Department terpilih saat transaksi dan tidak berubah karena rename; FK tetap menjadi nilai owner yang digunakan authorization.

Department ownership pada kedua Calculation direkomendasikan sebagai bagian prasyarat 7D.7B.2, bukan menunggu 7D.7B.4. Quotation memakai Calculation sebagai source dan Department harus sama. Bila Calculation legacy belum memiliki Department, pembuatan Quotation baru dari source itu ditolak sampai ada assignment yang tervalidasi.

Semua FK menggunakan restrict; tidak ada cascade. Indeks mengikuti query aktif/terhapus dan Department/status yang benar-benar digunakan. Untuk integritas source, service dalam satu transaksi harus mengunci Calculation terpilih, memeriksa status/visibility dan memastikan `quotation.department_id === source.department_id`. Defense-in-depth berupa composite unique/FK `(id, department_id)` untuk sumber Trucking/Trading dapat ditambahkan bila kompatibel dengan dua source FK yang nullable dan constraint exactly-one-source; migrasi PostgreSQL harus menguji kondisi legacy null. Validasi aplikasi + row lock tetap wajib sekalipun composite FK digunakan.

### Aturan Department saat record baru dibuat

| Actor       | Department assignment                                                                                                                                                                         |
| ----------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Super Admin | Memilih Department aktif yang cocok dengan module Sales dan konteks bisnis/source. Tetap harus punya source yang dapat diakses; role Super Admin tidak membuat Department null menjadi valid. |
| Admin       | Memilih Department aktif yang berada di `user_department_access` dan sesuai module access. Source Calculation harus berada di Department yang sama.                                           |
| User        | Department berasal dari Position utama yang aktif; harus sesuai module access dan sama dengan Department source. Tidak ada pilihan arbitrary lintas Department.                               |

Customer tidak memiliki Department owner pada schema. Nama Customer, PIC, alamat, role, atau Department creator bukan fallback untuk menetapkan Department Quotation/Calculation. Referensi Customer harus tetap lulus CustomerAuthorization dan kebijakan bisnis; Department dokumen berasal dari assignment eksplisit dan pemeriksaan source.

### Creator berubah atau tidak lagi aktif

- Department owner tersimpan tidak berubah saat creator pindah Department/Position.
- User lain yang memiliki module permission dan scope atas Department record dapat membaca metadata yang diizinkan menurut policy; `created_by` tetap tercatat sebagai pembuat.
- Creator yang dinonaktifkan/soft-deleted tidak membuat record terbuka ke scope lain. Read/lifecycle tunduk pada policy, permission, scope, dan status record; tidak ada transfer ownership implisit.
- Department dinonaktifkan memblokir assignment/source baru. Historical record tetap ada. Akses historical mengikuti scope/policy yang disetujui; tidak memberikan visibilitas global.

### Read visibility dan sensitive fields

Query shared read memakai gabungan `module access + read permission + department_id eksplisit + record policy`. Row Department null tidak shared. Creator-only read legacy dapat dipertahankan bila masih memenuhi policy, sementara Super Admin tetap mengikuti permission dan business rules.

Read hanya memberi metadata yang dibutuhkan (nomor/judul, Customer, status, tanggal, total sesuai role). Read bersama tidak memberi Update, Delete, Restore, Release, approval, Customer PO reference, source Calculation UUID, snapshot harga/modal/biaya, atau margin. Field Calculation internal tetap memakai authorization per Calculation. Backend capability tetap sumber kebenaran untuk UI.

## Historical Quotation/Calculation migration dan assignment review

### Migrasi

1. Migrasi additive menambah FK/index/snapshot nullable untuk Quotation dan kedua Calculation; tidak mengubah `created_by`, source IDs, snapshots harga, angka kalkulasi, tanggal atau status.
2. Tidak ada blanket update/backfill, seeder, atau default Department. Tidak mengisi dari creator Position sekarang, nama Customer, nama pengguna, role, maupun tebakan dari module.
3. Code rollout memeriksa schema sebelum mengakses kolom. Flag ownership default false. Setelah flag aktif, record baru wajib explicit owner; missing schema/owner gagal tertutup tanpa 500 atau akses global.
4. Tidak ada `NOT NULL` sampai seluruh historical disposition disetujui. Pilihan desain yang aman adalah mempertahankan nullable untuk legacy dengan policy null yang ketat; bila bisnis meminta NOT NULL, perlu fase manual remediation dan verifikasi tersendiri.

### Klasifikasi row lama

| Kelas                      | Bukti yang diperlukan                                                                                                                                  | Perlakuan                                                                                                                                                                              |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A — dapat dibuktikan       | Bukti kontemporer dan immutable yang secara langsung menyebut Department owner saat transaksi (mis. audit/document snapshot eksplisit yang sudah ada). | Dapat di-assign setelah reviewer memvalidasi source, scope dan relasi; assignment tetap tercatat. Tidak menganggap bahwa suatu row pasti masuk kelas A.                                |
| B — perlu review manual    | Ada bukti kontekstual yang memerlukan interpretasi (dokumen sumber, otorisasi saat kejadian, atau konteks transaksi) tetapi belum konklusif.           | Pending review; dua pihak berbeda menilai evidence, alasan, Department yang diusulkan, dan potensi dampak akses. Tidak dibagikan selama pending.                                       |
| C — tidak dapat ditentukan | Tidak ada bukti yang cukup, konflik evidence, atau Department tidak bisa dibuktikan.                                                                   | Tetap `department_id = null`; tidak shared kepada Admin/User, tidak dapat jadi source Quotation baru, tidak dipindahkan otomatis. Super Admin/creator hanya mengikuti policy existing. |

Kondisi schema lama tidak membuktikan Department historis. Saat ini creator Position, Customer, dan role tidak cukup sebagai bukti tunggal. Prosedur review harus menerima bukti yang benar-benar tersedia per record; bila tidak ada, klasifikasikan C.

### Assignment permission dan audit

- Permission assignment Department dipisah dari `create`, `update`, `delete`, dan `restore`: usulan `quotations.assign_department`, `trucking_calculations.assign_department`, dan `trading_calculations.assign_department`.
- Historical assignment memerlukan permission tambahan terpisah (usulan `quotations.assign_historical_department` dan padanannya untuk Calculation), evidence reference, reason, old/new Department, actor, waktu, dan outcome.
- Usulan lifecycle review adalah dua tahap dengan maker-checker: pengusul tidak dapat menyetujui usulannya sendiri. Jika membutuhkan queue/pending state yang enforceable, sediakan tabel append-only assignment review (entity, record, old/new Department, evidence reference, reason, submitted/reviewed actor/time, status); jangan hanya mengandalkan pesan UI. Existing `AuditLogService` mencatat peristiwa final.
- Semua nama di atas hanya rancangan permission catalogue; tidak ada permission atau grant yang dibuat di fase ini. Assignment tidak mengubah `created_by` atau timestamp dokumen.

## Master data Delete, Restore, dan deactivation

| Entity            | Delete eligible                                                                                                                                                                                             | Jika pernah dipakai                                                                                                     | Eligibility / Restore gate                                                                                                                                                                  |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Customer          | Soft Delete hanya jika tidak ada Calculation, Quotation, PO, Delivery, Service Completion, Invoice, Schedule, reconciliation, PIC assignment, termasuk relation/pivot/soft-deleted dependency yang relevan. | Deactivation/archive agar selector baru mengecualikannya dan dokumen historical tetap dapat resolve.                    | Pertahankan `customer_code` unique selama tombstone. Restore hanya jika uniqueness/active policy dan scope valid; relation historis gunakan `withTrashed` atau snapshot.                    |
| Supplier & Vendor | Soft Delete hanya jika tidak ada Vendor Quotation, Vendor PO, Goods Receipt/Invoice downstream, payment reference, atau pemakaian terkait.                                                                  | Nonaktifkan/archive; tetap tampil pada PO/invoice historis dan pencarian historical, tidak tersedia untuk dokumen baru. | Tambah normalized identity/duplicate strategy sebelum migration: saat ini nama Supplier tidak punya unique constraint. Restore harus menolak collision dan tidak membebaskan identity lama. |
| Fleet Unit        | Soft Delete hanya jika tidak ada Schedule, assignment maintenance/operasional atau dokumen lain yang menunjuk unit.                                                                                         | Retire/inactivate; Schedule/historical report harus tetap menampilkan identitas unit lama.                              | `unit_code` dan `license_plate` tetap reserved. Status baru atau soft-delete filter harus konsisten dengan pilihan aktif dan restore validation.                                            |

Semua kandidat memerlukan query dependency terpusat yang memeriksa FK langsung, pivot, child, transaksi soft-deleted yang relevan dan historical links. Baris master dikunci sebelum pemeriksaan; semua flow yang membuat reference juga mengunci row yang sama. Soft Delete tidak menjalankan cascade. Audit menyimpan actor, entity, Department jika ada, alasan dan hasil tanpa menyalin data sensitif.

Jika master pernah memiliki histori, gunakan deactivation/archival; jangan menutupi relation historical. Restore memeriksa unique identifier, Department/scope, active business state dan seluruh parent/dependency. User tidak memperoleh destructive permission baru.

## Calculation Delete dan Restore

Trucking Calculation dibuat berstatus `calculated`, Trading Calculation berstatus awal `draft`; status tersebut sendiri tidak cukup untuk menentukan eligibility. Nilai input, biaya, total modal, markup dan harga jual adalah snapshot historis dan tidak boleh diubah oleh Delete/Restore.

**Eligibility yang diusulkan:** record hanya boleh soft-delete jika:

- Tidak direferensikan oleh Quotation aktif maupun soft-deleted, schedule, invoice, atau dokumen lain.
- Tidak menjadi source/parent untuk recalculation descendant; cek `recalculated_from_id` dan related records termasuk history.
- Creator/module/Department authorization valid dan Department owner eksplisit.
- Record belum masuk workflow lain dan query/reference creation terkunci terhadap Delete.

Restore harus memastikan Department, Customer/source lineage dan semua parent yang diperlukan valid; tidak boleh membuka kembali record ke Department lain. Service pembuat Quotation dan recalculation harus `lockForUpdate` pada source. Delete mengunci source Calculation yang sama lalu mengulang cek dependency. Race request diuji di PostgreSQL. FK Quotation-to-Calculation `RESTRICT` dipertahankan. Tidak ada perubahan nilai atau snapshot existing.

`department_id` pada Calculation disarankan menjadi prasyarat 7D.7B.2. Jika owner memilih tidak menambahkannya, 7D.7B.4 belum siap: scope akan terus bergantung pada creator dan Department Quotation tidak dapat konsisten dengan source.

## Transaction lifecycle matrix

| Entity                                  | State yang ada                                                                                | Proposal lifecycle                                                                                                                                                            | Dependency / financial integrity                                                                               | Approval / keputusan terbuka                                                                 |
| --------------------------------------- | --------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| PO Customer                             | Dibuat `recorded`; bukan Draft                                                                | Tidak generic Delete. Cancel hanya sebelum fulfillment, dan sebagai event dengan reason/actor; setelah downstream gunakan reversal chain.                                     | Quotation, Purchase Request, Vendor PO; Delivery, Service Completion, Invoice dan rekonsiliasi dapat menyusul. | Sales + Finance putuskan titik tidak bisa dibatalkan, status/permission, dan siapa approver. |
| Surat Jalan                             | `recorded`; tidak ada Draft state                                                             | Jangan menghapus bukti pengiriman. Koreksi/void event hanya untuk record salah/duplikat; actual delivery memerlukan return/adjustment.                                        | PO, Customer, Schedule, line items, Operational Reconciliation, Customer Invoice.                              | Operations/Sales + Finance putuskan koreksi setelah invoice/reconciliation.                  |
| Penyelesaian Jasa                       | `recorded`; tidak ada Draft state                                                             | Koreksi/superseding event, bukan delete nilai asli.                                                                                                                           | Customer PO dan Customer; berpotensi menjadi bukti billing.                                                    | Sales menentukan siapa boleh mengoreksi dan dampaknya pada Invoice.                          |
| Penerimaan Barang                       | DB check membatasi `draft`; route tetap menerima VPO `released`                               | Jangan menganggap Draft berarti barang belum diterima. Soft Delete hanya bila definisi owner menyatakan record belum diposting/diakui; sesudah receipt gunakan void/reversal. | VPO, receipt items, Supplier Invoice dan potensi inventory/accounting posting.                                 | Purchasing/Inventory/Finance harus mendefinisikan arti Draft dan titik posting.              |
| Invoice Customer                        | Service membuat `draft`; page Accounting read-only; tidak ada issue/cancel route yang diaudit | Pertimbangkan soft delete hanya sebelum dikirim/diposting, tanpa reconciliation/downstream. Setelah issue gunakan void/credit note/reversal.                                  | Customer, PO pivot, Operational Reconciliation, laporan finansial; no delete on posted/paid.                   | Finance menetapkan kapan invoice menjadi issued/posting dan aturan credit note.              |
| Invoice Vendor                          | DB check membatasi `draft`; dua department pages memakai entity yang sama                     | Satu lifecycle service shared. Soft Delete hanya sebelum dikirim/diposting dan tanpa Payment Request; sesudah itu cancellation/credit adjustment.                             | Supplier, VPO, Goods Receipt, Payment Request, unique duplicate fingerprint.                                   | Finance/Purchasing menetapkan invoice authenticity, posting, payment dan duplicate behavior. |
| Payment Request                         | DB check membatasi `draft`; no payment transition route                                       | Cancel/withdraw sebelum instruksi pembayaran. Setelah instruksi/paid, reversal/financial adjustment. Draft soft-delete hanya setelah owner memastikan belum diajukan.         | Pivot PR dan Vendor Invoice; payment/bank settlement downstream harus dicek.                                   | Finance menyetujui lifecycle, separation-of-duties, status dan approval.                     |
| Rekonsil Operasional                    | Tidak memiliki status lifecycle/cancel; record mereferensikan Delivery Note                   | Reversal record yang menyebut reconciliation asal dan alasan; tidak menghapus source links atau mengedit histori.                                                             | Delivery Notes dan Customer Invoice.                                                                           | Operations + Finance tentukan correction vs reversal dan dampak laporan.                     |
| Rekonsiliasi Accounting / Bank Movement | `unverified` / `unmatched` dibatasi DB; record adalah bukti movement                          | Tidak Delete. Koreksi menggunakan adjustment/replacement event dengan referensi asal.                                                                                         | Bank Account FK `RESTRICT`; matching/verification dapat memengaruhi laporan.                                   | Finance menetapkan audit/retention dan approval koreksi rekening/nominal.                    |

Tidak ada status `draft` baru yang ditambahkan hanya untuk mengaktifkan Delete. Cancellation/reversal tidak boleh menghapus row atau mengubah nilai transaksi historis; event kompensasi menyimpan source ID, alasan, actor, timestamp, approver, nilai referensi dan status tanpa menggandakan field sensitif yang tidak diperlukan.

## HRGA, Medical, QMS

- **Employee:** pertahankan `deactivate/reactivate`; jangan hapus Employee yang menjadi parent HR, Asset, Internal Audit, atau Problem Record.
- **Attendance, Leave, Training:** historis; jika koreksi diperlukan, buat correction/superseding record append-only dengan referensi record asal, reason, actor, waktu berlaku dan audit; jangan menimpa atau menghapus histori tanpa approval HR.
- **Asset:** gunakan existing status/deactivation dan assignment history; pelepasan/retirement memerlukan status bisnis, bukan CRUD Delete.
- **Medical:** tetap dilindungi `PrivateNoStore`, Medical permissions dan pembatasan Admin/User. Tidak ada Delete/Restore umum. Retensi/pemusnahan hanya melalui kebijakan legal/privacy terpisah.
- **Internal Audit dan Problem Record:** pertahankan status/progression, Department scope, responsible employee/auditor, corrective action dan audit trail. Jika pembatalan jadwal/catatan salah dibutuhkan, usulkan event khusus yang mempertahankan record; perlu persetujuan QMS, bukan permission Delete.

## Authorization matrix dan permission yang diusulkan

Role dan grant tidak berubah: Super Admin 112, Admin 79, User 58. Catalogue permissions yang dirancang tidak otomatis mengubah grant.

| Action            | Super Admin                                                                       | Admin                                                                      | User                                                              |
| ----------------- | --------------------------------------------------------------------------------- | -------------------------------------------------------------------------- | ----------------------------------------------------------------- |
| Read              | Permission + record/module policy; scoped record sesuai business rules            | Permission + individual module access + explicit Department scope + policy | Permission + Department utama/module + ownership/policy           |
| Create            | Permission + valid explicit Department dan source                                 | Permission + Department yang diizinkan dan source cocok                    | Permission + Department utama yang aktif; no arbitrary assignment |
| Update            | Permission + record policy/status                                                 | Permission + module/Department scope + policy                              | Existing update/ownership policy; tidak berasal dari read         |
| Delete            | Permission entity-specific + eligible state + zero blocking dependency            | Sama, ditambah module/Department/record scope                              | Tidak memperoleh Delete baru                                      |
| Restore           | Permission entity-specific + parent/uniqueness/reference revalidation             | Sama, ditambah module/Department/record scope                              | Tidak memperoleh Restore baru                                     |
| Assign Department | Permission assignment + target/source valid; historical assignment memakai review | Target Department harus ada dalam explicit scope dan sesuai module/source  | Department utama; tidak dapat assign ke luar scope                |
| Cancel / Reverse  | Permission terpisah + state machine/approver/business rules                       | Sama + module/Department scope + separation-of-duties                      | Tidak otomatis diberikan                                          |

Permission catalogue baru yang mungkin dibutuhkan (belum dibuat/granted):

- Assignment: `quotations.assign_department`, `trucking_calculations.assign_department`, `trading_calculations.assign_department`; historical review terpisah `*.assign_historical_department` bila disetujui.
- Master/calculation: `customers.delete/restore`, `suppliers.delete/restore`, `fleet_units.delete/restore`, `trucking_calculations.delete/restore`, `trading_calculations.delete/restore`.
- Cancellation/reversal yang disetujui owner: entity-specific `*.cancel` atau `*.reverse`; bukan reuse `update`, `delete`, atau `restore`.
- Create/read/update, release, approval, Department assignment, Delete, Restore, Cancel dan Reverse tetap permission terpisah. Naming mengikuti prefix entity dan pola katalog existing. Existing permissions lima lifecycle tidak diduplikasi.

## Shared entity architecture

- **Invoice Customer:** Sales create/read dan Accounting view adalah satu `customer_invoices` entity. Satu lifecycle service/policy/delete type; Accounting projection tetap read-only sesuai capability.
- **Invoice Vendor:** Purchasing dan Accounting memakai `vendor_invoices`; satu policy/service/dependency check yang mencakup supplier, VPO, GR, Payment Request. Jangan buat dua delete route atau permission berkonflik.
- **Surat Jalan:** Sales list dan route operasional memakai `delivery_notes`; satu status/cancellation policy jika owner menyetujuinya.
- **Purchase Request Disetujui/Review:** projection/filter `purchase_requests`; Delete tetap hanya Draft sesuai existing lifecycle, tidak ada aksi pada approved view.
- `BusinessDraftDataLifecycle` dapat dipertahankan sebagai orchestrator allowlist dan transaksi. Pisahkan eligibility/resolver per entity agar business rules tidak menjadi kondisi umum yang mengabaikan model. Capability backend mengontrol table actions; UI tidak menghitung policy sendiri.

## Frontend design

Gunakan komponen TRUSTINDO AI yang sudah ada: Data table, server action capability, confirmation dialog, Aktif/Terhapus listing, Restore action, `StatusBadge`, filter dan pagination.

- Aksi Delete hanya dirender bila controller memberi `canDelete=true`; endpoint tetap memeriksa permission/policy/state/dependency setelah lock.
- Aktif/Terhapus query mengikuti module/Department/ownership scope; pencarian pada Deleted view tidak membocorkan record lintas Department.
- Gunakan label tindakan yang sesuai lifecycle: Hapus Data hanya bagi eligible soft-delete; Nonaktifkan/Arsipkan untuk master; Batalkan/Tarik Kembali atau Reversal untuk event yang disetujui. Jangan tampilkan tombol jika endpoint/policy backend belum tersedia.
- Shared read Quotation tidak menampilkan Update/Delete/Restore/Release hanya karena detail dapat dibaca. Hidden sensitive fields tetap tidak dimuat ke response.

## Implementasi berurutan dan activation gates

| Phase                               | Files/area yang diperkirakan                                                                                                                                                                                                                                                                                                                       | Migration/permission/flag                                                                                                                                                                                                                                                                    | Dependencies dan gates                                                                                                                                                                                                   |
| ----------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **7D.7B.2 — Department ownership**  | `Quotation`, `TruckingCalculation`, `TradingCalculation` models; requests `StoreQuotationRequest`, `StoreTruckingCalculationRequest`, `StoreTradingCalculationRequest`; respective controllers/services/authorization; `quotations/create.tsx`, `trucking/create.tsx`, `trading/create.tsx`; User Department scope helpers; related Feature tests. | Additive nullable Dept FK/index/snapshots; optional composite source FK; assignment/review migration only if approved; catalogue-only `*.assign_department` and historical review permissions. Flag `QUOTATION_DEPARTMENT_OWNERSHIP_ENABLED=false` by default, fail closed if schema absent. | Owner approves Department provenance and maker-checker; new Calculation Department matches Quote; no automatic backfill; confirm null legacy behavior; full authorization, source lock, dashboard/list/read field tests. |
| **7D.7B.3 — master data**           | Customer/Supplier/FleetUnit models, controllers, authorization/policies, requests/services, select queries/forms, shared lifecycle registry/controller, index/show pages and tests.                                                                                                                                                                | Additive per-table `deleted_at` or approved active status, FK/index/uniqueness strategy; entity permission pairs; per-entity lifecycle flags default false.                                                                                                                                  | Prove zero references including trashed/pivots; referenced rows use deactivation; update all selectors/historical relations; concurrent reference locks; restore collision checks; separate local activation.            |
| **7D.7B.4 — Calculation lifecycle** | Calculation models/controllers/services/authorizations/requests/forms and Quotation source service; shared lifecycle registry; Calculator and Quotation tests.                                                                                                                                                                                     | `deleted_at` on Trucking/Trading only; permissions per entity; dedicated flags default false. Department fields are prerequisite from 7D.7B.2.                                                                                                                                               | No Quote/document/descendant references; same row lock in create/recalculate/delete; snapshots immutable; source restoration, null/legacy scope, sensitive values and Admin/User scope tested.                           |
| **7D.7B.5 — transaction lifecycle** | Entity-specific Sales/Purchasing/Accounting/Operational services/controllers/policies/routes and shared invoice/Delivery views.                                                                                                                                                                                                                    | Additive event/status columns only after owner approves semantics; distinct `.cancel`/`.reverse` permissions; flags per approved workflow.                                                                                                                                                   | Signed owner decisions for draft/issued/posted/paid, approval separation, reversal/audit/report rules, downstream integrity and concurrency; no generic Delete expansion.                                                |

### Migration rollout dan rollback design

- Migrations additive, nullable dan explicitly indexed/FK `RESTRICT`; no data backfill, default Department, cascade, or role grant in migration.
- Deploy schema before code that references fields. Code checks table/column and fails closed with clear readiness status when missing; do not make current five lifecycle types depend on new entity schemas.
- Retain global lifecycle kill switch but gate schema/capability per entity so one pending migration does not disable unrelated supported types. New per-entity flags default false.
- Permission migrations add catalogue rows only. Role pivot updates require a separate reviewed activation authorization; normal seeder tidak menimpa grants custom.
- Enable after migration/schema verification, historical review approval and tests on isolated `trustindo_ai_test`; do not run development seeder or migration as part of this design.
- Rollback begins by disabling only affected entity flag, then deploying compatible code. Keep additive columns/tombstones/audit history. `down()` must refuse when non-null Department assignments, soft-deleted rows, review records, or grants would be lost; never erase data to force rollback.

## Security dan regression requirements

Sebelum aktivasi, focused dan full PostgreSQL regression harus membuktikan:

- Super Admin/Admin/User permission separation; Admin module + Department allowlist; User main Department; shared reader tidak dapat update/release/delete/restore/approval.
- SA tanpa Department wajib pilih owner; Admin hanya memilih scope; User memakai Department utama; Calculation source dan Quote Dept cocok; null/inactive/conflicting Dept ditolak.
- Creator pindah, nonaktif, dan soft-deleted tidak mengubah record Department atau membuka record lintas scope.
- Historical A/B/C triage, review maker-checker, audit immutable, denied/incomplete evidence fail-closed, tidak ada Customer-name/current-position inference.
- Active selectors mengecualikan inactive/soft-deleted; historical rows masih menampilkan master relation; no hard delete/cascade; restore uniqueness and parents.
- Concurrent create-reference, recalculate/release/approval dan Delete/Restore menggunakan row locks yang sama; transaksi rollback tidak meninggalkan partial pivot/audit state.
- Approved PR projection read-only; Invoice dan Delivery cross-department pages satu policy; sensitive calculation fields dan Medical data tidak bocor.
- Transaction cancellation/reversal tidak mengubah nilai historis dan hanya tersedia setelah state/approval rules owner-approved.

Automated regression memakai database PostgreSQL `trustindo_ai_test` yang diverifikasi sebelum test writer; browser verification tetap perlu visual walkthrough setelah implementasi. Tidak menjalankan tests pada fase desain ini.

## Keputusan business owner yang masih dibutuhkan

1. Setujui Department sebagai immutable ownership untuk Quotation dan Calculation serta kebijakan user role yang memilih Department utama.
2. Setujui scope Department yang boleh dipilih Super Admin dalam Sales dan apakah maker-checker diwajibkan untuk semua historical assignment.
3. Setujui evidence yang dapat memasukkan legacy rows ke kelas A/B; definisikan pejabat yang menilai; record C tetap null.
4. Setujui apakah Customer/Supplier/Fleet Unit yang belum terpakai boleh di-soft-delete atau seluruh master hanya boleh dinonaktifkan; aturan unique supplier identity dan kode yang tetap reserved.
5. Definisikan kapan Goods Receipt/Invoice/Payment Request benar-benar submitted, issued, posted, paid atau inventory-affecting; “draft” saat ini tidak cukup untuk menyimpulkan aman dihapus.
6. Setujui cancellation/reversal authority, alasan wajib, approver, separation-of-duties dan efek ke laporan untuk PO Customer, Delivery, Service Completion, Invoice dan Rekonsiliasi.
7. HR/Legal/Privacy/QMS menetapkan retensi dan correction/void process untuk Attendance, Leave, Training, Medical, Internal Audit dan Problem Record.
8. Setujui apakah permission baru diberikan kepada Admin atau hanya Super Admin saat aktivasi; User tetap tanpa Delete/Restore baru. Grant baseline tidak berubah pada dokumen ini.

## Credential incident dan readiness

- **Credential incident: OPEN.** Token Vercel dilaporkan kedaluwarsa pada audit lokal terdahulu; expiry bukan bukti revokasi provider. Pemilik akun masih perlu memverifikasi pencabutan/rotasi melalui kanal yang disetujui.
- Tidak ada token digunakan/ditampilkan; tidak ada akses Vercel, Neon, cloud, atau production. Manifest lokal 66/66 dipertahankan.
- **Local technical readiness:** rancangan teknis Phase 7D.7B.1 lengkap untuk review; runtime grants/schema tidak diubah.
- **Phase 7D.7B.2: NOT READY untuk implementasi** sampai formal business owner menerima model Department, historical evidence/review process, dan permission/activation design. Dokumen ini adalah proposal internal, bukan approval.
- **Production readiness:** tidak dinilai dan tidak diotorisasi.

## Perubahan fase ini

File baru `docs/phase-7d7b1-controlled-deletion-business-design.md`. Tidak ada source code, migration, backfill, record, grant, seeder, QMS, atau ERD/PRD yang diubah. Tidak ada staging, commit, push, atau deploy.
