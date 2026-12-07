<?php
namespace App\Support;

use Illuminate\Http\Request;

class BusyResponse
{
    public function render(Request $request,bool $session=true):\Symfony\Component\HttpFoundation\Response
    {
        $status=$session?423:503;$headers=['Retry-After'=>'2','Cache-Control'=>'no-store, private','X-Content-Type-Options'=>'nosniff','X-Frame-Options'=>'DENY','Referrer-Policy'=>'same-origin'];
        $headers[$session?'X-Faros-Session-Busy':'X-Faros-Resource-Busy']='1';
        if($request->expectsJson())return response()->json(['code'=>$session?'SESSION_BUSY':'RESOURCE_BUSY','message'=>$session?'Sesi sedang menyelesaikan permintaan lain.':'Data sedang disiapkan. Coba lagi setelah beberapa saat.','retry_after'=>2,'retry_safe'=>$request->isMethod('GET')],$status,$headers);
        // No dashboard layout/user()/CSRF/session dependency: session may not have loaded.
        return response()->view('errors.busy',['sessionBusy'=>$session,'retrySafe'=>$request->isMethod('GET')],$status,$headers);
    }
}
