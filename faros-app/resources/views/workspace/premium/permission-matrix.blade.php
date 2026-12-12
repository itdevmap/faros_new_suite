<x-ui.card :title="$tab" icon="shield">
<form method="get" class="control-filter"><input type="hidden" name="tab" value="{{ $tab }}"><label>Cari role<input name="q" value="{{ $filters['q']??'' }}" maxlength="80" placeholder="Code atau nama role"></label><button class="control-button">Cari</button></form>
<div class="control-actions">@foreach($roles as $role)<a class="control-button" href="{{ route('workspace.show',['module'=>'administration','tab'=>$tab,'role_id'=>$role->id]) }}" data-premium-nav>{{ $role->label }}</a>@endforeach</div>{{ $roles->links() }}
@if($selectedRole)
@php
    $catalog = app(\App\Services\PermissionCatalog::class);
    $permissionGroups = $permissions->filter(fn ($permission) => $tab === 'Action Permissions' || $catalog->action($permission->code) === 'view')
        ->groupBy(fn ($permission) => $catalog->module($permission->code))->sortKeys();
@endphp
<h2>{{ $selectedRole->label }}</h2>
<p class="control-caption">Izin perusahaan juga memerlukan grant pada Company Access.</p>
<label>Cari permission<input type="search" data-permission-search placeholder="Modul, kode, atau deskripsi"></label>
<div class="control-scroll"><table>
    <thead><tr><th>Modul</th><th>Permission</th><th>Scope</th><th>Penetapan role</th></tr></thead>
    <tbody>
        @foreach($permissionGroups as $module => $group)
            @foreach($group as $permission)
                <tr data-permission-row>
                    <td>{{ $module }}</td>
                    <th scope="row">{{ $permission->code }}<small>{{ $catalog->description($permission->code) }}</small></th>
                    <td>{{ $permission->is_global ? 'Global' : (str_ends_with($permission->code, '.approve') ? 'Perusahaan · approval' : 'Perusahaan') }}</td>
                    <td>{{ $selectedRole->permissions->contains('id', $permission->id) ? 'Assigned' : 'Not Assigned' }}</td>
                </tr>
            @endforeach
        @endforeach
    </tbody>
</table></div>
<form method="post" action="{{ route('control.roles.permissions',$selectedRole->id) }}" data-pending-form data-review-change>@csrf<input type="hidden" name="revision" value="{{ $selectedRole->revision }}"><fieldset @disabled($selectedRole->is_system||$selectedRole->users()->where('users.id',auth()->id())->exists())><legend>{{ $tab==='Menu Permissions'?'Izin menu (view)':'Izin tindakan' }}</legend><div class="control-permission-grid">
@foreach($permissions as $permission)@php($isView=app(\App\Services\PermissionCatalog::class)->action($permission->code)==='view')@php($editable=$tab==='Menu Permissions'?$isView:!$isView)
@if($editable)<label data-permission-row><input type="checkbox" name="permissions[]" value="{{ $permission->code }}" @checked($selectedRole->permissions->contains('id',$permission->id)) data-original="{{ $selectedRole->permissions->contains('id',$permission->id)?'1':'0' }}">{{ $permission->code }}<small>{{ $catalog->module($permission->code) }} · {{ $catalog->description($permission->code) }}</small></label>@elseif($selectedRole->permissions->contains('id',$permission->id))<input type="hidden" name="permissions[]" value="{{ $permission->code }}">@endif
@endforeach</div><p class="control-caption">Izin dari tab lainnya dipertahankan. Export memerlukan view laporan yang sama; dependensi modul dan company scope diperiksa server. Tidak memberikan akses kepada seluruh perusahaan.</p><button type="submit" class="control-button control-primary" data-pending-label="Menyimpan…">Tinjau & Simpan Permission</button></fieldset></form>
@else<p class="control-empty">Pilih role untuk melihat dan mengubah matrix.</p>@endif
</x-ui.card>
