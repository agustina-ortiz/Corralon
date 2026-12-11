<?php

namespace App\Livewire;

use App\Models\Insumo;
use App\Models\Maquinaria;
use App\Models\Vehiculo;
use App\Models\Chofer;
use App\Models\Evento;
use App\Models\Corralon;
use App\Models\Deposito;
use App\Models\CategoriaInsumo;
use App\Models\CategoriaMaquinaria;
use App\Models\MovimientoInsumo;
use App\Models\TipoMovimiento;
use App\Models\Secretaria;
use App\Models\Area;
use App\Models\EmpleadoMunicipal;
use App\Support\GraficoPng;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use App\Livewire\Traits\ConfirmaDescarte;
use App\Livewire\Traits\EnviaToasts;
use Livewire\Component;

class Estadisticas extends Component
{
    use EnviaToasts;
    use ConfirmaDescarte;

    // Filtros globales de la solapa
    public $filtro_corralon = '';
    /** Multi-selección: IDs de depósitos a incluir (vacío = todos los permitidos) */
    public array $filtro_deposito = [];
    public $fecha_desde = '';
    public $fecha_hasta = '';
    /** Multi-selección: IDs de categorías de insumo (vacío = todas) */
    public array $filtro_categoria_insumo = [];
    /** Multi-selección: IDs de categorías de maquinaria (vacío = todas) */
    public array $filtro_categoria_maquinaria = [];
    /** Multi-selección: IDs de tipos de movimiento a incluir (vacío = todos) */
    public array $filtro_tipo_movimiento = [];

    // Destino de los movimientos: tipo (vehículo/evento/empleado/secretaría) + registro concreto.
    // Para secretaría se habilita además el filtro de área.
    public $filtro_tipo_destino = '';      // '', 'vehiculo', 'evento', 'empleado', 'secretaria'
    public $filtro_destino_id = '';        // id del registro elegido (secretaría => id_secretaria)
    /** Multi-selección: legajos elegidos cuando el tipo de destino es Empleado */
    public array $filtro_destino_legajos = [];
    public $filtro_destino_busqueda = '';  // texto del buscador del desplegable
    public $filtro_area = '';

    /** Tipos de destino disponibles en el filtro. */
    public const TIPOS_DESTINO = [
        'vehiculo'   => 'Vehículo',
        'evento'     => 'Evento',
        'empleado'   => 'Empleado',
        'secretaria' => 'Secretaría',
    ];

    /** Página actual del widget paginado "Insumos por stock" */
    public int $pagina_ins_stock = 1;
    public const INS_STOCK_POR_PAGINA = 10;

    /** Página actual del widget paginado "Insumos más movidos" */
    public int $pagina_mov_insumos = 1;
    public const MOV_INSUMOS_POR_PAGINA = 10;

    // Modal "Personalizar"
    public bool $modalPersonalizar = false;
    public array $seleccionWidgets = [];

    public function updatingFiltroCorralon(): void
    {
        $this->filtro_deposito = [];
    }

    /** Al cambiar el tipo de destino se descarta el registro elegido y el área. */
    public function updatingFiltroTipoDestino(): void
    {
        $this->filtro_destino_id = '';
        $this->filtro_destino_legajos = [];
        $this->filtro_destino_busqueda = '';
        $this->filtro_area = '';
    }

    /** Elige un registro concreto de destino desde el desplegable con buscador. */
    public function seleccionarDestino($id): void
    {
        $this->filtro_destino_id = (string) $id;
        $this->filtro_area = '';
        $this->resetPaginasWidgets();
    }

    /** La X del combobox de destino lo deja en '': mismo efecto que limpiarDestino(). */
    public function updatedFiltroDestinoId($valor): void
    {
        if ((string) $valor === '') {
            $this->limpiarDestino();
        }
    }

    /** Vuelve el destino a "todos" dentro del tipo elegido. */
    public function limpiarDestino(): void
    {
        $this->filtro_destino_id = '';
        $this->filtro_destino_legajos = [];
        $this->filtro_destino_busqueda = '';
        $this->filtro_area = '';
        $this->resetPaginasWidgets();
    }

    /** Vuelve todos los widgets paginados a la primera página. */
    private function resetPaginasWidgets(): void
    {
        $this->pagina_ins_stock = 1;
        $this->pagina_mov_insumos = 1;
    }

    /** Cualquier cambio de filtro vuelve los widgets paginados a la primera página. */
    public function updated($name): void
    {
        if (str_starts_with($name, 'filtro_') || str_starts_with($name, 'fecha_')) {
            $this->resetPaginasWidgets();
        }
    }

    /**
     * Limpia un filtro de multi-selección: devuelve sus valores sin vacíos ni
     * repetidos. Array vacío = sin filtro (todos).
     */
    private function seleccion(array $valores, bool $enteros = true): array
    {
        $limpios = array_filter($valores, fn($v) => $v !== null && $v !== '');
        if ($enteros) {
            $limpios = array_map('intval', $limpios);
        }
        return array_values(array_unique($limpios));
    }

    /** IDs (int) de tipos de movimiento seleccionados; array vacío = sin filtro. */
    private function tiposMovimientoSeleccionados(): array
    {
        return $this->seleccion($this->filtro_tipo_movimiento);
    }

    /** IDs (int) de depósitos elegidos en el filtro; array vacío = sin filtro. */
    private function depositosSeleccionados(): array
    {
        return $this->seleccion($this->filtro_deposito);
    }

    /** IDs (int) de categorías de insumo elegidas; array vacío = sin filtro. */
    private function categoriasInsumoSeleccionadas(): array
    {
        return $this->seleccion($this->filtro_categoria_insumo);
    }

    /** IDs (int) de categorías de maquinaria elegidas; array vacío = sin filtro. */
    private function categoriasMaquinariaSeleccionadas(): array
    {
        return $this->seleccion($this->filtro_categoria_maquinaria);
    }

    /** Legajos elegidos cuando el destino es Empleado; array vacío = todos. */
    private function legajosSeleccionados(): array
    {
        return $this->seleccion($this->filtro_destino_legajos);
    }

    /** Navegación del widget paginado "Insumos por stock". */
    public function irAPaginaInsStock(int $pagina): void
    {
        $this->pagina_ins_stock = max(1, $pagina);
    }

    /** Navegación del widget paginado "Insumos más movidos". */
    public function irAPaginaMovInsumos(int $pagina): void
    {
        $this->pagina_mov_insumos = max(1, $pagina);
    }

    public function limpiarFiltros(): void
    {
        $this->filtro_corralon = '';
        $this->filtro_deposito = [];
        $this->fecha_desde = '';
        $this->fecha_hasta = '';
        $this->filtro_categoria_insumo = [];
        $this->filtro_categoria_maquinaria = [];
        $this->filtro_tipo_movimiento = [];
        $this->filtro_tipo_destino = '';
        $this->filtro_destino_id = '';
        $this->filtro_destino_legajos = [];
        $this->filtro_destino_busqueda = '';
        $this->filtro_area = '';
        $this->resetPaginasWidgets();
    }

    public function abrirModalPersonalizar(): void
    {
        $this->seleccionWidgets = Auth::user()->estadisticasActivas();
        $this->modalPersonalizar = true;
        $this->marcarFormularioLimpio();
    }

    protected function camposFormulario(): array
    {
        return ['seleccionWidgets'];
    }

    public function cerrarFormulario(): void
    {
        $this->modalPersonalizar = false;
    }

    public function guardarPreferencias(): void
    {
        $user = Auth::user();
        $user->estadisticas_widgets = array_values($this->seleccionWidgets);
        $user->save();
        $this->modalPersonalizar = false;
    }

    // ================================================================
    // HELPERS DE PERMISOS + FILTROS
    // ================================================================

    /**
     * IDs de depósitos a considerar para un módulo, combinando los permisos
     * del usuario con los filtros de corralón/depósito seleccionados.
     */
    private function depositosConstraint(string $modulo): array
    {
        $user = Auth::user();
        $permitidos = $user->getDepositosPermitidosParaModulo($modulo); // admin => todos

        if ($elegidos = $this->depositosSeleccionados()) {
            return array_values(array_intersect($permitidos, $elegidos));
        }

        if ($this->filtro_corralon) {
            $delCorralon = Deposito::where('id_corralon', $this->filtro_corralon)->pluck('id')->toArray();
            return array_values(array_intersect($permitidos, $delCorralon));
        }

        return $permitidos;
    }

    /** Query base de insumos: permisos + corralón/depósito + categoría. */
    private function insumosQuery()
    {
        return Insumo::whereIn('id_deposito', $this->depositosConstraint('insumos'))
            ->when($this->categoriasInsumoSeleccionadas(), fn($q, $cats) => $q->whereIn('id_categoria', $cats));
    }

    /** Query base de maquinarias: permisos + corralón/depósito + categoría. */
    private function maquinariasQuery()
    {
        return Maquinaria::whereIn('id_deposito', $this->depositosConstraint('maquinarias'))
            ->when($this->categoriasMaquinariaSeleccionadas(), fn($q, $cats) => $q->whereIn('id_categoria_maquinaria', $cats));
    }

    private function rangoFechas(): array
    {
        return [
            $this->fecha_desde ? Carbon::parse($this->fecha_desde)->startOfDay() : null,
            $this->fecha_hasta ? Carbon::parse($this->fecha_hasta)->endOfDay() : null,
        ];
    }

    // ================================================================
    // CÁLCULO DE WIDGETS
    // ================================================================

    /**
     * Devuelve el payload de un widget: ['tipo','titulo','data','decimales'].
     */
    private function calcular(string $key, array $cfg, &$movsCache): array
    {
        $payload = [
            'tipo'      => $cfg['chart'],
            'titulo'    => $cfg['label'],
            'decimales' => 0,
            'data'      => [],
            'max'        => null,  // escala fija de las barras (widgets paginados)
            'paginacion' => null,  // ['pagina','total_paginas','total','desde','hasta','metodo']
        ];

        switch ($key) {

            // ---------- INSUMOS ----------
            case 'ins_categoria':
                $insumos = $this->insumosQuery()->with('categoriaInsumo')->get();
                $payload['data'] = $insumos
                    ->groupBy(fn($i) => $i->categoriaInsumo->nombre ?? 'Sin categoría')
                    ->map(fn($g, $l) => ['label' => $l, 'value' => $g->count()])
                    ->sortByDesc('value')->values()->all();
                break;

            case 'ins_estado_stock':
                $insumos = $this->insumosQuery()->get();
                $sin =$insumos->filter(fn($i) => (float) $i->stock_actual <= 0)->count();
                $bajo = $insumos->filter(fn($i) => (float) $i->stock_actual > 0 && (float) $i->stock_actual < (float) $i->stock_minimo)->count();
                $ok = $insumos->count() - $sin - $bajo;
                $payload['data'] = [
                    ['label' => 'OK',           'value' => $ok],
                    ['label' => 'Bajo mínimo',  'value' => $bajo],
                    ['label' => 'Sin stock',    'value' => $sin],
                ];
                break;

            case 'ins_top_stock':
                // Muestra TODOS los insumos ordenados por stock, paginados de a 10.
                $payload['decimales'] = 2;
                $porPagina    = self::INS_STOCK_POR_PAGINA;
                $total        = $this->insumosQuery()->count();
                $totalPaginas = max(1, (int) ceil($total / $porPagina));
                $pagina       = min(max(1, $this->pagina_ins_stock), $totalPaginas);
                $this->pagina_ins_stock = $pagina;

                $payload['data'] = $this->insumosQuery()
                    ->orderByDesc('stock_actual')->orderBy('id')
                    ->skip(($pagina - 1) * $porPagina)->take($porPagina)->get()
                    ->map(fn($i) => ['label' => $i->insumo, 'value' => (float) $i->stock_actual])
                    ->all();

                // Escala global: las barras son comparables entre páginas
                $payload['max'] = (float) ($this->insumosQuery()->max('stock_actual') ?: 1);
                $payload['paginacion'] = [
                    'pagina'        => $pagina,
                    'total_paginas' => $totalPaginas,
                    'total'         => $total,
                    'desde'         => $total ? (($pagina - 1) * $porPagina) + 1 : 0,
                    'hasta'         => min($pagina * $porPagina, $total),
                    'metodo'        => 'irAPaginaInsStock',
                ];
                break;

            case 'ins_unidad':
                $insumos = $this->insumosQuery()->get();
                $payload['data'] = $insumos
                    ->groupBy(fn($i) => $i->unidad ?: 'Sin unidad')
                    ->map(fn($g, $l) => ['label' => $l, 'value' => $g->count()])
                    ->sortByDesc('value')->values()->all();
                break;

            case 'ins_stock_deposito':
                $payload['decimales'] = 2;
                $insumos = $this->insumosQuery()->with('deposito')->get();
                $payload['data'] = $insumos
                    ->groupBy(fn($i) => $i->deposito->deposito ?? 'Sin depósito')
                    ->map(fn($g, $l) => ['label' => $l, 'value' => $g->sum(fn($i) => (float) $i->stock_actual)])
                    ->sortByDesc('value')->values()->all();
                break;

            // ---------- MAQUINARIAS ----------
            case 'maq_categoria':
                $maqs = $this->maquinariasQuery()->with('categoriaMaquinaria')->get();
                $payload['data'] = $maqs
                    ->groupBy(fn($m) => $m->categoriaMaquinaria->nombre ?? 'Sin categoría')
                    ->map(fn($g, $l) => ['label' => $l, 'value' => $g->count()])
                    ->sortByDesc('value')->values()->all();
                break;

            case 'maq_disponibilidad':
                $maqs = $this->maquinariasQuery()->get();
                $total = (int) $maqs->sum('cantidad');
                $disp = (int) $maqs->sum(fn($m) => (int) $m->cantidad_disponible);
                $asig = max(0, $total - $disp);
                $payload['data'] = [
                    ['label' => 'Disponibles',        'value' => $disp],
                    ['label' => 'Asignadas / en uso', 'value' => $asig],
                ];
                break;

            case 'maq_deposito':
                $maqs = $this->maquinariasQuery()->with('deposito')->get();
                $payload['data'] = $maqs
                    ->groupBy(fn($m) => $m->deposito->deposito ?? 'Sin depósito')
                    ->map(fn($g, $l) => ['label' => $l, 'value' => (int) $g->sum('cantidad')])
                    ->sortByDesc('value')->values()->all();
                break;

            // ---------- VEHÍCULOS ----------
            case 'veh_estado':
                $vehs = $this->vehiculosFiltrados();
                $payload['data'] = $vehs
                    ->groupBy(fn($v) => $v->estado ?: 'Sin estado')
                    ->map(fn($g, $l) => ['label' => $l, 'value' => $g->count()])
                    ->sortByDesc('value')->values()->all();
                break;

            case 'veh_secretaria':
                $vehs = $this->vehiculosFiltrados()->load('secretaria');
                $payload['data'] = $vehs
                    ->groupBy(fn($v) => $v->secretaria->secretaria ?? 'Sin secretaría')
                    ->map(fn($g, $l) => ['label' => $l, 'value' => $g->count()])
                    ->sortByDesc('value')->values()->all();
                break;

            case 'veh_combustible':
                $vehs = $this->vehiculosFiltrados();
                $payload['data'] = $vehs
                    ->groupBy(fn($v) => $v->tipo_combustible ?: 'Sin dato')
                    ->map(fn($g, $l) => ['label' => $l, 'value' => $g->count()])
                    ->sortByDesc('value')->values()->all();
                break;

            case 'veh_vtv':
                $vehs = $this->vehiculosFiltrados();
                $hoy = Carbon::today();
                $limite = Carbon::today()->addDays(30);
                $sinDato = $vehs->filter(fn($v) => !$v->vencimiento_vtv)->count();
                $vencida = $vehs->filter(fn($v) => $v->vencimiento_vtv && $v->vencimiento_vtv->lt($hoy))->count();
                $porVencer = $vehs->filter(fn($v) => $v->vencimiento_vtv && $v->vencimiento_vtv->gte($hoy) && $v->vencimiento_vtv->lte($limite))->count();
                $alDia = $vehs->count() - $sinDato - $vencida - $porVencer;
                $payload['data'] = [
                    ['label' => 'Al día',      'value' => $alDia],
                    ['label' => 'Por vencer',  'value' => $porVencer],
                    ['label' => 'Vencida',     'value' => $vencida],
                    ['label' => 'Sin dato',    'value' => $sinDato],
                ];
                break;

            // ---------- MOVIMIENTOS ----------
            case 'mov_entrada_salida':
                $movs = $this->movimientos($movsCache);
                [$desde, $hasta] = $this->rangoFechas();
                $fin = $hasta ? $hasta->copy()->startOfMonth() : Carbon::now()->startOfMonth();
                $ini = $desde ? $desde->copy()->startOfMonth() : $fin->copy()->subMonths(5);
                // Limitar a un máximo razonable de barras
                if ($ini->diffInMonths($fin) > 23) $ini = $fin->copy()->subMonths(23);
                $meses = [];
                $cursor = $ini->copy();
                while ($cursor->lte($fin)) {
                    $meses[$cursor->format('Y-m')] = ['label' => $cursor->locale('es')->isoFormat('MMM YY'), 'entradas' => 0, 'salidas' => 0];
                    $cursor->addMonth();
                }
                foreach ($movs as $m) {
                    if (!$m->fecha) continue;
                    $k = $m->fecha->format('Y-m');
                    if (!isset($meses[$k])) continue;
                    $nombre = $m->tipoMovimiento->tipo_movimiento ?? '';
                    if (in_array($nombre, TipoMovimiento::NOMBRES_ENTRADA)) {
                        $meses[$k]['entradas'] += (float) $m->cantidad;
                    } elseif (in_array($nombre, TipoMovimiento::NOMBRES_SALIDA)) {
                        $meses[$k]['salidas'] += (float) $m->cantidad;
                    }
                }
                $payload['data'] = array_values($meses);
                break;

            case 'mov_tipo':
                $movs = $this->movimientos($movsCache);
                $payload['data'] = $movs
                    ->groupBy(fn($m) => $m->tipoMovimiento->tipo_movimiento ?? 'Sin tipo')
                    ->map(fn($g, $l) => ['label' => $l, 'value' => $g->count()])
                    ->sortByDesc('value')->values()->all();
                break;

            case 'mov_top_insumos':
                // Muestra TODOS los insumos movidos ordenados por cantidad, paginados de a 10.
                $payload['decimales'] = 2;
                $movs = $this->movimientos($movsCache);
                $ranking = $movs
                    ->groupBy(fn($m) => $m->insumo->insumo ?? 'Sin insumo')
                    ->map(fn($g, $l) => ['label' => $l, 'value' => (float) $g->sum('cantidad')])
                    ->sortByDesc('value')->values();

                $porPagina    = self::MOV_INSUMOS_POR_PAGINA;
                $total        = $ranking->count();
                $totalPaginas = max(1, (int) ceil($total / $porPagina));
                $pagina       = min(max(1, $this->pagina_mov_insumos), $totalPaginas);
                $this->pagina_mov_insumos = $pagina;

                $payload['data'] = $ranking->slice(($pagina - 1) * $porPagina, $porPagina)->values()->all();
                // Escala global: las barras son comparables entre páginas
                $payload['max'] = (float) ($ranking->max('value') ?: 1);
                $payload['paginacion'] = [
                    'pagina'        => $pagina,
                    'total_paginas' => $totalPaginas,
                    'total'         => $total,
                    'desde'         => $total ? (($pagina - 1) * $porPagina) + 1 : 0,
                    'hasta'         => min($pagina * $porPagina, $total),
                    'metodo'        => 'irAPaginaMovInsumos',
                ];
                break;

            case 'mov_destino':
                $movs = $this->movimientos($movsCache);
                $etiquetas = [
                    'vehiculo'   => 'Vehículos',
                    'evento'     => 'Eventos',
                    'empleado'   => 'Empleados',
                    'secretaria' => 'Secretarías',
                ];
                $payload['data'] = $movs
                    ->filter(fn($m) => isset($etiquetas[$m->tipo_referencia]))
                    ->groupBy('tipo_referencia')
                    ->map(fn($g, $l) => ['label' => $etiquetas[$l], 'value' => $g->count()])
                    ->sortByDesc('value')->values()->all();
                break;

            case 'mov_usuario':
                $movs = $this->movimientos($movsCache);
                $payload['data'] = $movs
                    ->groupBy(fn($m) => $m->usuario->name ?? 'Sin usuario')
                    ->map(fn($g, $l) => ['label' => $l, 'value' => $g->count()])
                    ->sortByDesc('value')->take(10)->values()->all();
                break;

            // ---------- CHOFERES / EVENTOS ----------
            case 'cho_licencias':
                $limite = Carbon::today()->addDays(60);
                $payload['data'] = Chofer::with('secretaria')
                    ->whereNotNull('vencimiento_licencia')
                    ->where('vencimiento_licencia', '<=', $limite)
                    ->orderBy('vencimiento_licencia')
                    ->get();
                break;

            case 'eve_por_mes':
                [$desde, $hasta] = $this->rangoFechas();
                $eventos = Evento::query()
                    ->when($desde, fn($q) => $q->whereDate('fecha', '>=', $desde))
                    ->when($hasta, fn($q) => $q->whereDate('fecha', '<=', $hasta))
                    ->get();
                $payload['data'] = $eventos
                    ->groupBy(fn($e) => $e->fecha->format('Y-m'))
                    ->map(fn($g, $k) => [
                        'label' => Carbon::createFromFormat('Y-m', $k)->locale('es')->isoFormat('MMM YY'),
                        'value' => $g->count(),
                        'orden' => $k,
                    ])
                    ->sortBy('orden')->take(-12)->values()
                    ->map(fn($x) => ['label' => $x['label'], 'value' => $x['value']])
                    ->all();
                break;
        }

        return $payload;
    }

    /**
     * ¿El widget tiene algo para mostrar con los filtros actuales?
     * Los que quedan vacíos no se renderizan (ocupan lugar y no informan nada).
     */
    private function tieneDatos(array $w): bool
    {
        switch ($w['tipo']) {
            case 'donut':
                return collect($w['data'])->sum(fn($d) => (float) ($d['value'] ?? 0)) > 0;

            case 'barras':
                // En modo paginado se muestran también los ítems en 0: alcanza con que haya ítems.
                return $w['paginacion']
                    ? ($w['paginacion']['total'] ?? 0) > 0
                    : collect($w['data'])->contains(fn($d) => (float) ($d['value'] ?? 0) > 0);

            case 'series':
                return collect($w['data'])->sum(fn($d) => (float) ($d['entradas'] ?? 0) + (float) ($d['salidas'] ?? 0)) > 0;

            case 'lista':
                return $w['data'] instanceof \Illuminate\Support\Collection
                    ? $w['data']->count() > 0
                    : count($w['data']) > 0;
        }

        return true;
    }

    /**
     * Vehículos filtrados por acceso (id_deposito o secretaría vía pivote
     * depositos_secretarias, ver Vehiculo::scopeEnDepositos) + filtros de
     * corralón/depósito. Acceso global (admin o permiso sin corralón) sin
     * filtros de ubicación => todos los vehículos.
     */
    private function vehiculosFiltrados()
    {
        $user = Auth::user();
        $query = Vehiculo::query();

        if (!$user->tieneAccesoGlobalAModulo('vehiculos') || $this->filtro_corralon || $this->depositosSeleccionados()) {
            $query->enDepositos($this->depositosConstraint('vehiculos'));
        }

        return $query->get();
    }

    /**
     * Colección de movimientos de insumos (con relaciones) filtrada por
     * permisos + corralón/depósito + rango de fechas. Cacheada por render.
     */
    private function movimientos(&$cache)
    {
        if ($cache !== null) return $cache;

        $insumoIds = Insumo::whereIn('id_deposito', $this->depositosConstraint('movimientos_insumos'))
            ->when($this->categoriasInsumoSeleccionadas(), fn($q, $cats) => $q->whereIn('id_categoria', $cats))
            ->pluck('id');
        [$desde, $hasta] = $this->rangoFechas();

        $cache = MovimientoInsumo::with(['tipoMovimiento', 'insumo:id,insumo', 'usuario:id,name'])
            ->whereIn('id_insumo', $insumoIds)
            ->when($this->tiposMovimientoSeleccionados(), fn($q, $tipos) => $q->whereIn('id_tipo_movimiento', $tipos))
            ->when($this->filtro_tipo_destino, fn($q) => $q->where('tipo_referencia', $this->filtro_tipo_destino))
            // Empleado admite varios legajos (multi-selección); el resto, uno solo.
            ->when($this->filtro_tipo_destino === 'empleado' ? $this->legajosSeleccionados() : [],
                fn($q, $legajos) => $q->whereIn('id_referencia', $legajos))
            ->when($this->filtro_tipo_destino && $this->filtro_tipo_destino !== 'empleado' && $this->filtro_destino_id !== '', function ($q) {
                // En secretaría el dato canónico es id_secretaria; en el resto, id_referencia.
                $this->filtro_tipo_destino === 'secretaria'
                    ? $q->where('id_secretaria', $this->filtro_destino_id)
                    : $q->where('id_referencia', $this->filtro_destino_id);
            })
            ->when($this->filtro_tipo_destino === 'secretaria' && $this->filtro_area, fn($q) => $q->where('area', $this->filtro_area))
            ->when($desde, fn($q) => $q->whereDate('fecha', '>=', $desde))
            ->when($hasta, fn($q) => $q->whereDate('fecha', '<=', $hasta))
            ->get();

        return $cache;
    }

    /**
     * Opciones del desplegable de destino según el tipo elegido, acotadas por
     * el texto del buscador. Devuelve una colección de ['id', 'label', 'detalle'].
     */
    private function opcionesDestino()
    {
        $b = trim((string) $this->filtro_destino_busqueda);

        switch ($this->filtro_tipo_destino) {
            case 'vehiculo':
                return Vehiculo::when($b, fn($q) => $q->where(fn($s) => $s
                        ->where('vehiculo', 'like', "%{$b}%")
                        ->orWhere('patente', 'like', "%{$b}%")
                        ->orWhere('marca_modelo', 'like', "%{$b}%")
                        ->orWhere('nro_patrimonio', 'like', "%{$b}%")))
                    ->orderBy('vehiculo')->limit(50)->get()
                    ->map(fn($v) => [
                        'id'      => $v->id,
                        'label'   => $v->vehiculo ?: ($v->marca_modelo ?: "Vehículo #{$v->id}"),
                        'detalle' => trim(($v->patente ? $v->patente : '') . ($v->marca_modelo ? ' · ' . $v->marca_modelo : ''), ' ·'),
                    ]);

            case 'evento':
                return Evento::when($b, fn($q) => $q->where('evento', 'like', "%{$b}%"))
                    ->orderBy('evento')->limit(50)->get()
                    ->map(fn($e) => [
                        'id'      => $e->id,
                        'label'   => $e->evento,
                        'detalle' => $e->fecha ? $e->fecha->format('d/m/Y') : '',
                    ]);

            case 'empleado':
                return EmpleadoMunicipal::activos()
                    ->when($b, fn($q) => $q->where(fn($s) => $s
                        ->where('NOMBRE', 'like', "%{$b}%")
                        ->orWhere('LEGAJO', 'like', "%{$b}%")
                        ->orWhere('DNI', 'like', "%{$b}%")))
                    ->orderBy('NOMBRE')->limit(50)->get()
                    ->map(fn($e) => [
                        'id'      => $e->LEGAJO,
                        'label'   => $e->nombre_formateado,
                        'detalle' => 'Legajo ' . $e->LEGAJO,
                    ]);

            case 'secretaria':
                return Secretaria::when($b, fn($q) => $q->where('secretaria', 'like', "%{$b}%"))
                    ->orderBy('secretaria')->limit(50)->get()
                    ->map(fn($s) => ['id' => $s->id, 'label' => $s->secretaria, 'detalle' => '']);
        }

        return collect();
    }

    /**
     * Legajo => nombre de los empleados elegidos. El desplegable de empleados
     * muestra hasta 50 resultados de la búsqueda: los elegidos que quedaron
     * afuera igual tienen que verse en el resumen y en los chips.
     */
    private function empleadosElegidos(): array
    {
        $legajos = $this->legajosSeleccionados();
        if (! $legajos) return [];

        return EmpleadoMunicipal::whereIn('LEGAJO', $legajos)->orderBy('NOMBRE')->get()
            ->mapWithKeys(fn($e) => [(string) $e->LEGAJO => $e->nombre_formateado])
            ->all();
    }

    /** Nombre legible del destino elegido (para mostrar en el botón del desplegable). */
    private function destinoLabel(): string
    {
        if (!$this->filtro_tipo_destino || $this->filtro_destino_id === '') {
            return '';
        }

        $id = $this->filtro_destino_id;

        return match ($this->filtro_tipo_destino) {
            'vehiculo'   => optional(Vehiculo::find($id))->vehiculo ?? "Vehículo #{$id}",
            'evento'     => optional(Evento::find($id))->evento ?? "Evento #{$id}",
            'empleado'   => optional(EmpleadoMunicipal::find($id))->nombre_formateado ?? "Legajo {$id}",
            'secretaria' => optional(Secretaria::find($id))->secretaria ?? "Secretaría #{$id}",
            default      => '',
        };
    }

    // ================================================================
    // EXPORTACIÓN A PDF
    // ================================================================

    /** Texto con los filtros activos, para el subtítulo del PDF. */
    private function descripcionFiltros(): string
    {
        $partes = [];

        if ($this->filtro_corralon) {
            $partes[] = 'Corralón: ' . (optional(Corralon::find($this->filtro_corralon))->descripcion ?? $this->filtro_corralon);
        }
        if ($depositos = $this->depositosSeleccionados()) {
            $nombres = Deposito::whereIn('id', $depositos)->orderBy('deposito')->pluck('deposito')->all();
            $partes[] = (count($nombres) > 1 ? 'Depósitos: ' : 'Depósito: ') . implode(', ', $nombres);
        }
        if ($this->fecha_desde) {
            $partes[] = 'Desde: ' . Carbon::parse($this->fecha_desde)->format('d/m/Y');
        }
        if ($this->fecha_hasta) {
            $partes[] = 'Hasta: ' . Carbon::parse($this->fecha_hasta)->format('d/m/Y');
        }
        if ($cats = $this->categoriasInsumoSeleccionadas()) {
            $nombres = CategoriaInsumo::whereIn('id', $cats)->orderBy('nombre')->pluck('nombre')->all();
            $partes[] = 'Cat. insumo: ' . implode(', ', $nombres);
        }
        if ($cats = $this->categoriasMaquinariaSeleccionadas()) {
            $nombres = CategoriaMaquinaria::whereIn('id', $cats)->orderBy('nombre')->pluck('nombre')->all();
            $partes[] = 'Cat. maquinaria: ' . implode(', ', $nombres);
        }
        if ($tipos = $this->tiposMovimientoSeleccionados()) {
            $nombres = TipoMovimiento::whereIn('id', $tipos)->pluck('tipo_movimiento')->all();
            $partes[] = 'Tipo(s) de movimiento: ' . implode(', ', $nombres);
        }
        if ($this->filtro_tipo_destino) {
            $destino = self::TIPOS_DESTINO[$this->filtro_tipo_destino] ?? $this->filtro_tipo_destino;
            $etiqueta = $this->filtro_tipo_destino === 'empleado'
                ? implode(', ', $this->empleadosElegidos())
                : $this->destinoLabel();
            $partes[] = 'Destino: ' . $destino . ($etiqueta ? ' — ' . $etiqueta : '');
        }
        if ($this->filtro_area) {
            $partes[] = 'Área: ' . $this->filtro_area;
        }

        return implode(' · ', $partes);
    }

    /**
     * Genera un PDF con los mismos gráficos (y filtros) que se ven en pantalla.
     * Las donas se dibujan como PNG (GD) porque dompdf no renderiza el SVG de la vista.
     */
    public function exportarPdf()
    {
        // dompdf es intensivo en memoria/tiempo; se suben los límites solo acá.
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $user     = Auth::user();
        $activos  = $user->estadisticasActivas();
        $config   = config('estadisticas.widgets', []);
        $movsCache = null;

        $widgets = [];
        foreach ($activos as $key) {
            if (!isset($config[$key])) continue;
            $w = $this->calcular($key, $config[$key], $movsCache);
            if (!$this->tieneDatos($w)) continue; // no se exportan recuadros vacíos
            $w['imagen'] = $w['tipo'] === 'donut' ? GraficoPng::donut($w['data']) : '';
            $widgets[$key] = $w;
        }

        if (count($widgets) === 0) {
            $this->toastError('No hay gráficos con datos para exportar. Revisá los filtros o elegí otras estadísticas en "Personalizar".');
            return;
        }

        try {
            $pdf = Pdf::loadView('exports.estadisticas-pdf', [
                'widgets' => $widgets,
                'paleta'  => GraficoPng::PALETA,
                'filtros' => $this->descripcionFiltros(),
                'usuario' => $user->name,
            ])->setPaper('a4', 'portrait');

            $path = storage_path('app/estadisticas_' . uniqid() . '.pdf');
            $pdf->save($path);

            return response()->download($path, 'estadisticas_' . now()->format('Ymd_His') . '.pdf')
                ->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            $this->toastError('No se pudo generar el PDF: ' . $e->getMessage());
            return;
        }
    }

    public function render()
    {
        $user = Auth::user();

        $activos = $user->estadisticasActivas();
        $config  = config('estadisticas.widgets', []);
        $grupos  = config('estadisticas.grupos', []);

        // Cache de movimientos compartido entre los widgets de movimientos
        $movsCache = null;

        // Solo se renderizan los widgets con datos: los vacíos ocupan lugar y no informan nada.
        $widgets = [];
        $activosConfigurados = 0;
        foreach ($activos as $key) {
            if (!isset($config[$key])) continue;
            $activosConfigurados++;
            $w = $this->calcular($key, $config[$key], $movsCache);
            if ($this->tieneDatos($w)) {
                $widgets[$key] = $w;
            }
        }

        // Opciones del modal (filtradas por permiso), agrupadas
        $opcionesPorGrupo = [];
        foreach ($config as $key => $cfg) {
            if (!$user->tieneAccesoAModulo($cfg['permiso'])) continue;
            $opcionesPorGrupo[$cfg['grupo']][$key] = $cfg;
        }

        // Selects de filtros: corralones y depósitos accesibles al usuario
        $corralonesPermitidos = $user->getCorralonesPermitidosIds();
        $corralones = Corralon::when(!$user->esAdministrador(), fn($q) => $q->whereIn('id', $corralonesPermitidos))
            ->orderBy('descripcion')->get();

        $depositos = Deposito::with('corralon')
            ->when(!$user->esAdministrador(), fn($q) => $q->whereIn('id', $this->depositosAccesibles()))
            ->when($this->filtro_corralon, fn($q) => $q->where('id_corralon', $this->filtro_corralon))
            ->orderBy('deposito')->get();

        $categoriasInsumos = CategoriaInsumo::orderBy('nombre')->get();
        $categoriasMaquinarias = CategoriaMaquinaria::orderBy('nombre')->get();
        $tiposMovimiento = TipoMovimiento::whereIn('tipo', ['I', 'IM'])
            ->orderBy('tipo_movimiento')->get();

        // Destino: opciones del tipo elegido + áreas (solo cuando el destino es una secretaría)
        $opcionesDestino = $this->opcionesDestino();
        $destinoLabel    = $this->destinoLabel();
        // Empleado es multi-selección: los elegidos se nombran aparte de los resultados
        $empleadosElegidos = $this->filtro_tipo_destino === 'empleado' ? $this->empleadosElegidos() : [];
        $areas = ($this->filtro_tipo_destino === 'secretaria' && $this->filtro_destino_id !== '')
            ? Area::where('id_secretaria', $this->filtro_destino_id)->orderBy('area')->get()
            : collect();

        return view('livewire.estadisticas', [
            'widgets'          => $widgets,
            'config'           => $config,
            'grupos'           => $grupos,
            'opcionesPorGrupo' => $opcionesPorGrupo,
            'corralones'       => $corralones,
            'depositos'        => $depositos,
            'categoriasInsumos'     => $categoriasInsumos,
            'categoriasMaquinarias' => $categoriasMaquinarias,
            'tiposMovimiento'       => $tiposMovimiento,
            'tiposDestino'          => self::TIPOS_DESTINO,
            'opcionesDestino'       => $opcionesDestino,
            'destinoLabel'          => $destinoLabel,
            'empleadosElegidos'     => $empleadosElegidos,
            'areas'                 => $areas,
            'hayWidgets'       => count($widgets) > 0,
            // Hay gráficos elegidos pero todos quedaron vacíos por los filtros
            'todosVacios'      => count($widgets) === 0 && $activosConfigurados > 0,
            'sinOpciones'      => count($opcionesPorGrupo) === 0,
        ])->layout('layouts.app', ['header' => 'Estadísticas']);
    }

    /** Unión de depósitos accesibles del usuario en los módulos con ubicación. */
    private function depositosAccesibles(): array
    {
        $modulos = ['insumos', 'maquinarias', 'vehiculos', 'movimientos_insumos', 'depositos'];
        $ids = [];
        foreach ($modulos as $m) {
            $ids = array_merge($ids, Auth::user()->getDepositosPermitidosParaModulo($m));
        }
        return array_values(array_unique($ids));
    }
}
