<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Throwable;

/** The last step of every flow: what was answered, in words. Secrets are never repeated. */
trait Answers
{
    /** The answers so far, in words. Secrets are never repeated. @param array $except asked on the same page @return list<array{0: string, 1: string, 2: bool}> question, answer, whether it is missing */
    public function answers(array $except = []): array
    {
        /** @var list<array{0: string, 1: string, 2: bool}> $answers */
        $answers = [];
        foreach ($this->answered()->getFlatFields(withHidden: false) as $path => $field) {
            if ($field instanceof Hidden || in_array($field->getName(), $except, true)) {
                continue;
            }
            // The rows of a list are told by the list itself.
            if ($field instanceof Repeater || substr_count((string) $path, '.') > 1) {
                if ($field instanceof Repeater && substr_count((string) $path, '.') === 0) {
                    $answers[] = [(string) $field->getLabel(), $path === 'plan' && method_exists($this, 'shopCard') ? implode(', ', array_map(fn (array $price) => trim("$price[0]: $price[1] $price[2]"), $this->shopCard()['prices'])) : trans_choice('{0} none|{1} one|[2,*] :count', count((array) $field->getState())), false];
                }
                continue;
            }
            try {
                $state = $field->getState();
                $words = match (true) {
                    $field instanceof TextInput && $field->isPassword() => filled($state) ? __('Filled in') : '',
                    $field instanceof FileUpload => filled($state) ? __('Chosen') : '',
                    is_bool($state) => $state ? __('Yes') : __('No'),
                    $field instanceof Select && $field->isMultiple() => implode(', ', $field->getOptionLabels()),
                    method_exists($field, 'getOptionLabel') && filled($state) && !is_array($state) => (string) ($field->getOptionLabel() ?? $state),
                    $field instanceof CheckboxList || $field instanceof Radio => implode(', ', array_map(fn ($value) => strip_tags((string) ($field->getOptions()[$value] ?? $value)), array_filter((array) $state, 'filled'))),
                    is_array($state) => trim(self::words($state)),
                    default => trim(strip_tags((string) $state)),
                };
                $answers[] = [trim(strip_tags((string) $field->getLabel())), Str::limit($words, 140), $words === '' && $field->isRequired()];
            } catch (Throwable $e) {
                report($e);
            }
        }

        $told = [];
        foreach ($answers as $answer) {
            if ($answer[1] !== '' || $answer[2]) {
                $told[] = $answer;
            }
        }

        return $told;
    }

    /** The form the answers are in. */
    protected function answered(): Schema
    {
        return $this->form;
    }

    /** The words of a list, or of the rich text editor's document. */
    private static function words(mixed $node): string
    {
        return is_array($node) ? ($node['text'] ?? implode(isset($node['content']) ? ' ' : ', ', array_filter(array_map(self::words(...), $node['content'] ?? $node)))) : (is_scalar($node) ? (string) $node : '');
    }
}
