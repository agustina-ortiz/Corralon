<?php

/*
 * Acceso a la pantalla Actividad (kit, spec 38). No entra en la matriz de permisos:
 * la ve solo quien figure acá, aunque sea Administrador.
 *
 * ACTIVIDAD_USUARIOS: ids de `users` separados por coma (ej: ACTIVIDAD_USUARIOS=1,7).
 * ⛔ Por id y no por nombre ni email: el nombre y el email cambian, el id no.
 * Lo que no sea un número se ignora. Si queda vacío, nadie ve la pantalla
 * (tampoco aparece en el menú).
 * ⚠️ Después de cambiar el .env en el servidor: `php artisan optimize:clear`
 * (y `config:cache` si el servidor cachea la config).
 */
$ids = fn (string $variable) => array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env($variable, ''))
), 'ctype_digit'));

return [
    'actividad' => $ids('ACTIVIDAD_USUARIOS'),
];
