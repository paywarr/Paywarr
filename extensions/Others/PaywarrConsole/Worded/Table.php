<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

use Illuminate\Contracts\Support\Htmlable;

class Table extends \Filament\Tables\Table
{
    use Worded;

    public function getDescription(): string|Htmlable|null
    {
        return self::say(parent::getDescription());
    }

    public function getEmptyStateDescription(): string|Htmlable|null
    {
        return self::say(parent::getEmptyStateDescription()) ?? \Paymenter\Extensions\Others\PaywarrConsole\Columns::why($this);
    }

    public function getEmptyStateHeading(): string|Htmlable
    {
        return self::say(parent::getEmptyStateHeading());
    }

    public function columns(array $components): static
    {
        // The list's own sign instead of a cross. Not getEmptyStateIcon(): its return type differs between Filament's versions.
        $this->emptyStateIcon ??= function () {
            $page = $this->getLivewire();
            $of = $page instanceof \Filament\Resources\Pages\ListRecords ? $page::getResource() : $page::class;
            $icon = method_exists($of, 'getNavigationIcon') ? $of::getNavigationIcon() : null;

            return $icon instanceof Htmlable ? null : $icon;
        };

        return parent::columns(\Paymenter\Extensions\Others\PaywarrConsole\Columns::columns($this, $components));
    }

    /** On a phone every list is a card for each record instead of a table to push sideways. */
    public function isStackedOnMobile(): bool
    {
        return true;
    }

    public function filters(array $filters, ...$more): static
    {
        return parent::filters(\Paymenter\Extensions\Others\PaywarrConsole\Columns::filters($this, $filters), ...$more);
    }
}
