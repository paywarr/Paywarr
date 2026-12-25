<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Admin\Resources\ConfigOptionResource\Pages\CreateConfigOption as Page;
use Paymenter\Extensions\Others\PaywarrConsole\Drafts;

class CreateConfigOption extends Page
{
    use Drafts;
    use Guided, OptionPage {
        OptionPage::steps insteadof Guided;
    }

    protected function afterCreate(): void
    {
        $this->dropDraft((string) $this->draft);
    }
}
