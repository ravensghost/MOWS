<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('table_of_content_parameters')
            ->where('parameter_mode', 'location')
            ->update(['parameter_mode' => 'display_location']);

        DB::table('table_of_content_parameters')
            ->where('parameter_mode', 'visibility')
            ->update(['parameter_mode' => 'access_clearance']);
    }

    public function down(): void
    {
        DB::table('table_of_content_parameters')
            ->where('parameter_mode', 'display_location')
            ->update(['parameter_mode' => 'location']);

        DB::table('table_of_content_parameters')
            ->where('parameter_mode', 'access_clearance')
            ->update(['parameter_mode' => 'visibility']);
    }
};