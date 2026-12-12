<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AuditTrailService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Committed synthetic actor required for two independent connections; no finance. */
class AuditAppendLockOrderTest extends TestCase
{
    public function test_view_audit_waiting_for_actor_does_not_block_the_financial_owner_from_appending(): void
    {
        $schema = config('database.connections.mysql.database');
        $this->assertSame($schema, DB::selectOne('SELECT DATABASE() AS schema_name')->schema_name);
        $actor=User::factory()->create(['is_active'=>false]);
        $code='<?php putenv("APP_ENV=testing");require "vendor/autoload.php";$app=require "bootstrap/app.php";$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config("database.connections.mysql"),app()->configurationIsCached());echo "ready\\n";flush();app(App\\Services\\AuditTrailService::class)->append("qa","qa.bank_view_concurrent","qa",actorId:'.(int)$actor->id.');echo "done";';
        $child=new Process([PHP_BINARY],base_path(),['APP_ENV'=>'testing','DB_DATABASE'=>$schema]);$child->setInput($code);$child->setTimeout(30);
        DB::beginTransaction();
        try {
            DB::table('users')->where('id',$actor->id)->lockForUpdate()->first();
            $child->start();$this->assertTrue($child->waitUntil(fn($type,$output)=>str_contains($output,'ready')));
            usleep(300000);
            $id=app(AuditTrailService::class)->append('qa','qa.bank_financial_owner','qa',actorId:$actor->id);
            DB::commit();
            $child->wait();$this->assertTrue($child->isSuccessful(),'Concurrent append must finish without deadlock.');$this->assertStringContainsString('done',$child->getOutput());
            $this->assertTrue(app(AuditTrailService::class)->authenticate($id));
            $last=\App\Models\AuditEvent::where('action','qa.bank_view_concurrent')->where('actor_id',$actor->id)->sole();
            $this->assertTrue(app(AuditTrailService::class)->authenticate($last->id));
            $this->assertGreaterThan(\App\Models\AuditEvent::findOrFail($id)->sequence,$last->sequence);
        } finally {
            while(DB::transactionLevel()>0)DB::rollBack();
            if($child->isRunning())$child->stop(1);
        }
    }
}
