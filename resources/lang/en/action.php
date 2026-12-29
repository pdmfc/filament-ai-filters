<?php

declare(strict_types=1);

return [
    'label' => 'AI filter',
    'heading' => 'Describe what you are looking for',
    'description' => 'AI turns your description into the filters of this table. You can review and change them afterwards.',
    'field' => 'Description',
    'placeholder' => 'E.g. unpaid orders over 500 from last month, most recent first',
    'submit' => 'Filter',
    'add' => 'Add to current filters',
    'ignored' => 'Not applied: :conditions',
    'rule_limit' => 'too many conditions',
    'unnamed' => 'part of the description',

    'applied' => [
        'title' => 'Filters applied',
        'body' => 'Open the table filters to review them.',
    ],

    'nothing' => [
        'title' => 'No filter applied',
        'body' => 'Nothing in the description matches the filters of this table. Try other words.',
    ],

    'failed' => [
        'title' => 'The description could not be read',
        'body' => 'The AI service did not answer as expected. Please try again.',
    ],
];
