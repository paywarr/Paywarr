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

    public static function live(string $address,int $atomic): string
    {
        if (!preg_match('/\A8[1-9A-HJ-NP-Za-km-z]{94}\z/',$address)||$atomic<=0) {
            throw new InvalidArgumentException('Invalid mainnet payment');
        }
        return 'monero:'.$address.'?tx_amount='.AtomicAmount::format($atomic);
    }

    /** Generate locally using the QR library already shipped by Paymenter. */
    public static function qr(string $address,int $atomic,string $network='stagenet'): ?string
    {
        try {
            $writer=new Writer(new ImageRenderer(new RendererStyle(256),new SvgImageBackEnd()));
            return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString(match($network){'stagenet'=>self::stage($address,$atomic),'mainnet'=>self::live($address,$atomic),default=>throw new InvalidArgumentException('Invalid network')}));
        } catch (\Throwable) {
            return null;
        }
    }
}
