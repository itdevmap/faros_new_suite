<div class="control-form" data-upload-period>
    <label>Periode rekening koran — mulai<input type="date" name="period_start" value="{{ old('period_start') }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
    <label>Periode rekening koran — selesai<input type="date" name="period_end" value="{{ old('period_end') }}" max="{{ now('Asia/Jakarta')->toDateString() }}" required></label>
</div>
<p class="ops-note">Pilih rentang saat mengunduh rekening koran. Periode ini ditampilkan sebagai periode upload dan dicatat di audit. Periode asli file tetap disimpan; perbedaan harus diperiksa sebelum validasi dinyatakan lengkap.</p>
