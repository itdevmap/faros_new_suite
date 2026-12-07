<?php
// Reference migration: incorporate in actual Laravel project only after review.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('companies', function(Blueprint $table){
   $table->id(); $table->string('company_code',32)->unique(); $table->string('company_name',160); $table->boolean('is_active')->default(true); $table->timestamps();
  });
  Schema::create('sap_data_sources', function(Blueprint $table){
   $table->id(); $table->foreignId('company_id')->constrained('companies');
   $table->string('environment',24); $table->string('company_db',128); $table->string('base_url',512); $table->string('credential_reference',255);
   $table->boolean('is_active')->default(true); $table->timestamps();
   $table->unique(['company_id','environment','company_db'],'source_company_env_db_unique');
  });
 }
 public function down():void{Schema::dropIfExists('sap_data_sources');Schema::dropIfExists('companies');}
};
