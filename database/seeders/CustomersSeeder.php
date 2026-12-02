<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;

class CustomersSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $customers = [
            [
                'name' => 'Consumidor Final',
                'identification_number' => 'V-00000000',
                'email' => 'ventas@restaurant.com',
                'phone' => '+58 212 0000000',
                'address' => 'Ventas de mostrador y mesa',
            ],
            [
                'name' => 'Carlos Alberto Mendoza',
                'identification_number' => 'V-14589632',
                'email' => 'carlos.mendoza@email.com',
                'phone' => '+58 414 1234567',
                'address' => 'Urb. Las Mercedes, Calle París, Edif. La Torre, Apto 4B',
            ],
            [
                'name' => 'Corporación Gastronómica Gourmet, C.A.',
                'identification_number' => 'J-30456789-1',
                'email' => 'administracion@gastronomica.com',
                'phone' => '+58 212 9988776',
                'address' => 'Av. Francisco de Miranda, Centro Lido, Torre B, Piso 8',
            ],
            [
                'name' => 'María Alejandra Torres',
                'identification_number' => 'V-18745214',
                'email' => 'm.torres@empresa.com',
                'phone' => '+58 412 9876543',
                'address' => 'Los Palos Grandes, 3ra Avenida, Res. Los Samanes',
            ],
            [
                'name' => 'Andrés Eloy Blanco',
                'identification_number' => 'V-22345678',
                'email' => 'andres.blanco@correo.ve',
                'phone' => '+58 424 5556677',
                'address' => 'Chacao, Calle Cecilio Acosta, Qta. Primavera',
            ],
        ];

        foreach ($customers as $data) {
            Customer::updateOrCreate(
                ['identification_number' => $data['identification_number']],
                $data
            );
        }
    }
}
