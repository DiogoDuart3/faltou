<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['outage_reports', 'outage_comments'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->string('client_id', 64)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (['outage_reports', 'outage_comments'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropUnique(['client_id']);
                $table->dropColumn('client_id');
            });
        }
    }
};
