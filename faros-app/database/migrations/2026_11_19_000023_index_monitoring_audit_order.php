<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void{Schema::table('audit_events',fn(Blueprint $t)=>$t->index(['action','sequence','company_id'],'v2_audit_action_sequence_company'));}
    public function down():void{Schema::table('audit_events',fn(Blueprint $t)=>$t->dropIndex('v2_audit_action_sequence_company'));}
};
