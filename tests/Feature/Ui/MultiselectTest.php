<?php

namespace Tests\Feature\Ui;

use Livewire\Component;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * <x-ui.multiselect>: selección múltiple con casillas (filtros de
 * /estadisticas). Sin base de datos.
 */
class MultiselectTest extends TestCase
{
    /** Componente de prueba; las opciones y atributos van por static. */
    private function componente(): Component
    {
        return new class extends Component
        {
            public static mixed $opciones = [];

            public static string $extra = '';

            public array $valores = [];

            public $busqueda = '';

            public function render(): string
            {
                return '<div><x-ui.multiselect nombre="valores" wire:model.live="valores" :elegidos="$valores" '
                    .':opciones="$this->opciones()" '.static::$extra.' /></div>';
            }

            public function opciones(): mixed
            {
                return static::$opciones;
            }
        };
    }

    private function html(mixed $opciones, string $extra = '', array $valores = []): string
    {
        $componente = $this->componente();
        $componente::$opciones = $opciones;
        $componente::$extra = $extra;

        return html_entity_decode(Livewire::test($componente)->set('valores', $valores)->html());
    }

    public function test_cada_opcion_es_una_casilla_enlazada_al_array(): void
    {
        $html = $this->html([3 => 'Central', 7 => 'Norte']);

        $this->assertStringContainsString('type="checkbox"', $html);
        $this->assertStringContainsString('wire:model.live="valores"', $html);
        $this->assertStringContainsString('value="3"', $html);
        $this->assertStringContainsString('value="7"', $html);
        // Nunca un <select> nativo (spec 16)
        $this->assertStringNotContainsString('<select', $html);
    }

    public function test_sin_nada_elegido_muestra_el_texto_vacio(): void
    {
        $html = $this->html([1 => 'Central'], 'vacio="Todos los depósitos"');

        $this->assertStringContainsString('Todos los depósitos', $html);
    }

    public function test_con_uno_elegido_muestra_su_nombre_y_con_varios_el_resumen(): void
    {
        $uno = $this->html([1 => 'Central', 2 => 'Norte'], 'plural="depósitos"', [1]);
        $this->assertStringContainsString('Central', $uno);
        $this->assertStringNotContainsString('depósitos seleccionados', $uno);

        $varios = $this->html([1 => 'Central', 2 => 'Norte'], 'plural="depósitos"', [1, 2]);
        $this->assertStringContainsString('2 depósitos seleccionados', $varios);
    }

    public function test_el_genero_femenino_concuerda_el_resumen(): void
    {
        $html = $this->html([1 => 'Áridos', 2 => 'Bolsas'], 'plural="categorías" genero="f"', [1, 2]);

        $this->assertStringContainsString('2 categorías seleccionadas', $html);
    }

    public function test_con_varios_elegidos_hay_un_chip_por_valor_con_su_boton_de_quitar(): void
    {
        $html = $this->html([1 => 'Central', 2 => 'Norte'], '', [1, 2]);

        $this->assertStringContainsString('Quitar Central', $html);
        $this->assertStringContainsString('Quitar Norte', $html);
    }

    public function test_ordena_alfabeticamente_ignorando_tildes_en_modo_lista(): void
    {
        $html = $this->html([1 => 'Zapatos', 2 => 'Áridos']);

        // Se comparan las casillas (el JSON de Alpine escapa los acentos).
        $this->assertLessThan(strpos($html, 'title="Zapatos"'), strpos($html, 'title="Áridos"'));
    }

    public function test_con_mas_de_diez_opciones_aparece_el_buscador(): void
    {
        $pocas = $this->html(array_combine(range(1, 5), array_map(fn ($n) => "Op $n", range(1, 5))));
        $this->assertStringNotContainsString('placeholder="Buscar..."', $pocas);

        $muchas = $this->html(array_combine(range(1, 12), array_map(fn ($n) => "Op $n", range(1, 12))));
        $this->assertStringContainsString('placeholder="Buscar..."', $muchas);
    }

    public function test_el_modo_servidor_manda_lo_tipeado_a_la_propiedad_de_busqueda(): void
    {
        $html = $this->html(
            [['id' => 10, 'nombre' => 'Perez Juan', 'detalle' => 'Legajo 10']],
            'buscar-en="busqueda"',
        );

        $this->assertStringContainsString('placeholder="Buscar..."', $html);
        $this->assertStringContainsString("'busqueda'", $html);
        $this->assertStringContainsString('Legajo 10', $html);
    }

    public function test_el_modo_servidor_nombra_lo_elegido_con_las_etiquetas(): void
    {
        // El empleado elegido no está entre los resultados de la búsqueda:
        // el nombre sale de `etiquetas`.
        $componente = $this->componente();
        $componente::$opciones = [['id' => 99, 'nombre' => 'Otro Empleado']];
        $componente::$extra = 'buscar-en="busqueda" :etiquetas="[10 => \'Perez Juan\', 11 => \'Gomez Ana\']"';

        $html = html_entity_decode(Livewire::test($componente)->set('valores', [10, 11])->html());

        $this->assertStringContainsString('Perez Juan', $html);
        $this->assertStringContainsString('Gomez Ana', $html);
    }
}
