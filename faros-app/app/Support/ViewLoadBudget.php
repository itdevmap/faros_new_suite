<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class ViewLoadBudget
{
    public const MILLISECONDS = 1000;

    public const MODULES = ['statements', 'bank', 'ar', 'ap', 'ar-ap-bank', 'closing', 'sap', 'master-data', 'administration', 'working-capital'];

    private const PENDING = [
        'data-dashboard-display-pending', 'data-bank-difference-pending="1"',
        'data-bank-gl-pending', 'data-bank-issue-pending', 'data-bank-summary-pending',
        'data-ar-analysis-pending', 'data-document-display="PREPARING"',
        'data-display-status="PREPARING"', 'data-display-status="REFRESHING"', 'data-display-status="WAITING_MEMORY"',
        'data-invoice-bank-deferred',
    ];

    public static function register(Request $request, string $module, string $tab): void
    {
        if (in_array($module, self::MODULES, true)) {
            $request->attributes->set('faros.view', $module.'.'.Str::slug($tab));
        }
    }

    public static function view(Request $request): ?string
    {
        if (! $request->isMethod('GET') || $request->headers->has('X-Faros-Bank-Issues')
            || $request->boolean('display_status') || $request->boolean('bank_difference_status')) {
            return null;
        }

        return match ($request->route()?->getName()) {
            'dashboard' => $request->boolean('details') ? 'dashboard.details' : 'dashboard.main',
            'management.findings' => 'dashboard.details',
            'dashboard.bank-consolidation' => 'dashboard.bank-consolidation',
            'workspace.show' => $request->attributes->get('faros.view'),
            default => null,
        };
    }

    public static function phase(Response $response): ?string
    {
        if ($response->getStatusCode() !== 200 || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return null;
        }
        $html = $response->getContent();
        if (! is_string($html)) {
            return null;
        }
        foreach (self::PENDING as $attribute) {
            if (str_contains($html, ' '.$attribute)) {
                return 'preparing';
            }
        }

        return 'ready';
    }
}
