<label>Jenis dokumen SAP
    <select name="evidence_type">
        <option value="">Semua jenis</option>
        <option value="down_payment" @selected(($f['evidence_type'] ?? null) === 'down_payment')>{{ $moduleLabel }} Down Payment (DP)</option>
        <option value="credit" @selected(($f['evidence_type'] ?? null) === 'credit')>{{ $moduleLabel }} Credit Memo (CM)</option>
        <option value="payment" @selected(($f['evidence_type'] ?? null) === 'payment')>{{ $moduleLabel === 'AR' ? 'Incoming Payment (IP)' : 'Outgoing Payment (OP)' }}</option>
    </select>
</label>
