<?php

declare(strict_types=1);

return [
    'label' => 'Filtro com IA',
    'heading' => 'Descreva o que você procura',
    'description' => 'A IA transforma a sua descrição nos filtros desta tabela. Depois, você pode revisá-los e alterá-los.',
    'field' => 'Descrição',
    'placeholder' => 'Ex.: pedidos não pagos acima de 500 do mês passado, mais recentes primeiro',
    'submit' => 'Filtrar',
    'add' => 'Adicionar aos filtros atuais',
    'ignored' => 'Não aplicado: :conditions',
    'rule_limit' => 'condições demais',
    'unnamed' => 'parte da descrição',

    'applied' => [
        'title' => 'Filtros aplicados',
        'body' => 'Abra os filtros da tabela para revisá-los.',
    ],

    'nothing' => [
        'title' => 'Nenhum filtro aplicado',
        'body' => 'Nada na descrição corresponde aos filtros desta tabela. Tente outras palavras.',
    ],

    'failed' => [
        'title' => 'Não foi possível ler a descrição',
        'body' => 'O serviço de IA não respondeu como esperado. Tente novamente.',
    ],
];
