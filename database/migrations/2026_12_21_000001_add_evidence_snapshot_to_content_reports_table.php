<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('content_reports')) {
            return;
        }

        Schema::table('content_reports', function (Blueprint $table): void {
            if (! Schema::hasColumn('content_reports', 'evidence_snapshot')) {
                $table->longText('evidence_snapshot')->nullable()->after('reporter_notes');
            }

            if (! Schema::hasColumn('content_reports', 'evidence_captured_at')) {
                $table->timestamp('evidence_captured_at')->nullable()->after('evidence_snapshot');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('content_reports')) {
            return;
        }

        Schema::table('content_reports', function (Blueprint $table): void {
            $columns = array_values(array_filter(
                ['evidence_snapshot', 'evidence_captured_at'],
                static fn (string $col): bool => Schema::hasColumn('content_reports', $col)
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
