<?php
declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\ConfigStore;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\WalletRpc;

// No Laravel HTTP fake here: exercise libcurl's actual challenge/response.
Http::swap(new \Illuminate\Http\Client\Factory());
putenv('PAYWARR_MONEROPAY_STAGE_HTTP_HOSTS=wallet-digest-it');
ConfigStore::save('stagenet',[
    'WALLET_RPC_URL'=>'http://wallet-digest-it:28081',
    'WALLET_AUTH'=>'digest',
    'RPC_USER'=>'digest-fixture',
    'RPC_PASSWORD'=>'digest-fixture-password',
    'WALLET_PRIMARY'=>'5'.str_repeat('A',94),
],(int)$user->id);
checkCrypto(WalletRpc::inspectWallet('stagenet')===['address'=>'5'.str_repeat('A',94),'height'=>501,'matches'=>true],
    'real HTTP Digest handshake failed');
ConfigStore::save('stagenet',['RPC_PASSWORD'=>'incorrect'],(int)$user->id);
rejectsCrypto(fn()=>WalletRpc::inspectWallet('stagenet'),'invalid Digest password accepted');
ConfigStore::save('stagenet',['WALLET_AUTH'=>'basic','RPC_PASSWORD'=>'digest-fixture-password'],(int)$user->id);
rejectsCrypto(fn()=>WalletRpc::inspectWallet('stagenet'),'Basic unexpectedly accepted by Digest wallet');
putenv('PAYWARR_MONEROPAY_STAGE_HTTP_HOSTS');
echo "MONEROPAY-DIGEST-INTEGRATION-OK\n";
