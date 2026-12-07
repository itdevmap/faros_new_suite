<?php
/** Hold ONLY this task's own real-browser session. Cookie via stdin, never logs/argv/disk. */
if(PHP_SAPI!=='cli')exit(1);$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();$lock=null;$failed=false;
try{
 $c=config('database.connections.mysql');if(!$app->environment('local')||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local')throw new DomainException('EXACT_LOCAL_REQUIRED');
 $data=json_decode(trim(fgets(STDIN)),true,512,JSON_THROW_ON_ERROR);$name=config('session.cookie');if(($data['name']??null)!==$name)throw new DomainException('COOKIE_NAME_REQUIRED');$value=app('encrypter')->decrypt(rawurldecode($data['value']),\Illuminate\Cookie\Middleware\EncryptCookies::serialized($name));$id=\Illuminate\Cookie\CookieValuePrefix::validate($name,$value,app('encrypter')->getAllKeys());unset($data,$value);
 if(!$id||!Illuminate\Support\Facades\DB::table('sessions')->where('id',$id)->where('user_id',4)->exists())throw new DomainException('OWN_AUTHENTICATED_SESSION_REQUIRED');
 $lock=Illuminate\Support\Facades\Cache::store(config('session.block_store')??config('cache.default'))->lock('session:'.$id,90);unset($id);if(!$lock->get())throw new DomainException('OWN_SESSION_NOT_IDLE');echo "HELD\n";flush();
 stream_set_timeout(STDIN,55);$release=trim(fgets(STDIN)?:'');if($release!=='release')throw new DomainException('HOLD_FINISHED');$lock->release();$lock=null;echo "RELEASED\n";
}catch(Throwable){echo "HOLD_REFUSED\n";$failed=true;}finally{$lock?->release();}
exit($failed?1:0);
