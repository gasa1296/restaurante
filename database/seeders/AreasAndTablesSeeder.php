<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\DiningTable;
use Illuminate\Database\Seeder;

class AreasAndTablesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $areasData = [
            [
                'name' => 'Salón Principal',
                'sort_order' => 1,
                'tables' => [
                    ['identifier' => 'M-01', 'capacity' => 4, 'position_x' => 1, 'position_y' => 1],
                    ['identifier' => 'M-02', 'capacity' => 4, 'position_x' => 2, 'position_y' => 1],
                    ['identifier' => 'M-03', 'capacity' => 2, 'position_x' => 3, 'position_y' => 1],
                    ['identifier' => 'M-04', 'capacity' => 6, 'position_x' => 1, 'position_y' => 2],
                    ['identifier' => 'M-05', 'capacity' => 4, 'position_x' => 2, 'position_y' => 2],
                    ['identifier' => 'M-06', 'capacity' => 4, 'position_x' => 3, 'position_y' => 2],
                    ['identifier' => 'M-07', 'capacity' => 8, 'position_x' => 1, 'position_y' => 3],
                    ['identifier' => 'M-08', 'capacity' => 4, 'position_x' => 2, 'position_y' => 3],
                    ['identifier' => 'M-09', 'capacity' => 2, 'position_x' => 3, 'position_y' => 3],
                    ['identifier' => 'M-10', 'capacity' => 4, 'position_x' => 2, 'position_y' => 4],
                ],
            ],
            [
                'name' => 'Terraza Exterior',
                'sort_order' => 2,
                'tables' => [
                    ['identifier' => 'T-01', 'capacity' => 4, 'position_x' => 1, 'position_y' => 1],
                    ['identifier' => 'T-02', 'capacity' => 4, 'position_x' => 2, 'position_y' => 1],
                    ['identifier' => 'T-03', 'capacity' => 2, 'position_x' => 3, 'position_y' => 1],
                    ['identifier' => 'T-04', 'capacity' => 6, 'position_x' => 1, 'position_y' => 2],
                    ['identifier' => 'T-05', 'capacity' => 4, 'position_x' => 2, 'position_y' => 2],
                    ['identifier' => 'T-06', 'capacity' => 4, 'position_x' => 3, 'position_y' => 2],
                    ['identifier' => 'T-07', 'capacity' => 6, 'position_x' => 1, 'position_y' => 3],
                    ['identifier' => 'T-08', 'capacity' => 4, 'position_x' => 2, 'position_y' => 3],
                ],
            ],
            [
                'name' => 'Barra',
                'sort_order' => 3,
                'tables' => [
                    ['identifier' => 'B-01', 'capacity' => 1, 'position_x' => 1, 'position_y' => 1],
                    ['identifier' => 'B-02', 'capacity' => 1, 'position_x' => 2, 'position_y' => 1],
                    ['identifier' => 'B-03', 'capacity' => 1, 'position_x' => 3, 'position_y' => 1],
                    ['identifier' => 'B-04', 'capacity' => 1, 'position_x' => 4, 'position_y' => 1],
                    ['identifier' => 'B-05', 'capacity' => 2, 'position_x' => 5, 'position_y' => 1],
                    ['identifier' => 'B-06', 'capacity' => 2, 'position_x' => 6, 'position_y' => 1],
                ],
            ],
            [
                'name' => 'Área VIP',
                'sort_order' => 4,
                'tables' => [
                    ['identifier' => 'VIP-1', 'capacity' => 6, 'position_x' => 1, 'position_y' => 1],
                    ['identifier' => 'VIP-2', 'capacity' => 8, 'position_x' => 2, 'position_y' => 1],
                    ['identifier' => 'VIP-3', 'capacity' => 4, 'position_x' => 1, 'position_y' => 2],
                    ['identifier' => 'VIP-4', 'capacity' => 10, 'position_x' => 2, 'position_y' => 2],
                ],
            ],
        ];

        foreach ($areasData as $data) {
            $tables = $data['tables'];
            unset($data['tables']);

            $area = Area::updateOrCreate(['name' => $data['name']], $data);

            foreach ($tables as $table) {
                DiningTable::updateOrCreate(
                    [
                        'area_id' => $area->id,
                        'identifier' => $table['identifier'],
                    ],
                    [
                        'capacity' => $table['capacity'],
                        'status' => DiningTable::STATUS_AVAILABLE,
                        'position_x' => $table['position_x'],
                        'position_y' => $table['position_y'],
                    ]
                );
            }
        }
    }
}
