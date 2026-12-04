<?php

namespace App\Services;

use App\Models\Miembro;
use Generator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Phar;
use PharData;

class MembresiaExportacion
{
    public const COLUMNAS = ['N.º', 'Nombre completo', 'CI', 'Iglesia', 'Circuito', 'Categoría', 'Estado'];

    private const ANCHOS_PDF = [41, 213, 104, 138, 116, 110, 72];

    /**
     * @param  iterable<Miembro>  $miembros
     * @return Generator<int, list<int|string>>
     */
    public function filas(iterable $miembros): Generator
    {
        $numero = 0;
        foreach ($miembros as $miembro) {
            yield [
                ++$numero,
                $miembro->nombre_completo,
                $miembro->ci ?? '',
                $miembro->iglesia?->nombre ?? '',
                $miembro->iglesia?->circuito?->nombre ?? '',
                $miembro->categoria_display,
                ucfirst($miembro->estado),
            ];
        }
    }

    /** @param  iterable<list<int|string>>  $filas */
    public function excel(iterable $filas, bool $demostracion = false): string
    {
        $temporal = sys_get_temp_dir().DIRECTORY_SEPARATOR.Str::uuid().'.zip';

        try {
            $libro = new PharData($temporal, 0, null, Phar::ZIP);
            foreach ($this->componentesExcel($demostracion) as $ruta => $xml) {
                $libro->addFromString($ruta, $xml);
            }

            $tabla = $this->filaExcel(self::COLUMNAS, 1);
            $numero = 1;
            foreach ($filas as $fila) {
                $tabla .= $this->filaExcel($fila, ++$numero);
            }

            $libro->addFromString('xl/worksheets/sheet1.xml', <<<XML
                <?xml version="1.0" encoding="UTF-8"?>
                <worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
                    <dimension ref="A1:G{$numero}"/>
                    <sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>
                    <cols>
                        <col min="1" max="1" width="7" customWidth="1"/>
                        <col min="2" max="2" width="39" customWidth="1"/>
                        <col min="3" max="3" width="18" customWidth="1"/>
                        <col min="4" max="6" width="24" customWidth="1"/>
                        <col min="7" max="7" width="16" customWidth="1"/>
                    </cols>
                    <sheetData>{$tabla}</sheetData>
                    <autoFilter ref="A1:G{$numero}"/>
                </worksheet>
                XML);

            return File::get($temporal);
        } finally {
            unset($libro);
            if (is_file($temporal)) {
                Phar::unlinkArchive($temporal);
            }
        }
    }

    /** @return array<string, string> */
    private function componentesExcel(bool $demostracion): array
    {
        $nombreHoja = $demostracion ? 'Membresía - DEMOSTRACIÓN' : 'Membresía';

        return [
            '[Content_Types].xml' => <<<'XML'
                <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                    <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                    <Default Extension="xml" ContentType="application/xml"/>
                    <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                    <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                    <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
                </Types>
                XML,
            '_rels/.rels' => <<<'XML'
                <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
                </Relationships>
                XML,
            'xl/workbook.xml' => <<<XML
                <workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
                    <bookViews><workbookView activeTab="0"/></bookViews>
                    <sheets><sheet name="{$nombreHoja}" sheetId="1" r:id="rId1"/></sheets>
                </workbook>
                XML,
            'xl/_rels/workbook.xml.rels' => <<<'XML'
                <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
                    <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
                </Relationships>
                XML,
            'xl/styles.xml' => <<<'XML'
                <styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
                    <fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>
                    <fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1A3A5C"/><bgColor indexed="64"/></patternFill></fill></fills>
                    <borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
                    <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
                    <cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>
                    <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
                </styleSheet>
                XML,
        ];
    }

    /** @param  list<int|string>  $fila */
    private function filaExcel(array $fila, int $numero): string
    {
        $celdas = '';
        $estilo = $numero === 1 ? ' s="1"' : '';
        foreach ($fila as $columna => $valor) {
            $referencia = chr(65 + $columna).$numero;
            if (is_int($valor)) {
                $celdas .= "<c r=\"{$referencia}\"><v>{$valor}</v></c>";

                continue;
            }

            $texto = preg_replace('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $valor) ?? '';
            $texto = htmlspecialchars($texto, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $celdas .= "<c r=\"{$referencia}\"{$estilo} t=\"inlineStr\"><is><t xml:space=\"preserve\">{$texto}</t></is></c>";
        }

        return "<row r=\"{$numero}\">{$celdas}</row>";
    }

    /** @param  iterable<list<int|string>>  $filas */
    public function pdf(iterable $filas, bool $demostracion = false): string
    {
        $objetos = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>',
        ];
        $paginas = [];
        $contenido = $this->cabeceraPdf(1, $demostracion);
        $vertical = 488;
        $sinRegistros = true;

        foreach ($filas as $fila) {
            $sinRegistros = false;
            $lineas = [];
            foreach ($fila as $columna => $valor) {
                $maximo = (int) floor((self::ANCHOS_PDF[$columna] - 12) / 4.8);
                $texto = mb_convert_encoding((string) $valor, 'Windows-1252', 'UTF-8');
                $lineas[] = explode("\n", wordwrap(strtr($texto, ["\n" => ' ', "\r" => ' ', "\t" => ' ']), $maximo, "\n", true));
            }

            $alto = 9 + 10 * max(array_map('count', $lineas));
            if ($vertical - $alto < 32) {
                $paginas[] = $this->agregarPaginaPdf($objetos, $contenido);
                $contenido = $this->cabeceraPdf(count($paginas) + 1, $demostracion);
                $vertical = 488;
            }

            $horizontal = 30;
            foreach ($lineas as $columna => $textos) {
                foreach ($textos as $indice => $linea) {
                    $contenido .= $this->textoPdf($horizontal, $vertical - 10 - 10 * $indice, 8, $linea);
                }
                $horizontal += self::ANCHOS_PDF[$columna];
            }

            $vertical -= $alto;
            $contenido .= "0.87 0.90 0.93 RG 24 {$vertical} m 818 {$vertical} l S\n";
        }

        if ($sinRegistros) {
            $contenido .= $this->textoPdf(30, 462, 10, 'No se encontraron miembros con los filtros seleccionados.');
        }

        $paginas[] = $this->agregarPaginaPdf($objetos, $contenido);
        $hijos = implode(' ', $paginas);
        $objetos[2] = '<< /Type /Pages /Count '.count($paginas)." /Kids [{$hijos}] >>";

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $xref = "0000000000 65535 f \n";
        foreach ($objetos as $id => $objeto) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= "{$id} 0 obj\n{$objeto}\nendobj\n";
        }
        $offset = strlen($pdf);
        $cantidad = count($objetos) + 1;

        return $pdf."xref\n0 {$cantidad}\n{$xref}trailer\n<< /Size {$cantidad} /Root 1 0 R >>\nstartxref\n{$offset}\n%%EOF\n";
    }

    private function cabeceraPdf(int $pagina, bool $demostracion): string
    {
        $contenido = $this->textoPdf(24, 555, 17, mb_convert_encoding('Membresía distrital', 'Windows-1252', 'UTF-8'));
        $contenido .= $this->textoPdf(24, 534, 10, 'IEMB - Distrito Kollasuyo');
        if ($demostracion) {
            $contenido .= $this->textoPdf(350, 534, 10, mb_convert_encoding('DEMOSTRACIÓN - Datos de prueba', 'Windows-1252', 'UTF-8'), '0.54 0.14 0.09');
        }
        $contenido .= $this->textoPdf(740, 534, 9, mb_convert_encoding("Página {$pagina}", 'Windows-1252', 'UTF-8'));
        $contenido .= "0.10 0.23 0.36 rg 24 490 794 24 re f\n";
        $horizontal = 30;
        foreach (self::COLUMNAS as $columna => $etiqueta) {
            $contenido .= $this->textoPdf($horizontal, 498, 8, mb_convert_encoding($etiqueta, 'Windows-1252', 'UTF-8'), '1 1 1');
            $horizontal += self::ANCHOS_PDF[$columna];
        }

        return $contenido;
    }

    /** @param  array<int, string>  $objetos */
    private function agregarPaginaPdf(array &$objetos, string $contenido): string
    {
        $flujo = count($objetos) + 1;
        $objetos[$flujo] = '<< /Length '.strlen($contenido)." >>\nstream\n{$contenido}endstream";
        $pagina = $flujo + 1;
        $objetos[$pagina] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595]'
            ." /Resources << /Font << /F1 3 0 R >> >> /Contents {$flujo} 0 R >>";

        return "{$pagina} 0 R";
    }

    private function textoPdf(int $x, int $y, int $tamano, string $texto, string $color = '0.08 0.18 0.29'): string
    {
        $hexadecimal = bin2hex($texto);

        return "BT /F1 {$tamano} Tf {$color} rg {$x} {$y} Td <{$hexadecimal}> Tj ET\n";
    }
}
