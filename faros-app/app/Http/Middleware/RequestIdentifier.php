<?php

namespace App\Http\Middleware;

use App\Support\ViewLoadBudget;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class RequestIdentifier
{
    private static bool $shutdownRegistered = false;
    private static ?Closure $fatalRecord = null;
    private static ?string $emergencyMemory = null;

    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) Str::uuid();
        $request->attributes->set('request_id', $id);
        $gmailCallback = $request->is('gmail/callback');
        if ($gmailCallback) {
            $request->attributes->set('faros.gmail_state', $request->query('state'));
            $request->attributes->set('faros.gmail_code', $request->query->has('error') ? null : $request->query('code'));
            $request->query->replace([]);
            $request->server->set('QUERY_STRING', '');
        }

        $timing=(object)['queries'=>0,'queryMs'=>0.0,'started'=>microtime(true),'done'=>false];
        app()->instance('faros.request.timing',$timing);
        $record=static function(string $event,int $status,?string $reason=null,array $viewTiming=[])use($request,$timing,$id){
            $context=$request->attributes->get('faros.context',[]);
            $module=$request->route('module');
            if(!in_array($module,['bank','ar','ap','sap','statements','working-capital','administration'],true))$module=$request->is('bank/*')?'bank':($request->is('sap/*')?'sap':'http');
            $cutoff=$request->input('cutoff');$cutoff=is_string($cutoff)&&preg_match('/^\d{4}-\d{2}-\d{2}$/D',$cutoff)?$cutoff:null;
            app(\App\Services\OperationalTelemetry::class)->record(['event'=>$event,'request_id'=>$id,'route'=>$request->route()?->getName()??'unrouted','method'=>$request->method(),
                'company_id'=>$context['company_id']??null,'source_id'=>$context['source_id']??null,'environment'=>$context['environment']??null,'status'=>$status,'processing_type'=>$module,'period_end'=>$cutoff,
                'query_count'=>$timing->queries,'query_ms'=>round($timing->queryMs,2),
                'slow_query_ms'=>round($timing->slowQueryMs??0,2),'slow_query_table'=>$timing->slowQueryTable??null,'slow_query_shape'=>$timing->slowQueryShape??null,'reason'=>$reason]
                + $viewTiming + ['duration_ms'=>round((microtime(true)-$timing->started)*1000,2)]);
        };
        self::$emergencyMemory=str_repeat(' ',262144);
        self::$fatalRecord=$record;
        if(!self::$shutdownRegistered){
            self::$shutdownRegistered=true;
            // Register once per process; completed requests must not be retained
            // by shutdown closures in long-running servers or test runners.
            register_shutdown_function(static function(){
                self::$emergencyMemory=null; $error=error_get_last();
                if(self::$fatalRecord&&$error&&in_array($error['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR],true)){
                    $record=self::$fatalRecord;self::$fatalRecord=null;
                    $record('request.fatal',500,str_contains($error['message'],'Maximum execution time')?'PHP_EXECUTION_TIMEOUT':'PHP_FATAL');
                }
            });
        }
        try { $response = $next($request); }
        catch(\Throwable $error){
            $databaseUnavailable=\App\Support\DatabaseUnavailableResponse::matches($error);
            $record('request.failed',$databaseUnavailable?503:(method_exists($error,'getStatusCode')?$error->getStatusCode():500),$databaseUnavailable?'DATABASE_UNAVAILABLE':'REQUEST_EXCEPTION');
            throw $error;
        }
        finally { $timing->done=true; self::$fatalRecord=null; self::$emergencyMemory=null; app()->forgetInstance('faros.request.timing'); }
        $viewTiming = [];
        if (($view = ViewLoadBudget::view($request)) !== null && ($phase = ViewLoadBudget::phase($response)) !== null) {
            $duration = (microtime(true) - $timing->started) * 1000;
            $viewTiming = [
                'view' => $view,
                'view_phase' => $phase,
                'view_over_budget' => $duration > ViewLoadBudget::MILLISECONDS,
                'duration_ms' => round($duration, 2),
            ];
            $response->headers->set('Server-Timing', 'faros;dur='.number_format($duration, 2, '.', ''), false);
            $response->headers->set('Server-Timing', 'db;dur='.number_format($timing->queryMs, 2, '.', ''), false);
            $response->headers->set('X-Faros-View-Budget-Ms', (string) ViewLoadBudget::MILLISECONDS);
        }
        $record('request.completed', $response->getStatusCode(), viewTiming: $viewTiming);
        $response->headers->set('X-Request-ID', $id);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', $gmailCallback ? 'no-referrer' : ($response->headers->get('Referrer-Policy') ?? 'same-origin'));
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
