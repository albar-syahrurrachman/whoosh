<?php

namespace Database\Seeders;

use App\Models\Coach;
use App\Models\Station;
use App\Models\Train;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $now = now('UTC')->format('Y-m-d H:i:s');

        $stationData = [
            ['code' => 'HLM', 'name' => 'Halim', 'city' => 'Jakarta', 'line_order' => 1, 'is_active' => true],
            ['code' => 'KAW', 'name' => 'Karawang', 'city' => 'Karawang', 'line_order' => 2, 'is_active' => true],
            ['code' => 'PDL', 'name' => 'Padalarang', 'city' => 'Bandung Barat', 'line_order' => 3, 'is_active' => true],
            ['code' => 'TGL', 'name' => 'Tegalluar', 'city' => 'Bandung', 'line_order' => 4, 'is_active' => true],
        ];

        DB::table('stations')->insertOrIgnore(
            array_map(fn (array $station): array => [...$station, 'created_at' => $now, 'updated_at' => $now], $stationData),
        );

        $trainData = [
            ['code' => 'WHOOSH-001', 'name' => 'Whoosh Arunika', 'is_active' => true],
            ['code' => 'WHOOSH-002', 'name' => 'Whoosh Cakra', 'is_active' => true],
            ['code' => 'WHOOSH-003', 'name' => 'Whoosh Nusa', 'is_active' => true],
            ['code' => 'WHOOSH-004', 'name' => 'Whoosh Garuda', 'is_active' => true],
        ];

        DB::table('trains')->insertOrIgnore(
            array_map(fn (array $train): array => [...$train, 'created_at' => $now, 'updated_at' => $now], $trainData),
        );

        $trains = Train::query()->whereIn('code', array_column($trainData, 'code'))->get()->keyBy('code');
        $coachDefinitions = [
            ['coach_number' => 'F1', 'class' => Coach::CLASS_FIRST],
            ['coach_number' => 'B1', 'class' => Coach::CLASS_BUSINESS],
            ['coach_number' => 'P1', 'class' => Coach::CLASS_PREMIUM_ECONOMY],
        ];
        $coachRows = [];

        foreach ($trains as $train) {
            foreach ($coachDefinitions as $coach) {
                $coachRows[] = [
                    'train_id' => $train->id,
                    ...$coach,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('coaches')->insertOrIgnore(
            $coachRows,
        );

        $coaches = Coach::query()->whereIn('train_id', $trains->pluck('id'))->get();
        $seatRows = [];

        foreach ($coaches as $coach) {
            foreach (range(1, 6) as $rowNumber) {
                foreach (['A', 'B', 'C', 'D'] as $seatLetter) {
                    $seatRows[] = [
                        'coach_id' => $coach->id,
                        'row_number' => $rowNumber,
                        'seat_letter' => $seatLetter,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        DB::table('seats')->insertOrIgnore(
            $seatRows,
        );

        $stations = Station::query()->orderBy('line_order')->get();
        $fareRates = [
            Coach::CLASS_FIRST => 200000,
            Coach::CLASS_BUSINESS => 150000,
            Coach::CLASS_PREMIUM_ECONOMY => 100000,
        ];
        $fareRows = [];

        foreach ($stations as $origin) {
            foreach ($stations as $destination) {
                if ($origin->is($destination)) {
                    continue;
                }

                $segments = abs($destination->line_order - $origin->line_order);

                foreach ($fareRates as $class => $rate) {
                    $fareRows[] = [
                        'origin_station_id' => $origin->id,
                        'destination_station_id' => $destination->id,
                        'class' => $class,
                        'price' => $segments * $rate,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        DB::table('fares')->insertOrIgnore($fareRows);
    }
}
