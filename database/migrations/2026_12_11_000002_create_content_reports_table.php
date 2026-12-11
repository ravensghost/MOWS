<?php

use App\Models\Book;
use App\Models\Grid;
use App\Models\TableOfContent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('content_reports')) {
            Schema::create('content_reports', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('reporter_user_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->string('reportable_type', 150);
                $table->unsignedBigInteger('reportable_id');
                $table->string('reason_category', 50)->index();
                $table->text('reporter_notes')->nullable();
                $table->enum('report_status', ['open', 'reviewing', 'resolved', 'dismissed'])
                    ->default('open')
                    ->index();
                $table->foreignId('resolved_by_user_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->string('resolution_action', 100)->nullable();
                $table->text('resolution_notes')->nullable();
                $table->boolean('reporter_notified')->default(false);
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();

                $table->index(['reportable_type', 'reportable_id'], 'content_reports_reportable_index');
                $table->index(['report_status', 'created_at'], 'content_reports_status_created_index');
            });
        }

        // Seed canonical moderation permission and grant it to the webmaster role
        $permission = Permission::firstOrCreate([
            'name' => 'manage_content_reports',
            'guard_name' => 'web',
        ]);

        $webmasterRole = Role::where('name', 'webmaster')->where('guard_name', 'web')->first();
        if ($webmasterRole && ! $webmasterRole->hasPermissionTo($permission)) {
            $webmasterRole->givePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Seed system Book for /admin/content-reports using the existing Full Width or 3 Block grid
        $grid = Grid::where('grid_title', 'Full Width')->first()
            ?? Grid::where('grid_title', '3 Block')->first();

        Book::firstOrCreate(
            ['book_url' => '/admin/content-reports'],
            [
                'book_title' => 'Content Moderation & Reports',
                'is_published' => true,
                'grid_id' => $grid?->id,
            ]
        );

        // Seed Table of Contents drawer link under Command & Governance (group 20)
        TableOfContent::firstOrCreate(
            [
                'destination_url' => '/admin/content-reports',
                'display_location' => 'drawer',
            ],
            [
                'translation_code_key' => 'admin_label_ContentReports',
                'group_title' => 'Command & Governance',
                'group_sort_order' => 20,
                'access_clearance' => 'admin',
                'required_permission' => 'manage_content_reports',
                'window_target' => '_self',
                'entry_sort_order' => 25,
                'parent_entry_id' => null,
                'is_visible' => true,
            ]
        );

        Cache::forget('table_of_contents_all_array');
    }

    public function down(): void
    {
        TableOfContent::where('destination_url', '/admin/content-reports')->delete();
        Book::where('book_url', '/admin/content-reports')->delete();
        Permission::where('name', 'manage_content_reports')->where('guard_name', 'web')->delete();

        Schema::dropIfExists('content_reports');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::forget('table_of_contents_all_array');
    }
};