
<?php $__env->startSection('title','Rekonsiliasi Bank — Data Operasional'); ?>
<?php $__env->startSection('content'); ?>
<div data-canonical-page="bank" data-page-contract="faros.financial.v3.1">
<section class="v3-page-header ops-heading"><button type="button" class="v3-page-symbol" data-v3-sidebar-toggle aria-controls="v3-primary-nav" aria-expanded="true" aria-label="Ciutkan navigasi"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'bank','size' => 34]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'bank','size' => 34]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></button><div><h1>Rekonsiliasi Bank</h1><p>Mutasi bank, bukti jurnal, dan keputusan yang dapat ditelusuri.</p><span class="control-data-label"><?php echo e($financialPage['label']); ?> · <?php echo e($environment); ?> · <?php echo e($financialPage['note']); ?></span></div><img class="v3-skyline" src="<?php echo e(asset('images/v3-skyline.svg')); ?>" alt="" aria-hidden="true"><button type="button" class="v3-refresh" data-refresh-preview aria-label="Muat ulang"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'sync','size' => 18]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'sync','size' => 18]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></button></section>
<?php if (isset($component)) { $__componentOriginalf167813aa99915c66c629361faca64f8 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalf167813aa99915c66c629361faca64f8 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.operational-kpis','data' => ['items' => [
 ['title'=>'Mutasi Bank','value'=>$transactions->total().' transaksi','icon'=>'bank','note'=>'Sesuai filter rekening dan cut-off'],
 ['title'=>'Review FAROS','value'=>$cases->total().' review','icon'=>'search','tone'=>'amber','note'=>'Semua status; bukan jumlah matched'],
 ['title'=>'Rekening Terpilih','value'=>$account?->bank_code ?? 'Belum dipilih','icon'=>'layers','note'=>'Identitas sesuai sumber global'],
 ['title'=>'Snapshot SAP','value'=>$snapshot?'Tersedia':'Belum tersedia','icon'=>'coins','tone'=>$snapshot?'green':'amber','note'=>'Bukti tersimpan; bukan approval bank']
]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.operational-kpis'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['items' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute([
 ['title'=>'Mutasi Bank','value'=>$transactions->total().' transaksi','icon'=>'bank','note'=>'Sesuai filter rekening dan cut-off'],
 ['title'=>'Review FAROS','value'=>$cases->total().' review','icon'=>'search','tone'=>'amber','note'=>'Semua status; bukan jumlah matched'],
 ['title'=>'Rekening Terpilih','value'=>$account?->bank_code ?? 'Belum dipilih','icon'=>'layers','note'=>'Identitas sesuai sumber global'],
 ['title'=>'Snapshot SAP','value'=>$snapshot?'Tersedia':'Belum tersedia','icon'=>'coins','tone'=>$snapshot?'green':'amber','note'=>'Bukti tersimpan; bukan approval bank']
])]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalf167813aa99915c66c629361faca64f8)): ?>
<?php $attributes = $__attributesOriginalf167813aa99915c66c629361faca64f8; ?>
<?php unset($__attributesOriginalf167813aa99915c66c629361faca64f8); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalf167813aa99915c66c629361faca64f8)): ?>
<?php $component = $__componentOriginalf167813aa99915c66c629361faca64f8; ?>
<?php unset($__componentOriginalf167813aa99915c66c629361faca64f8); ?>
<?php endif; ?>
<nav class="control-tabs ops-tabs" aria-label="Rekonsiliasi Bank"><?php $__currentLoopData = $definition['tabs']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $name): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><a data-premium-nav href="<?php echo e(route('workspace.show',array_filter(['module'=>'bank','mode'=>'operational','tab'=>$name,'environment'=>$environment,'account_id'=>$account?->id,'snapshot_id'=>$snapshot?->id,'cutoff'=>$cutoff]))); ?>" <?php if($tab===$name): ?> aria-current="page" <?php endif; ?>><?php if (isset($component)) { $__componentOriginalbae6ce6417e774debee3e2fdcc6d5e97 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalbae6ce6417e774debee3e2fdcc6d5e97 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.workspace-tab-icon','data' => ['name' => $name]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.workspace-tab-icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($name)]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalbae6ce6417e774debee3e2fdcc6d5e97)): ?>
<?php $attributes = $__attributesOriginalbae6ce6417e774debee3e2fdcc6d5e97; ?>
<?php unset($__attributesOriginalbae6ce6417e774debee3e2fdcc6d5e97); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalbae6ce6417e774debee3e2fdcc6d5e97)): ?>
<?php $component = $__componentOriginalbae6ce6417e774debee3e2fdcc6d5e97; ?>
<?php unset($__componentOriginalbae6ce6417e774debee3e2fdcc6d5e97); ?>
<?php endif; ?><span><?php echo e($name); ?></span></a>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></nav>
<?php if(session('status')): ?><p class="control-feedback" role="status"><?php echo e(session('status')); ?></p><?php endif; ?>
<?php if(session('control_error')||$error): ?><p class="control-feedback error" role="alert"><?php echo e(session('control_error')??$error); ?></p><?php endif; ?>
<?php if($errors->any()): ?><div class="control-feedback error" role="alert">Belum disimpan.<ul><?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $message): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li><?php echo e($message); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul></div><?php endif; ?>
<?php if(str_starts_with($snapshot?->company_db??'','SYNTHETIC_')): ?><p class="control-feedback" role="note"><strong>SKENARIO SINTETIS TESTING</strong> · Bukti kontrak uji lokal, bukan SAP atau bank live.</p><?php endif; ?>
<?php if (! ($tab==='Matching')): ?><?php echo $__env->make('workspace.pages.bank-filters', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php endif; ?>

<?php if($tab==='Bank-to-GL'): ?>
<?php if (isset($component)) { $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.card','data' => ['title' => 'Bank-to-GL pada periode yang sama','icon' => 'layers']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Bank-to-GL pada periode yang sama','icon' => 'layers']); ?><form method="get" class="control-filter"><input type="hidden" name="mode" value="operational"><input type="hidden" name="tab" value="Bank-to-GL"><input type="hidden" name="environment" value="<?php echo e($environment); ?>"><input type="hidden" name="account_id" value="<?php echo e($account?->id); ?>"><input type="hidden" name="snapshot_id" value="<?php echo e($snapshot?->id); ?>"><input type="hidden" name="cutoff" value="<?php echo e($cutoff); ?>"><label>Snapshot rekening koran<select name="statement_snapshot_id" required><option value="">Pilih bukti approved</option><?php $__currentLoopData = $statementSnapshots; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $s): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($s->id); ?>" <?php if(request('statement_snapshot_id')===$s->id): echo 'selected'; endif; ?>><?php echo e($s->period_start); ?> — <?php echo e($s->period_end); ?> · #<?php echo e(substr($s->id,0,8)); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></label><button type="submit" class="control-button">Bandingkan</button></form>
<?php if($comparison): ?><div class="ops-source-facts"><?php $__currentLoopData = ['bank_movement'=>'Mutasi bank','gl_movement'=>'Mutasi GL','movement_difference'=>'Selisih mutasi','bank_closing'=>'Saldo akhir bank','gl_closing'=>'Saldo GL historis','closing_difference'=>'Selisih closing']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key=>$label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><dt><?php echo e($label); ?></dt><dd><?php echo e($comparison[$key]??'Belum tersedia · baseline historis belum terbukti'); ?></dd><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></div><p class="control-feedback"><?php echo e($comparison['history_complete']?'Cakupan jurnal dari tanggal jurnal pertama telah diperiksa.':'Hanya mutasi periode dapat dibandingkan; saldo closing GL belum terverifikasi.'); ?></p><?php else: ?><p class="ops-empty">Pilih statement yang berakhir pada cut-off dan tercakup snapshot. Saldo COA saat ini tidak dipakai sebagai saldo historis.</p><?php endif; ?> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $attributes = $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php if (isset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $component = $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php elseif($tab==='Transfer'): ?>
<?php if (isset($component)) { $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.card','data' => ['title' => 'Transfer antarbank / antarcompany','icon' => 'sync']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Transfer antarbank / antarcompany','icon' => 'sync']); ?><p class="ops-note">Hubungkan dua mutasi berlawanan yang sudah sepenuhnya matched dan mempunyai bukti independen. Kedua company memerlukan hak akses. Transfer FX diblokir sampai bukti kurs tersedia. Linking tidak menambah kas.</p><form method="post" action="<?php echo e(route('bank.create')); ?>" data-pending-form class="control-form"><?php echo csrf_field(); ?><input type="hidden" name="kind" value="transfer"><input type="hidden" name="bank_account_id" value="<?php echo e($account?->id); ?>"><input type="hidden" name="sap_snapshot_id" value="<?php echo e($snapshot?->id); ?>"><input type="hidden" name="cutoff" value="<?php echo e($cutoff); ?>"><input type="hidden" name="request_key" value="<?php echo e((string)\Illuminate\Support\Str::uuid()); ?>"><label>ID transaksi bank sisi pertama<input name="left" required maxlength="36"></label><label>ID transaksi bank sisi kedua<input name="right" required maxlength="36"></label><button type="submit" class="control-button control-primary" <?php if(!$evidence||!$abilities['create']): echo 'disabled'; endif; ?> data-pending-label="Memeriksa dua sisi…">Buat Draft Transfer</button></form> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $attributes = $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php if (isset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $component = $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php elseif($tab==='Matching'): ?>
<?php if($workbench ?? null): ?>
<?php echo $__env->make('workspace.pages.bank-workbench', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php else: ?>
<div class="canonical-bank-grid" data-canonical-workspace="bank-matching">
<?php if (isset($component)) { $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.card','data' => ['title' => 'Daftar Mutasi Bank','icon' => 'bank']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Daftar Mutasi Bank','icon' => 'bank']); ?><?php echo $__env->make('workspace.pages.bank-filters', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><p class="control-caption"><?php echo e($transactions->total()); ?> mutasi dalam filter terpilih.</p><div class="control-scroll"><table data-bank-transactions><thead><tr><th>Tanggal / Referensi</th><th>Deskripsi Mutasi</th><th>Nominal / Dialokasikan</th></tr></thead><tbody><?php $__empty_1 = true; $__currentLoopData = $transactions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tx): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><tr <?php if($selected?->id===$tx->id): ?> class="canonical-selected-row" aria-selected="true" <?php endif; ?>><td><?php echo e($tx->transaction_date); ?><small><?php echo e($tx->reference?:'Tanpa referensi'); ?></small></td><td><a data-premium-nav class="control-link" href="<?php echo e(request()->fullUrlWithQuery(['bank_transaction_id'=>$tx->id])); ?>"><?php echo e($tx->description); ?></a></td><td><strong><?php echo e($tx->currency_code); ?> <?php echo e(app(\App\Support\OperationalDashboard::class)->money(\App\Support\Decimal::sub($tx->credit_amount,$tx->debit_amount),'')); ?></strong><small>Dialokasikan <?php echo e($consumedAmounts[$tx->id]??'Belum tersedia'); ?></small></td></tr><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="3" class="ops-empty">Belum ada mutasi approved dalam periode dan scope ini.</td></tr><?php endif; ?></tbody></table></div><div class="control-pagination"><?php echo e($transactions->links()); ?></div> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $attributes = $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php if (isset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $component = $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<div class="canonical-detail-stack"><?php if (isset($component)) { $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.card','data' => ['title' => 'Matching Candidates · SAP GL','icon' => 'layers']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Matching Candidates · SAP GL','icon' => 'layers']); ?><section class="canonical-selected-bank"><span><strong>Detail Mutasi Bank</strong><small><?php echo e($selected?->transaction_date??'Pilih mutasi'); ?> &middot; <?php echo e($selected?->reference??'Referensi belum tersedia'); ?></small></span><strong><?php echo e($selected?app(\App\Support\OperationalDashboard::class)->money(\App\Support\Decimal::sub($selected->credit_amount,$selected->debit_amount),$selected->currency_code):'Belum tersedia'); ?></strong></section><p class="control-caption">Skor menunjukkan kecocokan nominal, tanggal, referensi; bukan probabilitas atau approval.</p><div class="control-scroll"><table><thead><tr><th>Jurnal / Tanggal</th><th>Nominal / Tersedia</th><th>Confidence</th></tr></thead><tbody><?php $__empty_1 = true; $__currentLoopData = $candidates; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $candidate): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><tr><td><strong><?php echo e($candidate['key']); ?></strong><button type="button" class="control-button" data-use-bank-candidate data-bank-id="<?php echo e($selected?->id); ?>" data-gl-key="<?php echo e($candidate['key']); ?>" data-amount="<?php echo e($candidate['suggested_amount']); ?>" <?php if(\App\Support\Decimal::cmp($candidate['suggested_amount'],'0')<=0): echo 'disabled'; endif; ?>>Gunakan</button><small><?php echo e($candidate['date']); ?> · <?php echo e($candidate['reference']); ?></small></td><td><?php echo e($candidate['amount']); ?><small>Sisa <?php echo e($candidate['remaining']); ?></small></td><td><span class="control-pill"><?php echo e($candidate['confidence']['score']); ?> / 100</span><small><?php echo e(implode(' · ',$candidate['confidence']['reasons'])?:'Belum ada sinyal tambahan'); ?></small></td></tr><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="3" class="ops-empty">Tidak ada kandidat berbukti. Pilih mutasi dan snapshot lengkap dengan mapping bank GL/currency.</td></tr><?php endif; ?></tbody></table></div><div class="control-pagination"><?php echo e($candidates->links()); ?></div>
<details class="ops-details"><summary>SAP Documents & Multiple Invoice Context</summary><?php $__empty_1 = true; $__currentLoopData = array_slice($context['payments']??[],0,20); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $payment): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><p>#<?php echo e($payment['DocEntry']); ?> · <?php echo e($payment['DocDate']); ?> · <?php echo e($payment['DocCurrency']??'Currency belum terbukti'); ?></p><ul><?php $__currentLoopData = $payment['PaymentInvoices']??[]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $allocation): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li>Invoice #<?php echo e($allocation['DocEntry']??'?'); ?> · <?php echo e($allocation['InvoiceType']??'tipe belum tersedia'); ?> · <?php echo e($allocation['SumApplied']??'nilai belum tersedia'); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><p class="ops-empty">Snapshot tidak memuat payment pendukung. Alokasi uang tetap menggunakan baris jurnal bank saja.</p><?php endif; ?></details> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $attributes = $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php if (isset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $component = $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php if (isset($component)) { $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.card','data' => ['title' => 'Allocation & Remaining Difference','icon' => 'check']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Allocation & Remaining Difference','icon' => 'check']); ?><p class="ops-note">Satu atau beberapa mutasi dapat dialokasikan ke beberapa baris jurnal. Isi nominal positif yang sama arah, dalam currency rekening.</p>
<form method="post" action="<?php echo e(route('bank.create')); ?>" data-pending-form data-bank-allocation-form><?php echo csrf_field(); ?><input type="hidden" name="kind" value="matching"><input type="hidden" name="bank_account_id" value="<?php echo e($account?->id); ?>"><input type="hidden" name="sap_snapshot_id" value="<?php echo e($snapshot?->id); ?>"><input type="hidden" name="cutoff" value="<?php echo e($cutoff); ?>"><input type="hidden" name="request_key" value="<?php echo e((string)\Illuminate\Support\Str::uuid()); ?>"><div data-allocation-rows>
<?php for($position=0;$position<1;$position++): ?><div class="ops-allocation-row"><label>Transaksi bank<select name="allocations[<?php echo e($position); ?>][bank_transaction_id]"><option value="">Pilih mutasi</option><?php $__currentLoopData = $transactions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tx): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($tx->id); ?>" data-remaining="<?php echo e(isset($consumedAmounts[$tx->id])?\App\Support\Decimal::sub(\App\Support\Decimal::abs(\App\Support\Decimal::sub($tx->credit_amount,$tx->debit_amount)),$consumedAmounts[$tx->id]):''); ?>" <?php if($position===0&&$selected?->id===$tx->id): echo 'selected'; endif; ?>><?php echo e($tx->transaction_date); ?> · <?php echo e($tx->reference); ?> · #<?php echo e(substr($tx->id,0,8)); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></label><label>Baris jurnal<input name="allocations[<?php echo e($position); ?>][gl_key]" placeholder="Contoh 123:0" maxlength="140"></label><label>Nominal<input name="allocations[<?php echo e($position); ?>][amount]" inputmode="decimal" placeholder="1234.0000" pattern="[0-9]+(\.[0-9]{1,4})?"></label><button type="button" class="control-button" data-remove-allocation aria-label="Hapus baris alokasi draft">Hapus</button></div><?php endfor; ?>
</div><div class="canonical-allocation-summary" aria-live="polite"><span>Total alokasi draft<strong data-allocation-total>0.0000</strong></span><span>Sisa mutasi terpilih<strong data-allocation-remaining>Belum tersedia</strong></span></div><p class="control-caption" data-allocation-validation>Pratinjau draft; kapasitas diperiksa ulang oleh server.</p><button type="reset" class="control-button">Reset Draft</button><button class="control-button" type="button" data-add-allocation>Tambah Alokasi</button><button class="control-button control-primary" type="submit" <?php if(!$evidence||!$abilities['create']||$transactions->isEmpty()): echo 'disabled'; endif; ?> data-pending-label="Memvalidasi kapasitas…">Simpan Draft</button></form><p class="control-caption">Draft menunggu review dan approval. Kapasitas alokasi FAROS diperiksa saat draft, submit, review, dan approve. Sisa positif tetap partial; nol pada bank tidak melunasi AR/AP.</p> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $attributes = $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php if (isset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $component = $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
</div>
<?php if (isset($component)) { $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.card','data' => ['title' => 'Insight Rekonsiliasi','icon' => 'target']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Insight Rekonsiliasi','icon' => 'target']); ?><?php if(!$account||!$snapshot): ?><p class="control-caption" role="status">Siapkan bukti sebelum matching: rekening terpetakan, snapshot SAP dan rekening koran approved sesuai kebijakan akses.</p><a class="control-link" data-premium-nav href="<?php echo e(route('workspace.show',['module'=>'statements'])); ?>">Buka Rekening Koran</a><?php endif; ?>
<h3>Tips Rekonsiliasi</h3><ul><li>Confidence menjelaskan aturan nominal, tanggal dan referensi; bukan approval.</li><li>Alokasi mengikuti sisa bank dan GL, tidak menggandakan payment pendukung.</li><li>Periksa bukti dan Remaining Difference sebelum submit review.</li></ul> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $attributes = $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php if (isset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $component = $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
</div>
<?php endif; ?>
<?php elseif($tab==='Selisih & Issue'): ?>
<?php if (isset($component)) { $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.card','data' => ['title' => 'Selisih & Tindak Lanjut','icon' => 'shield']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Selisih & Tindak Lanjut','icon' => 'shield']); ?><p class="ops-note">Selisih nominal, bukti kurang, salah company/currency, baseline hilang dan versi berubah memblokir keputusan terkait. Perbaiki sumber resmi di luar FAROS dengan otorisasi terpisah, lalu sync ulang read-only. FAROS tidak mengirim koreksi ke SAP.</p><p class="ops-empty">Gunakan draft dan hasil Bank-to-GL di bawah untuk memeriksa exception. Dokumen yang dikembalikan menyimpan jejak review; buat draft pengganti jika alokasi berubah.</p> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $attributes = $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php if (isset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $component = $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php else: ?><?php if (isset($component)) { $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.card','data' => ['title' => 'Laporan Rekonsiliasi','icon' => 'report']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Laporan Rekonsiliasi','icon' => 'report']); ?><p class="ops-note">Daftar snapshot approved berada di riwayat kasus. Nilai terikat source, currency dan cut-off; jangan gabungkan hasil lintas namespace atau menganggap Bank Matched sebagai AR/AP settled.</p> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $attributes = $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php if (isset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $component = $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php endif; ?>
<?php echo $__env->make('workspace.pages.v2.batch-form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php if($case): ?><?php if (isset($component)) { $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.card','data' => ['title' => 'Review & Approval Actions','icon' => 'shield']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Review & Approval Actions','icon' => 'shield']); ?><p><strong>Kasus #<?php echo e(substr($case->id,0,8)); ?></strong> · <?php echo e(\App\Support\OperationMessage::status($case->status)); ?> · versi <?php echo e($case->version); ?> · hasil <?php echo e($case->payload['result']); ?></p><?php if($case->payload['kind']==='matching'): ?><div class="control-scroll"><table><thead><tr><th>Transaksi Bank</th><th>Baris GL</th><th>Nominal</th></tr></thead><tbody><?php $__currentLoopData = $case->payload['allocations']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $allocation): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><tr><td><?php echo e($allocation['bank_transaction_id']); ?></td><td><?php echo e($allocation['gl_key']); ?></td><td><?php echo e($allocation['amount']); ?></td></tr><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></tbody></table></div><?php endif; ?>
<?php if(!empty($case->payload['document_evidence'])): ?><details class="ops-details" open><summary>Dokumen pilihan pada draft ini</summary><div class="control-scroll"><table data-selected-allocation-documents><thead><tr><th>Dokumen SAP</th><th>Tipe / Partner</th><th>Alokasi</th><th>Baris bank SAP</th></tr></thead><tbody><?php $__currentLoopData = $case->payload['document_evidence']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $document): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><tr><td><?php echo e($document['document']); ?><?php if($document['parent_document']): ?><small>Melalui <?php echo e($document['parent_document']); ?></small><?php endif; ?></td><td><?php echo e($document['type']); ?><small><?php echo e($document['partner']); ?></small></td><td><?php echo e(app(\App\Support\OperationalDashboard::class)->money($document['allocation'],$case->currency_code)); ?></td><td><?php echo e($document['gl_key']); ?></td></tr><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></tbody></table></div></details><?php endif; ?><div class="control-actions"><?php $__currentLoopData = ['submit'=>'Submit Review','review'=>'Review Bukti','return'=>'Kembalikan','reject'=>'Tolak Kasus','approve'=>'Approve FAROS']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $action=>$label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<?php ($allowed=app(\App\Services\AccessControl::class)->allows(auth()->user(),'bank.match.'.(in_array($action,['return','reject'],true)?'review':$action),$case->company_id)&&($action==='submit'?($case->maker_id===auth()->id()&&in_array($case->status,['draft','changes_requested'])):(!app(\App\Services\TestingWorkflowAccess::class)->overlaps(auth()->user(),$case->environment,$case->company_id,[$case->maker_id],$case->payload['company_ids']??[])&&($action==='review'?$case->status==='submitted':(in_array($action,['return','reject'],true)?in_array($case->status,['submitted','reviewed']):($case->status==='reviewed'&&!app(\App\Services\TestingWorkflowAccess::class)->overlaps(auth()->user(),$case->environment,$case->company_id,[$case->reviewer_id],$case->payload['company_ids']??[]))))))); ?>
<form method="post" action="<?php echo e(route('bank.transition',['case'=>$case->id,'action'=>$action])); ?>" data-pending-form><?php echo csrf_field(); ?><input type="hidden" name="version" value="<?php echo e($case->version); ?>"><button class="control-button <?php echo e($action==='approve'?'control-primary':''); ?>" type="submit" <?php if(!$allowed): echo 'disabled'; endif; ?> data-pending-label="Memproses…"><?php echo e($label); ?></button></form>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></div><p class="control-caption">Pemisahan tugas mengikuti kebijakan dan pengaturan mode uji Testing. Snapshot immutable dibuat hanya setelah approval dan pemeriksaan kapasitas/bukti terbaru. Tidak ada posting SAP.</p> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $attributes = $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php if (isset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $component = $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?><?php endif; ?>
<?php if (isset($component)) { $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.card','data' => ['title' => 'Riwayat Kasus & Snapshot','icon' => 'clock']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Riwayat Kasus & Snapshot','icon' => 'clock']); ?><div class="control-scroll"><table><thead><tr><th>Kasus / Versi</th><th>Cut-off / Currency</th><th>Status</th><th>Review</th></tr></thead><tbody><?php $__empty_1 = true; $__currentLoopData = $cases; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><tr><td>#<?php echo e(substr($item->id,0,8)); ?> · v<?php echo e($item->version); ?></td><td><?php echo e($item->cutoff); ?> · <?php echo e($item->currency_code); ?></td><td><?php echo e(\App\Support\OperationMessage::status($item->status)); ?></td><td><a data-premium-nav class="control-link" href="<?php echo e(request()->fullUrlWithQuery(['case_id'=>$item->id])); ?>">Buka Bukti</a></td></tr><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="4" class="ops-empty">Belum ada kasus rekonsiliasi. Tidak ada status matched/approval contoh.</td></tr><?php endif; ?></tbody></table></div><div class="control-pagination"><?php echo e($cases->links()); ?></div> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $attributes = $__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__attributesOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
<?php if (isset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93)): ?>
<?php $component = $__componentOriginaldae4cd48acb67888a4631e1ba48f2f93; ?>
<?php unset($__componentOriginaldae4cd48acb67888a4631e1ba48f2f93); ?>
<?php endif; ?>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.dashboard-v3', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>