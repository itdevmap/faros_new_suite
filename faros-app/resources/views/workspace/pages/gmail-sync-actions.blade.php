<form method="post" action="{{ route('gmail.sync', $mailbox->id) }}" data-pending-form>
    @csrf<input type="hidden" name="_source_revision" value="{{ $revision }}">
    <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
    <button type="submit" class="control-button control-primary" @disabled(!$mailbox->is_active)>Sinkronisasi Sekarang</button>
</form>
<form method="post" action="{{ route('gmail.schedule', $mailbox->id) }}" data-pending-form>
    @csrf<input type="hidden" name="_source_revision" value="{{ $revision }}">
    <input type="hidden" name="enabled" value="{{ $mailbox->schedule_enabled ? 0 : 1 }}">
    <button type="submit" class="control-button" @disabled(!$mailbox->is_active || (!config('gmail.sync_enabled') && !$mailbox->schedule_enabled))>{{ $mailbox->schedule_enabled ? 'Nonaktifkan Jadwal' : 'Aktifkan Jadwal' }}</button>
</form>
