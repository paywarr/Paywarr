<?php

// What is chosen in a field with several values (a list of names or parts), in its order. [] = nothing chosen.
return function (string $field): array {
    $value = theme($field, []);

    return array_values(array_filter(array_map('strval', is_string($value) ? (array) json_decode($value, true) : (array) $value), fn (string $one) => $one !== ''));
};
