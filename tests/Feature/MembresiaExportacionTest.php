<?php

namespace Tests\Feature;

use App\Models\Iglesia;
use App\Models\Miembro;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Phar;
use PharData;
use Tests\TestCase;

class MembresiaExportacionTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_numbers_continue_on_page_two_and_downloads_keep_the_applied_filters(): void
    {
        $distrito = User::factory()->distrito()->create();
        $iglesia = Iglesia::factory()->create();
        Miembro::factory()->for($iglesia)->count(22)->sequence(
            ...array_map(fn (int $numero) => [
                'nombres' => 'Registro',
                'apellidos' => sprintf('Prueba %02d', $numero),
            ], range(1, 22)),
        )->create();
        Miembro::factory()->for($iglesia)->create(['apellidos' => 'Prueba excluida', 'estado' => 'inactivo']);

        $respuesta = $this->actingAs($distrito)->get(route('membresia.index', [
            'page' => 2,
            'iglesia_id' => $iglesia->id,
            'estado' => 'activo',
            'buscar' => 'Prueba',
        ]));

        $respuesta->assertOk()->assertSee('Mostrando 21–22 de 22 registros');
        $documento = new DOMDocument;
        $documento->loadHTML($respuesta->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($documento);
        $numeros = $xpath->query('//td[contains(@class, "registro-membresia-numero")]');
        $this->assertSame(['21', '22'], array_map(static fn ($celda): string => $celda->textContent, iterator_to_array($numeros)));
        $enlaces = $xpath->query('//a[contains(@href, "membresia/exportar")]');
        $this->assertCount(3, $enlaces);
        foreach ($enlaces as $enlace) {
            parse_str(parse_url($enlace->getAttribute('href'), PHP_URL_QUERY), $parametros);
            $this->assertSame(['iglesia_id' => (string) $iglesia->id, 'estado' => 'activo', 'buscar' => 'Prueba'], $parametros);
        }
    }

    public function test_excel_exports_all_filtered_rows_as_text_where_appropriate(): void
    {
        $distrito = User::factory()->distrito()->create();
        $iglesia = Iglesia::factory()->create();
        Miembro::factory()->for($iglesia)->create([
            'nombres' => '=Ángela & Luis', 'apellidos' => 'Pérez', 'ci' => '001203',
        ]);
        Miembro::factory()->for($iglesia)->create([
            'nombres' => 'Otro miembro', 'estado' => 'transferido',
        ]);

        $respuesta = $this->actingAs($distrito)->get(route('membresia.exportar', [
            'formato' => 'xlsx', 'iglesia_id' => $iglesia->id, 'estado' => 'activo', 'page' => 5,
        ]));

        $respuesta->assertOk()
            ->assertDownload('membresia-kollasuyo.xlsx')
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $archivo = sys_get_temp_dir().DIRECTORY_SEPARATOR.Str::uuid().'.zip';
        file_put_contents($archivo, $respuesta->getContent());
        try {
            $libro = new PharData($archivo);
            $hoja = simplexml_load_string($libro['xl/worksheets/sheet1.xml']->getContent());
            $this->assertCount(2, $hoja->sheetData->row);
            $this->assertSame('1', (string) $hoja->sheetData->row[1]->c[0]->v);
            $this->assertSame('inlineStr', (string) $hoja->sheetData->row[1]->c[1]['t']);
            $this->assertSame('=Ángela & Luis Pérez', (string) $hoja->sheetData->row[1]->c[1]->is->t);
            $this->assertSame('001203', (string) $hoja->sheetData->row[1]->c[2]->is->t);
        } finally {
            unset($libro);
            Phar::unlinkArchive($archivo);
        }
    }

    public function test_pdf_is_paginated_and_never_exports_records_outside_the_circuit_or_filter(): void
    {
        $iglesia = Iglesia::factory()->create();
        $externa = Iglesia::factory()->create();
        $circuito = User::factory()->circuito()->create(['circuito_id' => $iglesia->circuito_id]);
        Miembro::factory()->for($iglesia)->count(29)->create(['nombres' => 'Incluído', 'apellidos' => 'Permitido']);
        Miembro::factory()->for($iglesia)->create(['nombres' => 'Excluido', 'apellidos' => 'Inactivo', 'estado' => 'inactivo']);
        Miembro::factory()->for($externa)->create(['nombres' => 'Excluido', 'apellidos' => 'Otro circuito']);

        $respuesta = $this->actingAs($circuito)->get(route('membresia.exportar', ['formato' => 'pdf', 'estado' => 'activo']));

        $respuesta->assertOk()->assertDownload('membresia-kollasuyo.pdf')->assertHeader('Content-Type', 'application/pdf');
        $pdf = $respuesta->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('/Count 2 /Kids', $pdf);
        $this->assertSame(29, substr_count($pdf, bin2hex(mb_convert_encoding('Incluído Permitido', 'Windows-1252', 'UTF-8'))));
        $this->assertStringNotContainsString(bin2hex('Excluido'), $pdf);

        $this->get(route('membresia.exportar', ['formato' => 'pdf', 'iglesia_id' => $externa->id]))
            ->assertOk()
            ->assertSee(bin2hex('No se encontraron miembros con los filtros seleccionados.'), false);
    }

    public function test_print_view_uses_the_same_local_scope_and_filters(): void
    {
        $iglesia = Iglesia::factory()->create();
        $externa = Iglesia::factory()->create();
        $local = User::factory()->local()->create(['iglesia_id' => $iglesia->id]);
        Miembro::factory()->for($iglesia)->create(['nombres' => 'Permitida', 'apellidos' => 'Local', 'categoria' => 'miembro_pleno']);
        Miembro::factory()->for($iglesia)->create(['nombres' => 'Categoría', 'apellidos' => 'Fuera', 'categoria' => 'nino']);
        Miembro::factory()->for($externa)->create(['nombres' => 'Iglesia', 'apellidos' => 'Ajena']);

        $respuesta = $this->actingAs($local)->get(route('membresia.exportar', [
            'formato' => 'imprimir', 'iglesia_id' => $externa->id, 'categoria' => 'miembro_pleno',
        ]));

        $respuesta->assertOk()
            ->assertSee('Permitida Local')
            ->assertDontSee('Iglesia Ajena')
            ->assertDontSee('Categoría Fuera')
            ->assertSee('Imprimir listado');
        $this->assertStringContainsString('no-store', $respuesta->headers->get('Cache-Control'));
    }

    public function test_all_download_formats_require_active_users_with_membership_scope(): void
    {
        $sinIglesia = User::factory()->local()->create(['iglesia_id' => null]);
        $inactivo = User::factory()->distrito()->create(['estado' => 'inactivo']);

        foreach (['xlsx', 'pdf', 'imprimir'] as $formato) {
            $ruta = route('membresia.exportar', ['formato' => $formato]);
            $this->get($ruta)->assertRedirect(route('login'));
        }

        foreach (['xlsx', 'pdf', 'imprimir'] as $formato) {
            $ruta = route('membresia.exportar', ['formato' => $formato]);
            $this->actingAs($sinIglesia)->get($ruta)->assertForbidden();
        }

        foreach (['xlsx', 'pdf', 'imprimir'] as $formato) {
            $ruta = route('membresia.exportar', ['formato' => $formato]);
            $this->actingAs($inactivo)->get($ruta)->assertRedirect(route('login'));
        }
    }

    public function test_demo_exports_are_identified_and_legacy_member_states_are_filterable(): void
    {
        config(['sigem.demo_mode' => true]);
        $distrito = User::factory()->distrito()->create();
        Miembro::factory()->create(['nombres' => 'Registro', 'apellidos' => 'Histórico', 'estado' => 'fallecido']);
        $filtro = ['estado' => 'fallecido'];

        $this->actingAs($distrito)->get(route('membresia.index', $filtro))
            ->assertOk()
            ->assertSee('Registro Histórico');
        $this->get(route('membresia.exportar', ['formato' => 'imprimir'] + $filtro))
            ->assertOk()
            ->assertSee('DEMOSTRACIÓN · Datos de prueba');
        $this->get(route('membresia.exportar', ['formato' => 'pdf'] + $filtro))
            ->assertDownload('demostracion_membresia-kollasuyo.pdf')
            ->assertSee(bin2hex(mb_convert_encoding('DEMOSTRACIÓN', 'Windows-1252', 'UTF-8')), false);
        $this->get(route('membresia.exportar', ['formato' => 'xlsx'] + $filtro))
            ->assertDownload('demostracion_membresia-kollasuyo.xlsx');
    }
}
