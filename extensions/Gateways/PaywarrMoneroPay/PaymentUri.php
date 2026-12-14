<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use InvalidArgumentException;

final class PaymentUri
{
    public static function stage(string $address,int $atomic): string
    {
        if (!MoneroPayClient::stageAddress($address) || $atomic<=0) {
            throw new InvalidArgumentException('Invalid Stagenet payment');
        }
        return 'monero:'.$address.'?tx_amount='.AtomicAmount::format($atomic);
    }

    /** Generate locally using the QR library already shipped by Paymenter. */
    public static function qr(string $address,int $atomic): ?string
    {
        try {
            $writer=new Writer(new ImageRenderer(new RendererStyle(256),new SvgImageBackEnd()));
            return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString(self::stage($address,$atomic)));
        } catch (\Throwable) {
            return null;
        }
    }
}
