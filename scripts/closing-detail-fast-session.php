<?php
/** CLI-only local engineering browser session. Called with captured stdout by
 * the browser verifier; never log or publish its cookie. No grants/password edits.
 */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2 || config('database.connections.mysql.database') !== 'faros_phase01_local') { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
Illuminate\Support\Facades\Http::preventStrayRequests();
app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
foreach (App\Models\Company::where('is_active', true)->pluck('id') as $id) {
    app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'cash-flow', [$id], true);
}
$session = app('session.store'); $session->start();
$request = Illuminate\Http\Request::create('http://127.0.0.1:8871/closing');
$request->setLaravelSession($session); $app->instance('request', $request);
Illuminate\Support\Facades\Auth::guard('web')->setRequest($request)->login($actor);
$context = app(App\Services\GlobalSourceContext::class)->select($actor, 'faros:Production', null);
$session->put(App\Services\GlobalSourceContext::KEY, $context); $session->save();
$name = config('session.cookie'); $encrypter = app('encrypter');
$value = $encrypter->encrypt(Illuminate\Cookie\CookieValuePrefix::create($name, $encrypter->getKey()).$session->getId(), false);
app(App\Services\AuditTrailService::class)->append('closing', 'closing.engineering_browser_session', 'closing_evidence', actorId: $actor->id,
    after: ['status' => 'LOCAL_READ_ONLY_VERIFICATION', 'checksum' => hash('sha256', $session->getId())]);
echo json_encode(['name' => $name, 'value' => $value, 'url' => 'http://127.0.0.1:8871', 'httpOnly' => true, 'sameSite' => 'Lax']);
