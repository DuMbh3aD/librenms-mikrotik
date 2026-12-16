<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $rows = DB::table('mikrotik_device_models')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $removed = 0;

            foreach ($rows as $row) {
                $normalized = trim(preg_replace(
                    '/\s+\d+\.\d+(?:\.\d+)?(?:\s*\([^)]*\))?\s*$/',
                    '',
                    $row->model
                ));

                if ($normalized === '' || $normalized === $row->model) {
                    continue;
                }

                if ($row->manually_edited ||
                    $row->verified ||
                    ! in_array($row->image_status, ['pending', 'selected'], true)) {
                    continue;
                }

                $original = DB::table('mikrotik_device_models')
                    ->where('model', $normalized)
                    ->first();

                if (! $original || $original->id === $row->id) {
                    continue;
                }

                if ($row->image_status === 'selected') {
                    if (empty($row->image_url) ||
                        $row->image_url !== $original->image_url) {
                        continue;
                    }
                } elseif (! empty($row->image_url) ||
                    ! empty($row->image_candidates)) {
                    continue;
                }

                DB::table('mikrotik_device_models')
                    ->where('id', $row->id)
                    ->delete();

                $removed++;
            }

            Log::info('MikroTik duplicate model cleanup', [
                'removed' => $removed,
            ]);
        });
    }

    public function down(): void
    {
        // Deleted duplicates require restoration from backup.
    }
};
