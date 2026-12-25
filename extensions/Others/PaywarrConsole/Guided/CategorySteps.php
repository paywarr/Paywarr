<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Models\Category;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;

/** A category's fields in the words of the console, on its own page and in the panel beside a product. */
trait CategorySteps
{
    private function sayCategory(mixed $field): mixed
    {
        if (!$field instanceof Field) {
            return $field;
        }

        return match ($field->getName()) {
            // Paymenter saves a used address straight to a database error; here it is said by the field.
            'slug' => $field instanceof TextInput ? $field->label('Address in the shop')->helperText('Follows the name.')->unique(Category::class, 'slug', ignoreRecord: true)->alphaDash() : $field,
            'description' => $field instanceof RichEditor ? $field->helperText('Shown above its products.')->columnSpanFull() : $field,
            'parent_id' => $field->label('Inside another category')->placeholder('No, it stands by itself'),
            'image' => $field->label('Picture')->helperText('Shown on its card in the shop.'),
            default => $field,
        };
    }
}
