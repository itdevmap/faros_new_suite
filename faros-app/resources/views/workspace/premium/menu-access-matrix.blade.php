@php
    $menuPermissions = [
        'Rekening Koran' => ['bank.statement.view'],
        'Rekonsiliasi Bank' => ['bank.match.view'],
        'AR' => ['ar.view'],
        'AP' => ['ap.view'],
        'Working Capital' => ['working_capital.view'],
        'SAP Connection' => ['sap.view', 'sap.connection.manage'],
        'Audit Trail' => ['audit.view', 'admin.audit'],
        'Approval Keuangan' => ['bank.match.approve', 'ar.approve', 'ap.approve'],
    ];
@endphp

<x-ui.card title="Menu & Action Access Matrix" icon="layers" class="control-matrix">
    <p class="control-caption" id="menu-access-matrix-caption">Tanda ✓ menunjukkan izin pada role. Akses tiap perusahaan mengikuti Company Access.</p>
    <div class="control-scroll" role="region" aria-label="Matriks akses menu dan tindakan" tabindex="0">
        <table data-table-scroll aria-describedby="menu-access-matrix-caption">
            <thead>
                <tr>
                    <th scope="col">Menu / Tindakan</th>
                    @foreach($matrixRoles as $role)
                        <th scope="col">{{ $role->label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($menuPermissions as $label => $codes)
                    <tr>
                        <th scope="row">{{ $label }}</th>
                        @foreach($matrixRoles as $role)
                            @php($allowed = $role->permissions->contains(fn ($permission) => in_array($permission->code, $codes, true)))
                            <td>
                                <span @class(['control-check', 'yes' => $allowed, 'no' => ! $allowed]) role="img" aria-label="{{ $allowed ? 'Diizinkan' : 'Tidak diizinkan' }}">{{ $allowed ? '✓' : '—' }}</span>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-ui.card>
