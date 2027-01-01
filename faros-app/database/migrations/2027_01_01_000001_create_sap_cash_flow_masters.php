<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sap_cash_flow_masters', function (Blueprint $table) {
            $table->foreignId('sap_data_source_id')->constrained()->restrictOnDelete();
            $table->primary('sap_data_source_id');
            $table->unsignedInteger('source_version');
            $table->longText('payload');
            $table->char('content_hash', 64);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sap_cash_flow_masters');
    }
};
