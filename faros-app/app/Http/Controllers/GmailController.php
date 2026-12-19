<?php

namespace App\Http\Controllers;

use App\Models\MailboxConnection;
use App\Models\MailFetchRun;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Gmail\GmailFetch;
use App\Services\Gmail\GmailOAuth;
use App\Services\Intake\CreditCardDocuments;
use App\Support\OperationMessage;
use DomainException;
use Illuminate\Http\Request;

class GmailController extends Controller
{
    public function create(Request $r)
    {
        app(AccessControl::class)->authorize($r->user(), 'admin.email');

        return $this->change($r, fn () => app(GmailOAuth::class)->create($r->user(), $this->filterInput($r)));
    }

    public function filters(Request $r, string $connection)
    {
        return $this->change($r, fn () => app(GmailOAuth::class)->updateFilters($r->user(), $connection, $this->filterInput($r)));
    }

    private function filterInput(Request $r): array
    {
        $input = $r->only('bank_account_id', 'mailbox_address', 'allowed_senders', 'label_id', 'subject_filter', 'version');
        if (is_string($input['allowed_senders'] ?? null)) {
            $input['allowed_senders'] = array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $input['allowed_senders']))));
        }

        return $input;
    }

    public function authorizeConnection(Request $r, string $connection)
    {
        try {
            $url = app(GmailOAuth::class)->start($r->user(), $connection, $r->session()->getId());

            return redirect()->away($url)->withHeaders(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
        } catch (DomainException $e) {
            return $this->error($r, $e);
        }
    }

    public function callback(Request $r)
    {
        $headers = ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer'];
        if (! $r->user()) {
            return redirect()->route('login')->withHeaders($headers);
        }
        try {
            $state = $r->attributes->get('faros.gmail_state');
            $code = $r->attributes->get('faros.gmail_code');
            if (! is_string($state)) {
                throw new DomainException('GMAIL_STATE_INVALID');
            }
            app(GmailOAuth::class)->callback($r->user(), $state, is_string($code) ? $code : null, $r->session()->getId());
        } catch (DomainException $e) {
            return $this->error($r, $e)->withHeaders($headers);
        }

        return $this->back()->with('status', 'Gmail terhubung. Operator dapat mengaktifkan jadwal sinkronisasi.')->withHeaders($headers);
    }

    public function disconnect(Request $r, string $connection)
    {
        $data = $r->validate(['revoke' => ['sometimes', 'boolean']]);

        return $this->change($r, fn () => app(GmailOAuth::class)->deactivate($r->user(), $connection, (bool) ($data['revoke'] ?? false)));
    }

    public function fetch(Request $r, string $connection)
    {
        $this->authorizeFetch($r, $connection);

        return $this->change($r, fn () => app(GmailFetch::class)->request($r->user(), $connection, $r->only('period_start', 'period_end', 'request_key')));
    }

    public function sync(Request $r, string $connection)
    {
        $this->authorizeFetch($r, $connection);

        return $this->change($r, fn () => app(GmailFetch::class)->requestSync($r->user(), $connection, $r->only('request_key')));
    }

    public function schedule(Request $r, string $connection)
    {
        $this->authorizeFetch($r, $connection);
        $d = $r->validate(['enabled' => ['required', 'boolean']]);

        return $this->change($r, fn () => app(GmailFetch::class)->schedule($r->user(), $connection, (bool) $d['enabled']));
    }

    public function status(Request $r, string $run)
    {
        $a = app(AccessControl::class);
        $bankIds = $a->companyIds($r->user(), 'bank.statement.view');
        $cardIds = $a->companyIds($r->user(), CreditCardDocuments::VIEW);
        if (! $bankIds && ! $cardIds) {
            $a->authorize($r->user(), 'bank.statement.view');
        }
        $row = MailFetchRun::where(function ($query) use ($bankIds, $cardIds) {
            $query->where(fn ($q) => $q->where('document_type', 'bank_statement')->whereIn('company_id', $bankIds))
                ->orWhere(fn ($q) => $q->where('document_type', 'credit_card_statement')->whereIn('company_id', $cardIds));
        })->findOrFail($run);

        return response()->json(['id' => $row->id, 'status' => $row->status, 'processed_count' => $row->processed_count, 'imported_count' => $row->imported_count, 'skipped_count' => $row->skipped_count, 'error_code' => $row->error_code, 'error_message' => OperationMessage::forCode($row->error_code)])->header('Cache-Control', 'no-store');
    }

    private function authorizeFetch(Request $request, string $id): void
    {
        $connection = MailboxConnection::findOrFail($id);
        app(AccessControl::class)->authorize($request->user(), GmailFetch::uploadPermission($connection), $connection->company_id);
        $request->attributes->set('faros.card_mailbox', (bool) $connection->credit_card_account_id);
    }

    private function back()
    {
        if (request()->attributes->get('faros.card_mailbox')) {
            return redirect()->route('workspace.show', ['module' => 'statements', 'mode' => 'operational', 'tab' => config('faros.modules.statements.credit_card_tab')]);
        }

        return redirect()->route('workspace.show', ['module' => 'statements', 'mode' => 'operational', 'tab' => 'Email Inbox', 'gmail_settings' => 1]);
    }

    private function change(Request $r, callable $callback)
    {
        try {
            $callback();
        } catch (DomainException $e) {
            return $this->error($r, $e);
        }

        return $this->back()->with('status', 'Permintaan tersimpan. Periksa status server untuk hasil proses.');
    }

    private function error(Request $r, DomainException $e)
    {
        $reason = preg_match('/^GMAIL_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'GMAIL_POLICY_REJECTED';
        app(AuditTrailService::class)->append('gmail', 'operation.rejected', 'gmail_connection', actorId: $r->user()->id, after: ['reason_code' => $reason]);

        return $this->back()->with('control_error', OperationMessage::forCode($reason));
    }
}
