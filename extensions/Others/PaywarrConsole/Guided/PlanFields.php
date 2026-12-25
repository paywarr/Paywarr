<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Models\Currency;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

/** Paymenter's plans and prices, without what follows from something else. What is not shown is still filled in and saved. */
trait PlanFields
{
    /** @param  bool  $choice  the plans of a choice: their name and period are the product's, so only the price is asked for */
    private function planFields(Repeater $plans, bool $more, bool $choice = false): Repeater
    {
        $fields = $plans->getDefaultChildComponents();
        foreach (is_array($fields) ? $fields : [] as $field) {
            if (!$field instanceof Field) {
                continue;
            }
            match ($field->getName()) {
                'name' => $field instanceof TextInput ? $field->helperText($choice ? null : __('Customers read it when there are several, such as Monthly and Yearly.')) : null,
                'type' => $field instanceof Select ? $field->label('How it is paid')->options(['recurring' => __('Every period'), 'one-time' => __('Once'), 'free' => __('Nothing')])->selectablePlaceholder(false) : null,
                'billing_period' => $field instanceof TextInput ? $field->label('Number of periods')->integer()->minValue(1) : null,
                'billing_unit' => $field instanceof Select ? $field->label('Period')->options(['day' => __('Day'), 'week' => __('Week'), 'month' => __('Month'), 'year' => __('Year')])->selectablePlaceholder(false) : null,
                'pricing' => $field instanceof Repeater ? $this->priceFields($field, $more) : null,
                default => null,
            };
            if ($choice && !$more && in_array($field->getName(), ['name', 'billing_period', 'billing_unit'], true)) {
                self::quiet($field);
            }
        }
        if (!$more) {
            $plans->extraAttributes(['class' => $choice ? 'c-flat c-one' : 'c-flat']);
        }

        return $choice ? $plans->label('What it adds to the price')->addActionLabel(__('Add another period'))->addable($more)->deletable($more)->cloneable($more)
            : $plans->label('Plans')->addActionLabel(__('Add a plan'));
    }

    private function priceFields(Repeater $prices, bool $more): Repeater
    {
        $one = Currency::count() === 1;
        $fields = $prices->getDefaultChildComponents();
        foreach (is_array($fields) ? $fields : [] as $field) {
            if ($field instanceof Field && $field->getName() === 'currency_code') {
                $field->label('Currency');
                if ($one && !$more) {
                    self::quiet($field);
                }
            }
            if ($field instanceof TextInput && $field->getName() === 'setup_fee') {
                $field->label('Once, at the start')->helperText(__('A fee on the first invoice only.'));
                if (!$more) {
                    $field->extraFieldWrapperAttributes(fn ($state) => blank($state) || (float) $state === 0.0 ? ['class' => 'c-quiet'] : []);
                }
            }
        }

        return $prices->label($one ? null : 'Prices')->hiddenLabel($one && !$more)->addActionLabel(__('Add another currency'))->addable(!$one)->deletable(!$one || $more)->extraAttributes(['class' => $more ? '' : 'c-flat c-one']);
    }

    private static function hint(Field $field, string $placeholder): Field
    {
        return $field instanceof TextInput || $field instanceof Select ? $field->placeholder($placeholder) : $field;
    }

    private static function quiet(Field $field): void
    {
        $field->extraFieldWrapperAttributes(['class' => 'c-quiet']);
    }
}
