<?php

declare(strict_types=1);

return [
    'label' => 'Filtro con IA',
    'heading' => 'Describa lo que busca',
    'description' => 'La IA convierte su descripción en los filtros de esta tabla. Después puede revisarlos y cambiarlos.',
    'field' => 'Descripción',
    'placeholder' => 'Ej.: pedidos sin pagar de más de 500 del mes pasado, los más recientes primero',
    'submit' => 'Filtrar',
    'add' => 'Añadir a los filtros actuales',
    'ignored' => 'No aplicado: :conditions',
    'rule_limit' => 'demasiadas condiciones',
    'unnamed' => 'parte de la descripción',

    'applied' => [
        'title' => 'Filtros aplicados',
        'body' => 'Abra los filtros de la tabla para revisarlos.',
    ],

    'nothing' => [
        'title' => 'Ningún filtro aplicado',
        'body' => 'Nada en la descripción coincide con los filtros de esta tabla. Pruebe con otras palabras.',
    ],

    'failed' => [
        'title' => 'No se pudo leer la descripción',
        'body' => 'El servicio de IA no respondió como se esperaba. Inténtelo de nuevo.',
    ],
];
