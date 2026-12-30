<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\SapDataSource;
use App\Services\AccessControl;
use App\Services\Reconciliation\IncomingPaymentSubmission;
use App\Services\Reconciliation\PaymentApiDraft;
use App\Services\Reconciliation\PaymentApiHistory;
use App\Services\Reconciliation\PaymentFindings;
use App\Services\Reconciliation\PaymentMiddlewareApi;
use App\Services\Reconciliation\PaymentSubmissionScope;
use App\Services\Reconciliation\ZPaymentWorkflow;
use App\Services\UserNik;
use App\Support\BusinessDate;
use App\Support\OperationMessage;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;

final class ZPaymentProposalController
{
    public function index(Request $request, PaymentFindings $findings): Response
    {
        $filters = $this->filters($request);
        $account = $this->account($filters['account_id']);

        return $this->page($request, $account, $findings->source($account), $filters);
    }

    public function workspace(Request $request): Response
    {
        $rights = app(AccessControl::class)->companyScopes($request->user(), ['bank.match.view', 'ar.view', 'ap.view']);
        $companies = array_intersect($rights['bank.match.view'], array_merge($rights['ar.view'], $rights['ap.view']));
        abort_unless($companies, 403);

        $filters = $request->validate($this->periodRules() + [
            'account_id' => ['nullable', 'integer', 'min:1'],
            'company_id' => ['nullable', 'integer', 'min:1'],
            'source_id' => ['nullable', 'integer', 'min:1'],
        ]);
        if (isset($filters['company_id'])) {
            abort_unless(in_array((int) $filters['company_id'], $companies, true), 403);
            $companies = [(int) $filters['company_id']];
        }
        $reader = app(PaymentFindings::class);
        $accounts = $reader->accounts($companies, $filters['source_id'] ?? null, $filters['period_start'], $filters['period_end']);
        $options = ['tab' => 'IP/OP Otomatis', 'workspaceModule' => 'ar-ap-bank', 'accounts' => $accounts,
            'filters' => $filters, 'operational' => true, 'preview' => [], 'account' => null];

        $account = isset($filters['account_id']) ? $accounts->find($filters['account_id']) : $accounts->first();
        abort_if(isset($filters['account_id']) && ! $account, 404);
        if ($account) {
            $filters['account_id'] = $account->id;
            $source = $reader->source($account);

            return $this->page($request, $account, $source, $filters, $options);
        }

        return response()->view('workspace.pages.z-payment-proposals', $options)->header('Cache-Control', 'private, no-store');
    }

    private function page(Request $request, BankAccount $account, SapDataSource $source, array $filters, array $options = []): Response
    {
        $pages = $request->validate(['candidate_page' => ['nullable', 'integer', 'min:1', 'max:2500'],
            'posted_page' => ['nullable', 'integer', 'min:1', 'max:2500']]);
        $actor = $request->user();
        $workflow = app(ZPaymentWorkflow::class);
        $workflowAvailable = $workflow->available();
        $apiAllowed = app(PaymentSubmissionScope::class)->allowsCompanyDb($source->company_db);
        $proposals = null;
        $message = null;
        $findings = null;
        $historyVerified = false;
        try {
            if ($workflowAvailable) {
                $proposals = $workflow->proposals($actor, $account)->latest()->paginate(15)->withQueryString()
                    ->appends(['account_id' => $account->id]);
                foreach ($proposals as $proposal) {
                    $workflow->verify($proposal);
                }
                $historyVerified = true;
            }
        } catch (DomainException $error) {
            $message = $this->message($error);
        }
        try {
            $findings = app(PaymentFindings::class)->overview($actor, $account, $filters['period_start'], $filters['period_end']);
        } catch (DomainException $error) {
            $message ??= $this->message($error);
        }
        $candidates = $findings['candidates'] ?? [];
        $query = ['account_id' => $account->id] + $request->query();
        $candidatePage = min((int) ($pages['candidate_page'] ?? 1), max(1, (int) ceil(count($candidates) / 15)));
        $candidates = new LengthAwarePaginator(array_slice($candidates, ($candidatePage - 1) * 15, 15, true),
            count($candidates), 15, $candidatePage, ['pageName' => 'candidate_page', 'path' => $request->url(), 'query' => $query]);

        $posted = null;
        $postedError = null;
        $apiHistory = app(PaymentApiHistory::class);
        $apiHistoryAvailable = $apiHistory->available();
        if ($apiHistoryAvailable) {
            try {
                $posted = $apiHistory->read($actor, $account, $filters['period_start'], $filters['period_end'])
                    ->appends($query)->fragment('riwayat-ip-op-sap');
            } catch (DomainException $error) {
                $postedError = $this->message($error);
            }
        }

        return response()->view('workspace.pages.z-payment-proposals', [
            'account' => $account, 'filters' => $filters, 'candidates' => $candidates,
            'matchedMutations' => $findings['matched_mutations'] ?? null,
            'paymentOriginMutations' => $findings['payment_origin_mutations'] ?? null,
            'balanceMismatchInvoices' => $findings['balance_mismatch_invoices'] ?? 0,
            'postedPayments' => $posted, 'postedError' => $postedError, 'apiHistoryAvailable' => $apiHistoryAvailable,
            'proposals' => $proposals, 'message' => $message, 'historyVerified' => $historyVerified,
            'workflowAvailable' => $workflowAvailable, 'apiAllowed' => $apiAllowed, 'operational' => true,
            'incomingAvailable' => $apiAllowed && $apiHistoryAvailable && filled(config('z_payments.api_urls.ip')) && filled(config('z_payments.api_urls.cash_flow')),
            'source' => $source,
            'preview' => ['company' => $source->company_db, 'as_of' => $filters['period_end']],
        ] + $options + ['workspaceModule' => 'bank'])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, ZPaymentWorkflow $workflow): RedirectResponse
    {
        $filters = $this->filters($request);
        $selection = $request->validate(['invoice' => ['required', 'string', 'regex:/^(ar|ap):[0-9]{1,20}$/D']]);
        $return = $this->returnTo($request, $filters);
        $account = $this->account($filters['account_id']);
        abort_unless($workflow->available(), 503, 'Penyimpanan usulan belum siap.');
        try {
            $workflow->create($request->user(), $account, $filters['period_start'], $filters['period_end'], $selection['invoice']);
        } catch (DomainException $error) {
            return $return->with('control_error', $this->message($error));
        }

        return $return->with('status', 'Usulan tersedia pada daftar review dan approval.');
    }

    public function transition(Request $request, string $proposal, string $action, ZPaymentWorkflow $workflow): RedirectResponse
    {
        $filters = $this->filters($request);
        $revision = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $return = $this->returnTo($request, $filters);
        $account = $this->account($filters['account_id']);
        abort_unless($workflow->available(), 503, 'Penyimpanan usulan belum siap.');
        try {
            $workflow->transition($request->user(), $account, $proposal, (int) $revision['version'], $action);
        } catch (DomainException $error) {
            return $return->with('control_error', $this->message($error));
        }

        return $return->with('status', match ($action) {
            'review' => 'Review dicatat di FAROS.',
            'approve' => 'Usulan disetujui di FAROS.',
            'cancel' => 'Draft dibatalkan dan klaim alokasi dilepas.',
        });
    }

    public function prepareIncoming(Request $request, string $proposal, ZPaymentWorkflow $workflow, PaymentMiddlewareApi $api): JsonResponse|Response
    {
        $input = $request->validate(['account_id' => ['required', 'integer', 'min:1']]);
        $account = $this->account($input['account_id']);
        $sender = $request->user();
        app(AccessControl::class)->authorize($sender, 'ar.approve', $account->company_id);
        abort_unless($workflow->available(), 503, 'Penyimpanan usulan belum siap.');
        $approved = $workflow->proposals($sender, $account)->where('module', 'ar')->where('status', 'approved')->findOrFail($proposal);
        abort_unless(app(PaymentSubmissionScope::class)->allowsCompanyDb($approved->company_db), 403);
        $workflow->verify($approved);
        try {
            $options = $api->cashFlows($approved->company_db);
        } catch (DomainException $error) {
            if ($request->expectsJson()) {
                return response()->json(['code' => 'PAYMENT_CASH_FLOW_UNAVAILABLE', 'message' => $error->getMessage()], 502)
                    ->header('Cache-Control', 'private, no-store');
            }

            $options = [];
            $message = $error->getMessage();
        }

        if ($request->expectsJson()) {
            $options = collect($options)->map(fn ($name, $id) => ['CFWId' => (string) $id, 'CFWName' => $name])->values();

            return response()->json(['companydb' => $approved->company_db, 'data' => $options])->header('Cache-Control', 'private, no-store');
        }

        return response()->view('workspace.pages.z-payment-incoming', ['proposal' => $approved, 'account' => $account,
            'options' => $options, 'message' => $message ?? null, 'workspaceModule' => 'ar-ap-bank', 'operational' => true,
            'ready' => app(UserNik::class)->forAccount($sender) !== null && app(PaymentApiHistory::class)->available()
                && filled(config('z_payments.api_urls.ip'))])->header('Cache-Control', 'private, no-store');
    }

    public function submit(Request $request, string $proposal, ZPaymentWorkflow $workflow, PaymentSubmissionScope $scope, ?string $paymentType = null): JsonResponse|RedirectResponse
    {
        $input = $request->validate(['account_id' => ['required', 'integer', 'min:1']]);
        $account = $this->account($input['account_id']);
        $sender = $request->user();
        app(AccessControl::class)->authorize($sender, 'bank.match.view', $account->company_id);
        $source = app(PaymentFindings::class)->source($account);
        if (! $scope->allowsCompanyDb($source->company_db)) {
            return response()->json(['code' => 'PAYMENT_API_SOURCE_BLOCKED',
                'message' => 'Pengiriman hanya diizinkan untuk CompanyDB SAP dummy Z yang sudah didaftarkan.'], 403);
        }

        abort_unless($workflow->available(), 503, 'Penyimpanan usulan belum siap.');
        $approved = $workflow->proposals($sender, $account)->findOrFail($proposal);
        app(AccessControl::class)->authorize($sender, $approved->module.'.approve', $account->company_id);
        $workflow->verify($approved);
        if ($approved->status !== 'approved') {
            return response()->json(['code' => 'PAYMENT_APPROVAL_REQUIRED', 'message' => 'Usulan belum disetujui di FAROS.'], 409);
        }

        $type = match ($approved->module) {
            'ar' => 'ip',
            'ap' => 'op',
        };
        if ($paymentType !== null && $paymentType !== $type) {
            return response()->json(['code' => 'PAYMENT_TYPE_MISMATCH', 'message' => 'Jenis pembayaran pada rute berbeda dari usulan.'], 409);
        }
        if (blank(config('z_payments.api_urls.'.$type))) {
            return response()->json(['code' => 'PAYMENT_API_UNCONFIGURED', 'message' => 'URL API pembayaran belum diisi.'], 503);
        }
        if (app(UserNik::class)->forAccount($sender) === null) {
            return response()->json(['code' => 'PAYMENT_SENDER_NIK_REQUIRED',
                'message' => 'NIK akun pengirim belum terdaftar. Hubungi administrator FAROS.'], 409);
        }

        if ($type === 'op') {
            return response()->json(['code' => 'PAYMENT_API_ADAPTER_UNAVAILABLE', 'message' => 'Konektor pengiriman API OP belum tersedia.'], 503);
        }
        if (blank(config('z_payments.api_urls.cash_flow'))) {
            return response()->json(['code' => 'PAYMENT_CASH_FLOW_UNCONFIGURED', 'message' => 'URL API Cash Flow belum diisi.'], 503);
        }
        abort_unless(app(PaymentApiHistory::class)->available(), 503, 'Penyimpanan konfirmasi pembayaran belum siap.');
        $selection = $request->validate(['cash_flow_id' => ['nullable', 'integer', 'between:1,999999999']]);
        $return = $request->expectsJson() ? null : redirect()->route('bank.z-payments.index',
            ['account_id' => $account->id, 'period_start' => $approved->period_start, 'period_end' => $approved->cutoff], 303);
        try {
            $receipt = app(IncomingPaymentSubmission::class)->submit($sender, $account, $approved,
                isset($selection['cash_flow_id']) ? (int) $selection['cash_flow_id'] : null);
        } catch (DomainException $error) {
            $unknown = $error->getMessage() === 'PAYMENT_SUBMISSION_UNCONFIRMED';
            $message = $unknown ? 'Hasil pengiriman belum terkonfirmasi. Periksa pembayaran di SAP sebelum tindakan lanjutan.' : $this->message($error);

            return $return ? $return->with('control_error', $message) : response()->json([
                'code' => $unknown ? 'PAYMENT_SUBMISSION_UNCONFIRMED' : 'PAYMENT_SUBMISSION_BLOCKED', 'message' => $message,
            ], $unknown ? 409 : 422);
        }

        return $return ? $return->with('status', 'Pembayaran IP terkonfirmasi SAP. DocNum '.$receipt->sap_doc_number.'.')
            : response()->json(['code' => 'PAYMENT_API_CONFIRMED', 'docentry' => $receipt->sap_doc_entry,
                'docnum' => $receipt->sap_doc_number, 'request_id' => $receipt->request_id])->header('Cache-Control', 'private, no-store');
    }

    public function payloadDraft(Request $request, string $proposal, ZPaymentWorkflow $workflow, PaymentApiDraft $draft): JsonResponse
    {
        $input = $request->validate(['account_id' => ['required', 'integer', 'min:1']]);
        $account = $this->account($input['account_id']);
        abort_unless($workflow->available(), 503, 'Penyimpanan usulan belum siap.');
        $approved = $workflow->proposals($request->user(), $account)->where('status', 'approved')->findOrFail($proposal);
        app(AccessControl::class)->authorize($request->user(), $approved->module.'.approve', $account->company_id);
        try {
            $workflow->verify($approved);

            return response()->json($draft->preview($approved, $account, $request->user()), options: JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                ->header('Cache-Control', 'private, no-store');
        } catch (DomainException $error) {
            return response()->json(['code' => 'PAYMENT_PAYLOAD_EVIDENCE_UNAVAILABLE', 'message' => $this->message($error)], 409)
                ->header('Cache-Control', 'private, no-store');
        }
    }

    private function filters(Request $request): array
    {
        return $request->validate(['account_id' => ['required', 'integer', 'min:1']] + $this->periodRules());
    }

    private function account(int $id): BankAccount
    {
        return BankAccount::where('environment', config('faros.data_partition'))->where('is_active', true)->findOrFail($id);
    }

    private function periodRules(): array
    {
        return [
            'period_start' => ['required', 'date_format:Y-m-d', BusinessDate::notAfterToday()],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start', BusinessDate::notAfterToday()],
        ];
    }

    private function returnTo(Request $request, array $filters): RedirectResponse
    {
        $context = $request->validate(['return_to_workspace' => ['sometimes', 'boolean'],
            'company_id' => ['nullable', 'integer', 'min:1'], 'source_id' => ['nullable', 'integer', 'min:1']]);

        return $request->boolean('return_to_workspace')
            ? redirect()->route('workspace.show', ['module' => 'ar-ap-bank', 'tab' => 'IP/OP Otomatis'] + $filters + Arr::only($context, ['company_id', 'source_id']))
            : redirect()->route('bank.z-payments.index', $filters);
    }

    private function message(DomainException $error): string
    {
        return preg_match('/^[A-Z0-9_]+$/D', $error->getMessage())
            ? OperationMessage::forCode($error->getMessage())
            : $error->getMessage();
    }
}
