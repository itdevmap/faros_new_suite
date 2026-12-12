<label class="ops-wide">Pengirim yang diizinkan
    <textarea name="allowed_senders" rows="2" required placeholder="Satu alamat email per baris">{{ implode("\n", $editingMailbox?->allowed_senders ?? []) }}</textarea>
</label>
<label>ID Label Gmail<input name="label_id" value="{{ $editingMailbox?->label_id }}" maxlength="128" pattern="[A-Za-z0-9_\-]+" placeholder="Opsional, misalnya INBOX"></label>
<label>Subjek mengandung<input name="subject_filter" value="{{ $editingMailbox?->subject_filter }}" maxlength="120" placeholder="Opsional"></label>
