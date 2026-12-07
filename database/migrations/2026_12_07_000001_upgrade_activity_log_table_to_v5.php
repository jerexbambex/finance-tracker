<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * spatie/laravel-activitylog v5 keeps tracked model changes ("old" and
 * "attributes") in their own attribute_changes column instead of inside
 * properties, and drops the batch system. Moves existing rows over so
 * their changes still show on the activity log page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->json('attribute_changes')->nullable()->after('causer_id');
        });

        DB::table('activity_log')
            ->where(fn ($query) => $query
                ->whereNotNull('properties->attributes')
                ->orWhereNotNull('properties->old'))
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $properties = json_decode($row->properties, true) ?: [];
                    $changes = array_intersect_key($properties, array_flip(['attributes', 'old']));
                    $remaining = array_diff_key($properties, array_flip(['attributes', 'old']));

                    DB::table('activity_log')->where('id', $row->id)->update([
                        'attribute_changes' => $changes === [] ? null : json_encode($changes),
                        'properties' => $remaining === [] ? null : json_encode($remaining),
                    ]);
                }
            });

        if (Schema::hasColumn('activity_log', 'batch_uuid')) {
            Schema::table('activity_log', function (Blueprint $table) {
                $table->dropColumn('batch_uuid');
            });
        }
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->uuid('batch_uuid')->nullable()->after('properties');
        });

        DB::table('activity_log')
            ->whereNotNull('attribute_changes')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $properties = json_decode((string) $row->properties, true) ?: [];
                    $changes = json_decode($row->attribute_changes, true) ?: [];

                    DB::table('activity_log')->where('id', $row->id)->update([
                        'properties' => json_encode(array_merge($properties, $changes)),
                    ]);
                }
            });

        Schema::table('activity_log', function (Blueprint $table) {
            $table->dropColumn('attribute_changes');
        });
    }
};
