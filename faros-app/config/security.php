<?php

$global = ['admin.users', 'admin.roles', 'admin.companies', 'admin.access', 'admin.audit', 'admin.email', 'sap.connection.manage'];
$company = [
    'bank.statement.view', 'bank.statement.upload', 'bank.statement.review', 'bank.statement.approve',
    'bank.match.view', 'bank.match.create', 'bank.match.submit', 'bank.match.review', 'bank.match.approve',
    'ar.view', 'ar.reconcile', 'ar.submit', 'ar.review', 'ar.approve',
    'ap.view', 'ap.reconcile', 'ap.submit', 'ap.review', 'ap.approve',
    'working_capital.view', 'working_capital.plan', 'working_capital.approve',
    'working_capital.submit', 'working_capital.review', 'working_capital.classify', 'working_capital.override_provisional',
    'working_capital.request_funding', 'working_capital.funding.approve', 'working_capital.export',
    'sap.view', 'sap.sync.execute', 'audit.view', 'reports.view', 'reports.export',
];
$company[] = 'reports.capture';
foreach (['view', 'cash_flow.view', 'profit_loss.view', 'coa_trend.view', 'detail.view'] as $action) {
    $company[] = 'closing.'.$action;
}
$company[] = 'testing.workflow.single_actor';
foreach (['bank', 'ar', 'ap', 'working_capital', 'consolidated', 'audit_closing'] as $kind) {
    foreach (['view', 'export'] as $action) {
        $company[] = 'reports.'.$kind.'.'.$action;
    }
}
$view = ['bank.statement.view', 'bank.match.view', 'ar.view', 'ap.view', 'working_capital.view', 'sap.view', 'reports.view'];

return [
    'permissions' => array_merge(array_fill_keys($global, true), array_fill_keys($company, false)),
    'roles' => [
        'system_admin' => ['label' => 'Administrator Konfigurasi', 'permissions' => $global],
        'finance_staff' => ['label' => 'Finance Staff', 'permissions' => array_merge($view, ['bank.statement.upload', 'bank.match.create', 'bank.match.submit', 'working_capital.plan', 'working_capital.submit', 'working_capital.classify', 'working_capital.request_funding'])],
        'accounting_staff' => ['label' => 'Accounting Staff', 'permissions' => array_merge($view, ['bank.statement.review', 'bank.match.create', 'ar.reconcile', 'ar.submit', 'ap.reconcile', 'ap.submit', 'working_capital.classify', 'working_capital.submit'])],
        'finance_supervisor' => ['label' => 'Finance Supervisor', 'permissions' => array_merge($view, ['bank.statement.review', 'bank.match.review', 'ar.review', 'ap.review', 'sap.sync.execute', 'audit.view', 'working_capital.review'])],
        'accounting_supervisor' => ['label' => 'Accounting Supervisor', 'permissions' => array_merge($view, ['bank.statement.review', 'bank.match.review', 'ar.review', 'ap.review', 'audit.view', 'working_capital.review'])],
        'finance_accounting_manager' => ['label' => 'Finance & Accounting Manager', 'permissions' => array_merge($view, ['bank.statement.approve', 'bank.match.approve', 'ar.approve', 'ap.approve', 'working_capital.approve', 'working_capital.funding.approve', 'working_capital.override_provisional', 'working_capital.export', 'reports.export', 'sap.sync.execute', 'audit.view'])],
        'business_control' => ['label' => 'Business Control', 'permissions' => array_merge($view, ['reports.export', 'audit.view', 'working_capital.export', 'working_capital.override_provisional'])],
        'management' => ['label' => 'Management', 'permissions' => array_merge($view, ['working_capital.export', 'reports.export'])],
    ],
];
