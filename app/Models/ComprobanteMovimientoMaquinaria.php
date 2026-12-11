<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Support\RegistraActividad;

class ComprobanteMovimientoMaquinaria extends Model
{
    use RegistraActividad;

    /** La ruta en el disco y el MIME son ruido: alcanza el nombre del archivo. */
    protected $actividadSinRegistrar = ['archivo', 'tipo_mime'];

    protected $table = 'comprobantes_movimiento_maquinaria';

    protected $fillable = [
        'id_movimiento_maquinaria',
        'archivo',
        'nombre_original',
        'tipo_mime',
    ];

    public function movimientoMaquinaria(): BelongsTo
    {
        return $this->belongsTo(MovimientoMaquinaria::class, 'id_movimiento_maquinaria');
    }
}
