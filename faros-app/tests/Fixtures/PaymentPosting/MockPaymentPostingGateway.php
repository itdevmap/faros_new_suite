<?php

namespace Tests\Fixtures\PaymentPosting;

/** Deterministic in-memory provider for isolated QA, with no HTTP transport. */
class MockPaymentPostingGateway implements PaymentPostingGateway
{
    private array $payments = [];

    public function __construct(private string $scenario = 'success') {}

    public function submit(array $request): array
    {
        $id = $request['tx_id'];
        if ($this->scenario === 'rejected') {
            return ['status' => 'REJECTED'];
        }
        if ($this->scenario === 'timeout_before_commit') {
            return ['status' => 'UNKNOWN'];
        }
        $token = strtoupper(str_replace('-', '', $id));
        $this->payments[$id] ??= ['identity' => $request, 'doc_entry' => 'MOCK-'.substr($token, 0, 24),
            'doc_num' => 'M'.substr($token, 0, 20), 'canceled' => false];

        return ['status' => $this->scenario === 'timeout_after_commit' ? 'UNKNOWN' : 'ACCEPTED'];
    }

    public function lookup(array $identity): ?array
    {
        $response = $this->payments[$identity['tx_id']] ?? null;
        if ($response && $this->scenario === 'verification_mismatch') {
            $response['identity']['payload_hash'] = str_repeat('0', 64);
        }

        return $response;
    }
}
