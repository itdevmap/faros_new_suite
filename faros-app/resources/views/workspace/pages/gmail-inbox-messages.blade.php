@php
    $mailStates = ['pending' => 'Diproses', 'processed' => 'Tercatat', 'needs_review' => 'Perlu ditinjau'];
    $attachmentStates = ['pending' => 'Menunggu', 'imported' => 'Masuk intake', 'duplicate' => 'Sudah tersimpan', 'ignored' => 'Dilewati', 'needs_review' => 'Perlu ditinjau', 'unavailable' => 'Tidak tersedia'];
@endphp
<x-ui.card title="Email Gmail" icon="mail">
    <x-slot:action><a class="v3-text-button" href="#mailbox-settings" data-open-mailbox>Koneksi Gmail</a></x-slot:action>
    <div class="control-scroll"><table>
        <thead><tr><th>Diterima</th><th>Pengirim</th><th>Subjek</th><th>Lampiran</th><th>Akun Gmail</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
            @forelse($inboxMessages as $email)
                <tr>
                    <td>{{ $email->received_at->timezone('Asia/Jakarta')->format('d M Y H:i') }}</td>
                    <td>{{ $email->sender }}</td>
                    <td>{{ $email->subject ?: '—' }}</td>
                    <td>{{ $email->attachment_count }}</td>
                    <td>{{ $email->mailbox?->mailbox_address ?? '—' }}</td>
                    <td><span class="control-pill">{{ $mailStates[$email->status] ?? 'Menunggu' }}</span></td>
                    <td><button class="control-button" type="button" data-gmail-dialog="gmail-email-{{ $email->id }}">Detail</button></td>
                </tr>
            @empty
                <tr><td colspan="7" class="ops-empty">Belum ada email Gmail yang memenuhi filter pada sumber ini.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    <div class="control-pagination">{{ $inboxMessages->links() }}</div>
    @foreach($inboxMessages as $email)
        <dialog class="control-dialog" id="gmail-email-{{ $email->id }}" aria-labelledby="gmail-email-title-{{ $email->id }}">
            <h2 id="gmail-email-title-{{ $email->id }}">{{ $email->subject ?: 'Detail Email' }}</h2>
            <p class="control-caption">{{ $email->sender }} · {{ $email->received_at->timezone('Asia/Jakarta')->format('d M Y H:i') }}</p>
            <div class="control-scroll"><table>
                <thead><tr><th>Lampiran</th><th>Status</th><th>Dokumen FAROS</th></tr></thead>
                <tbody>@foreach($email->attachments as $attachment)
                    @php
                        $bank = $attachment->bankImport;
                        $card = $attachment->cardDocument;
                    @endphp
                    <tr>
                        <td>{{ strtoupper($attachment->extension ?: '—') }}</td>
                        <td>{{ $attachmentStates[$attachment->status] ?? 'Menunggu' }}
                            @if($attachment->reason)<small>{{ \App\Http\Controllers\CreditCardDocumentController::ISSUES[$attachment->reason] ?? \App\Support\OperationMessage::forCode($attachment->reason) }}</small>@endif
                        </td>
                        <td>
                            @if($bank)
                                <a class="control-link" data-premium-nav href="{{ route('workspace.show', ['module' => 'statements', 'tab' => 'Email Inbox', 'mode' => 'operational', 'import_id' => $bank->id]) }}">Rekening Koran</a>
                                <small data-gmail-document-status="{{ route('intake.status', $bank->id) }}">{{ \App\Support\OperationMessage::status($bank->status) }}</small>
                            @elseif($card)
                                <a class="control-link" data-premium-nav href="{{ route('workspace.show', ['module' => 'statements', 'tab' => config('faros.modules.statements.credit_card_tab'), 'mode' => 'operational', 'document' => $card->id]) }}">Kartu Kredit</a>
                                <small data-gmail-document-status="{{ route('card-document.status', $card->id) }}">{{ \App\Http\Controllers\CreditCardDocumentController::STATUSES[$card->status] ?? \App\Support\OperationMessage::status($card->status) }}</small>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            <form method="dialog" class="control-actions"><button class="control-button" type="submit">Tutup</button></form>
        </dialog>
    @endforeach
</x-ui.card>
