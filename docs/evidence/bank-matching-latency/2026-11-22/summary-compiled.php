<link rel="stylesheet" href="<?php echo e(asset('css/bank-summary.css')); ?>?v=<?php echo e(filemtime(public_path('css/bank-summary.css'))); ?>">
<?php
    $bs = $bankSummary ?? app(\App\Services\Reconciliation\BankWorkspaceSummary::class)->empty();
    $bc = $bs['counts'];
    $bd = $bs['difference'];
    $btotal = $bc['total'];
    $bpercent = fn ($count) => $btotal ? number_format($count / $btotal * 100, 1, ',', '.') : '0,0';
    $bformat = fn ($count) => $count === null ? 'Belum tersedia' : number_format($count, 0, ',', '.');
    $balanced = $bd['available'] && \App\Support\Decimal::cmp($bd['comparison']['movement_difference'], '0') === 0;
    $bdate = fn ($date) => \Carbon\CarbonImmutable::parse($date)->locale('id')->translatedFormat('d M Y');
    $bwindow = function ($window) use ($bdate) { return $window[0] === $window[1] ? $bdate($window[0]) : (substr($window[0],0,7) === substr($window[1],0,7) ? substr($window[0],8,2).'–'.$bdate($window[1]) : $bdate($window[0]).' – '.$bdate($window[1])); };
?>
<div class="bank-summary-wrap" <?php if(($bd['reason_code']??null)==='BANK_PROJECTION_PENDING'): ?> data-bank-summary-pending data-summary-url="<?php echo e(route('bank.workspace.summary',['account_id'=>$account->id,'snapshot_id'=>$snapshot->id,'cutoff'=>$cutoff,'statement_snapshot_id'=>request('statement_snapshot_id')])); ?>" data-source-revision="<?php echo e(request()->attributes->get('faros.context')['revision']??''); ?>" <?php endif; ?>>
<section class="bank-summary" aria-label="Ringkasan rekonsiliasi rekening dan periode terpilih" data-bank-summary data-summary-total="<?php echo e($btotal); ?>" data-summary-verified="<?php echo e($bs['verified']?'true':'false'); ?>">
    <?php $__currentLoopData = [
        ['key'=>'matched','title'=>'Matched (Sesuai)','icon'=>'check-circle','tone'=>'green','badge'=>'Sesuai'],
        ['key'=>'review','title'=>'Perlu Review','icon'=>'search','tone'=>'amber','badge'=>'Perhatian'],
        ['key'=>'unmatched','title'=>'Unmatched','icon'=>'ban','tone'=>'red','badge'=>'Belum cocok']
    ]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $card): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
    <article class="bank-summary-card <?php echo e($card['tone']); ?>" data-summary-card="<?php echo e($card['key']); ?>" data-count="<?php echo e($bc[$card['key']]); ?>">
        <span class="bank-summary-icon" aria-hidden="true"><?php if($card['icon']==='ban'): ?><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="m6 6 12 12"/></svg><?php else: ?><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => $card['icon'],'size' => 30]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['icon']),'size' => 30]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?><?php endif; ?></span>
        <div class="bank-summary-copy"><header><h2><?php echo e($card['title']); ?></h2><span class="bank-summary-badge"><?php echo e(! $bs['verified']?'Belum diverifikasi':($bc[$card['key']]===0?'Tidak ada':$card['badge'])); ?></span></header>
        <strong class="bank-summary-value"><?php echo e($bformat($bc[$card['key']])); ?><?php if($bs['verified']): ?> <span>transaksi</span><?php endif; ?></strong>
        <?php if($bs['verified']): ?><p><b><?php echo e($bpercent($bc[$card['key']])); ?>%</b> dari <?php echo e($bformat($btotal)); ?> transaksi</p><?php else: ?><p>Menunggu bukti status yang sah</p><?php endif; ?>
        <?php if($card['key']==='matched' && $bc['pending_approval']): ?><small><?php echo e($bformat($bc['pending_approval'])); ?> masih menunggu approval</small><?php endif; ?></div>
    </article>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    <article class="bank-summary-card amber bank-summary-difference" data-summary-card="difference" data-difference="<?php echo e($bd['comparison']['movement_difference']??''); ?>">
        <span class="bank-summary-icon" aria-hidden="true"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'coins','size' => 30]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'coins','size' => 30]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span>
        <div class="bank-summary-copy"><header><h2>Bank-to-GL Difference</h2></header>
        <strong class="bank-summary-value"><?php if($bd['available']): ?><a class="bank-summary-link" data-premium-nav aria-label="Lihat perhitungan Bank-to-GL" title="Lihat perhitungan Bank-to-GL" href="<?php echo e(route('workspace.show',['module'=>'bank','mode'=>'operational','tab'=>'Bank-to-GL','environment'=>$environment,'account_id'=>$account->id,'snapshot_id'=>$snapshot->id,'cutoff'=>$bd['comparison']['window'][1],'statement_snapshot_id'=>$bd['statement_id']])); ?>"><?php echo e(app(\App\Support\OperationalDashboard::class)->money($bd['comparison']['movement_difference'],$bd['currency'])); ?></a><span class="bank-summary-badge <?php echo e($balanced?'balanced':''); ?>"><?php echo e($balanced?'Neto seimbang':'Ada selisih'); ?></span><?php else: ?> Belum tersedia <?php endif; ?></strong>
        <?php if($bd['available']): ?>
        <p>Mutasi neto <?php echo e($bwindow($bd['comparison']['window'])); ?></p>
        <?php if (! ($bd['comparison']['history_complete'])): ?><small>Saldo akhir GL belum terbukti</small><?php endif; ?>
        <?php if($bd['trend']): ?><small class="bank-summary-trend <?php echo e($bd['trend']['direction']<0?'decrease':($bd['trend']['direction']>0?'increase':'')); ?>"><?php echo e($bd['trend']['direction']<0?'▼':($bd['trend']['direction']>0?'▲':'•')); ?> <?php echo e(str_replace('.',',',$bd['trend']['percent'])); ?>% besar selisih vs <?php echo e($bdate($bd['trend']['window'][0])); ?> – <?php echo e($bdate($bd['trend']['window'][1])); ?></small><?php else: ?><small>Tren sebelumnya belum tersedia</small><?php endif; ?>
        <?php else: ?><p <?php if(($bd['reason_code']??null)==='BANK_PROJECTION_PENDING'): ?> role="status" aria-live="polite" data-summary-progress <?php endif; ?>><?php echo e($bd['reason']); ?></p><?php if(($bd['reason_code']??null)==='BANK_PROJECTION_PENDING'): ?><progress aria-label="Menyiapkan bukti Bank-to-GL"></progress><button type="button" class="control-button" data-summary-retry hidden>Coba lagi</button><?php endif; ?> <?php endif; ?>
        </div>
    </article>
</section>
<p class="bank-summary-scope">Seluruh mutasi rekening terpilih sampai <?php echo e($bdate($cutoff)); ?>; tidak dibatasi pencarian, status, atau halaman daftar. Matched mencakup alokasi yang dicadangkan; approval tetap ditampilkan terpisah.</p>
</div>
