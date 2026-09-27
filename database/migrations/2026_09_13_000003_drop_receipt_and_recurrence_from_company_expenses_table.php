<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('company_expenses', 'is_recurring')) {
            return;
        }

        Schema::table('company_expenses', function (Blueprint $table): void {
            $table->dropColumn([
                'is_recurring',
                'recurrence_interval',
                'next_due_at',
                'receipt_path',
                'receipt_file_name',
                'receipt_file_type',
                'receipt_file_size',
                'receipt_file_hash',
            ]);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('company_expenses', 'is_recurring')) {
            return;
        }

        Schema::table('company_expenses', function (Blueprint $table): void {
            $table->boolean('is_recurring')->default(false)->after('paid_at');
            $table->string('recurrence_interval', 32)->nullable()->after('is_recurring');
            $table->date('next_due_at')->nullable()->after('recurrence_interval');
            $table->string('receipt_path')->nullable()->after('next_due_at');
            $table->string('receipt_file_name')->nullable()->after('receipt_path');
            $table->string('receipt_file_type')->nullable()->after('receipt_file_name');
            $table->unsignedBigInteger('receipt_file_size')->nullable()->after('receipt_file_type');
            $table->string('receipt_file_hash', 64)->nullable()->after('receipt_file_size');

            $table->index('is_recurring');
            $table->index('next_due_at');
        });
    }
};
