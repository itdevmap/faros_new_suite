<?php

namespace Tests\Fixtures\PaymentPosting;

interface PaymentPostingGateway
{
    /** Submit with the stable FAROS identity supplied in the request. */
    public function submit(array $request): array;

    /** Return independently verified provider evidence or null if unavailable. */
    public function lookup(array $identity): ?array;
}
