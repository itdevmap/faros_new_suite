<?php

namespace App\Http\Controllers;

use App\Models\MailFetchRun;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Gmail\GmailFetch;
use App\Services\Gmail\GmailOAuth;
use App\Support\OperationMessage;
use DomainException;
use Illuminate\Http\Request;

class GmailController extends Controller
{
    public function create(Request $r)
    {
        app(AccessControl::class)->authorize($r->user(), 'admin.email');
        $input = $r->only('bank_account_id', 'mailbox_address', 'allowed_senders');
        if (is_string($input['allowed_senders'] ?? null)) {
            $input['allowed_senders'] = array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $input['allowed_senders']))));
        }

        return $this->change($r, fn () => app(GmailOAuth::class)->create($r->user(), $input));
    }

    public function authorizeConnection(Request $r, string $connection)
    {
        try {
            $url = app(GmailOAuth::class)->start($r->user(), $connection, $r->session()->getId());

            return redirect()->away($url);
        } catch (DomainException $e) {
            return $this->error($r, $e);
        }
    }

    public function callback(Request $r)
    {
        try {
            $state = $r->query('state');
            $code = $r->query('code');
            if (! is_string($state) || ! is_string($code) || $r->has('error')) {
                throw new DomainException('GMAIL_CONSENT_NOT_COMPLETED');
            }
            app(GmailOAuth::class)->callback($r->user(), $state, $code, $r->session()->getId());
        } catch (DomainException $e) {
            return $this->error($r, $e);
        }

        return $this->back()->with('status', 'Gmail readonly terhubung. Jadwal tetap nonaktif sampai operator mengaktifkannya.');
    }

    public function disconnect(Request $r, string $connection)
    {
        return $this->change($r, fn () => app(GmailOAuth::class)->deactivate($r->user(), $connection));
    }

    public function fetch(Request $r, string $connection)
    {
        if (! app(AccessControl::class)->companyIds($r->user(), 'bank.statement.upload')) {
            app(AccessControl::class)->authorize($r->user(), 'bank.statement.upload');
        }

        return $this->change($r, fn () => app(GmailFetch::class)->request($r->user(), $connection, $r->only('period_start', 'period_end', 'request_key')));
    }

    public function schedule(Request $r, string $connection)
    {
        if (! app(AccessControl::class)->companyIds($r->user(), 'bank.statement.upload')) {
            app(AccessControl::class)->authorize($r->user(), 'bank.statement.upload');
        }
        $d = $r->validate(['enabled' => ['required', 'boolean']]);

        return $this->change($r, fn () => app(GmailFetch::class)->schedule($r->user(), $connection, (bool) $d['enabled']));
    }

    public function status(Request $r, string $run)
    {
        $a = app(AccessControl::class);
        $ids = $a->companyIds($r->user(), 'bank.statement.view');
        if (! $ids) {
            $a->authorize($r->user(), 'bank.statement.view');
        }$row = MailFetchRun::whereIn('company_id', $ids)->findOrFail($run);

        return response()->json(['id' => $row->id, 'status' => $row->status, 'processed_count' => $row->processed_count, 'imported_count' => $row->imported_count, 'skipped_count' => $row->skipped_count, 'error_code' => $row->error_code, 'error_message' => OperationMessage::forCode($row->error_code)]);
    }

    private function back()
    {
        return redirect()->route('workspace.show', ['module' => 'statements', 'mode' => 'operational', 'tab' => 'Email Inbox']);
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

        return $this->back()->with('control_error',OperationMessage::forCode($reason));
    }
}
