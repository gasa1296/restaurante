<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasPeriodFilter;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\RawMaterial;
use Filament\Support\Colors\Color;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

class StatsOverviewWidget extends BaseWidget
{
    use HasPeriodFilter;

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        [$startDate, $endDate] = $this->getPeriodDates();

        // Financial Queries for the Period
        $invoicesQuery = Invoice::where('status', 'paid')
            ->whereBetween('issued_at', [$startDate, $endDate]);

        $grossSales = round(((float) $invoicesQuery->sum('total')) / 100, 2);
        $netSales = round(((float) $invoicesQuery->sum('subtotal')) / 100, 2);
        $taxes = round(((float) $invoicesQuery->sum('tax')) / 100, 2);
        $tips = round(((float) $invoicesQuery->sum('tip')) / 100, 2);

        // Orders Queries for the Period
        $closedOrdersQuery = Order::where('status', Order::STATUS_PAID)
            ->whereBetween('closed_at', [$startDate, $endDate]);

        $totalOrders = $closedOrdersQuery->count();
        $totalDiners = (int) $closedOrdersQuery->sum('diners_count');

        $averageTicket = $totalOrders > 0 ? $grossSales / $totalOrders : 0.0;

        // Current Inventory Valuation (Continuous CPP)
        $rawMaterialsValuation = round(((float) RawMaterial::sum(DB::raw('(current_stock / 100.0) * (average_cost / 100.0)'))), 2);
        $productsValuation = round(((float) Product::where('inventory_type', 'simple_product')
            ->sum(DB::raw('(current_stock / 100.0) * (cost / 100.0)'))), 2);
        $totalInventoryValuation = $rawMaterialsValuation + $productsValuation;

        return [
            Stat::make('Ventas Brutas', 'Bs. '.number_format($grossSales, 2))
                ->description('Total facturado cobrado en el periodo')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color(Color::Emerald),

            Stat::make('Ventas Netas', 'Bs. '.number_format($netSales, 2))
                ->description('Subtotal antes de impuestos y propinas')
                ->descriptionIcon('heroicon-m-currency-dollar')
                ->color(Color::Green),

            Stat::make('Impuestos & Propinas', 'Bs. '.number_format($taxes + $tips, 2))
                ->description('IVA: Bs. '.number_format($taxes, 2).' | Propinas: Bs. '.number_format($tips, 2))
                ->descriptionIcon('heroicon-m-receipt-percent')
                ->color(Color::Blue),

            Stat::make('Ticket Promedio', 'Bs. '.number_format($averageTicket, 2))
                ->description('Consumo medio por orden pagada')
                ->descriptionIcon('heroicon-m-chart-bar')
                ->color(Color::Purple),

            Stat::make('Comensales & Mesas', number_format($totalDiners).' personas')
                ->description($totalOrders.' órdenes cerradas en el periodo')
                ->descriptionIcon('heroicon-m-user-group')
                ->color(Color::Amber),

            Stat::make('Valoración Inventario (CPP)', 'Bs. '.number_format($totalInventoryValuation, 2))
                ->description('Costo Promedio Ponderado de Insumos y Stock')
                ->descriptionIcon('heroicon-m-archive-box')
                ->color(Color::Cyan),
        ];
    }
}
