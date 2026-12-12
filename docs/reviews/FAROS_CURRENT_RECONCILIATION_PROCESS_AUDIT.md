# FAROS Current Reconciliation Process Audit

10 Desember 2026 · Working tree FAROS New Suite

## 1. Executive Summary

FAROS dapat merekonsiliasi **mutasi bank dengan dokumen IP/OP dan jurnal yang sudah ada di SAP**, lalu menyimpan alokasi dan approval lokal. AR/AP dapat menghitung aplikasi invoice dari evidence SAP dan membuat review atau proposal atas **payment SAP existing**. Sejak baseline, mutasi Bank tanpa kandidat andal dapat diteruskan secara manual ke AR/AP serta ditautkan ke satu kasus aktif. Bank dapat melihat kasus tersebut.

**Workflow pembayaran baru berhenti pada approval FAROS.** Web operasional tidak memiliki aksi pembentukan atau pengiriman IP/OP baru. Builder menghasilkan payload kanonis dan fixture QA menjalankan simulasi tersendiri. Service Layer bisnis tetap read-only. Dokumen SAP tidak menerima fingerprint FAROS melalui workflow ini. Konfirmasi, refresh yang dipicu posting, dan finalisasi Bank atas payment baru belum terhubung.

Gap finansial yang perlu dibedakan dari pencegahan draft duplikat adalah bahwa **tautan handoff tidak mencadangkan saldo bank**. Bank menjaga kapasitas bank/GL, AR/AP menjaga klaim invoice/payment existing, dan simulator menjaga intent sendiri. Belum ada pembukuan kapasitas bersama sejak handoff sampai konfirmasi.

Status **WORKING** berarti dibuktikan pada jalur lokal/QA yang disebutkan. **IMPLEMENTED — NOT VERIFIED** berarti kode tersedia dengan verifikasi terbatas atau runtime belum dibuktikan. **PARTIAL** berarti jalur hanya mencakup sebagian skenario. **BROKEN** berarti perilaku yang dituju gagal dalam cakupan audit. **NOT IMPLEMENTED** berarti sambungan operasional tidak ditemukan. **BLOCKED** berarti gate melarang eksekusi. Baseline memakai [Deep Functional Audit 10 Desember 2026](../../../FAROS_RECONCILIATION_DEEP_AUDIT.md).

## 2. Current System Architecture

- `/workspace/{module}` masuk melalui `WorkspaceController` dan scope global, kemudian ke controller Bank, AR, atau AP. Grant perusahaan, source, environment, CompanyDB, versi, currency, dan cutoff mengikat pembacaan dan aksi. UI dan catatan historis di working tree dibaca bersamaan.
- Input bank berasal dari `approved_statement_snapshots`, `statement_transaction_links`, `bank_transactions` dan master `bank_accounts`. Approval statement memublikasikan mutasi idempoten menurut rekening dan fingerprint. Opening/closing statement dan audit tetap immutable.
- Input SAP berasal dari `sap_sync_runs`, `sap_snapshots`, `sap_snapshot_rows` dan audit `sync.completed`/coverage. `SnapshotEvidence::read` memeriksa namespace, cutoff, coverage, hash baris/bundel, audit, dan publikasi yang masih berlaku. Proyeksi finansial membawa kolom terpilih, termasuk DP dan identitas payment.
- Output lokal dipisahkan menjadi `bank_matching_runs`, `bank_match_results`, `bank_match_candidates`, `bank_match_current`, `bank_allocation_reservations`, `reconciliation_cases`, `reconciliation_snapshots`, `bank_allocations`, `ar_settlements`, `ap_settlements` dan klaim AR/AP. Handoff memakai `audit_events`. Tabel `faros_payment_intents` dan `faros_payment_attempts` mempunyai konsumen fixture QA.
- Audit ini membaca working tree yang sudah berisi perubahan. Hanya laporan ini ditulis. Pemeriksaan runtime lokal bersifat observasional. Pengujian finansial memakai schema QA berpagar dan fixture, tanpa SQL atau posting pada database/SAP operasional.

Sumber [StatementWorkflow::approve, 125–169](../../faros-app/app/Services/Parsing/StatementWorkflow.php#L125), [SnapshotEvidence::read, 66–160](../../faros-app/app/Services/Reconciliation/SnapshotEvidence.php#L66), [ReconciliationWorkflow::transition, 217–378](../../faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php#L217), [route web](../../faros-app/routes/web.php).

## 3. Actual Bank Reconciliation Process

### Masukan dan perhitungan

| Input | Peran aktual |
|---|---|
| Bank statement yang diunggah manual atau dari Inbox | Intake dan parsing membuat dokumen untuk review. Workflow Bank mengonsumsi mutasi canonical setelah approval statement. |
| Master rekening dan CoA | Memilih GL bank dengan CompanyDB/source, currency, status dan metadata yang sesuai. CoA juga menambatkan jenis akun, saldo dihitung dari jurnal/evidence opening. |
| Journal Entries | Baris pada GL yang dipetakan menjadi kaki ekonomi pembanding dan kandidat, dengan identitas source + journal + line. SAP debit aset = masuk dan credit = keluar. |
| IncomingPayments dan VendorPayments | Menjelaskan/menamai kaki GL bila relasi jurnal, arah, account dan currency terbukti. DocEntry/DocNum payment memberi linkage. Satu payment dan jurnal yang membuktikan pergerakan yang sama tidak menjadi dua unit kapasitas. |
| Balance dan periode | Bank movement = closing − opening, diperiksa kembali terhadap jumlah masuk − keluar pada mutasi approved. GL movement = penjumlahan signed lines untuk jendela yang sama. GL opening hanya dipakai bila histori lengkap atau opening evidence yang sah tersedia. GL closing = opening + movement. Slot tanpa opening terbukti tetap tidak tersedia. |
| Gross, net dan residu | Selisih masuk = bank in − GL in, selisih keluar = bank out − GL out, selisih neto = selisih masuk − selisih keluar. Closing difference memakai saldo akhir yang terbukti. Total net nol dapat berdampingan dengan baris open atau offset jurnal. Sisa per baris = nilai absolut − kapasitas yang telah terpakai. |

Sumber [BankReconciliation::lines, bank, comparison, 33, 91, 345](../../faros-app/app/Services/Reconciliation/BankReconciliation.php#L33), [BankGlAnalysis::read/movement/offsets, 14–68](../../faros-app/app/Services/Reconciliation/BankGlAnalysis.php#L14), [BankGlOpeningEvidence](../../faros-app/app/Services/Reconciliation/BankGlOpeningEvidence.php), [BankCandidateGraph::index, 14–65](../../faros-app/app/Services/Reconciliation/BankCandidateGraph.php#L14).

### Kandidat, dua arah dan finalisasi

1. **Jalankan matching.** `POST /bank/matching-runs` memanggil `SmartBankMatching::request`. Worker `MatchBankAccount` memproses mutasi approved sampai cutoff menggunakan indeks tanggal, nominal dan referensi, lalu memverifikasi kapasitas positif, currency, arah, coverage serta bukti hubungan.
2. **Nilai kandidat, lalu tentukan eligibility.** Nilai awal nominal 30, referensi 30, relasi 20, tanggal sampai 10 dengan penurunan hingga tujuh hari, dan BP 10 dengan 0 poin aktual karena mutasi tidak membuktikan BP. Rule version dapat mengubah bobot. Exact yang unik, memenuhi bukti dan kapasitas, menjadi provisional. Waiver referensi bersifat terkontrol dan diaudit. Ambigu, parsial, kandidat lemah serta group masuk review. Group adalah sekumpulan 2–10 kandidat yang lolos syarat lain dan jumlah residunya tepat; kode tidak melakukan pencarian semua subset. Pencarian standar memakai referensi atau nominal residual tepat pada jendela tanggal; kandidat parsial tanpa referensi yang dikenali bisa luput.
3. **Pilih hasil.** `/bank/matching/accept` menerima exact provisional. `/bank/matching-results/{result}/manual` dan `/bank/cases` menggunakan analisis/validasi alokasi dan kapasitas yang sama. Partial menyisakan saldo, group membutuhkan pilihan alokasi, dan hasil ambigu tidak otomatis final.
4. **SAP → Bank.** Tampilan GL memberi tautan ke Matching dengan `gl_key`. `BankMatchingWorkbench::bankCandidatesForGl` membaca kandidat signed dari run/cutoff/snapshot yang sama. Flow menuju review/accept yang sama, dengan accept exact hanya bila GL terpilih cocok economic key. Ini pencarian balik atas hasil Bank-first. GL yang belum muncul pada run belum mendapat engine pencarian mandiri. Aksi dari dua arah menghasilkan klaim atas resource yang sama, dicegah oleh kapasitas, locks dan idempotensi. QA khusus membuktikan kesetaraan kandidat tanpa menambah alokasi.
5. **Transfer antar rekening.** `BankReconciliation::transfer` menguji dua mutasi berbeda rekening, scope/currency dan arah berlawanan, nominal seimbang, cutoff dan evidence finalized pada kedua kaki, serta penggunaan ulang kaki transfer. Hasil transfer bersifat review/finalisasi FAROS.
6. **Final.** Draft menyimpan case dan reservasi. Submit, review, approve mengulangi validasi izin, versi, evidence dan kapasitas. Approval menerbitkan snapshot final/immutable, alokasi Bank, saldo sisa dan linkage dokumen. Status `PARTIAL_MATCH` tetap mungkin pada workflow final. Reversal membuat snapshot kompensasi lokal dan menghitung ulang kapasitas tanpa menghapus jejak historis.

Sumber [SmartBankMatching::request/execute/accept, 31, 117, 264](../../faros-app/app/Services/Reconciliation/SmartBankMatching.php#L117), [BankCandidateGraph::evaluate/groupProposal, 113–153](../../faros-app/app/Services/Reconciliation/BankCandidateGraph.php#L113), [BankMatchingWorkbench](../../faros-app/app/Services/Reconciliation/BankMatchingWorkbench.php), [BankReservations::reserveResult/case/finalize, 58, 73, 130](../../faros-app/app/Services/Reconciliation/BankReservations.php#L58), [BankAllocationReversal::publish, 65](../../faros-app/app/Services/Reconciliation/BankAllocationReversal.php#L65).

### Unmatched dan keluaran

`UNMATCHED / NO_RELIABLE_CANDIDATE` dengan **nol kandidat** pada run yang masih berlaku dan **nol konsumsi** dapat menampilkan **Proses Rekon AR** untuk kas masuk atau **Proses Rekon AP** untuk kas keluar. Ini petunjuk berdasarkan arah kas. Hasil nol kandidat berlaku pada ruang pencarian engine dan tidak membuktikan customer/vendor atau bahwa payment sama sekali tidak ada di SAP. Mutasi ambigu atau sudah dialokasikan tidak dapat memakai action handoff. Kandidat bisa berlabel fee, bunga, refund, payment on account atau settlement kartu bila evidence mendukung. Label tersebut tidak menciptakan transaksi atau fasilitas posting. Bukti issuer kartu approved dapat ditautkan untuk exact match dengan evidence SAP yang cukup dan tidak mencadangkan kas tersendiri.

Bank menampilkan kandidat, match state dan workflow state, case/approval, alokasi final, evidence SAP, sisa, serta tautan/status case AR/AP yang dapat dilihat user. Status posting baru atau finalisasi berdasarkan hasil posting baru belum memiliki jalur operasional. Sumber [BankDocumentHandoff::eligible, 128–154](../../faros-app/app/Services/Reconciliation/BankDocumentHandoff.php#L128), [CreditCardBankEvidence](../../faros-app/app/Services/Reconciliation/CreditCardBankEvidence.php).

```mermaid
flowchart TD
    S["Statement approved dan mutasi canonical"] --> B["Matching Bank"]
    P["Snapshot CoA, JE, IP, OP"] --> B
    B --> C["Kandidat, ranking dan kapasitas"]
    C -->|Exact unik| E["Provisional"]
    C -->|Parsial, group, ambigu| M["Review manual"]
    E --> D["Draft case Bank"]
    M --> D
    D --> F["Submit, review, approve FAROS"]
    F --> G["Alokasi final, evidence SAP existing dan sisa"]
    G --> R["Reversal lokal lewat kasus baru"]
    C -->|Nol kandidat dan konsumsi| H["Handoff manual sesuai arah"]
    H -. "NOT IMPLEMENTED: finalisasi berdasarkan payment baru" .-> G
```

## 4. Actual AR Reconciliation Process

1. **Kumpulkan dan pilih snapshot.** `ArWorkspaceController::refreshSource` meminta sync dengan collection AR open items. `SapArCollector::collect` mengambil invoice/CM/DP open serta aktivitas periode, ditambah dokumen dan jurnal exact-key yang terkait. Snapshot default harus memuat minimal keluarga invoice, IP, CM, jurnal dan CoA; DP/IR hanya dianalisis jika tersedia. `SnapshotEvidence::documentSnapshots` menyaring scope dan cutoff sebelum order publikasi. Pilihan eksplisit tetap diperiksa ulang.
2. **Identifikasi dan hitung.** `ArAnalysis::request/execute/calculate` mengikat snapshot, cutoff dan currency. `CardCode`, control account, signed JE dan tipe invoice membuktikan customer dan hubungan asli. UI menyediakan portfolio native, evidence menurut cutoff, aplikasi IP/CM, referensi DP dan peringatan GL/IR. Hasil bertanda tangan berada di `ar_analysis_runs`/hasil dokumen. Analisis dapat diantrekan dari halaman atau sync yang memenuhi syarat.
3. **Review atau alokasikan evidence lokal.** Melalui menu AR dan filter, pengguna memeriksa invoice/payment, memilih customer, membuat case review berdasarkan bukti, atau membuat proposal atribusi/payment on account existing via `POST /documents/ar/proposals`. `ArProposals` hanya menerima invoice dan IP existing dengan BP/control/currency yang sesuai. Handoff Bank menambah konteks dan tautan signed. Hubungan kas baru dengan invoice tidak terbentuk otomatis dari amount atau BP.
4. **Approval dan keluaran.** `POST /documents/ar/cases/{case}/{action}` menjalankan status maker/reviewer/approver. Approval menulis snapshot dan `ar_settlements`, memfinalkan klaim bila ada, mempertahankan unknown bila evidence kurang. View menampilkan **Approved FAROS. Posting SAP belum tersedia.** Refresh native baru terjadi saat sync independen. AR dapat menautkan ke Bank bila snapshot final Bank menyimpan DocEntry IP yang dipakai.

**Incoming Payment.** Approval menghasilkan settlement/laporan internal. Tidak ada penerbitan IP baru dari web. Payload kanonis QA mendukung 1–100 invoice satu customer dan currency, dengan batas residual native dan cutoff serta total = sisa mutasi bank. CM menjadi evidence aplikasi existing, DP terdampak guard, keduanya tidak menjadi baris builder baru. Hanya simulasi menyimpan referensi mock. Invoice/SAP outstanding tidak berubah karena approval atau mock.

Sumber [ArWorkspaceController, 16–61](../../faros-app/app/Http/Controllers/ArWorkspaceController.php#L16), [SapArCollector, 11–42](../../faros-app/app/Services/Sap/SapArCollector.php#L11), [ArAnalysis::calculate, 101–151](../../faros-app/app/Services/Reconciliation/ArAnalysis.php#L101), [ArProposals, 13–56](../../faros-app/app/Services/Reconciliation/ArProposals.php#L13).

```mermaid
flowchart TD
    S["Snapshot AR dan IP existing"] --> E["BP, invoice, CM, DP dan cutoff"]
    E --> A["Analisis native dan historis"]
    H["Handoff Bank opsional"] --> D["Draft review atau atribusi IP existing"]
    A --> D
    D --> R["Review dan approval FAROS"]
    R --> F["Snapshot dan AR settlement lokal"]
    R -. "NOT IMPLEMENTED: IP baru dari web" .-> P["Posting SAP"]
```

## 5. Actual AP Reconciliation Process

`ApWorkspaceController::refreshSource` meminta koleksi open AP dengan `SapApCollector`. Collector membawa `PurchaseInvoices`, `PurchaseCreditNotes`, `PurchaseDownPayments`, `VendorPayments` serta obyek lintas domain yang dibutuhkan. `ApAnalysis` memakai mekanisme snapshot/coverage dan analisis yang paralel dengan AR. Vendor dan AP control dibuktikan dari fields dan ledger. Arah control dibalik dan tipe link OP/PurchaseInvoice divalidasi. On-account menyediakan saldo unapplied hanya ketika kas, scope invoice dan control evidence terbukti.

User memilih vendor, invoice dan OP existing untuk review atau proposal melalui `POST /documents/ap/proposals`; handoff keluar menautkan case AP. Submit, review dan approve memfinalkan snapshot/`ap_settlements` lokal dan klaim. Bank menampilkan link/status; AP dapat kembali ke mutasi asal atau melihat Bank linkage untuk OP existing. SAP confirmation dan post-posting refresh tidak dipicu.

**Outgoing Payment.** Builder kanonis QA menentukan tipe outgoing dan object type 18. Belum ada Service Layer write, GateKeeper adapter, worker posting atau SAP payload mapping aktif. Multiple invoice didukung kanonis dengan satu vendor; CM/DP tidak didukung sebagai alokasi baru. DocEntry/DocNum yang dibaca berasal dari SAP existing. Referensi hasil mock disimpan terpisah. Tidak ada perubahan outstanding oleh mock atau approval.

AR dan AP berbagi mesin settlement dan pola authorisasi/default snapshot. Perbedaan arah ledger dan dokumen adalah domain yang sah. Ada asimetri native DP **Closed + total tepat sama dengan paid**. AP menampilkan nol dengan label bukti native, sementara AR masih `UNKNOWN` karena guard DP. Guard historical tetap ada pada keduanya. Ini perbedaan implementasi yang perlu keputusan eksplisit agar Finance tidak membaca hasil yang seolah-olah setara. AP juga memiliki workflow Holding tersendiri.

Sumber [ApWorkspaceController, 16–62](../../faros-app/app/Http/Controllers/ApWorkspaceController.php#L16), [SapApCollector](../../faros-app/app/Services/Sap/SapApCollector.php), [ApSourceSettlement](../../faros-app/app/Services/Reconciliation/ApSourceSettlement.php), [ApProposals](../../faros-app/app/Services/Reconciliation/ApProposals.php), [ApPortfolio::invoice, 9–23](../../faros-app/app/Services/Reconciliation/ApPortfolio.php#L9).

```mermaid
flowchart TD
    S["Snapshot AP dan OP existing"] --> E["Vendor, invoice, CM, DP dan arah AP control"]
    E --> A["Analisis native dan historis"]
    H["Handoff Bank keluar opsional"] --> D["Draft review atau atribusi OP existing"]
    A --> D
    D --> R["Review dan approval FAROS"]
    R --> F["Snapshot dan AP settlement lokal"]
    R -. "NOT IMPLEMENTED: OP baru dari web" .-> P["Posting SAP"]
```

## 6. AR/AP Document Coverage Matrix

| Dokumen AR / AP | SAP dan snapshot | UI | Outstanding dan kandidat existing | Alokasi dan perubahan setelah sync |
|---|---|---|---|---|
| A/R Invoice / A/P Invoice | `Invoices` / `PurchaseInvoices`, periode, pemilihan open dan exact references | Portfolio, aging, detail dan sumber | Native total − paid dan rekonstruksi terpisah per cutoff; invoice aktif, scope dan kapasitas terverifikasi | Proposal lokal dari payment SAP existing; eligible QA bila builder memenuhi guard. Status/kapasitas diproyeksikan ulang dari snapshot baru. |
| A/R Credit Memo / A/P Credit Memo | `CreditNotes` / `PurchaseCreditNotes` | Evidence terkait income/customer atau vendor/invoice | Hanya aplikasi existing terbukti lewat DocEntry, base type/line, BP, jurnal, cutoff, currency dan batas kredit; bukan kandidat kas bank dari nominal saja | Dapat mengurangi outstanding historis lewat aplikasi SAP; tidak dapat dipilih sebagai baris IP/OP baru. Capture ulang memperbarui evidence. |
| A/R Down Payment Request / A/P Down Payment Request | `DownPayments` / `PurchaseDownPayments`, `DownPaymentType` request jika tersedia | Evidence DP di detail invoice terkait | Dipisah dari invoice, tipe tidak diasumsikan; paid dan gross draw dari kontrak field tersendiri | Tidak mendapat proposal cash/offset baru. Collector dan proyeksi baru memperbarui bukti yang tersedia. |
| A/R Down Payment Invoice / A/P Down Payment Invoice | Keluarga DP yang sama, tipe invoice | Evidence DP dengan identitas, total, paid dan gross drawn | Gross draw valid jika tanggal, currency, BP, cancellation dan kapasitas DP cocok. Draw memicu guard saldo historis; AP punya pengecualian native closed exact. | Tidak dapat dipilih untuk payment allocation baru. Sync tidak menggantikan kebutuhan kontrak paid/draw/cutoff. |
| Incoming Payment / Outgoing Payment existing | `IncomingPayments` / `VendorPayments`, DocEntry, DocNum, payment rows, journal linkage | Detail payment, invoice applications, Bank jika kaki GL proven | Kandidat Bank dari hubungan GL yang sah. Aplikasi invoice menurunkan saldo historis sekali setelah verifikasi tanggal dan kapasitas. | Atribusi atau proposal unapplied lokal. Sync mengubah kapasitas sesuai SAP, bukan menurut approval lokal. |
| Customer / Vendor Payment on Account | Keluarga IP/OP. Tipe customer/vendor, kas dan array payment dibedakan dari payment ke akun atau refund. | Payment dan unapplied jika terbukti | Memberi kapasitas cash existing atau bukti Bank. Tanpa link invoice, tidak otomatis mengurangi saldo invoice. | `UNAPPLIED_PROPOSAL` hanya bila saldo terbukti; tidak membuat Internal Reconciliation SAP. Capture baru memperbarui unapplied. |
| Internal Reconciliation | `GET InternalReconciliations(id)` untuk ID yang dipilih. Coverage katalog tidak exhaustive. | Evidence/diagnostik aplikasi dan peringatan IR | `manual_ir` diterima hanya dengan kaki JE, arah, BP, control dan kapasitas yang terbukti. Direct payment/CM tidak dihitung ulang melalui IR otomatis. | Tidak ada write/auto-discovery lengkap. Refresh mengikuti ID dan data yang benar-benar ditangkap. |

Sumber [SapClient::rows, 292–307](../../faros-app/app/Services/Sap/SapClient.php#L292), [FinancialEvidenceProjection::row, 8–40](../../faros-app/app/Services/Reconciliation/FinancialEvidenceProjection.php#L8), [DocumentSettlement, 95–474](../../faros-app/app/Services/Reconciliation/DocumentSettlement.php#L95), [DownPaymentEvidence::byInvoice, 11–80](../../faros-app/app/Services/Reconciliation/DownPaymentEvidence.php#L11).

## 7. Financial Settlement Calculation

- **Native outstanding.** Field LC atau FC yang sesuai dari `DocTotal` dikurangi `PaidToDate` untuk saldo ekstrak. Guard memeriksa currency, cancellation dan konsistensi status. Aging native mengikuti evidence tanggal dan installment. Untuk cutoff lama atau waktu update/capture yang tidak mendukung, hasil native tidak boleh digunakan sebagai histori. Tidak ada pengurangan CM, DP atau payment sekali lagi terhadap saldo native.
- **Historical outstanding.** `DocumentSettlement::previewVerified` membentuk set aplikasi unik dari payment lines, CM base links dan IR yang terbukti. `known_applied = Σ aplikasi yang valid ≤ cutoff`. `residual_upper_bound = document_total − known_applied` bila dasar terbukti. Sisa menjadi `open_amount` hanya jika tidak ada conflict dan residual nol atau ada bukti kapasitas ledger lengkap untuk BP. Nilai yang belum terbukti tetap `null` dengan alasan. GL net balance yang sama tidak cukup membuktikan aplikasi. Keputusan keuangan memakai `Decimal`, bukan float.
- **DP.** `DownPaymentEvidence` menampilkan paid saat capture dan gross draw pada invoice sebagai nilai berbeda. Gross lintas invoice dibatasi paid DP. Bila invoice memiliki draw, `DocumentExposure::hasDrawnAdvance` memblokir dasar saldo historis dan builder mutasi baru. AP native Closed exact hanya mengakui nol yang sudah terbukti di saldo SAP. Tidak ada pengurangan DP kedua.
- **Eligibility dalam matriks.** “Bank” merujuk matching dari kaki kas SAP existing, bukan settlement langsung ke invoice. “Klaim” berarti review/atribusi FAROS dari invoice dan IP/OP yang terbukti. Semua baris **posting live BLOCKED**. “QA eligible” hanya untuk builder invoice biasa yang punya handoff, approved case, invoice open dan bukti kapasitas residual penuh.

| Skenario | Input, hitungan dan output AR/AP | Matching dan settlement | QA posting, bukti dan batas |
|---|---|---|---|
| Invoice only | Total T dan histori ledger valid memberi open T. Jika riwayat tidak mendukung, upper bound T, open null. | Invoice untuk review. Bank memerlukan kaki kas SAP. | QA eligible dengan handoff dan kapasitas native serta historis. `ArPhase07Test:110`, `ApPhase08Test:56`. |
| Invoice + Payment | Payment existing dengan journal/payment row valid mengurangi T sebesar P sekali. Fixture AR 200.000 dan AP 300.000 menghasilkan open 0. | Exact kas existing dan source attribution dapat dipakai bila syarat cocok. | Invoice settled tidak eligible. `ArPhase07Test:37`, `ApPhase08Test:46`. |
| Invoice + Partial Payment | T−P sebagai open hanya dengan coverage cukup. Fixture AR 100.000, AP 200.000. Bila coverage kurang, `partial_evidence` dan open null. | Hanya amount tersisa yang dapat mendukung local unapplied proposal. | QA hanya pada residual yang terbukti dan invoice open. `ArPhase07Test:100–122`, `ApPhase08Test:56`. |
| Invoice + Credit Memo | T−C jika CM base link, journal, currency, BP dan cutoff cocok. CM di IR otomatis tidak dikurangi lagi. | Kredit existing sebagai evidence. Tanpa kaki kas, tidak menjadi Bank match. | Builder menerima residual invoice biasa bila memenuhi guard, tidak memiliki line CM. `ArSourceAutomationTest:75`, `ApSourceAutomationTest:75`. |
| Invoice + Down Payment | DP terkait menunjukkan total, paid, gross drawn. Draw membuat saldo historis unknown. AP native closed exact bisa nol. | Evidence linkage saja, historical settlement DP tertahan. | Drawn DP diblokir. `DownPaymentEvidenceTest:17`, `ApPhase08Test:33`. |
| Invoice + CM + DP | CM valid tetap evidence bila basis dapat dinilai. Draw memblokir formula residual komposit; nilai hasil historis tidak dipastikan dari T−C−DP. | Bisa review dan simpan unknown, tidak settlement penuh. | DP tidak eligible. Kombinasi penuh disimpulkan dari guard, belum ada uji end-to-end kombinasi ini pada run audit. |
| Invoice + CM + DP + Partial Payment | Payment/CM existing tetap dicek terpisah, historical residual unknown bila basis invoice DP gagal. | Tidak boleh promosi sisa tak terbukti menjadi kandidat payment baru. | DP diblokir. Guard dan tes satuan relevan, rangkaian kombinasi belum dibuktikan langsung. |
| Multiple Invoice | Aplikasi diproses per invoice/edge. Total payment, control, dan ledger membatasi agregat; fixture split AR 300.000. | Payment existing dapat menghubungkan banyak invoice; local claims mencegah jumlah melebihi kapasitas. | Builder mendukung sampai 100 baris, satu BP/currency, tanpa CM/DP. `ArPhase07Test:137`, `ApSourceAutomationTest:67–74`, review source builder. |
| Multiple Payment | Jumlah Pᵢ yang valid dihitung sekali per aplikasi dan invoice. Duplikat dan overapply diblokir. | Approval lokal bisa menangani klaim multi-edge dalam batas. | Satu intent QA per mutasi dan case. Uji batas `ArPhase07Test:234`, `ApPhase08Test:111`. Tidak ada pembuktian cross-provider. |
| DP belum dibayar | Paid-at-capture nol atau unknown; draw positif tidak sah jika melebihi paid. Tidak ada pengurangan pada invoice belum tertaut. | Bukti DP saja, tidak menjadi cash atau claim invoice. | Tidak ada builder DP. Guard `DownPaymentEvidence:26–51`; lifecycle SAP DP belum diuji live. |
| DP dibayar belum digunakan | Paid DP terbaca apabila tersedia. Tanpa draw yang tertaut, tidak ada pengurangan invoice dan tidak ada proyeksi DP unapplied yang otoritatif. | Cash existing mungkin terlihat sebagai IP/OP, penggunaan DP tetap belum terhubung. | Tidak ada builder DP; kesimpulan dari collector/graph, bukan lifecycle SAP terverifikasi. |
| DP digunakan sebagian | Gross draw yang dapat dibuktikan ditampilkan tanpa mengurangi native atau menghitung ulang historical efektif. | DP proof dan pesan guard; open historis unknown. | Drawn DP diblokir; `DownPaymentEvidenceTest:17,30`. |
| DP digunakan seluruhnya | Gross draw tervalidasi hingga paid. AP closed exact dapat menampilkan native 0. AR native dan kedua histori tetap guard bila ada draw. | Tidak menjadi proposal DP. | AP native 0 tidak memberi izin posting. `ApPortfolio::invoice:9–23` dan uji guard AP. |
| Internal Reconciliation | IR manual proven memberi aplikasi per kaki; IR otomatis tidak menghitung ulang delivery payment/CM. Coverage parsial dapat menahan open. | Evidence existing mendukung review. IR tidak dijalankan oleh FAROS. | No new IR. `ArPhase07Test:181–205`, `ApPhase08Test:79`; katalog ID tidak exhaustive. |
| Cancellation | Native canceled = 0 bila flag sah; historical mengecualikan atau menandai conflict sesuai evidence, bukan pembayaran. | Dokumen cancel dan relasi conflict tidak eligible sebagai pembayaran biasa. | Builder menolak canceled. `ArPhase07Test:206`, `ApPhase08Test:89`. |
| Open → Closed | Capture baru mengubah saldo/status native jika field terbukti. Historical cutoff tetap berdasarkan aplikasi pada tanggal itu. Closed native dengan residual yang bertentangan memicu guard. | Invoice tutup/paid hilang dari kelayakan invoice open bila evidence cukup. Approval FAROS tidak mengubah status SAP. | Builder menolak `bost_Close`; uji guard/status di atas, transisi penuh provider aktual belum diverifikasi. |

## 8. Integrated Reconciliation Workflow

| Sambungan aktual | Service, route, data dan identitas | Pemicu, state dan hasil |
|---|---|---|
| Approved statement → Bank | `ParsingController::approve` / `POST /statements/{id}/approve`; `StatementWorkflow::approve` 125–169 menulis approved snapshot, mutasi fingerprint dan source row link | User approve. Publikasi dapat memicu matching otomatis jika policy memenuhi syarat. |
| Bank → existing IP/OP → match/unmatch | `POST /bank/matching-runs` → `MatchBankAccount` → `SmartBankMatching::execute` → `BankCandidateGraph`. IDs mutasi, GL economic key, run dan SAP snapshot terikat pada hasil | Manual atau publication event. Provisional exact, review, atau `UNMATCHED`. Hasil final tersimpan setelah case approve. |
| Unmatch eligible → AR/AP | `POST /bank/handoffs`, `BankReconciliationController::handoff` 253–264 → `BankDocumentHandoff::open/read`. `audit_events` menandatangani UUID/fingerprint mutasi, snapshot, run, versi rekening dan sisa | Klik user. Arah masuk AR dan keluar AP. Nol kandidat, nol konsumsi dan scope cocok. Idempoten pada evidence yang sama. Tidak membuat reservasi. |
| AR/AP analysis → invoice/payment selection | `ArWorkspaceController` / `ApWorkspaceController` bobot filter handoff → analysis runs/results. `/documents/{ar,ap}/proposals` menerima invoice dan payment SAP existing. `ReconciliationWorkflow::createDocument` membuat review ledger | Analisis dapat otomatis. User memilih BP/dokumen. CM/DP adalah bukti, bukan instrumen pembayaran baru. |
| Alokasi atau review → case tertaut | `ArProposals/ApProposals::create` dan `ReconciliationWorkflow::createDocument` → `BankDocumentHandoff::link`. Source lock, case UUID, `bank.document_handoff_linked` signed | Satu link case aktif; reject dapat membuka jalur penggantian. `ar_allocation_claims/ap_allocation_claims` melindungi kapasitas invoice & payment existing per mode. |
| Case → approval lokal → kembali pada Bank | `/documents/{module}/cases/{case}/{action}` → `transition` → snapshot dan settlements lokal. `BankMatchingWorkbench` membaca `linkedCase`, view AR/AP memberi tautan **Buka mutasi asal** | Pengguna menjalankan maker/reviewer/approver. Bank melihat status case; audit link bukan perubahan `bank_match_current` menjadi final. |
| Approval → intent/attempt QA | `Tests\Fixtures\PaymentPosting\PaymentPosting` → `PaymentIntentPayload::build`, `faros_payment_intents` / `faros_payment_attempts` | Test memanggil langsung, memerlukan konteks Testing/flag/guard. Tidak ada route, job atau pemicu approval operasional. |
| Intent → SAP → konfirmasi → targeted sync → final Bank | Tidak ditemukan runtime adapter, queue, UDF readback, event atau linkage final atas payment baru | **NOT IMPLEMENTED**, dan live write **BLOCKED**. Sync manual/periodik independen dapat mengambil payment yang dibuat di SAP dan matching normal kemudian menggunakan bukti tersebut. |

**Reservasi dan duplikasi.** Link handoff menghindari dua case aktif dari mutasi yang sama. `BankDocumentHandoff::link` tidak memasukkan `bank_allocation_reservations` atau alokasi final. Bank mengecek konsumsi/claims Bank pada `BankReconciliation::prepare` dan `BankReservations::case`. AR/AP revalidate claim native masing-masing. Lebih dari satu tahapan dapat memegang konsep kapasitas berbeda. Tidak ada invariant produksi yang mengunci kas lintas modul sejak draft/handoff. Link juga tidak membuktikan kesamaan amount/BP draft lokal terhadap kas baru. Bukti QA memastikan link tunggal dan **0** alokasi Bank saat handoff. Engine Bank dapat memproses evidence baru secara independen, jadi jangan membaca case AR/AP tertaut sebagai transaksi yang sudah keluar dari daftar kandidat. Pada mock, satu intent per mutasi dan pemeriksaan ulang guard mengurangi risiko simulasi, tetapi tidak menggantikan reservasi operasional bersama.

Sumber [BankDocumentHandoff::open/read/link/eligible, 26, 51, 97, 128](../../faros-app/app/Services/Reconciliation/BankDocumentHandoff.php#L26), [BankDocumentHandoffTest, 31–84](../../faros-app/tests/Feature/BankDocumentHandoffTest.php#L31), [ReconciliationWorkflow::revalidate, 407](../../faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php#L407), [Bank handoff context](../../faros-app/resources/views/workspace/pages/bank-handoff-context.blade.php).

```mermaid
flowchart LR
    A["Approved mutasi"] --> B["Bank: cek SAP payment/JE existing"]
    B -->|Pasangan terbukti| F["Review dan finalisasi Bank lokal"]
    B -->|Unmatched eligible| H["Handoff manual dengan UUID mutasi"]
    H --> D["AR/AP: review invoice dan evidence CM/DP/IP/OP"]
    D --> R["Case, review, approval FAROS"]
    R --> L["Status case terlihat dari Bank"]
    R -. "NOT IMPLEMENTED: payment intent operasional" .-> P["SAP posting"]
    P -. "NOT IMPLEMENTED: konfirmasi dan targeted sync" .-> S["Snapshot hasil posting"]
    S -. "NOT IMPLEMENTED: final otomatis Bank dari intent" .-> F
```

## 9. SAP IP/OP Posting Process

| Aspek | Implementasi terbukti |
|---|---|
| Builder | `PaymentIntentPayload::build` 13–61 membentuk payment type, BP, currency, tanggal, GL, scope, nominal dan lines invoice (13 AR, 18 AP) dengan hash/konteks yang ditetapkan orkestrator. Ini kontrak kanonis, tanpa body request Service Layer yang siap dikirim. |
| Jalur live dan izin | `SapPolicy::request` 74–82 memperbolehkan POST untuk Login/Logout saja dan GET yang diizinkan. Tidak ditemukan GateKeeper atau write adapter, route send, posting worker, policy dan permission posting operasional. |
| Validasi outstanding | Builder memeriksa open SAP snapshot, canceled/DP, currency, BP, residual historical/native dan total bank. Mock revalidasi case, source, capacity dan hash sebelum attempt. Perubahan snapshot/source dapat menggagalkan approval mock. Tidak ada pembacaan SAP live tepat sebelum write. |
| Approval mock | Fixture `prepare` 54, `approve` 88 dan `execute` 113 memisah approved case, approval intent dan eksekusi. Menggunakan izin module/actor independence dan Testing flag/schema. Ini bukan action UI. |
| Attempt, response, recovery | Fixture menyimpan satu attempt `POSTING` sebelum gateway. Lookup identitas dulu. Accepted diverifikasi dari lookup, response yang tidak cocok atau tak pasti menjadi `UNKNOWN_OUTCOME`, reject menjadi `POSTING_FAILED`. Recovery lookup-only. Mock DocEntry/DocNum disimpan setelah proof. Tidak ada retry write otomatis. |
| Refresh dan history | Konfirmasi mock tidak memicu sync, perubahan outstanding, atau final Bank. DocEntry/DocNum SAP existing lahir dari read/sync biasa. |

**Jalur operasional.** Builder kanonis IP/OP tersedia, jalur pengiriman resmi belum tersedia dan live write diblokir. Tidak ada fingerprint yang ditulis ke SAP melalui workflow ini dan tidak ada readback provenance SAP. Evidence existing dapat mencegah handoff jika membuat kandidat Bank yang relevan, namun belum ada pembuktian dedup lintas aplikasi atau existing-payment lookup live. Timeout pada mock tidak menimbulkan send kedua, sedangkan kontrak timeout dan idempotensi provider produksi belum teruji. Guard perubahan sumber/outstanding pada fixture tidak memberi jaminan atas race dengan SAP live.

Sumber [PaymentIntentPayload](../../faros-app/app/Services/Reconciliation/PaymentIntentPayload.php), [SapPolicy::request, 74](../../faros-app/app/Services/Sap/SapPolicy.php#L74), [PaymentPosting fixture, 54–303](../../faros-app/tests/Fixtures/PaymentPosting/PaymentPosting.php#L54), [migration intent/attempt](../../faros-app/database/migrations/2026_12_10_180000_create_faros_payment_intents.php).

```mermaid
flowchart LR
    A["Approved FAROS operasional"] -. "NOT IMPLEMENTED: pembuatan intent dari web" .-> I
    Q["Pemanggilan fixture Testing"] --> I["VALIDATED"]
    I --> R["READY_TO_POST"]
    R -->|Evidence berubah| V["APPROVAL_INVALIDATED"]
    R --> P["POSTING dengan satu attempt dan lookup"]
    P --> C["MOCK_CONFIRMED"]
    P --> F["POSTING_FAILED"]
    P --> U["UNKNOWN_OUTCOME"]
    U -->|Recovery lookup saja| C
    C -. "NOT IMPLEMENTED: SAP Confirmed dan pending sync" .-> S["Final Bank dari payment baru"]
```

## 10. FAROS Fingerprint and Traceability

| Identitas | Dihasilkan dan dibaca di mana | Jaminan dan batas |
|---|---|---|
| Fingerprint mutasi dan native/reference hash | `StatementValidation::fingerprint` → `StatementWorkflow::approve` 157–166 → `bank_transactions` | Dedupe import dan provenance kas lokal per rekening. Handoff menyertakan fingerprint dan integritas run. |
| Snapshot dan case proof | Hash row/bundel dan event bertanda tangan di `SnapshotEvidence`; payload/case versi dan audit workflow | Source state immutable/auditable. Mengaitkan doc source + DocEntry/journal line pada evidence Bank. |
| Identitas intent dan payload hash | Fixture `PaymentPosting::prepare/identity/proof`; tabel intent unique pada mutasi dan case, attempt unique per intent/sequence | Token/idempotency dan kecocokan response simulator. Mismatch tidak menjadi success. Tidak dikirim pada jaringan SAP. |
| SAP DocEntry dan DocNum existing | Collector menyediakan ID dan nomor dokumen ke snapshot dan evidence/link | Dapat digunakan untuk menemukan existing payment dan sumber jurnal, tidak membuktikan aplikasi pencipta. |
| Fingerprint provenance di SAP | Tidak ditemukan mapping UDF atau pembacaan provenance FAROS di proyeksi payment | Tidak ada round-trip dan tidak ada pengenalan payment buatan FAROS melalui fingerprint SAP, status **NOT IMPLEMENTED**. |

Sumber [StatementWorkflow](../../faros-app/app/Services/Parsing/StatementWorkflow.php#L157), [FinancialEvidenceProjection, 27–35](../../faros-app/app/Services/Reconciliation/FinancialEvidenceProjection.php#L27), [fixture identity/proof, 274–300](../../faros-app/tests/Fixtures/PaymentPosting/PaymentPosting.php#L274).

## 11. Automation and Worker Matrix

| Event | Trigger | Job / service | Actual process dan output | Status |
|---|---|---|---|---|
| Upload dokumen bank | User/inbox | `StatementIntake`, queue intake | Simpan private/quarantine dan scan. Matching tidak berjalan dari upload. | WORKING untuk flow intake lokal yang sudah ada, proses worker live hanya diobservasi |
| Parsing | `POST /parsing/imports/{id}/request` | `StatementParsing::request` / `ParseStatement`, queue parsing | Parser menghasilkan dokumen/row untuk validasi. Belum memublikasikan mutasi yang bisa di-match. | IMPLEMENTED — NOT VERIFIED untuk runtime operasional audit ini |
| Statement approved | `StatementWorkflow::approve`, model created setelah commit | `AppServiceProvider` 38–44 → `ProcessBankAutomationPublication` | Publikasi canonical. Jika flag, data partition, source/policy, akun dan snapshot sesuai, meminta matching. | WORKING bersyarat di source dan workflow QA |
| SAP sync | User dari SAP atau refresh AR/AP | `SapSync::request` 23–83 → `SyncSapPeriod` queue sap | Scope, lock, dedupe request, read Service Layer, audit dan snapshot. | WORKING dengan fake SAP |
| Publikasi SAP | `SapSnapshot::created` setelah commit | `ProcessBankAutomationPublication`, `BankGlOpeningEvidence` bila perlu | Matching/rematching Bank dengan policy, interval dan snapshot yang sesuai. Warm-up opening/proyeksi berbeda dari alokasi. | WORKING bersyarat di QA; throughput operasional belum diverifikasi |
| AR/AP refresh | Aksi source refresh atau workspace membuka konteks yang qualified | `ArAutomation::ensure/afterSync`, `ApAutomation::ensure/afterSync`, `AnalyzeReceivables/AnalyzePayables` pada queue reconciliation_batches | Job dedupe dengan source lock, snapshot/cutoff/currency/source version dan hash engine. Dokumen open/closed/new dibaca dari hasil capture baru. Run gagal memerlukan retry eksplisit. | WORKING dengan fixture |
| Matching | Request, qualified publication atau refresh konteks tertentu | `MatchBankAccount` queue bank_matching, `BankMatchingAutomation::afterMatching` | Provisional, manual review atau unmatched. Auto-finalize memerlukan policy/aktor, independensi, batas nominal dan exact/evidence. | WORKING bersyarat di QA |
| Handoff | Aksi user di Bank | `BankDocumentHandoff` | Simpan/validasi audit link. Tidak otomatis membuat draft, approval atau posting. | WORKING lokal |
| Approval | Aksi user atau batch Bank yang diizinkan | `ReconciliationWorkflow`, `FinalizeBankMatchingRun` queue reconciliation_batches | Validasi ulang dan publish hasil FAROS. Tidak ada posting triggered. | WORKING lokal |
| Posting / confirmation | Fixture Testing | `PaymentPosting` + mock gateway | One-attempt + lookup, mock result. Tidak ada queue operasional. | PARTIAL / live BLOCKED |
| Targeted sync setelah posting | Tidak ada | Tidak ditemukan event/job live | Mock confirmed tidak menulis SAP, tidak refresh saldo atau finalisasi mutasi. | NOT IMPLEMENTED |
| Rematching setelah pembayaran | Event publikasi snapshot biasa, bila data baru benar-benar dibaca dan policy eligible | `ProcessBankAutomationPublication` → matching run | Jalur independen dapat mengenali payment existing pada snapshot. Tidak mengikat hasil pada intent atau fingerprint SAP. | PARTIAL untuk closed loop |
| Scheduler | Definisi Laravel `routes/console.php` | Recovery stale SAP/intake/parsing, Gmail enqueue sesuai flag/mutex | Terdaftar; tidak ditemukan scheduler polling posting. | IMPLEMENTED — NOT VERIFIED untuk runtime |

Kontrol overlap meliputi source/account lock, run/generation unik, claim capacity, idempotency key, audit dan filter publication. `BankMatchingAutomation::published` 173–186 memilih statement terbaru dan snapshot yang mencakup jendela, meminta run dengan policy. `ArAutomation/ApAutomation::ensure` mengembalikan run identik saat page dan sync berulang. Dedupe tersebut belum membuktikan exactly-once antar modul dan provider. Dalam observasi proses Windows lokal hanya terdeteksi satu proses `faros:intake:work`. Tidak terlihat `queue:work` untuk rekonsiliasi/SAP atau `schedule:work`/`schedule:run` pada saat observasi. Ini snapshot proses lokal, tidak membuktikan status service, scheduled invocation singkat, kesehatan antrean, atau host operasional lain. Tidak ada proses atau konfigurasi yang diubah.

Sumber [AppServiceProvider, 38–44](../../faros-app/app/Providers/AppServiceProvider.php#L38), [SapSync::execute, 137–185](../../faros-app/app/Services/Sap/SapSync.php#L137), [BankMatchingAutomation::published, 173–189](../../faros-app/app/Services/Reconciliation/BankMatchingAutomation.php#L173), [ArAutomation](../../faros-app/app/Services/Reconciliation/ArAutomation.php), [ApAutomation](../../faros-app/app/Services/Reconciliation/ApAutomation.php), [scheduler, 90–131](../../faros-app/routes/console.php#L90).

```mermaid
flowchart TD
    U["Upload / Inbox"] --> I["Scan intake"]
    I --> P["Parsing dan review"]
    P -->|Approve statement| S["Pub mutasi canonical"]
    X["SAP sync read-only"] --> Y["Publikasi snapshot SAP"]
    S --> Z["After-commit event jika policy aktif"]
    Y --> Z
    Y --> A["Analisis AR/AP jika source siap"]
    Z --> B["Matching Bank queue"]
    B --> C["Review atau auto-finalize Bank bersyarat"]
    C --> F["Snapshot FAROS"]
    F -. "NOT IMPLEMENTED: job posting atau sync pascaposting" .-> W["SAP payment closed loop"]
```

## 12. Status Lifecycle

| Entitas | State dan transisi aktual | Arti/risiko tampilan |
|---|---|---|
| Statement dan mutasi Bank | Parsing/draft → submit/review → approved snapshot → canonical mutasi. Mutasi memiliki state matching melalui `bank_match_current`. | Status approved dokumen sumber berarti eligible sebagai evidence input. |
| Bank run dan kandidat | Run `queued → running → completed/failed`. Hasil `UNMATCHED`, provisional exact, review kandidat (partial/group/ambigu), case `MATCHED` atau `PARTIAL_MATCH` menurut residu. | `MATCHED` dapat muncul saat draft karena state matching berbeda dari status workflow. Lihat reservasi, approval dan `FINALIZED`. |
| Bank workflow dan kapasitas | Draft → pending approval/review → finalized. Return/reject/hold/release terkait action dan role. Reservation mengikat case atau result; release dan reversal memperhitungkan ulang saldo. | `FINALIZED` adalah hasil FAROS. Arah Bank atau GL tidak mengubah arti. Reversal meninggalkan snapshot awal dan membuat hasil kompensasi yang signed. |
| AR/AP invoice dan settlement | Portfolio native seperti `SETTLED`, `CANCELED`, `UNKNOWN`, aging. Historical `open_evidenced`, `partially_settled`, `settled_evidenced`, `partial_evidence`, `unknown`. Claim `RESERVED`, `RELEASED`, final setelah approve. | Native current dan historical cutoff bisa berbeda dengan alasan sah. Settlement FAROS approved dapat tetap unknown. |
| Case / approval | `draft → submitted → reviewed → approved`, atau `changes_requested`/terminal `rejected`. Withdraw draft Bank memetakan ke rejected. Reversal Bank adalah case baru dengan workflow yang sama. | `approved` menerbitkan snapshot, bukan Ready to Post atau SAP Confirmed. |
| Payment intent / attempt QA | Intent `VALIDATED → READY_TO_POST → POSTING → MOCK_CONFIRMED / POSTING_FAILED / UNKNOWN_OUTCOME`, juga `APPROVAL_INVALIDATED`. Lookup dapat mengubah unknown menjadi mock confirmed. | Status siap/failed/unknown ini hanya fixture. `SAP_CONFIRMED`, `PENDING_SYNC` dan final Bank berdasarkan posting baru belum ada. |
| SAP sync | `queued → running → completed/failed`; recheck source dan stale recovery. `completed` membuktikan capture/publikasi, bukan booking pembayaran. | Capture confirmation tidak sama dengan status posting. |

Sumber [BankMatchingState](../../faros-app/app/Services/Reconciliation/BankMatchingState.php), [BankReservations, 115–158](../../faros-app/app/Services/Reconciliation/BankReservations.php#L115), [ReconciliationWorkflow, 217–375](../../faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php#L217), [SapSync, 59–96 dan 157–204](../../faros-app/app/Services/Sap/SapSync.php#L59), [status yang dirender setelah approval](../../faros-app/resources/views/workspace/pages/payment-posting-status.blade.php).

## 13. Actual User Journey

| Skenario | Langkah pengguna dan hasil yang terjadi |
|---|---|
| **A. Mutasi memiliki IP SAP** | Buka **Rekonsiliasi Bank → Matching** atau analisis GL, pilih source/perusahaan, akun, snapshot/cutoff dan mutasi masuk. Jalankan matching bila belum ada run. Periksa detail kandidat, evidence IP/JE, nominal dan sisa. Exact unik bisa diterima, jalur lain membuka review kandidat dan input alokasi. Setelah draft, user berizin submit → review → approve. Bank menyimpan allocation/final snapshot dan dapat membuka dokumen terkait. AR dapat membaca backlink Bank melalui DocEntry di snapshot final. |
| **B. Mutasi memiliki OP SAP** | Prosedur Bank sama untuk mutasi keluar. Cocokkan OP, arah credit bank asset dan journal line; pemilihan GL memakai hasil signed yang sama. Review kapasitas, buat draft dan approve. AP bisa melihat linkage OP yang sudah finalized di Bank. |
| **C. Mutasi customer belum tercatat** | Dari mutasi **Unmatched** tanpa kandidat, klik **Proses Rekon AR**. Bank menulis audit handoff, lalu membuka AR dengan filter source/company/currency/cutoff dan panel mutasi terkait. User memilih customer/control dan evidence invoice, membuat draft review atau proposal bila ada IP existing eligible. Maker/reviewer/approver menyelesaikan case lokal. **Lihat proses AR** di Bank atau **Buka mutasi asal** di AR menghubungkan halaman. Tidak ada tombol untuk mengubah bukti kas ini menjadi IP baru. |
| **D. Mutasi vendor belum tercatat** | Jalur sama lewat **Proses Rekon AP** untuk arah keluar. AP menampilkan vendor, invoice dan OP existing. Jika belum ada OP, user dapat melakukan review evidence lokal. Approval tidak membuat OP, tidak memperbarui outstanding, dan Bank belum final karena payment baru. |
| **E. Invoice + CM + DP** | Buka detail dokumen AR/AP dan filter cutoff/currency. Periksa aplikasi CM dan panel bukti DP. Finance melihat paid/gross draw bila terbukti serta reasons jika basis historis tidak cukup. Draft review dapat menyimpan hasil unknown. Tidak ada modal atau payload operasional untuk menggabungkan CM/DP sebagai settlement baru. |
| **F. SAP sudah punya payment, hasil sync belum ada** | Bank/AR/AP membaca snapshot terakhir. User berizin meminta sync dari **Koneksi SAP & Sync** atau refresh sumber domain. Setelah publikasi, analisis dan matching bisa berulang apabila worker/policy berjalan, atau user memulai matching. FAROS baru mengenali IP/OP melalui bentuk dokumen dan linkage SAP yang sekarang ada, tanpa atribusi aplikasi pembuat. |
| **G. Posting gagal atau timeout** | Web operasional berhenti di caption **Approved FAROS. Posting SAP belum tersedia.** Tidak ada modal send/retry atau status timeout live. Pada QA, upaya tunggal dicatat. Reject menjadi fail, timeout menjadi unknown, dan lookup-only dapat memverifikasi outcome mock. |
| **H. Hasil approved perlu dikoreksi** | Pada case Bank approved, buka **Ajukan pembalikan alokasi**, isi alasan dan kirim. Approval independen menerbitkan snapshot reversal dan mengembalikan kapasitas yang efektif. Bukti asli tetap dapat ditelusuri. Draft Bank dapat di-withdraw sesuai izin. Tidak ditemukan reversal ekuivalen untuk AR/AP approved atau untuk pembatalan dokumen SAP. |

Sumber [Workbench Bank, 49–121](../../faros-app/resources/views/workspace/pages/bank-workbench.blade.php#L49), [case Bank dan form reversal, 50–73](../../faros-app/resources/views/workspace/pages/bank.blade.php#L50), [panel mutasi terkait](../../faros-app/resources/views/workspace/pages/bank-handoff-context.blade.php), [transisi route](../../faros-app/routes/web.php#L83).

## 14. Before vs After Implementation

| Temuan | Baseline | Current implementation dan bukti | Remaining gap | Status |
|---|---|---|---|---|
| REC-01 SAP IP/OP Posting | Approval lokal saja | Builder kanonis, model/tabel dan fixture posting ditambahkan. `PaymentIntentPayload:13`, fixture `PaymentPosting:54–213` | Tidak ada jalur produksi; policy melarang write. | BLOCKED |
| REC-02 FAROS Fingerprint | Hash lokal, provenance SAP tidak ada | Payload hash/identitas mock, dedupe mutasi, verifikasi mock DocEntry/DocNum | UDF, readback, cross-system dedupe, dan SAP ownership belum ada. | PARTIAL |
| REC-03 Bank → AR/AP Handoff | Bank unmatched berhenti di review Bank | Handoff signed/manual dua arah kas, Bank melihat case, AR/AP kembali ke mutasi. `BankDocumentHandoffTest:31` | Tidak ada cadangan kas bersama, proposal baru otomatis, atau callback final. | PARTIAL |
| REC-04 Matching Direction Parity | GL list pembanding, belum ada akses kandidat balik | `BankMatchingWorkbench::bankCandidatesForGl`, shared signed candidates dan action. `BankReconciliationCompletionTest:58` | GL-first hanya dari hasil run yang ada. Belum ada run yang dimulai dari GL tanpa kandidat Bank. | PARTIAL |
| REC-05 Down Payment Settlement | AP closed native exact sebagian, historical dibatasi | Bukti type/paid/gross draw dan capacity tervalidasi di dua modul. `DownPaymentEvidenceTest:17,30` | DP belum dapat disettle/post otomatis, kombinasi komposit dan beda native AR/AP masih terbuka. | PARTIAL |
| REC-06 Final Reconciliation Reversal | Dismiss provisional, jalur Bank final belum ditemukan | Reversal Bank immutable, release capacity setelah approval. `BankReconciliationCompletionTest:28` | Berlaku untuk Bank lokal, bukan reversal finance SAP/AR/AP approved. | WORKING |
| REC-07 Internal Reconciliation | ID eksplisit, coverage tidak exhaustive | Manual IR terbatas dengan ledger proof, payment/CM tidak diduplikasi melalui IR otomatis. `DocumentSettlement:288–375` | Enumerator exhaustive dan write tidak tersedia. | PARTIAL |
| REC-08 Additional Financial Scenarios | Banyak jenis evidence hanya dikenali sebagian | Kartu approved exact bisa ditautkan tanpa konsumsi kas baru. Fee/refund/bunga/on-account diberi klasifikasi terkait bukti. `BankReconciliationCompletionTest:78` | Exception/settlement/posting lengkap per jenis belum terbukti. | PARTIAL |
| REC-09 Snapshot Selection Bug | AR dapat memilih snapshot Bank saat capture seri | Default memfilter keluarga dokumen sepanjang scope/cutoff. Explicit ID dicek namespace. `SnapshotEvidence:16–31`, `ReconciliationSnapshotSelectionTest:29,62` | QA membuktikan kasus seri dan isolasi sumber, bukan validasi seluruh volume operasional. | WORKING |

## 15. Test Results

PHPUnit 12.5.44 dan PHP 8.5.11 dengan MySQL loopback port 3306. Runner `scripts/invoke-faros-stabilization-qa.ps1` memverifikasi nama schema, koneksi, user dan environment Testing. Test fixture menggunakan SAP HTTP fake atau gateway mock. Tidak ada migrasi yang dijalankan.

| Run | Lingkungan dan hasil | Bukti dan batas |
|---|---|---|
| Regresi Bank, AR/AP, DP, handoff, snapshot dan posting mock | `faros_stabilization_e2e_testing`. 175 kasus, 1.164 asersi, 167 kasus tanpa error, 8 error, tanpa assertion failure. | Delapan skenario mock berhenti di `PaymentPosting::prepare` karena `faros_payment_intents` tidak tersedia pada schema QA E2E (SQLSTATE 42S02). Jalur guard disabled dan suite lainnya berjalan. |
| Pengujian ulang posting mock dan kontrak SAP read-only | `faros_stabilization_testing`. **25 tes lulus, 290 asersi** melalui filter `PaymentPostingMockTest\|SapPhase03Test`. | Termasuk IP/OP mock, timeout sebelum/sesudah commit, mismatch, reject, lookup existing dan stale approval yang menghentikan gateway. Kontrak SAP read-only menolak business write. |
| Probe kapasitas handoff | `faros_stabilization_e2e_testing`. **1 tes lulus, 12 asersi** menggunakan file sementara di luar repo dan transaksi yang di-rollback. | Case AR approved tetap tertaut saat Bank belum punya allocation/reservation dan state mutasi masih unmatched. Ketika capture sintetis berikutnya membawa IP/JE yang terbukti, mutasi yang sama menjadi `UNIQUE_EXACT_PROVISIONAL` dengan reservasi Bank baru, tanpa alokasi final. Dua percobaan awal menghasilkan review karena fixture IP/JE kurang bukti relasi dan reversal. Final probe memakai bentuk evidence yang sama dengan tes exact-match yang sudah ada. |
| SAP dan runtime finansial operasional | Tidak diuji live. | Tidak ada assurance live untuk pencatatan IP/OP, DocEntry/DocNum hasil posting, fingerprint UDF, outstanding provider, scheduler dan worker rekonsiliasi secara end-to-end. |

Suite 175 kasus memakai filter `BankDocumentHandoffTest`, `ReconciliationSnapshotSelectionTest`, `BankReconciliationCompletionTest`, `PaymentPostingMockTest`, `DownPaymentEvidenceTest`, `BankMultipleAllocationTest`, `BankTransferPhase06Test`, `SmartBankMatchingV2Test`, `BankWorkbenchAutomationTest`, `ArPhase07Test`, `ApPhase08Test`, `ArSourceAutomationTest`, `ApSourceAutomationTest`, `ArSourceCoverageTest`, `ApSourceCoverageTest` dan `BankGlOpeningEvidenceTest`. Tes mock yang diulang tumpang tindih dengan suite pertama.

Bukti utama [test exact/provisional dan kapasitas Bank, 49–78](../../faros-app/tests/Feature/SmartBankMatchingV2Test.php#L49), [reversal, GL-first dan kartu, 28–108](../../faros-app/tests/Feature/BankReconciliationCompletionTest.php#L28), [handoff, 31–84](../../faros-app/tests/Feature/BankDocumentHandoffTest.php#L31), [snapshot default dan namespace, 29–75](../../faros-app/tests/Feature/ReconciliationSnapshotSelectionTest.php#L29), [mock, 44–155](../../faros-app/tests/Feature/PaymentPostingMockTest.php#L44), [policy read-only, 95–121](../../faros-app/tests/Feature/SapPhase03Test.php#L95), [runner QA](../../scripts/invoke-faros-stabilization-qa.ps1).

## 16. Remaining Gap and Critical Findings

1. **Live new payment dan closed loop — BLOCKED.** Tidak ada rute/konsumen live untuk builder, kontrak provider, verifikasi outstanding live, UDF, posting/lookup yang diotorisasi atau jejak `SAP_CONFIRMED → refresh → final Bank`. Approval FAROS bukan konfirmasi dokumen SAP. Status mock tidak boleh dibaca sebagai hasil terposting.
2. **Kapasitas lintas modul — PARTIAL.** Link signed mencegah duplicate case aktif pada handoff. Bank reservation, invoice/payment claim AR/AP, dan QA payment intent mengukur aspek berbeda. Probe QA membuktikan case AR approved tetap tertaut sementara mutasi yang sama dapat memperoleh reservasi provisional baru pada Bank setelah snapshot SAP pengganti. Approved AR/AP tidak berarti kas sudah dicadangkan atau selesai.
3. **Perlakuan DP dan IR — PARTIAL.** Evidence DP relatif lebih lengkap tetapi residual historis dan posting DP tertahan. AP closed exact memiliki perlakuan native yang belum disamakan di AR. IR histori tetap bergantung ID dan ledger capacity proof. Tidak ada dasar untuk memperlakukan unknown sebagai nol.
4. **Pencarian SAP → Bank dan extra scenarios — PARTIAL.** Shared candidate view bekerja dengan run existing. Transfer dan kartu memiliki kontrol evidence spesifik. Group/partial dan jenis transaksi khusus tetap memerlukan review bila bukti tidak memenuhi exact.
5. **Keselarasan schema dan runtime — IMPLEMENTED — NOT VERIFIED.** Suite utama berjalan dengan QA E2E terisolasi. QA E2E tidak memiliki tabel intent yang diperlukan simulator pada pemeriksaan ini. Observasi proses lokal tidak membuktikan worker/scheduler rekonsiliasi berfungsi operasional. Tidak ada migrasi, restart, SAP live calls, atau perubahan source yang dilakukan selama audit.
