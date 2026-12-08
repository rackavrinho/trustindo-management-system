# Phase 4B — Trucking Document Print Preview Decisions

Dokumen ini mencatat batas implementasi Phase 4B. Aturan dan layout berikut merupakan pilihan teknis sementara; tidak ada persetujuan format atau kebijakan final client yang disimpulkan.

## Renderer dan status dokumen

- Preview Rekonsil Operational dan Invoice Customer Trucking menggunakan fondasi rendering Phase 4A: halaman Inertia terautentikasi, shared `PrintDocumentLayout`, root dokumen khusus, CSS cetak A4, dan dialog print browser.
- Browser dapat menawarkan Save as PDF. Aplikasi tidak membuat file PDF langsung atau mengirim dokumen ke customer.
- Preview dan print bersifat read-only. Keduanya tidak mengubah status atau referensi, mencatat approval/pembayaran, menerbitkan Invoice, ataupun membuat nomor dokumen baru.
- Belum ditemukan template cetak resmi atau mockup client di repository. Output ditandai `PREVIEW`; Invoice juga menampilkan `DRAFT`. Layout sementara ini bukan format final client.

## Rekonsil Operational

- Data diambil dari Operational Reconciliation, Customer, relasi Surat Jalan Operational, Schedule, dan Quotation yang memang terhubung.
- Tanggal, driver, kendaraan, asal, dan tujuan memakai nilai aktual pada `delivery_snapshot`, dengan fallback ke kolom aktual Delivery Note untuk record legacy. Data rencana Schedule tidak menggantikan data aktual.
- Preview membutuhkan Surat Jalan Operational, konsistensi Customer pada Rekonsil/Surat Jalan/Schedule, dan—bila Schedule memiliki Quotation—Quotation harus berstatus released, bersumber dari Trucking, serta milik Customer yang sama. Tidak dibuat nilai finansial atau klaim persetujuan.
- Jumlah baris Surat Jalan dan jumlah Schedule unik ditampilkan terpisah. Jumlah Schedule tidak disebut sebagai jumlah perjalanan.

## Invoice Customer Trucking dan eligibility

- Invoice menggunakan nominal, mata uang, tanggal, snapshot Customer, serta snapshot Customer PO yang telah tersimpan. Sistem tidak menghitung tarif perjalanan, item, subtotal, atau pajak.
- Klasifikasi Invoice diturunkan dari Quotation pada semua Customer PO Invoice. Semua sumber harus berjenis sama dan konsisten terhadap Customer. Customer PO tanpa Quotation, sumber yang tidak terklasifikasi, dan campuran Trading/Trucking tidak mendapat preview otomatis.
- Trading preview hanya tersedia untuk Invoice draft dengan Customer PO Trading yang konsisten dan tanpa referensi Rekonsil Operational.
- Trucking preview mensyaratkan Invoice draft, Customer PO Trucking yang konsisten, permission Sales khusus untuk referensi Rekonsil, dan set Quotation released Trucking pada Schedule terkait yang sama persis dengan set Quotation pada PO. Semua Rekonsil harus dapat diakses melalui scope Customer dan berisi Surat Jalan Operational yang konsisten. Konflik atau referensi yang tidak lengkap ditolak.
- Invoice legacy tanpa PO/Quotation yang dapat mengklasifikasikan konteks, atau dengan referensi Rekonsil yang bertentangan, tidak ditampilkan menggunakan template Trading maupun Trucking.
- Referensi Rekonsil pada Invoice bukan alokasi nominal. Satu Rekonsil dapat direferensikan lebih dari satu Invoice dan belum ada mekanisme alokasi nilai antar Invoice. Karena itu preview tidak menyatakan bahwa nominal Invoice berasal dari atau telah direkonsiliasi terhadap seluruh perjalanan.

## Keputusan untuk Business UAT

- Validasi sumber klasifikasi Trading/Trucking, syarat Quotation dan Rekonsil untuk Invoice, serta perlakuan Customer PO legacy dan PO campuran.
- Konfirmasi layout resmi, ukuran kertas, field perusahaan/legal, istilah, bahasa, tanda tangan, dan informasi yang harus dicetak.
- Tentukan apakah Rekonsil dapat dipakai beberapa Invoice dan apakah diperlukan alokasi nilai/kuantitas sebelum menyebut dokumen saling direkonsiliasi.
- Tentukan proses approval, issuance, distribusi, dan audit cetak secara terpisah. Phase 4B tidak mengimplementasikan lifecycle tersebut.
