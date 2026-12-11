<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Support\RegistraActividad;

class MovimientoInsumo extends Model
{
    use RegistraActividad;

    /** Solo la edición: el alta de un movimiento ya queda en su propio listado. */
    protected static $recordEvents = ['updated'];

    protected $table = 'movimiento_insumos';

    protected $fillable = [
        'id_insumo',
        'id_movimiento_encabezado',
        'id_tipo_movimiento',
        'cantidad',
        'nro_orden_compra',
        'observaciones',
        'fecha',
        'fecha_devolucion',
        'id_usuario',
        'id_deposito_entrada',
        'id_referencia',
        'tipo_referencia',
        'id_secretaria',
        'area',
        'es_multiple',
    ];

    protected $casts = [
        'fecha' => 'date',
        'fecha_devolucion' => 'date',
        'es_multiple' => 'boolean',
    ];

    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumo::class, 'id_insumo');
    }

    public function tipoMovimiento(): BelongsTo
    {
        return $this->belongsTo(TipoMovimiento::class, 'id_tipo_movimiento');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }

    public function comprobantes(): HasMany
    {
        return $this->hasMany(ComprobanteMovimiento::class, 'id_movimiento_insumo');
    }

    public function depositoEntrada(): BelongsTo
    {
        return $this->belongsTo(Deposito::class, 'id_deposito_entrada');
    }

    public function secretaria(): BelongsTo
    {
        return $this->belongsTo(Secretaria::class, 'id_secretaria');
    }

    /**
     * Relación polimórfica con la referencia
     */
    public function referencia()
    {
        $modelMap = [
            'empleado' => EmpleadoMunicipal::class,
            'maquina' => Maquinaria::class,
            'evento' => Evento::class,
            'secretaria' => Secretaria::class,
            'vehiculo' => Vehiculo::class,
        ];

        $model = $modelMap[$this->tipo_referencia] ?? null;
        
        if ($model && class_exists($model)) {
            return $this->belongsTo($model, 'id_referencia');
        }
        
        return null;
    }

    /**
     * Verifica si este movimiento es una entrada para un depósito específico
     * Para transferencias, verifica si el depósito_entrada coincide
     */
    public function esEntradaPara(int $idDeposito): bool
    {
        if (strtolower($this->tipoMovimiento?->tipo_movimiento ?? '') === 'transferencia') {
            return $this->id_deposito_entrada == $idDeposito;
        }
        
        // Para otros tipos, usar lógica por nombre
        return $this->tipoMovimiento?->esEntrada() ?? false;
    }

    /**
     * Verifica si este movimiento es una salida desde un depósito específico
     */
    public function esSalidaDe(int $idDeposito): bool
    {
        if (strtolower($this->tipoMovimiento?->tipo_movimiento ?? '') === 'transferencia') {
            return $this->id_deposito_entrada != $idDeposito;
        }
        
        // Para otros tipos, usar lógica por nombre
        return $this->tipoMovimiento?->esSalida() ?? false;
    }
}