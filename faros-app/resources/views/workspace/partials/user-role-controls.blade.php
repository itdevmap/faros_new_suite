<td data-assigned-roles="{{ $user->id }}">
    <div class="control-role-list">
    @forelse($user->roles as $assignedRole)
    @php($lastAdmin = $assignedRole->code==='system_admin' && $user->is_active && $user->id===($protectedAdminUserId??null))
    <form method="post" action="{{ route('control.users.roles',$user->id) }}" data-pending-form class="control-inline-form control-role-assignment" data-revoke-role="{{ $assignedRole->id }}">
        @csrf
        <input type="hidden" name="role_id" value="{{ $assignedRole->id }}">
        <input type="hidden" name="enabled" value="0">
        <span class="control-pill">
            {{ $assignedRole->label }}
            @if(!$assignedRole->is_active)
            · Nonaktif
            @endif
        </span>
        <button type="submit" class="control-button" aria-label="Cabut role {{ $assignedRole->label }} dari pengguna #{{ $user->id }}" @disabled($lastAdmin) data-pending-label="Mencabut...">Cabut</button>
        @if($lastAdmin)<small class="control-caption control-role-note">Administrator aktif terakhir dilindungi.</small>@endif
    </form>
    @empty
    <span class="control-caption">Belum ada role</span>
    @endforelse
    </div>
</td>
<td>
    @php($availableRoles = $roleChoices->whereNotIn('id',$user->roles->modelKeys()))
    @if($availableRoles->isNotEmpty())
    <form method="post" action="{{ route('control.users.roles',$user->id) }}" data-pending-form class="control-inline-form control-role-add" data-add-role="{{ $user->id }}">
        @csrf
        <input type="hidden" name="enabled" value="1">
        <select name="role_id" aria-label="Tambah role untuk pengguna #{{ $user->id }}" required>
            <option value="" selected disabled>Pilih role tambahan</option>
            @foreach($availableRoles as $choice)<option value="{{ $choice->id }}">{{ $choice->label }}</option>@endforeach
        </select>
        <button type="submit" class="control-button" data-pending-label="Menambahkan...">Tambah</button>
    </form>
    @else
    <span class="control-caption">Semua role aktif sudah terpasang.</span>
    @endif
</td>
