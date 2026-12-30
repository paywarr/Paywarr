<?php

// How much a design moves: full, calm or off. A new design has the shared "movement" field; the five before it have the same choice under a
// name of their own (meridian_effects, ...), which stays, so nobody's choice is lost. Visitors who ask their device for less motion get none, whatever this says.
return function (): string {
    if (!theme('motion', true)) {
        return 'off';
    }
    $design = basename((string) config('settings.theme', 'paywarr'));
    $chosen = theme('movement') ?: theme(str_replace(['paywarr-', '-'], ['', '_'], $design) . '_effects') ?: 'full';

    return in_array($chosen, ['full', 'calm', 'off'], true) ? $chosen : 'full';
};
