<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Support\RegistraActividad;

class ComprobanteMovimiento extends Model
{
    use RegistraActividad;

    /** La ruta en el disco y el MIME son ruido: alcanza el nombre del archivo. */
    protected $actividadSinRegistrar = ['archivo', 'tipo_mime'];

    protected $table = 'comprobantes_movimiento';

    protected $fillable = [
        'id_movimiento_insumo',
        'archivo',
        'nombre_original',
        'tipo_mime',
    ];

    public function movimientoInsumo(): BelongsTo
    {
        return $this->belongsTo(MovimientoInsumo::class, 'id_movimiento_insumo');
    }
}
