@if($nikReady)
    @foreach($users as $nikUser)
        <dialog id="user-nik-{{ $nikUser->id }}" class="control-dialog">
            <form method="post" action="{{ route('control.users.nik', $nikUser->id) }}" data-pending-form>
                @csrf
                <h2>Atur NIK · {{ $nikUser->name }}</h2>
                <label>NIK<input name="nik" type="text" value="{{ $nikUser->nik }}" maxlength="64" required autocomplete="off" spellcheck="false"></label>
                <p>Masukkan NIK asli pengguna. Angka nol di depan tetap disimpan; huruf disimpan sebagai huruf besar. Setelah disimpan, pengguna masuk dengan NIK dan kata sandi yang sama.</p>
                <div class="control-actions">
                    <button type="submit" class="control-button control-primary" data-pending-label="Menyimpan…">Simpan NIK</button>
                    <button type="button" class="control-button" data-control-close>Tutup</button>
                </div>
            </form>
        </dialog>
    @endforeach
@else
    <p class="control-caption">Pengaturan NIK tersedia setelah migrasi kolom NIK diterapkan.</p>
@endif
