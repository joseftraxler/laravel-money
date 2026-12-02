<?php

declare(strict_types=1);

return [
    'amount' => 'The :attribute field must be a number.',
    'bound_invalid' => 'The :attribute field cannot be compared with an invalid limit.',
    'comparison_invalid' => 'The :attribute field cannot be compared with :other.',
    'currency' => 'The :attribute field has an invalid currency.',
    'gt' => 'The :attribute field must be greater than :value.',
    'gte' => 'The :attribute field must be greater than or equal to :value.',
    'lt' => 'The :attribute field must be less than :value.',
    'lte' => 'The :attribute field must be less than or equal to :value.',
    'max' => 'The :attribute field must not be greater than :value.',
    'min' => 'The :attribute field must be at least :value.',
    'decimal_places' => '{0} The :attribute field must be a whole number in :currency.'
        . '|{1} The :attribute field must have at most :precision decimal place in :currency.'
        . '|[2,*] The :attribute field must have at most :precision decimal places in :currency.',
];
