<?php

namespace App\Http\Controllers;

use App\Http\BankMatchingPeriod;
use App\Models\BankAccount;
use App\Models\CreditCardAccount;
use App\Models\CreditCardStatement;
use App\Models\MailboxConnection;
use App\Models\MailFetchRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Intake\CreditCardDocuments as Documents;
use App\Services\Parsing\CreditCardParser;
use App\Support\OperationMessage;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CreditCardDocumentController extends Controller
{
    public const STATUSES = [
        'ready' => 'Menunggu parsing', 'queued' => 'Parsing dalam antrean', 'failed' => 'Parsing gagal',
        'draft' => 'Draft', 'submitted' => 'Diajukan', 'reviewed' => 'Direview',
        'changes_requested' => 'Perlu koreksi', 'approved' => 'Disetujui',
    ];

    public const ISSUES = [
        'CARD_IDENTITY_MISMATCH' => 'Bank atau empat digit kartu berbeda dari kartu terpilih.',
        'CARD_IDENTITY_AMBIGUOUS' => 'Identitas kartu ambigu. Unduh dari Gmail dan pilih kartu secara manual.',
        'CARD_CURRENCY_MISMATCH' => 'Mata uang tagihan berbeda dari master kartu.',
        'CARD_PERIOD_INVALID' => 'Periode tagihan tidak lengkap atau tidak valid.',
        'CARD_HEADER_DATES_INVALID' => 'Tanggal cetak atau jatuh tempo tidak konsisten.',
        'CARD_BALANCE_MISSING' => 'Saldo sebelumnya atau saldo tagihan belum terbaca.',
        'CARD_TRANSACTION_DATE_INVALID' => 'Ada tanggal transaksi atau posting yang tidak sesuai periode.',
        'CARD_TRANSACTION_INCOMPLETE' => 'Ada transaksi tanpa deskripsi, nominal, atau mata uang yang sesuai.',
        'CARD_TRANSACTION_DUPLICATE' => 'Ada detail transaksi identik. Periksa dokumen sumber.',
        'CARD_TRANSACTION_UNKNOWN' => 'Jenis transaksi belum diketahui.',
        'CARD_TRANSACTION_DIRECTION_INVALID' => 'Arah nominal tidak sesuai jenis transaksi.',
        'CARD_SUBTOTAL_MISMATCH' => 'Subtotal hasil baca berbeda dari rincian.',
        'CARD_BALANCE_MISMATCH' => 'Saldo sebelumnya dan rincian tidak menghasilkan total tagihan.',
        'CARD_AMOUNT_OUT_OF_RANGE' => 'Saldo atau subtotal melebihi batas sistem.',
        'CARD_FORMAT_UNSUPPORTED' => 'Susunan dokumen belum didukung. Gunakan template tabular FAROS.',
        'CARD_SENSITIVE_SOURCE' => 'Berkas mengandung informasi kartu yang harus dihapus sebelum diproses.',
        'CARD_SCAN_REJECTED' => 'Pemindaian menolak berkas ini.',
        'CARD_SOURCE_CHANGED' => 'Sumber berubah. Pilih sumber aktif atau unggah ulang.',
        'CARD_SOURCE_CARD_CONFLICT' => 'Berkas yang sama sudah tercatat pada kartu lain dalam sumber ini.',
        'CARD_MASTER_CHANGED' => 'Master kartu berubah. Periksa pilihan dan unggah ulang.',
        'CARD_VALIDATION_INCOMPLETE' => 'Selesaikan masalah validasi sebelum meneruskan dokumen.',
        'CARD_VERSION_CHANGED' => 'Dokumen sudah berubah. Muat ulang halaman.',
        'CARD_STAGE_DENIED' => 'Tindakan tidak tersedia untuk status atau peran ini.',
        'CARD_PERIOD_CONFLICT' => 'Sudah ada tagihan approved yang menumpuk pada periode ini. Dokumen perlu diperiksa sebagai revisi.',
        'CARD_EVIDENCE_INVALID' => 'Integritas bukti dokumen tidak dapat diverifikasi.',
    ];

    public static function uploadCards(User $user, string $environment, ?int $companyId = null)
    {
        $access = app(AccessControl::class);
        $ids = array_intersect($access->companyIds($user, Documents::VIEW), $access->companyIds($user, Documents::UPLOAD));

        return CreditCardAccount::with(['bank', 'company'])
            ->where('environment', $environment)->whereIn('company_id', $ids)->where('is_active', true)
            ->when($companyId, fn ($query, $id) => $query->where('company_id', $id))
            ->whereHas('bank', fn ($q) => $q->where('is_active', true))->orderBy('name')->get();
    }

    public function page(Request $request, array $definition, string $tab)
    {
        return view('workspace.pages.credit-card-documents', [
            'definition' => $definition, 'tab' => $tab, 'operational' => true, 'preview' => [], 'workspaceModule' => 'statements',
        ] + $this->pageData($request));
    }

    public function pageData(Request $request, bool $embedCards = false): array
    {
        $access = app(AccessControl::class);
        $user = $request->user();
        $ids = $access->companyIds($user, Documents::VIEW);
        abort_unless($ids, 403);
        $uploadIds = $access->companyIds($user, Documents::UPLOAD);
        $environment = MasterDataController::environment();
        $rules = [
            'q' => ['nullable', 'string', 'max:80'],
            'bank_id' => ['nullable', 'integer', 'min:1'],
            'card_id' => ['nullable', 'integer', 'min:1'],
            'period' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
            'document' => ['nullable', 'uuid'],
        ];
        $filter = $embedCards
            ? Validator::make($request->validate(['card_filters' => ['nullable', 'array']])['card_filters'] ?? [], $rules)->validate()
            : $request->validate($rules);
        $periodStart = isset($filter['period']) ? CarbonImmutable::createFromFormat('!Y-m', $filter['period']) : null;
        $period = BankMatchingPeriod::filters($request);
        $rowsPage = $embedCards ? 'card_rows_page' : 'rows_page';
        $selected = $documents = $rows = null;
        $cards = $uploadCards = $mailboxes = collect();
        $actions = [];
        $fetchRuns = collect();
        $evidenceError = false;
        $emailAdmin = $access->allows($user, 'admin.email');
        $cards = CreditCardAccount::query()->with(['bank', 'company'])->where('environment', $environment)
            ->whereIn('company_id', $ids)->orderBy('name')->get();
        $uploadCards = self::uploadCards($user, $environment);
        $query = CreditCardStatement::query()->with(['bank', 'card.company'])->where('environment', $environment)
            ->whereIn('company_id', $ids);
        $selected = isset($filter['document']) ? (clone $query)->findOrFail($filter['document']) : null;
        if ($periodStart === null && isset($period['period_start'], $period['period_end'])) {
            $from = $period['period_start'];
            $to = $period['period_end'];
            $start = CarbonImmutable::parse($from, 'Asia/Jakarta')->startOfDay()->utc();
            $end = CarbonImmutable::parse($to, 'Asia/Jakarta')->startOfDay()->addDay()->utc();
            $query->where(fn ($scope) => $scope
                ->where(fn ($statement) => $statement->where('period_start', '<=', $to)->where('period_end', '>=', $from))
                ->orWhere(fn ($files) => $files->where(fn ($undated) => $undated->whereNull('period_start')->orWhereNull('period_end'))
                    ->where('created_at', '>=', $start)->where('created_at', '<', $end)));
        }
        $documents = $query->when($filter['bank_id'] ?? null, fn ($q, $id) => $q->where('bank_id', $id))
            ->when($filter['card_id'] ?? null, fn ($q, $id) => $q->where('credit_card_account_id', $id))
            ->when($filter['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($periodStart, fn ($q, $month) => $q->whereBetween('period_end', [$month->toDateString(), $month->endOfMonth()->toDateString()]))
            ->when($filter['q'] ?? null, fn ($q, $search) => $q->where(fn ($m) => $m
                ->where('last_four', $search)->orWhere('issuer_code', 'like', '%'.$search.'%')
                ->orWhereIn('credit_card_account_id', $cards->filter(fn ($card) => mb_stripos($card->name, $search) !== false)->pluck('id'))))
            ->latest()->orderBy('id')->paginate(20, ['*'], $embedCards ? 'cards_page' : 'page');
        if ($embedCards) {
            $documents->appends($request->only(['tab', 'mode', 'company_id']) + [
                'jenis_dokumen' => 'kartu-kredit', 'card_filters' => array_diff_key($filter, ['document' => true]),
            ])->fragment('inbox-documents');
        } else {
            $documents->withQueryString();
        }
        if ($selected?->content_hash) {
            try {
                $verified = app(Documents::class)->verifiedRows($selected);
                $page = LengthAwarePaginator::resolveCurrentPage($rowsPage);
                $rows = new LengthAwarePaginator(array_slice($verified, ($page - 1) * 25, 25), count($verified), 25, $page, [
                    'path' => $request->url(), 'query' => $request->query(), 'pageName' => $rowsPage,
                ]);
                if ($embedCards) {
                    $rows->fragment('card-detail');
                }
            } catch (DomainException) {
                $evidenceError = true;
            }
        }
        if ($selected && ! $evidenceError) {
            $actions = $this->actions($request, $selected);
        }

        $fetchRuns = MailFetchRun::where('document_type', 'credit_card_statement')->where('environment', $environment)
            ->whereIn('company_id', $ids)->latest()->limit(10)->get();
        $mailboxes = MailboxConnection::whereIn('company_id', $ids)->where('environment', $environment)
            ->when(! $emailAdmin, fn ($q) => $q->whereNotNull('credit_card_account_id'))
            ->orderBy('created_at')->get();

        return compact('filter', 'cards', 'uploadCards', 'documents', 'selected', 'rows', 'actions', 'evidenceError',
            'mailboxes', 'emailAdmin', 'uploadIds', 'fetchRuns', 'embedCards');
    }

    public function upload(Request $request, Documents $documents)
    {
        $data = $request->validate([
            'card_id' => ['required', 'integer', 'min:1'],
            'document_type' => ['required', Rule::in(['credit_card_statement'])],
            'file' => ['required', 'file', 'max:10240'],
        ]);
        $card = CreditCardAccount::where('environment', MasterDataController::environment())->where('is_active', true)->findOrFail($data['card_id']);
        if ($request->routeIs('intake.document.upload')) {
            app(AccessControl::class)->authorize($request->user(), Documents::VIEW, $card->company_id);
        }
        try {
            $file = $request->file('file');
            $statement = $documents->receive($request->user(), $card, $file->getPathname(), $file->getClientOriginalName());

            $redirect = $this->redirectTo($statement->id, $request->boolean('inbox'));
            $message = 'Dokumen diterima. Status parsing tersedia pada detail.';
            if ($request->expectsJson()) {
                $created = $statement->wasRecentlyCreated;

                return response()->json(['id' => $statement->id, 'url' => $redirect->getTargetUrl(),
                    'message' => $created ? $message : 'Dokumen ini sudah diterima sebelumnya.',
                ], $created ? 201 : 200);
            }

            return $redirect->with('status', $message);
        } catch (DomainException $error) {
            app(AuditTrailService::class)->append('credit_cards', 'card.upload_rejected', 'credit_card_account',
                $card->id, $request->user()->id, $card->company_id, after: [
                    'reason_code' => $this->safeCode($error),
                ]);

            $message = $error->getMessage() === 'INTAKE_SCAN_TIMEOUT'
                ? 'Pemindaian kartu melewati batas waktu. Unggah kembali setelah scanner siap.'
                : $this->message($error);
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }
            if ($request->routeIs('intake.document.upload')) {
                return redirect()->route('workspace.show', ['module' => 'statements', 'tab' => 'Upload Manual',
                    'mode' => 'operational', 'document_type' => 'credit_card_statement',
                ])->with('control_error', $message)->withInput($request->only('card_id'));
            }

            return $this->redirectTo()->with('control_error', $message);
        }
    }

    public function transition(Request $request, string $document, string $action, Documents $documents)
    {
        $statement = CreditCardStatement::where('environment', MasterDataController::environment())->findOrFail($document);
        app(AccessControl::class)->authorize($request->user(), Documents::VIEW, $statement->company_id);
        $data = $request->validate(['version' => ['required', 'integer', 'min:1'],
            'card_correction' => ['nullable', 'array', 'max:25'], 'card_correction.*' => ['nullable', Rule::in(CreditCardParser::TYPES)]]);
        try {
            $documents->transition($request->user(), $statement, $action, (int) $data['version'], array_filter($data['card_correction'] ?? []));

            return $this->redirectTo($document, $request->boolean('inbox'))->with('status', 'Tindakan tersimpan.');
        } catch (DomainException $error) {
            app(AuditTrailService::class)->append('credit_cards', 'card.action_rejected', 'credit_card_statement',
                $statement->id, $request->user()->id, $statement->company_id, after: ['reason_code' => $this->safeCode($error)]);

            return $this->redirectTo($document, $request->boolean('inbox'))->with('control_error', $this->message($error));
        }
    }

    public function mailbox(Request $request, string $mailbox)
    {
        $access = app(AccessControl::class);
        $user = $request->user();
        $access->authorize($user, 'admin.email');
        $data = $request->validate(['card_id' => ['nullable', 'integer', 'min:1'], 'version' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($access, $user, $mailbox, $data) {
            $access->lockForMutation($user, 'admin.email');
            $connection = MailboxConnection::where('environment', MasterDataController::environment())->lockForUpdate()->findOrFail($mailbox);
            $account = BankAccount::findOrFail($connection->bank_account_id);
            $access->lockForMutation($user, Documents::VIEW, $connection->company_id);
            abort_if($connection->version !== (int) $data['version'] || DB::table('mail_fetch_runs')
                ->where('mailbox_connection_id', $connection->id)->whereIn('status', ['queued', 'running'])->exists(), 409);
            $card = ! empty($data['card_id']) ? CreditCardAccount::where('is_active', true)->where('company_id', $connection->company_id)
                ->where('environment', $connection->environment)->where('sap_data_source_id', $account->sap_data_source_id)
                ->findOrFail($data['card_id']) : null;
            $connection->update(['credit_card_account_id' => $card?->id, 'version' => $connection->version + 1, 'schedule_enabled' => false]);
            app(AuditTrailService::class)->append('gmail', 'mailbox.card_route_changed', 'mailbox_connection',
                $connection->id, $user->id, $connection->company_id, after: ['entity_ids' => $card ? [$card->id] : [], 'version' => $connection->version]);
        }, 3);

        return $this->redirectTo(inbox: $request->boolean('inbox'))->with('status', 'Tujuan lampiran diperbarui.');
    }

    public function status(Request $request, string $document)
    {
        $companies = app(AccessControl::class)->companyIds($request->user(), Documents::VIEW);
        $row = CreditCardStatement::whereIn('company_id', $companies)
            ->where('environment', MasterDataController::environment())->findOrFail($document);

        return response()->json([
            'status' => $row->status,
            'status_label' => self::STATUSES[$row->status] ?? OperationMessage::status($row->status),
            'pending' => in_array($row->status, ['ready', 'queued'], true),
        ])->header('Cache-Control', 'no-store, private');
    }

    private function actions(Request $request, CreditCardStatement $document): array
    {
        $user = $request->user();
        $maker = $document->maker_id === $user->id;
        $commands = match ($document->status) {
            'failed' => $maker ? ['parse'] : [],
            'queued' => $maker && $document->updated_at->lte(now()->subMinutes(15)) ? ['parse'] : [],
            'draft', 'changes_requested' => $maker ? ($document->issues ? ['correct'] : ['correct', 'submit']) : [],
            'submitted' => $maker ? [] : ['review', 'return'],
            'reviewed' => $maker ? [] : ($document->reviewer_id === $user->id ? ['return'] : ['approve', 'return']),
            default => [],
        };
        $access = app(AccessControl::class);

        return array_values(array_filter($commands, fn ($action) => $access->allows($user, Documents::transitionPermission($action), $document->company_id)));
    }

    private function redirectTo(?string $document = null, bool $inbox = false)
    {
        if ($inbox) {
            $url = route('workspace.show', ['module' => 'statements', 'tab' => 'Email Inbox', 'jenis_dokumen' => 'kartu-kredit']
                + ($document ? ['card_filters' => ['document' => $document]] : []));

            return redirect()->to($url.($document ? '#card-detail' : '#inbox-documents'));
        }
        return redirect()->route('workspace.show', array_filter([
            'module' => 'statements', 'tab' => config('faros.modules.statements.credit_card_tab'), 'mode' => 'operational', 'document' => $document,
        ]));
    }

    private function message(DomainException $error): string
    {
        $code = $this->safeCode($error);

        return self::ISSUES[$code] ?? OperationMessage::forCode($code);
    }

    private function safeCode(DomainException $error): string
    {
        return preg_match('/^(CARD|INTAKE|PARSER|APPROVAL)_[A-Z0-9_]+$/D', $error->getMessage())
            ? $error->getMessage() : 'CARD_OPERATION_REJECTED';
    }
}
