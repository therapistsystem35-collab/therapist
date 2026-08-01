<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('templates', function (Blueprint $table): void {
            $table->boolean('applies_to_case')->default(false)->after('type');
            $table->boolean('applies_to_session')->default(false)->after('applies_to_case');
        });

        DB::table('templates')
            ->where('level', 'case')
            ->update(['applies_to_case' => true]);

        DB::table('templates')
            ->where('level', 'session')
            ->update(['applies_to_session' => true]);

        DB::table('templates')
            ->where('name', 'Pain Assessment')
            ->update(['applies_to_session' => true]);

        Schema::table('templates', function (Blueprint $table): void {
            $table->dropColumn('level');
        });
    }

    public function down(): void
    {
        Schema::table('templates', function (Blueprint $table): void {
            $table->enum('level', ['case', 'session'])->default('case')->after('type');
        });

        DB::table('templates')
            ->where('applies_to_case', false)
            ->where('applies_to_session', true)
            ->update(['level' => 'session']);

        DB::table('templates')
            ->where(function ($query): void {
                $query
                    ->where('applies_to_case', true)
                    ->orWhere('applies_to_session', false);
            })
            ->update(['level' => 'case']);

        Schema::table('templates', function (Blueprint $table): void {
            $table->dropColumn(['applies_to_case', 'applies_to_session']);
        });
    }
};
