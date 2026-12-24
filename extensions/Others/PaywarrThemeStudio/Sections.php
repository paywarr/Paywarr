<?php

namespace Paymenter\Extensions\Others\PaywarrThemeStudio;

use Filament\Forms\Components\Field;

/**
 * The parts of a page (a field with "sections" in theme.php): dragged or moved
 * with buttons into their order, shown or hidden. The value is the list of
 * shown parts; an empty list is all of them, in the design's own order.
 */
final class Sections extends Field
{
    protected string $view = 'paywarr-theme-studio::sections';

    /** @var array<string, string> */
    private array $parts = [];

    /** @var array<int, string> parts customers cannot do without */
    private array $kept = [];

    public static function from(array $field): self
    {
        $sections = self::make($field['name'])->label($field['label'] ?? $field['name'])->helperText($field['description'] ?? null);
        $sections->parts = $field['options'];
        $sections->kept = $field['keep'] ?? [];

        return $sections->rule(fn () => function (string $attribute, mixed $value, callable $fail) use ($field) {
            if (!is_array($value) || array_diff($value, array_map('strval', array_keys($field['options'])))) {
                $fail('Choose parts from the list.');
            }
        });
    }

    /** @return array<string, array{label: string, shown: bool, kept: bool}> the parts as the page has them, hidden ones last */
    public function getParts(): array
    {
        $chosen = array_values(array_intersect((array) $this->getState(), array_map('strval', array_keys($this->parts)))) ?: array_keys($this->parts);
        $parts = [];
        foreach (array_unique([...$chosen, ...$this->kept, ...array_keys($this->parts)]) as $part) {
            $parts[$part] = ['label' => $this->parts[$part], 'shown' => in_array($part, $chosen, true) || in_array($part, $this->kept, true), 'kept' => in_array($part, $this->kept, true)];
        }

        return $parts;
    }
}
