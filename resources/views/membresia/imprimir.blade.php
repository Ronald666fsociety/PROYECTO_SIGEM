<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $demostracion ? 'DEMOSTRACIÓN · ' : '' }}Imprimir membresía distrital</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { margin: 1rem; color: #162b40; font: 14px/1.4 Arial, sans-serif; }
        header { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: 1rem; }
        h1 { font-size: 21px; margin: 0; }
        p { margin: .25rem 0 0; }
        button { padding: .5rem .9rem; font: inherit; }
        .tabla { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th { background-color: #edf2f7; }
        th, td { padding: .4rem .5rem; border: 1px solid #b7c5d3; overflow-wrap: anywhere; }
        @media print {
            body { margin: 0; font-size: 10pt; }
            button { display: none; }
            .tabla { overflow: visible; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <header>
        <div>
            <h1>Membresía distrital</h1>
            <p>IEMB · Distrito Kollasuyo</p>
            @if($demostracion)
                <p><strong>DEMOSTRACIÓN · Datos de prueba</strong></p>
            @endif
        </div>
        <button type="button" onclick="window.print()">Imprimir listado</button>
    </header>
    <div class="tabla">
        <table>
            <thead>
                <tr>
                    @foreach($columnas as $columna)
                        <th scope="col">{{ $columna }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($filas as $fila)
                    <tr>
                        @foreach($fila as $valor)
                            <td>{{ $valor }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($columnas) }}">No se encontraron miembros con los filtros seleccionados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>
