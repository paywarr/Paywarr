<?php
declare(strict_types=1);

$root=$argv[1]??throw new RuntimeException('Paymenter directory required');
$dir=rtrim($root,'/').'/app/Admin/Resources/';
if (!is_dir($dir)) { exit(0); } // Extension-only manual installation.
$class='\Paymenter\Extensions\Gateways\PaywarrMoneroPay\GatewayForm';
$marker='/* Paywarr native MoneroPay form */';
$native="Grid::make()->schema(fn (Get \$get) => ExtensionHelper::getConfigAsInputs('gateway', \$get('extension'), \$get('settings')))->key('settings'),";
$oldResource=$marker."\n                        ".'Grid::make()->schema(fn (Get $get) => $get(\'extension\') === \'PaywarrMoneroPay\' ? '.$class.'::components() : ExtensionHelper::getConfigAsInputs(\'gateway\', $get(\'extension\'), $get(\'settings\')))->key(\'settings\'),';
$bitcoin='\Paymenter\Extensions\Gateways\PaywarrBTCPay\GatewayForm';
$newResource=$marker."\n                        ".'Grid::make()->schema(fn (Get $get) => match ($get(\'extension\')) { \'PaywarrMoneroPay\' => '.$class.'::components(), \'PaywarrBTCPay\' => '.$bitcoin.'::components($get(\'settings\') ?? []), default => ExtensionHelper::getConfigAsInputs(\'gateway\', $get(\'extension\'), $get(\'settings\')) })->key(\'settings\'),';
$changes=[
    'GatewayResource.php'=>[
        $native=>$newResource,
    ],
    'GatewayResource/Pages/CreateGateway.php'=>[
        '        $data[\'enabled\'] = true;'=>
        '        '.$marker."\n".'        if (($data[\'extension\'] ?? null) === \'PaywarrMoneroPay\') {'."\n".
        '            return '.$class.'::persist(null, $data);'."\n".'        }'."\n".'        $data[\'enabled\'] = true;',
    ],
    'GatewayResource/Pages/EditGateway.php'=>[
        '        return $data;'=>
        '        '.$marker."\n".'        if ($this->record->extension === \'PaywarrMoneroPay\') {'."\n".
        '            return '.$class.'::fill($data);'."\n".'        }'."\n".'        return $data;',
        '        $record->update(Arr::except($data, [\'settings\']));'=>
        '        if ($record->extension === \'PaywarrMoneroPay\' || ($data[\'extension\'] ?? null) === \'PaywarrMoneroPay\') {'."\n".
        '            return '.$class.'::persist($record, $data);'."\n".'        }'."\n".'        $record->update(Arr::except($data, [\'settings\']));',
    ],
];
$pending=[];
foreach ($changes as $file=>$edits) {
    $path=$dir.$file;
    $original=file_get_contents($path);
    if ($original===false) { throw new RuntimeException("Missing Paymenter gateway file: $file"); }
    // Upgrade the previous, already-installed Monero-only form patch in place.
    if ($file==='GatewayResource.php'&&substr_count($original,$oldResource)===1) {
        $pending[$path]=str_replace($oldResource,$newResource,$original);
        continue;
    }
    if (str_contains($original,$marker)) {
        foreach ($edits as $replacement) {
            if (!str_contains($original,$replacement)) { throw new RuntimeException("Incomplete native gateway patch: $file"); }
        }
        continue;
    }
    $updated=$original;
    foreach ($edits as $needle=>$replacement) {
        if (substr_count($updated,$needle)!==1) { throw new RuntimeException("Unsupported Paymenter gateway form: $file"); }
        $updated=str_replace($needle,$replacement,$updated);
    }
    $pending[$path]=$updated;
}
foreach ($pending as $path=>$updated) {
    $tmp=tempnam(dirname($path),'.paywarr-form-');
    if ($tmp===false) { throw new RuntimeException('Cannot stage gateway form'); }
    try {
        if (file_put_contents($tmp,$updated)===false) { throw new RuntimeException('Cannot write gateway form'); }
        chmod($tmp,fileperms($path)&0777);
        if (!rename($tmp,$path)) { throw new RuntimeException('Cannot replace gateway form'); }
    } finally { if (is_file($tmp)) { unlink($tmp); } }
}
