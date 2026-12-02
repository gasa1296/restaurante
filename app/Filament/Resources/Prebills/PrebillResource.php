<?php

namespace App\Filament\Resources\Prebills;

use App\Filament\Resources\Prebills\Pages\ListPrebills;
use App\Filament\Resources\Prebills\Pages\ViewPrebill;
use App\Filament\Resources\Prebills\Schemas\PrebillForm;
use App\Filament\Resources\Prebills\Tables\PrebillsTable;
use App\Models\Prebill;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class PrebillResource extends Resource
{
    protected static ?string $model = Prebill::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Ventas & Operaciones';

    protected static ?string $modelLabel = 'Precuenta';

    protected static ?string $pluralModelLabel = 'Precuentas';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return PrebillForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PrebillsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPrebills::route('/'),
            'view' => ViewPrebill::route('/{record}'),
        ];
    }
}
