<x-ui.card title="Nama, Deskripsi & Histori Role" icon="shield">
<form method="post" action="{{ route('control.roles.metadata',$selectedRole->id) }}" data-pending-form data-review-change class="control-form">@csrf
<input type="hidden" name="revision" value="{{ $selectedRole->revision }}"><fieldset @disabled($selectedRole->is_system||$selectedRole->users()->where('users.id',auth()->id())->exists())><legend>Code permanen: {{ $selectedRole->code }}</legend>
<label>Nama role<input name="label" value="{{ $selectedRole->label }}" maxlength="120" required data-original="{{ $selectedRole->label }}"></label>
<label>Deskripsi<textarea name="description" maxlength="1000" data-original="{{ $selectedRole->description }}">{{ $selectedRole->description }}</textarea></label>
<button type="submit" class="control-button control-primary" data-pending-label="Menyimpan…">Tinjau & Simpan Metadata</button></fieldset>
</form><p class="control-caption">Versi {{ $selectedRole->revision }}. Perubahan berlaku pada pemeriksaan server berikutnya. Role sistem/role Anda dikunci; perubahan akses diri sendiri perlu Admin independen.</p>
@if($abilities['admin.audit'])<a class="control-link" href="{{ route('workspace.show',['module'=>'administration','tab'=>'Audit Trail','action'=>'role.']) }}" data-premium-nav>Lihat histori perubahan role →</a>@endif
</x-ui.card>

@if(app()->environment(['local','testing']) && !$selectedRole->is_system)
<x-ui.card title="Pengujian dengan Satu Akun" icon="shield">
<p>Jika aktif, pengguna role ini dapat membuat, melakukan review, dan menyetujui dokumen Testing sendiri secara berurutan. Izin tindakan, akses perusahaan, scan, dan validasi bukti tetap wajib. Data Production selalu memakai pemisahan tugas.</p>
<form method="post" action="{{ route('control.roles.testing-mode',$selectedRole->id) }}" data-pending-form>@csrf
<label>Mode uji satu akun<select name="enabled"><option value="0" @selected(!$selectedRole->permissions->contains('code','testing.workflow.single_actor'))>Nonaktif (pisahkan akun)</option><option value="1" @selected($selectedRole->permissions->contains('code','testing.workflow.single_actor'))>Aktif (Testing saja)</option></select></label>
<button type="submit" class="control-button control-primary" data-pending-label="Menyimpan...">Simpan Mode Pengujian</button>
</form><p class="control-caption">Pengaturan ini dapat diubah oleh Admin role termasuk pada role penguji miliknya sendiri. Setiap perubahan dan penggunaan pengecualian dicatat di Audit Trail.</p>
</x-ui.card>
@endif
