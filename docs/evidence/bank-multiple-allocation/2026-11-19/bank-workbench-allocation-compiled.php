<link rel="stylesheet" href="<?php echo e(asset('css/bank-multiple-allocation.css')); ?>?v=<?php echo e(filemtime(public_path('css/bank-multiple-allocation.css'))); ?>">
<section class="wb-box wb-allocation ma-allocation" aria-labelledby="wb-allocation-title" data-multiple-allocation>
<h3 id="wb-allocation-title"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'layers','size' => 20]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'layers','size' => 20]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?> Alokasi Mutasi ke Beberapa Dokumen <small>(Multiple Allocation)</small></h3>
<p class="wb-footnote">Centang dokumen, lalu sesuaikan nominal bila pembayaran hanya sebagian. Invoice dan payment yang mewakili kas yang sama tidak dijumlahkan dua kali.</p>
<form method="post" action="<?php echo e(route('bank.create')); ?>" data-pending-form data-bank-document-allocation data-catalog-url="<?php echo e(route('bank.allocation.documents')); ?>" data-account="<?php echo e($account->id); ?>" data-snapshot="<?php echo e($snapshot->id); ?>" data-bank="<?php echo e($selected->id); ?>" data-cutoff="<?php echo e($cutoff); ?>" data-currency="<?php echo e($account->currency_code); ?>" data-bank-remaining="<?php echo e($available); ?>" data-source-revision="<?php echo e(request()->attributes->get('faros.context')['revision']??''); ?>">
<?php echo csrf_field(); ?><input type="hidden" name="kind" value="matching"><input type="hidden" name="bank_account_id" value="<?php echo e($account->id); ?>"><input type="hidden" name="sap_snapshot_id" value="<?php echo e($snapshot->id); ?>"><input type="hidden" name="cutoff" value="<?php echo e($cutoff); ?>"><input type="hidden" name="allocation_bank_transaction_id" value="<?php echo e($selected->id); ?>"><input type="hidden" name="request_key" value="<?php echo e(\Illuminate\Support\Str::uuid()); ?>"><div data-ma-inputs></div>
<div class="ma-load" data-ma-loading role="status"><span class="premium-spinner" aria-hidden="true"></span> Memuat dokumen SAP sesuai rekening dan cut-off?</div>
<div class="ma-feedback" data-ma-error role="alert" hidden></div><button type="button" class="control-button" data-ma-retry hidden>Coba lagi</button>
<div class="ma-scroll"><table class="ma-table"><caption class="sr-only">Pilih dokumen untuk mutasi bank terpilih</caption><thead><tr><th><input type="checkbox" data-ma-all aria-label="Pilih dokumen yang dapat dialokasikan" disabled></th><th>Dokumen SAP</th><th>Tipe</th><th>Partner</th><th>Nominal (<?php echo e($account->currency_code); ?>)</th><th>Alokasi (<?php echo e($account->currency_code); ?>)</th><th><span class="sr-only">Hapus</span></th></tr></thead><tbody data-ma-rows></tbody></table></div>
<div class="ma-table-footer"><button type="button" class="control-button" data-ma-add>+ Tambah Alokasi</button><span>Total Alokasi <strong data-ma-total>0</strong></span></div>
<div class="ma-remaining" aria-live="polite"><div><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'layers','size' => 22]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'layers','size' => 22]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?><span>Sisa Selisih (Remaining Difference)<strong data-ma-remaining>Belum tersedia</strong></span></div><p data-ma-note>Centang dokumen untuk mengalokasikan mutasi. Sisa nol tetap memerlukan pemeriksaan dan approval FAROS.</p></div>
<p class="wb-footnote">Nominal adalah nilai sumber/aplikasi pada snapshot, bukan outstanding AR/AP final. Alokasi disimpan pada baris GL bank yang terhubung; tidak membuat dokumen atau posting SAP.</p>
<div class="wb-actions"><button type="reset" class="control-button">Reset Draft</button><button type="submit" class="control-button control-primary" data-ma-save disabled data-pending-label="Memeriksa bukti?">Simpan Draft</button></div>
<noscript><p>Aktifkan JavaScript untuk memilih dokumen dan menghitung alokasi. Tidak ada draft yang dikirim otomatis.</p></noscript>
</form>
<dialog class="ma-dialog" data-ma-picker aria-labelledby="ma-picker-title"><header><h3 id="ma-picker-title">Pilih Dokumen SAP</h3><button type="button" class="control-button" data-ma-close aria-label="Tutup pemilih dokumen">?</button></header><div class="ma-filters"><label>Cari dokumen / partner<input data-ma-query maxlength="100" placeholder="Nomor dokumen atau kode partner"></label><label>Tipe<select data-ma-type><option value="">Semua tipe</option><?php $__currentLoopData = ['AR','AP','IP','OP','JE','CM-AR','CM-AP']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($type); ?>"><?php echo e($type); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></label><button type="button" class="control-button" data-ma-search>Cari</button></div><p class="wb-footnote">AR/AP = invoice/tagihan, IP/OP = incoming/outgoing payment, JE = jurnal, CM = credit memo. Dokumen tanpa baris bank yang terbukti ditampilkan dengan alasan dan tidak dapat dipilih.</p><div class="ma-scroll"><table class="ma-table"><thead><tr><th>Pilih</th><th>Dokumen SAP</th><th>Tipe / Partner</th><th>Nominal</th><th>Ketersediaan</th></tr></thead><tbody data-ma-picker-rows></tbody></table></div><footer><button type="button" class="control-button" data-ma-prev>Sebelumnya</button><span data-ma-page role="status"></span><button type="button" class="control-button" data-ma-next>Berikutnya</button><button type="button" class="control-button control-primary" data-ma-close>Gunakan Pilihan</button></footer></dialog>
<dialog class="ma-dialog ma-document-detail" data-ma-detail aria-labelledby="ma-detail-title"><header><h3 id="ma-detail-title">Bukti Dokumen SAP</h3><button type="button" class="control-button" data-ma-detail-close aria-label="Tutup detail dokumen">?</button></header><dl data-ma-facts></dl><p class="wb-footnote">Bukti dari snapshot FAROS terpilih. Hubungan invoice/payment bukan tambahan kas atau perintah pelunasan SAP.</p></dialog>
</section>
