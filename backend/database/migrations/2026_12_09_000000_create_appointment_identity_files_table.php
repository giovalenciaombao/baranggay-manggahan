<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_identity_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('extension', 4);
            $table->longText('contents');
            $table->unique(['appointment_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_identity_files');
    }
};
