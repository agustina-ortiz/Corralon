{{--
    <x-ui.multiselect> — selección múltiple con casillas, adaptada al Corralón.

    El hermano de <x-ui.combobox> para los filtros donde se puede elegir más de
    un valor (Tipo de movimiento, Depósito, Categoría de insumo, Categoría de
    maquinaria, Empleado del destino). Mismo aspecto que el combobox
    (Tema::controlCombobox()): botón con el resumen de lo elegido y un
    desplegable con una casilla por opción.

    La propiedad Livewire es un array de valores; vacío = sin filtro ("todos").

    Dos modos, como el combobox:

    1) Lista (por omisión): las opciones viajan enteras. Con más de 10 aparece
       un buscador que filtra en el navegador (ignora tildes).

         <x-ui.multiselect nombre="filtro_deposito" wire:model.live="filtro_deposito"
                           :elegidos="$filtro_deposito" :opciones="$depositos" etiqueta="deposito"
                           vacio="Todos los depósitos" plural="depósitos" />

    2) Servidor (`buscar-en`): para listas largas (empleados). Las opciones son
       los resultados que arma el componente en render() y el texto tipeado va
       a esa propiedad con $wire.set (300 ms; no wire:model.live, que perdía lo
       tipeado mientras volvía el pedido). Lo ya elegido que no esté entre los
       resultados se pasa en `etiquetas` (valor => texto) para que el resumen y
       los chips lo muestren igual.

         <x-ui.multiselect nombre="filtro_destino_ids" wire:model.live="filtro_destino_ids"
                           :elegidos="$filtro_destino_ids" :opciones="$opciones" :etiquetas="$etiquetasElegidas"
                           buscar-en="filtro_destino_busqueda" vacio="Todos" plural="empleados" />

    Props:
      opciones   array asociativo valor => texto, lista de modelos/arrays (usa
                 `clave` y `etiqueta`) o lista de cadenas. Los arrays pueden
                 traer `detalle` (segunda línea gris).
      elegidos   El array de la propiedad Livewire (lo que ya está tildado).
      etiquetas  array valor => texto de los elegidos (modo servidor).
      nombre     Propiedad Livewire (id del rótulo y de la lista).
      vacio      Texto del botón sin nada elegido ("Todos los depósitos").
      plural     Sustantivo del resumen ("3 depósitos seleccionados").
      genero     'm' | 'f' — concordancia del resumen (seleccionados/as).
      chips      false saca los chips de abajo.
      buscar     true/false fuerza o saca el buscador (por omisión, con más de 10).
      buscarEn   Modo servidor: propiedad Livewire del texto buscado.

    Va adentro de <x-ui.campo>, que pone el rótulo (for="campo-<nombre>"), el
    error y la ayuda.

    Teclado: Escape cierra el desplegable; el click afuera también. Las casillas
    van con wire:model.live, así que cada tilde recalcula los gráficos.
--}}
@props([
    'opciones' => [],
    'elegidos' => [],
    'etiquetas' => [],
    'clave' => 'id',
    'etiqueta' => 'nombre',
    'nombre' => null,
    'vacio' => 'Todos',
    'plural' => 'valores',
    'genero' => 'm',
    'chips' => true,
    'buscar' => null,
    'buscarEn' => null,
])

@php
    use App\Support\Tema;
    use Illuminate\Support\Str;

    $prop = (string) $attributes->wire('model')->value();
    $servidor = $buscarEn !== null;

    $items = $opciones instanceof \Illuminate\Support\Enumerable ? $opciones->all() : (array) $opciones;
    $esLista = array_is_list($items);

    $normalizadas = [];
    foreach ($items as $indice => $item) {
        if (is_array($item) || is_object($item)) {
            $valor = data_get($item, $clave);
            $texto = data_get($item, $etiqueta);
            $detalle = is_array($item) ? ($item['detalle'] ?? null) : null;
        } elseif ($esLista) {
            $valor = $texto = $item;
            $detalle = null;
        } else {
            $valor = $indice;
            $texto = $item;
            $detalle = null;
        }
        $normalizadas[] = ['valor' => (string) $valor, 'texto' => (string) $texto, 'detalle' => $detalle ?: null];
    }

    if (! $servidor) {
        usort($normalizadas, fn ($a, $b) => strnatcasecmp(Str::ascii($a['texto']), Str::ascii($b['texto'])));
    }

    // Lo elegido, con su texto: de las opciones visibles o de `etiquetas`.
    $textos = collect($normalizadas)->pluck('texto', 'valor')->all()
        + collect($etiquetas)->mapWithKeys(fn ($t, $v) => [(string) $v => (string) $t])->all();

    $elegidos = collect(is_array($elegidos) || $elegidos instanceof \Illuminate\Support\Enumerable ? $elegidos : [])
        ->filter(fn ($v) => $v !== null && $v !== '')
        ->map(fn ($v) => (string) $v)
        ->unique()
        ->values();

    $nombresElegidos = $elegidos->map(fn ($v) => $textos[$v] ?? $v);
    $conBuscador = $servidor || ($buscar ?? count($normalizadas) > 10);
    $resumen = $nombresElegidos->count().' '.$plural.' '.($genero === 'f' ? 'seleccionadas' : 'seleccionados');
@endphp

<div {{ $attributes->whereDoesntStartWith('wire:model')->class(['w-full min-w-0']) }}>
    <div class="relative" x-data="{
            abierto: false,
            busqueda: '',
            temporizador: null,
            servidor: @js($servidor),
            buscarEn: @js($buscarEn),
            textos: @js(array_column($normalizadas, 'texto')),
            normalizar(texto) { return String(texto).normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase() },
            coincide(texto) {
                if (this.servidor) return true;
                const q = this.normalizar(this.busqueda.trim());
                return q === '' || this.normalizar(texto).includes(q);
            },
            get visibles() { return this.textos.filter(t => this.coincide(t)).length },
            // Modo servidor: el texto se manda 300 ms después de la última tecla.
            enviarBusqueda() {
                if (! this.servidor) return;
                clearTimeout(this.temporizador);
                this.temporizador = setTimeout(() => $wire.set(this.buscarEn, this.busqueda), 300);
            },
            abrir() {
                this.abierto = true;
                if (this.servidor) this.busqueda = String($wire.get(this.buscarEn) ?? '');
                this.$nextTick(() => this.$refs.buscador?.focus());
            },
            alternar() { this.abierto ? this.abierto = false : this.abrir() },
        }"
        x-on:click.outside="abierto = false"
        x-on:keydown.escape="if (abierto) { $event.stopPropagation(); abierto = false; $refs.boton.focus() }">

        <button type="button" x-ref="boton" x-on:click="alternar()"
                @if($nombre) id="campo-{{ $nombre }}" aria-describedby="ayuda-{{ $nombre }}" @endif
                :aria-expanded="abierto" aria-haspopup="true"
                class="{{ Tema::controlCombobox() }}">
            @if($servidor)
                <i class="fa-solid fa-magnifying-glass shrink-0 text-gray-400" aria-hidden="true"></i>
            @endif
            <span class="flex-1 truncate {{ $nombresElegidos->count() ? '' : 'text-gray-400' }}">
                @if($nombresElegidos->count() === 0)
                    {{ $vacio }}
                @elseif($nombresElegidos->count() === 1)
                    {{ $nombresElegidos->first() }}
                @else
                    {{ $resumen }}
                @endif
            </span>
            <i class="fa-solid fa-chevron-down shrink-0 text-xs text-gray-400 transition-transform" :class="abierto && 'rotate-180'" aria-hidden="true"></i>
        </button>

        {{-- Desplegable: el panel de filtros no lleva overflow-hidden, así no lo recorta --}}
        <div x-show="abierto" x-transition.opacity style="display: none"
             class="absolute z-30 mt-1 w-full rounded-xl border border-gray-200 bg-white shadow-lg overflow-hidden">
            <div class="flex items-center justify-between gap-2 border-b border-gray-100 bg-gray-50 px-3 py-2">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Elegí uno o varios</span>
                @if($nombresElegidos->count() > 0)
                    <button type="button" x-on:click="$wire.set(@js($prop), [], true)"
                            class="text-[11px] font-medium text-gray-500 hover:text-gray-700">
                        Limpiar
                    </button>
                @endif
            </div>

            @if($conBuscador)
                <div class="border-b border-gray-100 p-2">
                    <input type="text" x-ref="buscador" autocomplete="off" placeholder="Buscar..."
                           x-model="busqueda" x-on:input="enviarBusqueda()"
                           class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-800 focus:outline-none {{ Tema::anilloFoco() }}">
                </div>
            @endif

            <div class="max-h-60 overflow-y-auto scroll-fino py-1" @if($nombre) id="lista-{{ $nombre }}" @endif>
                @forelse($normalizadas as $opcion)
                    <label data-opcion x-show="coincide(@js($opcion['texto']))"
                           class="flex items-start gap-2.5 px-3 py-2 text-sm text-gray-700 hover:bg-[#77BF43]/5 cursor-pointer">
                        <input type="checkbox" wire:model.live="{{ $prop }}" value="{{ $opcion['valor'] }}"
                               class="mt-0.5 h-4 w-4 shrink-0 rounded border-gray-300 text-[#77BF43] focus:ring-[#77BF43]">
                        <span class="min-w-0">
                            <span class="block truncate" title="{{ $opcion['texto'] }}">{{ $opcion['texto'] }}</span>
                            @if($opcion['detalle'])
                                <span class="block truncate text-xs text-gray-400">{{ $opcion['detalle'] }}</span>
                            @endif
                        </span>
                    </label>
                @empty
                    <p class="px-3 py-3 text-sm text-gray-400">No hay opciones</p>
                @endforelse

                @if($servidor)
                    <p wire:loading class="px-3 py-2 text-sm text-gray-400">Buscando...</p>
                @endif
                @if(count($normalizadas) > 0)
                    <p x-show="visibles === 0" x-cloak class="px-3 py-2 text-sm text-gray-400">
                        No hay resultados que coincidan con la búsqueda
                    </p>
                @endif
            </div>
        </div>
    </div>

    @if($chips && $nombresElegidos->count() > 1)
        <div class="mt-2 flex flex-wrap gap-1">
            @foreach($elegidos as $valor)
                <span class="inline-flex items-center gap-1 rounded-full bg-[#77BF43]/10 px-2 py-0.5 text-[11px] font-medium text-[#4a7a2a]">
                    {{ $textos[$valor] ?? $valor }}
                    <button type="button" aria-label="Quitar {{ $textos[$valor] ?? $valor }}"
                            x-on:click="$wire.set(@js($prop), @js($elegidos->reject(fn ($v) => $v === $valor)->values()->all()), true)"
                            class="text-[#4a7a2a]/60 hover:text-[#4a7a2a]">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </span>
            @endforeach
        </div>
    @endif
</div>
