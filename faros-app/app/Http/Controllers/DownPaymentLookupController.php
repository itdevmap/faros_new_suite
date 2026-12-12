<?php

namespace App\Http\Controllers;

use App\Services\Reconciliation\DownPaymentLookup;
use App\Support\OperationMessage;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DownPaymentLookupController extends Controller
{
    public function __invoke(Request $request, string $module, string $document, DownPaymentLookup $lookup): JsonResponse
    {
        abort_unless(config('v2.'.$module.'_workspace'), 404);

        try {
            $result = $lookup->find($request->user(), $module, $document);

            return response()->json($result)->header('Cache-Control', 'private, no-store');
        } catch (DomainException $error) {
            $code = $error->getMessage();
            $timeout = in_array($code, ['SAP_LOOKUP_TIMEOUT', 'SAP_CONNECTION_TIMEOUT'], true);

            return response()->json(['message' => OperationMessage::forCode($timeout ? 'SAP_LOOKUP_TIMEOUT' : $code)], $timeout ? 504 : 422)
                ->header('Cache-Control', 'private, no-store');
        }
    }
}
