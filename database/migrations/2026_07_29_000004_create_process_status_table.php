<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('process_status', function (Blueprint $table): void {
            $table->unsignedSmallInteger('ps_id')->primary();
            $table->string('ps_name')->unique();
        });

        DB::table('process_status')->insert([
            ['ps_id' => 1, 'ps_name' => 'Запуск'],
            ['ps_id' => 2, 'ps_name' => 'Завершен'],
            ['ps_id' => 3, 'ps_name' => 'Ошибка'],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('process_status');
    }
};
