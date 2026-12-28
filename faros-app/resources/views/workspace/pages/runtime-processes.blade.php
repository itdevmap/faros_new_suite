<section class="sap-process-controls" data-runtime-processes data-status-url="{{ route('runtime.processes.status') }}" aria-labelledby="runtime-process-title">
    <div class="sap-process-heading">
        <div><h2 id="runtime-process-title">Worker &amp; Scheduler</h2><p class="control-caption">Berlaku untuk seluruh perusahaan dan sumber di instalasi FAROS ini. Berhenti menunggu pekerjaan aktif selesai; antrean tetap tersimpan.</p></div>
        <button type="button" class="control-button" data-runtime-refresh>Periksa status</button>
    </div>
    <div class="control-scroll">
        <table class="sap-process-table">
            <thead><tr><th>Proses</th><th>Status</th><th>Kontrol</th></tr></thead>
            <tbody>
                @foreach($runtimeProcesses['processes'] as $kind => $process)
                    <tr data-runtime-row="{{ $kind }}">
                        <td><strong>{{ $process['name'] }}</strong><small>{{ ['intake'=>'Upload, parsing & email', 'sap'=>'Sinkronisasi & bukti SAP', 'reconciliation'=>'Matching, analisis & tampilan keuangan', 'closing'=>'Persiapan laporan & histori Closing', 'scheduler'=>'Menjalankan jadwal FAROS'][$kind] }}</small></td>
                        <td><span class="control-pill {{ $process['running'] ? 'yes' : '' }}" data-runtime-state>{{ $process['label'] }}</span></td>
                        <td><div class="sap-process-actions">
                            @foreach(['start'=>'Aktifkan', 'stop'=>'Hentikan'] as $action => $label)
                                <form method="post" action="{{ route('runtime.processes.change', ['process'=>$kind, 'action'=>$action]) }}" data-runtime-action="{{ $action }}">
                                    @csrf
                                    <button type="submit" class="control-button {{ $action==='start' ? 'control-primary' : '' }}" data-runtime-button="{{ $action }}" @disabled(!$process['can_'.$action])>{{ $label }}</button>
                                </form>
                            @endforeach
                        </div></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="control-caption" data-runtime-checked>Terakhir diperiksa: {{ $runtimeProcesses['checked_at'] }}</p>
    <p role="status" aria-live="polite" data-runtime-feedback hidden></p>
</section>
