<?php

namespace App\Services\Gmail;

use App\Models\BankAccount;
use App\Models\CreditCardAccount;
use App\Models\GmailInboxMessage;
use App\Models\MailboxConnection;
use App\Models\MailFetchRun;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Intake\CreditCardDocuments;
use App\Services\Intake\StatementIntake;
use Carbon\CarbonImmutable;
use Closure;
use DomainException;
use Illuminate\Support\Facades\DB;

class GmailMessageIntake
{
    public function __construct(private GmailApi $api) {}

    public function process(MailFetchRun $run, MailboxConnection $mailbox, User $actor, string $id, string $start, string $end, Closure $authorize): int
    {
        try {
            $message = $this->api->get($mailbox, 'messages/'.$id, ['format' => 'full']);
        } catch (DomainException $error) {
            if ($error->getMessage() === 'GMAIL_MESSAGE_GONE') {
                $authorize();
                $missing = GmailInboxMessage::where('mailbox_connection_id', $mailbox->id)
                    ->where('message_id', $id)->where('status', 'pending')->first();
                if ($missing) {
                    $missing->attachments()->where('status', 'pending')->update([
                        'status' => 'unavailable', 'reason' => 'GMAIL_MESSAGE_GONE',
                    ]);
                    $missing->update(['status' => 'needs_review']);
                }

                return 1;
            }
            throw $error;
        }
        if (($message['id'] ?? null) !== $id) {
            throw new DomainException('GMAIL_MESSAGE_ID_MISMATCH');
        }
        $internalDate = $message['internalDate'] ?? null;
        $after = CarbonImmutable::parse($start, 'Asia/Jakarta')->timestamp;
        $before = CarbonImmutable::parse($end, 'Asia/Jakarta')->addDay()->timestamp;
        $headers = $this->headers($message['payload']['headers'] ?? []);
        $sender = $this->trustedSender($mailbox, $headers);
        $subject = $this->subject($headers['subject'][0] ?? '');

        if (! $sender || ! is_string($internalDate) || ! preg_match('/^[0-9]{1,14}$/D', $internalDate)
            || bccomp($internalDate, $after.'000', 0) < 0 || bccomp($internalDate, $before.'000', 0) >= 0
            || ($mailbox->label_id !== null && ! in_array($mailbox->label_id, (array) ($message['labelIds'] ?? []), true))
            || ($mailbox->subject_filter !== null && mb_stripos($subject, $mailbox->subject_filter) === false)) {
            return 1;
        }

        $parts = [];
        $visited = 0;
        $this->attachments($message['payload'] ?? [], $parts, $visited);
        if (! $parts) {
            return 1;
        }

        $authorize();
        $anchor = BankAccount::findOrFail($mailbox->bank_account_id);
        $inbox = GmailInboxMessage::firstOrCreate(['mailbox_connection_id' => $mailbox->id, 'message_id' => $id], [
            'company_id' => $run->company_id,
            'environment' => $run->environment,
            'sap_data_source_id' => $anchor->sap_data_source_id,
            'document_type' => $run->document_type,
            'thread_id' => isset($message['threadId']) ? GmailHistory::identifier($message['threadId']) : null,
            'sender' => $sender,
            'subject' => $subject,
            'received_at' => CarbonImmutable::createFromTimestampUTC(bcdiv($internalDate, '1000', 0)),
            'attachment_count' => count($parts),
            'status' => 'pending',
        ]);
        if ($inbox->company_id !== $run->company_id || $inbox->environment !== $run->environment
            || $inbox->sap_data_source_id !== $anchor->sap_data_source_id || $inbox->document_type !== $run->document_type) {
            return 1;
        }
        $skipped = 0;
        foreach ($parts as $part) {
            $skipped += (int) ! $this->recordPart($run, $mailbox, $actor, $inbox, $part, $authorize);
        }
        $inbox->update(['status' => $inbox->attachments()->whereIn('status', ['needs_review', 'unavailable'])->exists() ? 'needs_review' : 'processed']);

        return $skipped;
    }

    private function recordPart(MailFetchRun $run, MailboxConnection $mailbox, User $actor, GmailInboxMessage $inbox, array $part, Closure $authorize): bool
    {
        $body = $part['body'] ?? [];
        $external = isset($body['attachmentId']);
        $partId = $part['partId'] ?? '0';
        if (! $external && (! is_string($partId) || ! preg_match('/^[A-Za-z0-9_.-]{1,256}$/D', $partId))) {
            throw new DomainException('GMAIL_IDENTIFIER_INVALID');
        }
        $attachment = $external ? GmailHistory::identifier($body['attachmentId']) : 'inline_'.$partId;
        if ($inbox->attachments()->where('attachment_id', $attachment)->where('status', '!=', 'pending')->exists()) {
            return false;
        }

        $filename = basename(str_replace('\\', '/', $part['filename']));
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $row = $inbox->attachments()->firstOrCreate(['attachment_id' => $attachment], [
            'extension' => preg_match('/^[a-z0-9]{1,12}$/D', $extension) ? $extension : null,
            'status' => 'pending',
            'classification' => 'UNKNOWN',
        ]);
        if (! in_array($extension, ['pdf', 'csv', 'xlsx'], true)) {
            $row->update(['classification' => 'UNSUPPORTED', 'status' => 'ignored', 'reason' => 'GMAIL_ATTACHMENT_UNSUPPORTED']);

            return false;
        }

        try {
            $this->validateSize($body);
            $response = $external ? $this->api->get($mailbox, 'messages/'.$inbox->message_id.'/attachments/'.$attachment) : $body;
            $bytes = $this->decode($response);
            $authorize();
            $document = $this->submit($run, $mailbox, $actor, $inbox, $attachment, $filename, $extension, $bytes);
            $result = [
                'classification' => $mailbox->credit_card_account_id ? 'CREDIT_CARD_STATEMENT' : 'BANK_STATEMENT',
                'status' => $document->wasRecentlyCreated ? 'imported' : 'duplicate',
                'checksum' => hash('sha256', $bytes),
                $mailbox->credit_card_account_id ? 'credit_card_statement_id' : 'statement_import_id' => $document->id,
            ];
            DB::transaction(function () use ($run, $row, $result, $document) {
                $row->update($result);
                if ($document->wasRecentlyCreated) {
                    MailFetchRun::whereKey($run->id)->where('status', 'running')
                        ->where('started_at', $run->started_at)->increment('imported_count');
                }
            });

            return $document->wasRecentlyCreated;
        } catch (DomainException $error) {
            $reason = $error->getMessage();
            if (! $this->reviewable($reason)) {
                throw $error;
            }
            $row->update(['status' => $reason === 'GMAIL_MESSAGE_GONE' ? 'unavailable' : 'needs_review', 'reason' => $reason]);
            app(AuditTrailService::class)->append('gmail', $mailbox->credit_card_account_id ? 'card.attachment_needs_review' : 'attachment.needs_review', 'mail_fetch_run', $run->id, $actor->id, $run->company_id, after: ['reason_code' => $reason]);

            return false;
        }
    }

    private function submit(MailFetchRun $run, MailboxConnection $mailbox, User $actor, GmailInboxMessage $inbox, string $attachment, string $filename, string $extension, #[\SensitiveParameter] string $bytes)
    {
        $types = match ($extension) {
            'pdf' => ['application/pdf'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            'csv' => ['text/plain', 'text/csv', 'text/tab-separated-values', 'application/csv'],
        };
        if (! in_array((new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes), $types, true)) {
            throw new DomainException('GMAIL_ATTACHMENT_INVALID');
        }
        // An explicit mailbox route grants one intake target. Hints can stop a conflicting route, never select another account.
        if (! $mailbox->credit_card_account_id && (
            ($extension === 'csv' && preg_match('/(?:^|\r?\n)\s*card_last_four\s*[,;\t]/i', substr($bytes, 0, 8192)))
            || preg_match('/\b(?:kartu kredit|credit card|credit[_ -]card)\b/i', $filename.' '.$inbox->subject)
        )) {
            throw new DomainException('GMAIL_DOCUMENT_ROUTE_REVIEW');
        }

        $directory = storage_path('app/private/intake-temp');
        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new DomainException('GMAIL_STORAGE_UNAVAILABLE');
        }
        $path = tempnam($directory, 'gmail-');
        if ($path === false) {
            throw new DomainException('GMAIL_STORAGE_UNAVAILABLE');
        }

        try {
            if (file_put_contents($path, $bytes) !== strlen($bytes)) {
                throw new DomainException('GMAIL_STORAGE_UNAVAILABLE');
            }
            if (! $mailbox->credit_card_account_id) {
                return app(StatementIntake::class)->upload($actor, $mailbox->bank_account_id, $path, $filename, $mailbox, $inbox->message_id, $attachment, $run->anchor_version);
            }

            $anchor = BankAccount::findOrFail($mailbox->bank_account_id);
            $card = CreditCardAccount::where('company_id', $mailbox->company_id)->where('environment', $mailbox->environment)
                ->where('sap_data_source_id', $anchor->sap_data_source_id)->where('is_active', true)->find($mailbox->credit_card_account_id);
            if (! $card) {
                throw new DomainException('GMAIL_CONNECTION_CHANGED');
            }

            return app(CreditCardDocuments::class)->receive($actor, $card, $path, $filename, $mailbox, $inbox->message_id, $attachment, $run->anchor_version);
        } finally {
            unlink($path);
        }
    }

    private function reviewable(string $reason): bool
    {
        return in_array($reason, [
            'GMAIL_ATTACHMENT_INVALID', 'GMAIL_MESSAGE_GONE', 'GMAIL_DOCUMENT_ROUTE_REVIEW',
            'INTAKE_TYPE_OR_SIZE', 'INTAKE_CSV_INVALID', 'INTAKE_PDF_UNSAFE_OR_INVALID', 'INTAKE_XLSX_INVALID', 'INTAKE_XLSX_UNSAFE',
            'CARD_SCAN_REJECTED', 'CARD_IDENTITY_MISMATCH', 'CARD_IDENTITY_AMBIGUOUS', 'CARD_SOURCE_CARD_CONFLICT', 'CARD_SENSITIVE_SOURCE',
        ], true) || preg_match('/^(CARD_(FORMAT|CSV|PDF|XLSX|EVIDENCE|HEADER|ROW|PARSE|TABLE|LINE|TRANSACTION|PERIOD|CURRENCY|DATE|AMOUNT|CHECKSUM|CAPACITY)|PARSER)_[A-Z0-9_]+$/D', $reason);
    }

    private function validateSize(array $body): void
    {
        if (isset($body['size']) && (! is_int($body['size']) || $body['size'] < 1 || $body['size'] > config('intake.max_bytes'))) {
            throw new DomainException('GMAIL_ATTACHMENT_INVALID');
        }
    }

    private function decode(#[\SensitiveParameter] array $body): string
    {
        $this->validateSize($body);
        $data = $body['data'] ?? null;
        if (! is_string($data) || strlen($data) > ceil(config('intake.max_bytes') * 4 / 3) + 4 || ! preg_match('/^[A-Za-z0-9_-]+={0,2}$/D', $data)) {
            throw new DomainException('GMAIL_ATTACHMENT_INVALID');
        }
        $bytes = base64_decode(strtr($data, '-_', '+/'), true);
        if ($bytes === false || strlen($bytes) > config('intake.max_bytes') || (isset($body['size']) && strlen($bytes) !== $body['size'])) {
            throw new DomainException('GMAIL_ATTACHMENT_INVALID');
        }

        return $bytes;
    }

    private function headers(#[\SensitiveParameter] array $items): array
    {
        $headers = [];
        foreach ($items as $item) {
            if (is_string($item['name'] ?? null) && is_string($item['value'] ?? null)) {
                $headers[strtolower($item['name'])][] = $item['value'];
            }
        }

        return $headers;
    }

    private function trustedSender(MailboxConnection $mailbox, #[\SensitiveParameter] array $headers): ?string
    {
        $from = $headers['from'] ?? [];
        $auth = $headers['authentication-results'][0] ?? '';
        if (count($from) !== 1 || ! preg_match('/^mx\.google\.com\s*;/i', trim($auth)) || ! preg_match('/\bdkim=pass\b/i', $auth) || ! preg_match('/\bdmarc=pass\b/i', $auth)) {
            return null;
        }

        $address = trim($from[0]);
        if (preg_match('/<([^<>]+)>$/D', $address, $matches)) {
            $address = $matches[1];
        }
        $address = mb_strtolower($address);

        return filter_var($address, FILTER_VALIDATE_EMAIL) && in_array($address, $mailbox->allowed_senders, true) ? $address : null;
    }

    private function subject(#[\SensitiveParameter] string $subject): string
    {
        return mb_substr(trim(preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', mb_scrub($subject, 'UTF-8')) ?? ''), 0, 512);
    }

    private function attachments(#[\SensitiveParameter] array $part, array &$out, int &$visited, int $depth = 0): void
    {
        if ($depth > 10 || ++$visited > 500) {
            throw new DomainException('GMAIL_MIME_LIMIT');
        }
        if (! empty($part['filename'])) {
            if (! is_string($part['filename']) || strlen($part['filename']) > 255 || str_contains($part['filename'], "\0")) {
                throw new DomainException('GMAIL_ATTACHMENT_INVALID');
            }
            $out[] = $part;
        }
        if (count($out) > config('gmail.max_attachments')) {
            throw new DomainException('GMAIL_ATTACHMENT_LIMIT');
        }
        foreach ($part['parts'] ?? [] as $child) {
            $this->attachments($child, $out, $visited, $depth + 1);
        }
    }
}
