<?php

namespace App\Services;

use App\Models\Iglesia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class SerieHoltDemostracion
{
    /** @return Collection<int, object> */
    public function leer(UploadedFile $archivo): Collection
    {
        $iglesias = Iglesia::query()->where('estado', 'activo')->pluck('id', 'codigo')->all();
        $handle = fopen($archivo->getPathname(), 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['archivo_prueba' => 'No se pudo abrir el CSV de prueba.']);
        }

        $meses = [];
        try {
            if (fread($handle, 3) !== "\xEF\xBB\xBF") {
                rewind($handle);
            }
            $cabecera = fgetcsv($handle, 0, ',', '"', '');
            if ($cabecera !== ['serie_prueba', 'codigo_iglesia', 'anio', 'mes', 'total_activos']) {
                throw ValidationException::withMessages([
                    'archivo_prueba' => 'Selecciona el CSV de demostración delimitado por comas.',
                ]);
            }

            $linea = 1;
            while (($fila = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $linea++;
                if ($fila === [null]) {
                    continue;
                }
                if (count($fila) !== 5) {
                    throw ValidationException::withMessages(['archivo_prueba' => "Línea {$linea}: se esperaban cinco columnas."]);
                }

                [$tipo, $codigo, $anioTexto, $mesTexto, $conteoTexto] = array_map('trim', $fila);
                $anio = filter_var($anioTexto, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2050]]);
                $mes = filter_var($mesTexto, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]);
                $conteo = filter_var($conteoTexto, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
                if ($tipo !== 'sintetico' || ! isset($iglesias[$codigo]) || $anio === false || $mes === false || $conteo === false) {
                    throw ValidationException::withMessages([
                        'archivo_prueba' => "Línea {$linea}: revisa el marcador sintetico, el código de iglesia, el período y el conteo entero.",
                    ]);
                }

                $periodo = sprintf('%04d-%02d', $anio, $mes);
                $iglesiaId = $iglesias[$codigo];
                if (isset($meses[$periodo][$iglesiaId])) {
                    throw ValidationException::withMessages([
                        'archivo_prueba' => "Línea {$linea}: hay un conteo duplicado para la iglesia y el mes.",
                    ]);
                }
                $meses[$periodo][$iglesiaId] = $conteo;
            }
        } finally {
            fclose($handle);
        }

        if ($meses === []) {
            throw ValidationException::withMessages(['archivo_prueba' => 'El CSV de prueba está vacío.']);
        }

        ksort($meses);

        return collect($meses)->map(function (array $conteos, string $periodo): object {
            ksort($conteos);
            [$anio, $mes] = explode('-', $periodo);

            return (object) [
                'anio' => (int) $anio,
                'mes' => (int) $mes,
                'total_activos' => array_sum($conteos),
                'iglesias_reportadas' => count($conteos),
                'registros_iglesia_mes' => count($conteos),
                'contiene_sinteticos' => true,
                'iglesias_incluidas' => implode(',', array_keys($conteos)),
                'versiones_datos' => 'csv-demostracion',
                'fuentes_datos' => 'Archivo sintético de prueba de Holt',
            ];
        })->values();
    }
}
