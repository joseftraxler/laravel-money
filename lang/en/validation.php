<?php

declare(strict_types=1);

return [
    'amount' => 'The :attribute field must be a number.',
    'currency' => 'The :attribute field has an invalid currency.',
    'gt' => 'The :attribute field must be greater than :value :currency.',
    'gte' => 'The :attribute field must be greater than or equal to :value :currency.',
    'lt' => 'The :attribute field must be less than :value :currency.',
    'lte' => 'The :attribute field must be less than or equal to :value :currency.',
    'max' => 'The :attribute field must not be greater than :value :currency.',
    'min' => 'The :attribute field must be at least :value :currency.',
    'decimal_places' => '{0} The :attribute field must be a whole number in :currency.'
        . '|{1} The :attribute field must have at most :precision decimal place in :currency.'
        . '|[2,*] The :attribute field must have at most :precision decimal places in :currency.',
];
