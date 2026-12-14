<td data-assigned-roles="<?php echo e($user->id); ?>">
    <?php $__empty_1 = true; $__currentLoopData = $user->roles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $assignedRole): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
    <?php ($lastAdmin = $assignedRole->code==='system_admin' && $user->is_active && $user->id===($protectedAdminUserId??null)); ?>
    <form method="post" action="<?php echo e(route('control.users.roles',$user->id)); ?>" data-pending-form class="control-inline-form" data-revoke-role="<?php echo e($assignedRole->id); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="role_id" value="<?php echo e($assignedRole->id); ?>">
        <input type="hidden" name="enabled" value="0">
        <span class="control-pill">
            <?php echo e($assignedRole->label); ?>

            <?php if(!$assignedRole->is_active): ?>
            · Nonaktif
            <?php endif; ?>
        </span>
        <button type="submit" class="control-button" aria-label="Cabut role <?php echo e($assignedRole->label); ?> dari pengguna #<?php echo e($user->id); ?>" <?php if($lastAdmin): echo 'disabled'; endif; ?> data-pending-label="Mencabut...">Cabut</button>
        <?php if($lastAdmin): ?><small class="control-caption">Administrator aktif terakhir dilindungi.</small><?php endif; ?>
    </form>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
    <span class="control-caption">Belum ada role</span>
    <?php endif; ?>
</td>
<td>
    <?php ($availableRoles = $roleChoices->whereNotIn('id',$user->roles->modelKeys())); ?>
    <?php if($availableRoles->isNotEmpty()): ?>
    <form method="post" action="<?php echo e(route('control.users.roles',$user->id)); ?>" data-pending-form class="control-inline-form" data-add-role="<?php echo e($user->id); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="enabled" value="1">
        <select name="role_id" aria-label="Tambah role untuk pengguna #<?php echo e($user->id); ?>" required>
            <option value="" selected disabled>Pilih role tambahan</option>
            <?php $__currentLoopData = $availableRoles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $choice): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($choice->id); ?>"><?php echo e($choice->label); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select>
        <button type="submit" class="control-button" data-pending-label="Menambahkan...">Tambah</button>
    </form>
    <?php else: ?>
    <span class="control-caption">Semua role aktif sudah terpasang.</span>
    <?php endif; ?>
</td>
