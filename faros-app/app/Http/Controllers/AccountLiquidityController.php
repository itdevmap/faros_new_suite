<?php
namespace App\Http\Controllers;

use App\Services\WorkingCapital\AccountLiquidity;
use DomainException;
use Illuminate\Http\Request;

class AccountLiquidityController extends Controller
{
    public function update(Request $request,int $account)
    {
        try{$a=app(AccountLiquidity::class)->set($request->user(),$account,$request->all());}
        catch(DomainException $e){return $request->expectsJson()?response()->json(['code'=>$e->getMessage()],409):back()->withErrors(['liquidity'=>'Klasifikasi berubah atau sumber belum valid. Muat ulang dan periksa kembali.']);}
        if($request->expectsJson())return response()->json(['liquidity_type'=>$a->liquidity_type,'version'=>$a->liquidity_version]);
        return back()->with('status','Klasifikasi likuiditas tersimpan. Saldo asli dan snapshot approved tetap utuh.');
    }
}
