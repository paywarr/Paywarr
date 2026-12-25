<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Admin\Resources\CategoryResource\Pages\EditCategory as Page;

class EditCategory extends Page
{
    use Guided {
        arrange as arrangePlain;
    }
    use CategorySteps;

    protected function steps(array $loose): array
    {
        return $this->arrangePlain(array_map($this->sayCategory(...), $loose), \Paymenter\Extensions\Others\PaywarrConsole\Guide::THINGS['categories'][3]);
    }
}
