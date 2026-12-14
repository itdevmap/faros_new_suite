<?php
namespace App\Http\Controllers;

use App\Services\{AccessControl};
use App\Services\Intake\IntakeWorkerControl;
use DomainException;
use Illuminate\Http\Request;

class IntakeWorkerController extends Controller
{
    public function status(Request $request)
    {
        $access=app(AccessControl::class);
        if(!$access->allows($request->user(),'admin.companies')&&!$access->companyIds($request->user(),'bank.statement.view'))$access->authorize($request->user(),'admin.companies');
        return response()->json(app(IntakeWorkerControl::class)->status())->header('Cache-Control','private, no-store');
    }

    public function start(Request $request)
    {
        app(AccessControl::class)->authorize($request->user(),'admin.companies');
        $request->validate(['command'=>'prohibited','queue'=>'prohibited','php_binary'=>'prohibited','environment'=>'prohibited','connection'=>'prohibited','runtime_key'=>'prohibited']);
        try{$state=app(IntakeWorkerControl::class)->start($request->user());}
        catch(DomainException){
            $message='Worker belum dapat diaktifkan. Periksa kesiapan antivirus dan antrean, lalu coba lagi.';
            return $request->expectsJson()?response()->json(['message'=>$message],503):redirect()->route('workspace.show',['module'=>'statements','mode'=>'operational','tab'=>'Riwayat'])->with('control_error',$message);
        }
        return $request->expectsJson()?response()->json($state)->header('Cache-Control','private, no-store'):
            redirect()->route('workspace.show',['module'=>'statements','mode'=>'operational','tab'=>'Riwayat'])->with('status',$state['message']);
    }
}
