<?php

namespace App\Exports;

use App\Support\ActividadLegible;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Spatie\Activitylog\Models\Activity;

/**
 * Exporta la Actividad (kit, spec 38) respetando el query ya filtrado de /actividad:
 * una fila por acción, con el detalle de los cambios en la última columna.
 */
class ActividadExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithStyles, WithTitle
{
    public function __construct(private Builder $query)
    {
    }

    public function query()
    {
        return $this->query;
    }

    public function title(): string
    {
        return 'Actividad';
    }

    public function headings(): array
    {
        return [
            'Fecha y hora',
            'Acción',
            'Tipo de registro',
            'Registro',
            'Dónde',
            'Quién lo hizo',
            'Qué cambió',
            'Detalle',
        ];
    }

    public function map($actividad): array
    {
        /** @var Activity $actividad */
        $evento = $actividad->event ?? 'sistema';

        return [
            optional($actividad->created_at)->format('d/m/Y H:i'),
            __('actividad.acciones.'.$evento),
            ActividadLegible::etiqueta($actividad->subject_type),
            filled($actividad->description) ? $actividad->description : __('actividad.sin_nombre'),
            (string) $actividad->contexto,
            $actividad->causer?->name ?? ActividadLegible::autorExterno($actividad) ?? __('actividad.sistema'),
            (string) ActividadLegible::resumen($actividad),
            $this->detalle($actividad),
        ];
    }

    /** Los cambios en una celda: "Campo: antes → después · Campo: …". */
    private function detalle(Activity $actividad): string
    {
        return collect(ActividadLegible::cambios($actividad))
            ->map(function (array $cambio) use ($actividad) {
                $antes = $cambio['antes']['texto'] ?? null;
                $despues = $cambio['despues']['texto'] ?? null;

                return $cambio['campo'].': '.match ($actividad->event) {
                    'updated' => $antes.' → '.$despues,
                    'deleted' => (string) $antes,
                    default => (string) $despues,
                };
            })
            ->implode(' · ');
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
