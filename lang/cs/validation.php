<?php

declare(strict_types=1);

return [
    'amount' => 'Pole :attribute musí být číslo.',
    'currency' => 'Pole :attribute má neplatnou měnu.',
    'gt' => 'Pole :attribute musí být větší než :value :currency.',
    'gte' => 'Pole :attribute musí být větší nebo rovno :value :currency.',
    'lt' => 'Pole :attribute musí být menší než :value :currency.',
    'lte' => 'Pole :attribute musí být menší nebo rovno :value :currency.',
    'max' => 'Pole :attribute nesmí být větší než :value :currency.',
    'min' => 'Pole :attribute musí být alespoň :value :currency.',
    'decimal_places' => '{0} Pole :attribute musí být v :currency celé číslo.'
        . '|{1} Pole :attribute může mít v :currency nejvýše :precision desetinné místo.'
        . '|[2,4] Pole :attribute může mít v :currency nejvýše :precision desetinná místa.'
        . '|[5,*] Pole :attribute může mít v :currency nejvýše :precision desetinných míst.',
];
