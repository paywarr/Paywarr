<?php
declare(strict_types=1);
// A disposable local HTTP Digest server. Only synthetic CI credentials are used.
$realm='paywarr-wallet-fixture';
$nonce='0123456789abcdef0123456789abcdef';
$opaque='paywarr-ci';
$auth=$_SERVER['PHP_AUTH_DIGEST']??'';
preg_match_all('/(\w+)=(?:"([^"]*)"|([^,\s]+))/',$auth,$parts,PREG_SET_ORDER);
$d=[];
foreach ($parts as $part) { $d[$part[1]]=$part[2]!==''?$part[2]:($part[3]??''); }
$uri=$_SERVER['REQUEST_URI'];
$valid=($d['username']??'')==='digest-fixture'&&($d['realm']??'')===$realm&&
    ($d['nonce']??'')===$nonce&&($d['uri']??'')===$uri&&($d['qop']??'')==='auth'&&
    isset($d['nc'],$d['cnonce'],$d['response']);
if ($valid) {
    $ha1=md5('digest-fixture:'.$realm.':digest-fixture-password');
    $ha2=md5($_SERVER['REQUEST_METHOD'].':'.$uri);
    $expected=md5($ha1.':'.$nonce.':'.$d['nc'].':'.$d['cnonce'].':auth:'.$ha2);
    $valid=hash_equals($expected,$d['response']);
}
if (!$valid) {
    http_response_code(401);
    header('WWW-Authenticate: Digest realm="'.$realm.'", qop="auth", nonce="'.$nonce.'", opaque="'.$opaque.'", algorithm=MD5');
    exit;
}
$body=json_decode(file_get_contents('php://input'),true);
header('Content-Type: application/json');
$result=match($body['method']??''){
    'get_address'=>['address'=>'5'.str_repeat('A',94)],
    'get_height'=>['height'=>501],
    default=>null,
};
if ($result===null) { http_response_code(400); exit; }
echo json_encode(['jsonrpc'=>'2.0','id'=>$body['id'],'result'=>$result],JSON_THROW_ON_ERROR);
