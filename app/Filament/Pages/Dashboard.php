<?php

namespace App\Filament\Pages;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Panel de Control & Analíticas';

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Filtro Temporal de Analítica de Restaurante')
                    ->description('Seleccione un periodo predefinido o defina un rango de fechas personalizado para recalcular las ventas, ticket promedio, rotación y costos.')
                    ->schema([
                        Select::make('preset')
                            ->label('Periodo')
                            ->options([
                                'today' => 'Hoy',
                                'yesterday' => 'Ayer',
                                'this_week' => 'Esta Semana',
                                'this_month' => 'Este Mes',
                                'custom' => 'Rango Personalizado',
                            ])
                            ->default('this_month')
                            ->live(),
                        DatePicker::make('startDate')
                            ->label('Fecha Desde')
                            ->default(now()->startOfMonth()->toDateString())
                            ->visible(fn ($get) => in_array($get('preset'), ['custom', null])),
                        DatePicker::make('endDate')
                            ->label('Fecha Hasta')
                            ->default(now()->toDateString())
                            ->visible(fn ($get) => in_array($get('preset'), ['custom', null])),
                    ])
                    ->columns(3),
            ]);
    }
}
