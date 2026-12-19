@php
    $revision = request()->attributes->get('faros.context')['revision'] ?? '';
    $oauthConfigured = app(\App\Services\Gmail\GmailOAuth::class)->configured();
    $today = now('Asia/Jakarta')->toDateString();
@endphp
<details id="mailbox-settings" class="canonical-settings" @if(request()->boolean('gmail_settings')) open @endif>
    <summary>Koneksi Gmail</summary>
    <div class="ops-grid">
        <x-ui.card title="Koneksi Gmail" icon="shield">
            @if(!$oauthConfigured && $emailAdmin)
                <p class="control-caption">Konfigurasi OAuth Google diperlukan di server.</p>
            @endif
            @forelse($connections as $mailbox)
                @php
                    $canSync = in_array($mailbox->company_id, $mailbox->credit_card_account_id ? ($cardUploadIds ?? []) : $uploadIds, true);
                    $status = $mailbox->is_active ? 'Terhubung' : ($mailbox->last_error === 'GMAIL_REAUTHORIZE_REQUIRED' ? 'Perlu dihubungkan ulang' : 'Belum terhubung');
                @endphp
                <section class="ops-mailbox">
                    <h3>{{ $mailbox->mailbox_address }}</h3>
                    <span class="control-pill {{ $mailbox->is_active ? 'yes' : '' }}">{{ $status }}</span>
                    <p class="control-caption">{{ $mailbox->credit_card_account_id ? 'Kartu Kredit' : 'Rekening Koran' }} · {{ $mailbox->environment }} · Jadwal {{ $mailbox->schedule_enabled && config('gmail.sync_enabled') ? 'aktif' : 'nonaktif' }}</p>
                    <p class="control-caption">Terakhir berhasil {{ $mailbox->last_fetch_at?->timezone('Asia/Jakarta')->format('d M Y H:i') ?? '—' }} · Percobaan terjadwal/manual {{ $mailbox->last_attempt_at?->timezone('Asia/Jakarta')->format('d M Y H:i') ?? '—' }}</p>
                    @if($mailbox->last_error)
                        <p class="control-caption" role="status">{{ \App\Support\OperationMessage::forCode($mailbox->last_error) }}</p>
                    @endif
                    <div class="control-actions">
                        @if($canSync)
                            @include('workspace.pages.gmail-sync-actions', ['mailbox' => $mailbox])
                            <form method="post" action="{{ route('gmail.schedule', $mailbox->id) }}" data-pending-form>
                                <input type="hidden" name="enabled" value="{{ $mailbox->schedule_enabled ? 0 : 1 }}">
                                @include('workspace.pages.v2.source-fields')
                                <button type="submit" class="control-button" @disabled(!$mailbox->is_active) data-pending-label="Menyimpan…">{{ $mailbox->schedule_enabled ? 'Nonaktifkan' : 'Aktifkan' }} Jadwal Per Jam</button>
                            </form>
                        @endif
                        @if($emailAdmin)
                            <form method="post" action="{{ route('gmail.authorize', $mailbox->id) }}" data-pending-form>
                                @csrf<input type="hidden" name="_source_revision" value="{{ $revision }}">
                                <button type="submit" class="control-button" @disabled(!$oauthConfigured)>{{ $mailbox->is_active || $mailbox->consented_by ? 'Hubungkan Ulang' : 'Hubungkan Gmail' }}</button>
                            </form>
                            @if($mailbox->is_active)
                                <form method="post" action="{{ route('gmail.disconnect', $mailbox->id) }}" data-pending-form>
                                    @csrf<input type="hidden" name="_source_revision" value="{{ $revision }}">
                                    <button type="submit" class="control-button">Putuskan Koneksi</button>
                                </form>
                            @endif
                        @endif
                    </div>
                    @if($canSync)
                        <details class="ops-details">
                            <summary>Ambil ulang berdasarkan periode</summary>
                            <form method="post" action="{{ route('gmail.fetch', $mailbox->id) }}" data-pending-form class="control-form">
                                @csrf<input type="hidden" name="_source_revision" value="{{ $revision }}"><input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                <label>Dari<input type="date" name="period_start" required max="{{ $today }}"></label>
                                <label>Sampai<input type="date" name="period_end" required max="{{ $today }}"></label>
                                <button type="submit" class="control-button" @disabled(!$mailbox->is_active)>Ambil Lampiran</button>
                            </form>
                        </details>
                    @endif
                    @if($emailAdmin)
                        <details class="ops-details">
                            <summary>Filter Gmail</summary>
                            <form method="post" class="control-form" action="{{ route('gmail.filters', $mailbox->id) }}" data-pending-form>
                                @csrf<input type="hidden" name="_source_revision" value="{{ $revision }}"><input type="hidden" name="version" value="{{ $mailbox->version }}">
                                @include('workspace.pages.gmail-filter-fields', ['editingMailbox' => $mailbox])
                                <button type="submit" class="control-button">Simpan Filter</button>
                            </form>
                        </details>
                        @if($mailbox->is_active && $mailbox->consented_by === auth()->id())
                            <details class="ops-details">
                                <summary>Cabut izin di Google</summary>
                                <form method="post" action="{{ route('gmail.disconnect', $mailbox->id) }}" data-pending-form>
                                    @csrf<input type="hidden" name="_source_revision" value="{{ $revision }}"><input type="hidden" name="revoke" value="1">
                                    <p class="control-caption">Tersedia untuk alamat yang hanya memiliki satu koneksi FAROS.</p>
                                    <button type="submit" class="control-button">Putuskan dan Cabut Izin</button>
                                </form>
                            </details>
                        @endif
                    @endif
                </section>
            @empty
                <p class="ops-empty">Belum ada koneksi Gmail pada sumber ini.</p>
            @endforelse
        </x-ui.card>
        @if($emailAdmin)
            <x-ui.card title="Daftarkan Gmail" icon="users">
                <form method="post" action="{{ route('gmail.create') }}" data-pending-form class="control-form">
                    @csrf<input type="hidden" name="_source_revision" value="{{ $revision }}">
                    <label>Master Rekening Bank<select name="bank_account_id" required>
                        <option value="">Pilih rekening</option>
                        @foreach($accounts->where('is_active', true) as $account)
                            <option value="{{ $account->id }}">{{ $account->bank_code }} · ••••{{ $account->last_four }} · {{ $account->environment }}</option>
                        @endforeach
                    </select></label>
                    <label>Alamat Gmail<input name="mailbox_address" type="email" required maxlength="254" autocomplete="off"></label>
                    @include('workspace.pages.gmail-filter-fields', ['editingMailbox' => null])
                    <button type="submit" class="control-button control-primary" @disabled($accounts->where('is_active', true)->isEmpty())>Daftarkan Gmail</button>
                </form>
            </x-ui.card>
        @endif
    </div>
</details>
