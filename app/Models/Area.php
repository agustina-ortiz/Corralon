<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Support\RegistraActividad;

class Area extends Model
{
    use RegistraActividad;

    protected $table = 'areas';

    protected $fillable = [
        'id_secretaria',
        'area',
    ];

    public function secretaria()
    {
        return $this->belongsTo(Secretaria::class, 'id_secretaria');
    }
}
