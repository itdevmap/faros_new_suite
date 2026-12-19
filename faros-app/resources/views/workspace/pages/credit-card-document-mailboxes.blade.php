@php($revision = request()->attributes->get('faros.context')['revision'] ?? '')
@if($mailboxes->isNotEmpty())
    <x-ui.card title="Email Inbox Kartu Kredit" icon="mail">
        @foreach($mailboxes as $mailbox)
            <details class="ops-details">
                <summary>{{ $cards->firstWhere('id', $mailbox->credit_card_account_id)?->name ?? 'Mailbox rekening koran' }} · {{ $mailbox->is_active ? 'Terhubung' : 'Belum terhubung' }}</summary>
                @if($emailAdmin)
                    <form method="post" class="control-form" action="{{ route('card-document.mailbox', $mailbox->id) }}" data-pending-form>
                        @csrf<input type="hidden" name="_source_revision" value="{{ $revision }}"><input type="hidden" name="version" value="{{ $mailbox->version }}">
                        @if($embedCards)<input type="hidden" name="inbox" value="1">@endif
                        <label>Tujuan lampiran<select name="card_id"><option value="">Rekening koran</option>@foreach($cards->where('company_id', $mailbox->company_id)->where('is_active', true) as $card)<option value="{{ $card->id }}" @selected($mailbox->credit_card_account_id === $card->id)>{{ $card->name }} ••••{{ $card->last_four }}</option>@endforeach</select></label>
                        <button class="control-button" type="submit">Simpan Tujuan</button>
                    </form>
                @endif
                @if($mailbox->credit_card_account_id && in_array($mailbox->company_id, $uploadIds, true))
                    <div class="control-actions">
                        @include('workspace.pages.gmail-sync-actions')
                    </div>
                    <form method="post" class="control-form" action="{{ route('gmail.fetch', $mailbox->id) }}" data-pending-form>
                        @csrf<input type="hidden" name="_source_revision" value="{{ $revision }}"><input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                        <label>Dari<input name="period_start" type="date" required max="{{ now()->toDateString() }}"></label>
                        <label>Sampai<input name="period_end" type="date" required max="{{ now()->toDateString() }}"></label>
                        <button class="control-button" type="submit" @disabled(!$mailbox->is_active)>Ambil Lampiran</button>
                    </form>
                @endif
            </details>
        @endforeach
    </x-ui.card>
@endif
