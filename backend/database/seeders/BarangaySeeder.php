<?php

namespace Database\Seeders;

use App\Models\Location;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds every Caraga barangay from the PSA's Philippine Standard Geographic
 * Code list (database/data/caraga_barangays.json, keyed "Province|City").
 * Idempotent — upserts on the PSGC code — so it's safe on every deploy.
 */
class BarangaySeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(file_get_contents(database_path('data/caraga_barangays.json')), true);

        $locationIds = Location::query()->get()
            ->mapWithKeys(fn (Location $l) => ["{$l->province}|{$l->city_municipality}" => $l->id]);

        $rows = [];
        $now = now();
        foreach ($data['cities'] as $key => $barangays) {
            $locationId = $locationIds[$key] ?? null;
            if (! $locationId) {
                $this->command?->warn("  No location for \"{$key}\" — its barangays were skipped.");

                continue;
            }

            foreach ($barangays as $b) {
                $rows[] = [
                    'location_id' => $locationId,
                    'name' => $b['name'],
                    'psgc_code' => $b['psgc'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('barangays')->upsert($chunk, ['psgc_code'], ['location_id', 'name', 'updated_at']);
        }
    }
}
