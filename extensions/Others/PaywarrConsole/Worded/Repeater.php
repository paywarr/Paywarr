<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

use Filament\Schemas\Schema;

class Repeater extends \Filament\Forms\Components\Repeater
{
    /** The only row there is stands open: folded, a new form looks as if it had nothing to fill in. */
    public function isCollapsed(?Schema $schema = null): bool
    {
        return count((array) $this->getRawState()) > 1 && parent::isCollapsed($schema);
    }
}
