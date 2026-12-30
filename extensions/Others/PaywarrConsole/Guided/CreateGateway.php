<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Admin\Resources\GatewayResource\Pages\CreateGateway as Page;
use Paymenter\Extensions\Others\PaywarrConsole\Map;

class CreateGateway extends Page
{
    use Guided;

    protected function getRedirectUrl(): string
    {
        $url = parent::getRedirectUrl();

        return $this->fromCenter ? Map::fromCenter($url) : $url;
    }
}
