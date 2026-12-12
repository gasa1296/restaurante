<?php

namespace App\Filament\Actions;

use App\Services\Catalog\CatalogImportService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

class ImportCatalogJsonAction
{
    /**
     * Create the import JSON Filament action.
     */
    public static function make(?string $name = 'import_json'): Action
    {
        return Action::make($name)
            ->label('Subir Catálogo JSON')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('primary')
            ->visible(fn (): bool => (bool) auth()->user()?->can('catalog.manage'))
            ->authorize(fn (): bool => (bool) auth()->user()?->can('catalog.manage'))
            ->modalHeading('Subir Catálogo de Productos y Recetas (JSON)')
            ->modalDescription('Carga o actualiza materias primas, productos simples, productos compuestos y sus ingredientes a partir de un archivo JSON o pegando el texto directamente.')
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitActionLabel('Iniciar Importación')
            ->schema([
                FileUpload::make('file')
                    ->label('Archivo JSON del Catálogo')
                    ->acceptedFileTypes(['application/json', 'text/plain', 'text/json'])
                    ->disk('local')
                    ->directory('json-imports')
                    ->visibility('private')
                    ->maxSize(10240)
                    ->helperText('Selecciona un archivo .json que contenga materias primas, productos y sus recetas con ingredientes.')
                    ->nullable(),
                Textarea::make('json_text')
                    ->label('O pegar contenido JSON directamente')
                    ->rows(8)
                    ->placeholder("{\n  \"materias_primas\": [...],\n  \"productos_simples\": [...],\n  \"productos_compuestos\": [\n    {\n      \"nombre\": \"Hamburguesa\",\n      \"sku\": \"PROD-HAMB\",\n      \"precio\": 165.0,\n      \"ingredientes\": [\n        { \"sku\": \"RM-BEEF\", \"cantidad\": 0.18 }\n      ]\n    }\n  ]\n}")
                    ->helperText('Si no tienes el archivo a mano, puedes pegar el código JSON en este campo.')
                    ->nullable(),
                Toggle::make('update_existing')
                    ->label('Actualizar registros existentes si el SKU ya existe')
                    ->default(true)
                    ->helperText('Si está activo, actualiza precios, costos, recetas y atributos si el SKU/Código ya existe.'),
            ])
            ->extraModalFooterActions([
                Action::make('download_template_in_modal')
                    ->label('Descargar Plantilla Ejemplo')
                    ->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->color('gray')
                    ->action(function (CatalogImportService $service) {
                        $sample = $service->getSampleTemplate();
                        $json = json_encode($sample, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                        return response()->streamDownload(
                            fn () => print ($json),
                            'plantilla_catalogo_restaurante.json',
                            [
                                'Content-Type' => 'application/json',
                                'Content-Disposition' => 'attachment; filename="plantilla_catalogo_restaurante.json"',
                            ]
                        );
                    }),
            ])
            ->action(function (array $data, CatalogImportService $importer): void {
                abort_unless((bool) auth()->user()?->can('catalog.manage'), 403);

                $jsonString = null;

                if (! empty($data['file'])) {
                    $filePath = is_array($data['file']) ? reset($data['file']) : $data['file'];

                    if ($filePath instanceof UploadedFile) {
                        $realPath = $filePath->getRealPath();
                        $jsonString = $realPath !== false ? file_get_contents($realPath) : null;
                    } elseif (is_string($filePath)) {
                        $normalizedPath = ltrim(str_replace('\\', '/', $filePath), '/');
                        if (! str_starts_with($normalizedPath, 'json-imports/') || str_contains($normalizedPath, '..')) {
                            Notification::make()
                                ->title('Archivo inválido')
                                ->body('La ruta del archivo cargado no es válida.')
                                ->danger()
                                ->send();

                            return;
                        }

                        $disk = Storage::disk('local');
                        if ($disk->exists($normalizedPath)) {
                            $jsonString = $disk->get($normalizedPath);
                            $disk->delete($normalizedPath);
                        }
                    }
                }

                if (empty($jsonString) && ! empty($data['json_text']) && is_string($data['json_text'])) {
                    $jsonString = trim($data['json_text']);
                }

                if (! is_string($jsonString) || $jsonString === '') {
                    Notification::make()
                        ->title('Datos requeridos')
                        ->body('Debes seleccionar un archivo JSON válido o pegar el contenido JSON en el campo de texto.')
                        ->danger()
                        ->send();

                    return;
                }

                try {
                    $result = $importer->importFromJson($jsonString, [
                        'update_existing' => (bool) ($data['update_existing'] ?? true),
                        'user_id' => auth()->id(),
                    ]);

                    $body = "Importación procesada con éxito:\n"
                        ."• {$result['raw_materials_count']} materias primas\n"
                        ."• {$result['simple_products_count']} productos simples\n"
                        ."• {$result['compound_products_count']} productos compuestos / platillos\n"
                        ."• {$result['recipes_count']} ingredientes de recetas vinculados";

                    if (! empty($result['warnings'])) {
                        $warningPreview = implode("\n", array_slice($result['warnings'], 0, 5));
                        Notification::make()
                            ->title('Catálogo importado con advertencias')
                            ->body($body."\n\nAdvertencias:\n".$warningPreview)
                            ->warning()
                            ->persistent()
                            ->send();
                    } else {
                        Notification::make()
                            ->title('Catálogo importado exitosamente')
                            ->body($body)
                            ->success()
                            ->send();
                    }
                } catch (InvalidArgumentException $e) {
                    Notification::make()
                        ->title('Error de validación al importar catálogo JSON')
                        ->body($e->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();
                } catch (Throwable $e) {
                    Log::error('Catalog JSON import failed', [
                        'user_id' => auth()->id(),
                        'exception' => $e->getMessage(),
                    ]);

                    Notification::make()
                        ->title('Error al importar catálogo JSON')
                        ->body('Ocurrió un error interno al procesar el archivo. Verifique el formato y revise los registros del servidor.')
                        ->danger()
                        ->persistent()
                        ->send();
                }
            });
    }

    /**
     * Create the export catalog JSON Filament action.
     */
    public static function exportAction(?string $name = 'export_json'): Action
    {
        return Action::make($name)
            ->label('Exportar JSON')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->tooltip('Exportar catálogo completo con materias primas, productos y recetas a formato JSON')
            ->action(function (CatalogImportService $service) {
                $data = $service->exportCatalog();
                $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                return response()->streamDownload(
                    fn () => print ($json),
                    'catalogo_completo_restaurante.json',
                    [
                        'Content-Type' => 'application/json',
                        'Content-Disposition' => 'attachment; filename="catalogo_completo_restaurante.json"',
                    ]
                );
            });
    }

    /**
     * Create the download template JSON Filament action.
     */
    public static function templateAction(?string $name = 'download_template'): Action
    {
        return Action::make($name)
            ->label('Plantilla JSON')
            ->icon(Heroicon::OutlinedDocumentArrowDown)
            ->color('gray')
            ->tooltip('Descargar archivo JSON de ejemplo para importar')
            ->action(function (CatalogImportService $service) {
                $sample = $service->getSampleTemplate();
                $json = json_encode($sample, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                return response()->streamDownload(
                    fn () => print ($json),
                    'plantilla_catalogo_restaurante.json',
                    [
                        'Content-Type' => 'application/json',
                        'Content-Disposition' => 'attachment; filename="plantilla_catalogo_restaurante.json"',
                    ]
                );
            });
    }
}
