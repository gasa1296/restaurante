<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class ManageSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Ajustes & Configuración';

    protected static ?string $navigationLabel = 'Configuraciones';

    protected static ?string $title = 'Configuraciones del Sistema';

    protected static ?string $slug = 'settings';

    protected static ?int $navigationSort = 10;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return $user->hasRole(['admin', 'manager']) || $user->can('settings.manage');
    }

    public function mount(): void
    {
        $issuer = Setting::getFiscalIssuerData();

        $this->form->fill([
            Setting::KEY_INVOICE_PRINT_METHOD => Setting::getInvoicePrintMethod(),
            Setting::KEY_REPORT_PRINT_METHOD => Setting::getReportPrintMethod(),
            Setting::KEY_ISSUER_BUSINESS_NAME => $issuer['business_name'],
            Setting::KEY_ISSUER_RIF => $issuer['rif'],
            Setting::KEY_ISSUER_ADDRESS => $issuer['address'],
            Setting::KEY_ISSUER_PHONE => $issuer['phone'],
            Setting::KEY_FISCAL_MACHINE_SERIAL => $issuer['fiscal_machine_serial'],
            Setting::KEY_SENIAT_PROVIDENCE => $issuer['seniat_providence'],
        ]);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos Fiscales del Emisor (SENIAT - Venezuela)')
                    ->description('Identificación tributaria oficial del restaurante impresa en todas las facturas y precuentas conforme a la Providencia Administrativa SENIAT SNAT/2011/00071.')
                    ->schema([
                        TextInput::make(Setting::KEY_ISSUER_BUSINESS_NAME)
                            ->label('Nombre o Razón Social del Emisor')
                            ->default('RESTAURANT PRO GOURMET, C.A.'),
                        TextInput::make(Setting::KEY_ISSUER_RIF)
                            ->label('RIF del Emisor (SENIAT)')
                            ->default('J-41234567-8'),
                        TextInput::make(Setting::KEY_ISSUER_ADDRESS)
                            ->label('Domicilio Fiscal del Emisor')
                            ->columnSpanFull()
                            ->default('Av. Principal de Las Mercedes, Edif. Gourmet, Piso PB, Local 1, Caracas, Distrito Capital - Zona Postal 1060'),
                        TextInput::make(Setting::KEY_ISSUER_PHONE)
                            ->label('Teléfono de Contacto')
                            ->default('0212-9910000'),
                        TextInput::make(Setting::KEY_FISCAL_MACHINE_SERIAL)
                            ->label('Serial de Máquina Fiscal / Registro Fiscal')
                            ->default('Z1B8094512'),
                        TextInput::make(Setting::KEY_SENIAT_PROVIDENCE)
                            ->label('Providencia Administrativa SENIAT')
                            ->columnSpanFull()
                            ->default('Providencia Administrativa SENIAT N° SNAT/2011/00071'),
                    ])
                    ->columns(2),
                Section::make('Impresión de Facturas y Reportes')
                    ->description('Configure los métodos de impresión predeterminados para la emisión de facturas fiscales y reportes del sistema.')
                    ->schema([
                        Select::make(Setting::KEY_INVOICE_PRINT_METHOD)
                            ->label('Método de Impresión de Facturas')
                            ->options(Setting::availablePrintMethods())
                            ->default(Setting::PRINT_METHOD_PDF)
                            ->in(array_keys(Setting::availablePrintMethods()))
                            ->required()
                            ->helperText('Formato utilizado para imprimir facturas y comprobantes fiscales. Por ahora solo está habilitado PDF.'),
                        Select::make(Setting::KEY_REPORT_PRINT_METHOD)
                            ->label('Método de Impresión de Reportes')
                            ->options(Setting::availablePrintMethods())
                            ->default(Setting::PRINT_METHOD_PDF)
                            ->in(array_keys(Setting::availablePrintMethods()))
                            ->required()
                            ->helperText('Formato utilizado para imprimir reportes operativos, analíticos y Corte Z. Por ahora solo está habilitado PDF.'),
                    ])
                    ->columns(2),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getFormContentComponent(),
            ]);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('save')
            ->footer([
                Actions::make($this->getFormActions()),
            ]);
    }

    /**
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label('Guardar Configuraciones')
                ->submit('save'),
        ];
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();

        Setting::setValue(
            key: Setting::KEY_INVOICE_PRINT_METHOD,
            value: (string) ($state[Setting::KEY_INVOICE_PRINT_METHOD] ?? Setting::PRINT_METHOD_PDF),
            label: 'Método de Impresión de Facturas',
            group: 'printing',
            description: 'Formato de salida para la impresión de facturas y tickets fiscales.'
        );

        Setting::setValue(
            key: Setting::KEY_REPORT_PRINT_METHOD,
            value: (string) ($state[Setting::KEY_REPORT_PRINT_METHOD] ?? Setting::PRINT_METHOD_PDF),
            label: 'Método de Impresión de Reportes',
            group: 'printing',
            description: 'Formato de salida para la impresión de reportes operativos y Corte Z.'
        );

        Setting::setValue(
            key: Setting::KEY_ISSUER_BUSINESS_NAME,
            value: (string) ($state[Setting::KEY_ISSUER_BUSINESS_NAME] ?? 'RESTAURANT PRO GOURMET, C.A.'),
            label: 'Razón Social del Emisor',
            group: 'fiscal',
            description: 'Nombre o Razón Social oficial registrada ante el SENIAT.'
        );

        Setting::setValue(
            key: Setting::KEY_ISSUER_RIF,
            value: (string) ($state[Setting::KEY_ISSUER_RIF] ?? 'J-41234567-8'),
            label: 'RIF del Emisor',
            group: 'fiscal',
            description: 'Registro Único de Información Fiscal (RIF) del restaurante.'
        );

        Setting::setValue(
            key: Setting::KEY_ISSUER_ADDRESS,
            value: (string) ($state[Setting::KEY_ISSUER_ADDRESS] ?? 'Av. Principal de Las Mercedes, Edif. Gourmet, Piso PB, Local 1, Caracas, Distrito Capital - Zona Postal 1060'),
            label: 'Domicilio Fiscal del Emisor',
            group: 'fiscal',
            description: 'Dirección del domicilio fiscal registrada ante el SENIAT.'
        );

        Setting::setValue(
            key: Setting::KEY_ISSUER_PHONE,
            value: (string) ($state[Setting::KEY_ISSUER_PHONE] ?? '0212-9910000'),
            label: 'Teléfono del Emisor',
            group: 'fiscal',
            description: 'Número telefónico de contacto impreso en facturas y precuentas.'
        );

        Setting::setValue(
            key: Setting::KEY_FISCAL_MACHINE_SERIAL,
            value: (string) ($state[Setting::KEY_FISCAL_MACHINE_SERIAL] ?? 'Z1B8094512'),
            label: 'Serial de Máquina Fiscal / Registro Fiscal',
            group: 'fiscal',
            description: 'Serial de máquina fiscal o identificación de imprenta autorizada SENIAT.'
        );

        Setting::setValue(
            key: Setting::KEY_SENIAT_PROVIDENCE,
            value: (string) ($state[Setting::KEY_SENIAT_PROVIDENCE] ?? 'Providencia Administrativa SENIAT N° SNAT/2011/00071'),
            label: 'Providencia Administrativa SENIAT',
            group: 'fiscal',
            description: 'Normativa legal de facturación impresa al pie de la factura.'
        );

        Notification::make()
            ->success()
            ->title('Configuraciones actualizadas correctamente.')
            ->send();
    }
}
