<?php

namespace App\Services\Gmail;

use App\Models\MailboxConnection;
use Carbon\CarbonImmutable;
use Closure;
use DomainException;

class GmailHistory
{
    public function __construct(private GmailApi $api) {}

    /** @return array{history_id: string, history_floor: string} */
    public function sync(MailboxConnection $mailbox, Closure $process): array
    {
        $today = CarbonImmutable::today('Asia/Jakarta');
        if ($mailbox->history_id && $mailbox->history_floor) {
            try {
                return [
                    'history_id' => $this->changes($mailbox, $mailbox->history_id, fn ($id) => $process($id, $mailbox->history_floor, $today->toDateString())),
                    'history_floor' => $mailbox->history_floor,
                ];
            } catch (DomainException $error) {
                if ($error->getMessage() !== 'GMAIL_HISTORY_EXPIRED') {
                    throw $error;
                }
            }
        }

        $profile = $this->api->get($mailbox, 'profile');
        if (! is_string($profile['emailAddress'] ?? null) || mb_strtolower($profile['emailAddress']) !== $mailbox->mailbox_address) {
            throw new DomainException('GMAIL_MAILBOX_IDENTITY_MISMATCH');
        }
        $baseline = $this->historyId($profile['historyId'] ?? null);
        $floor = $today->subDays(config('gmail.initial_sync_days') - 1)->toDateString();
        $end = $today->toDateString();
        $this->search($mailbox, $floor, $end, $process);
        $latest = $this->changes($mailbox, $baseline, fn ($id) => $process($id, $floor, $end));

        return ['history_id' => $latest, 'history_floor' => $floor];
    }

    public function search(MailboxConnection $mailbox, string $start, string $end, Closure $process): void
    {
        $after = CarbonImmutable::parse($start, 'Asia/Jakarta')->timestamp - 1;
        $before = CarbonImmutable::parse($end, 'Asia/Jakarta')->addDay()->timestamp;
        $senders = implode(' ', array_map(fn ($sender) => 'from:'.$sender, $mailbox->allowed_senders));
        $query = ['maxResults' => 50, 'q' => "has:attachment after:$after before:$before {".$senders.'}'];
        if ($mailbox->label_id !== null) {
            $query['labelIds'] = $mailbox->label_id;
        }

        foreach ($this->pages($mailbox, 'messages', $query) as $page) {
            foreach ($this->rows($page, 'messages') as $entry) {
                $process(self::identifier($entry['id'] ?? null), $start, $end);
            }
        }
    }

    private function changes(MailboxConnection $mailbox, string $baseline, Closure $process): string
    {
        $latest = $this->historyId($baseline);
        $query = ['startHistoryId' => $baseline, 'maxResults' => 100];
        if ($mailbox->label_id !== null) {
            $query['labelId'] = $mailbox->label_id;
        }
        foreach ($this->pages($mailbox, 'history', $query) as $page) {
            foreach ($this->rows($page, 'history') as $entry) {
                foreach (['messagesAdded', 'labelsAdded'] as $event) {
                    foreach ($this->rows($entry, $event) as $change) {
                        $process(self::identifier($change['message']['id'] ?? null));
                    }
                }
            }
            $latest = $this->historyId($page['historyId'] ?? null);
            if (bccomp($latest, $baseline, 0) < 0) {
                throw new DomainException('GMAIL_HISTORY_INVALID');
            }
        }

        return $latest;
    }

    private function pages(MailboxConnection $mailbox, string $resource, array $query): iterable
    {
        $seen = [];
        do {
            $page = $this->api->get($mailbox, $resource, $query);
            yield $page;
            $next = $page['nextPageToken'] ?? null;
            if ($next === null) {
                return;
            }
            if (! is_string($next) || $next === '' || strlen($next) > 1024 || isset($seen[$next]) || count($seen) >= 20) {
                throw new DomainException('GMAIL_PAGINATION_INVALID');
            }
            $seen[$next] = true;
            $query['pageToken'] = $next;
        } while (true);
    }

    private function rows(array $payload, string $key): array
    {
        $rows = $payload[$key] ?? [];
        if (! is_array($rows) || ! array_is_list($rows) || count(array_filter($rows, 'is_array')) !== count($rows)) {
            throw new DomainException('GMAIL_RESPONSE_INVALID');
        }

        return $rows;
    }

    public static function identifier(mixed $id): string
    {
        if (! is_string($id) || ! preg_match('/^[A-Za-z0-9_-]{1,256}$/D', $id)) {
            throw new DomainException('GMAIL_IDENTIFIER_INVALID');
        }

        return $id;
    }

    private function historyId(mixed $id): string
    {
        if (! is_string($id) || ! preg_match('/^[1-9][0-9]{0,31}$/D', $id)) {
            throw new DomainException('GMAIL_HISTORY_INVALID');
        }

        return $id;
    }
}
