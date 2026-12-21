<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ImportCatalogJsonRequest;
use App\Models\Product;
use App\Services\Catalog\CatalogImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CatalogJsonController extends Controller
{
    public function template(CatalogImportService $service): StreamedResponse
    {
        Gate::authorize('viewAny', Product::class);

        $sample = $service->getSampleTemplate();
        $json = (string) json_encode($sample, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return response()->streamDownload(
            function () use ($json): void {
                echo $json;
            },
            'plantilla_catalogo_restaurante.json',
            [
                'Content-Type' => 'application/json',
                'Content-Disposition' => 'attachment; filename="plantilla_catalogo_restaurante.json"',
            ]
        );
    }

    public function export(CatalogImportService $service): StreamedResponse
    {
        Gate::authorize('viewAny', Product::class);

        $data = $service->exportCatalog();
        $json = (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return response()->streamDownload(
            function () use ($json): void {
                echo $json;
            },
            'catalogo_completo_restaurante.json',
            [
                'Content-Type' => 'application/json',
                'Content-Disposition' => 'attachment; filename="catalogo_completo_restaurante.json"',
            ]
        );
    }

    public function import(ImportCatalogJsonRequest $request, CatalogImportService $importer): RedirectResponse
    {
        abort_unless((bool) $request->user()?->can('catalog.manage'), 403);

        $jsonString = null;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $realPath = $file?->getRealPath();
            if ($realPath !== false && $realPath !== null) {
                $contents = file_get_contents($realPath);
                if ($contents !== false) {
                    $jsonString = $contents;
                }
            }
        }

        if (($jsonString === null || trim($jsonString) === '') && $request->filled('json_text')) {
            $jsonString = trim((string) $request->input('json_text'));
        }

        if ($jsonString === null || trim($jsonString) === '') {
            throw ValidationException::withMessages([
                'json_text' => 'Debes seleccionar un archivo JSON válido o pegar el contenido JSON en el campo de texto.',
            ]);
        }

        try {
            $result = $importer->importFromJson($jsonString, [
                'update_existing' => $request->boolean('update_existing', true),
                'user_id' => $request->user()->id,
            ]);

            $summary = "Importación procesada: {$result['raw_materials_count']} materias primas, "
                ."{$result['simple_products_count']} productos simples, "
                ."{$result['compound_products_count']} productos compuestos y "
                ."{$result['recipes_count']} ingredientes vinculados.";

            if (! empty($result['warnings'])) {
                $warningPreview = implode(' | ', array_slice($result['warnings'], 0, 5));

                return back()->with('warning', "{$summary} Advertencias: {$warningPreview}");
            }

            return back()->with('success', $summary);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Catalog JSON import failed', [
                'user_id' => $request->user()->id,
                'exception' => $e->getMessage(),
            ]);

            return back()->with('error', 'Ocurrió un error interno al procesar el archivo. Verifique el formato y revise los registros del servidor.');
        }
    }
}
