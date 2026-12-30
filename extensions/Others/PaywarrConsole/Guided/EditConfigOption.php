<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Admin\Resources\ConfigOptionResource\Pages\EditConfigOption as Page;

class EditConfigOption extends Page
{
    use Guided, OptionPage {
        OptionPage::steps insteadof Guided;
    }
}
