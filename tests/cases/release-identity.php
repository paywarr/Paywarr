<?php

test('release identity: show actual Docker build without confusing channels', function () {
    $W = \Paymenter\Extensions\Servers\Paywarr\Paywarr::class;
    same(['version' => '2.28.0', 'channel' => 'stable'], $W::releaseIdentity('2.28.0', null), 'manual install');
    same(['version' => '2.28.0', 'channel' => 'stable'], $W::releaseIdentity('2.28.0', "paywarr=v2.28.0\n"), 'legacy stable image');
    same(['version' => '3.0.0-beta.1', 'channel' => 'beta'], $W::releaseIdentity('2.28.0', "paywarr=3.0.0-beta.1\nstats=v1.28.0\n"), 'actual beta image');
    same(['version' => '2.28.0-dev.0123456789ab', 'channel' => 'dev'], $W::releaseIdentity('2.28.0', "paywarr=2.28.0-dev.0123456789ab\n"), 'actual dev image');
    same(['version' => 'dev.0123456789abcdef0123456789abcdef01234567', 'channel' => 'dev'], $W::releaseIdentity('2.28.0', "paywarr=dev.0123456789abcdef0123456789abcdef01234567\n"), 'local candidate');
    same(['version' => '2.28.0', 'channel' => 'unknown'], $W::releaseIdentity('2.28.0', "paywarr=latest\n"), 'unknown Docker identity must not be called stable');
    same(['version' => '2.28.0', 'channel' => 'unknown'], $W::releaseIdentity('2.28.0', "paywarr=v2.28.0\npaywarr=3.0.0-beta.1\n"), 'ambiguous metadata');
    same(['version' => '2.28.0', 'channel' => 'unknown'], $W::releaseIdentity('2.28.0', ''), 'missing Docker metadata must not be called stable');
    same(['version' => '2.28.0', 'channel' => 'unknown'], $W::releaseIdentity('2.28.0', "paywarr=main\n"), 'unversioned legacy Docker identity is unknown');
});


test('published channel identity uses registry config and rejects wrong platform or mismatched digest', function () {
    $W=\Paymenter\Extensions\Servers\Paywarr\Paywarr::class;
    $root='https://ghcr.io/v2/paywarr/paywarr/';
    $token='https://ghcr.io/token?service=ghcr.io&scope=repository%3Apaywarr%2Fpaywarr%3Apull';
    $revision=str_repeat('a',40);
    $makeConfig=static fn($version,$rev,$arch='amd64')=>json_encode(['os'=>'linux','architecture'=>$arch,'config'=>['Labels'=>[
        'org.opencontainers.image.version'=>$version,'org.opencontainers.image.revision'=>$rev,
    ]]],JSON_THROW_ON_ERROR);
    $config=$makeConfig('2.29.0-dev.aaaaaaaaaaaa',$revision);
    $configDigest='sha256:'.hash('sha256',$config);
    $manifest=json_encode(['config'=>['digest'=>$configDigest]],JSON_THROW_ON_ERROR);
    $manifestDigest='sha256:'.hash('sha256',$manifest);
    $index=json_encode(['manifests'=>[['platform'=>['os'=>'linux','architecture'=>'amd64'],'digest'=>$manifestDigest]]],JSON_THROW_ON_ERROR);
    $responses=[$token=>'{"token":"public-test"}',$root.'manifests/dev'=>$index,$root.'manifests/'.$manifestDigest=>$manifest,$root.'blobs/'.$configDigest=>$config];
    $get=static function($url,$headers)use(&$responses,$token){
        if ($url!==$token) same('Bearer public-test',$headers['Authorization'],'registry pull-only token');
        return $responses[$url]??null;
    };
    same('2.29.0-dev.aaaaaaaaaaaa',$W::publishedChannelVersion('dev',$get),'valid published index');
    $responses[$root.'manifests/dev']=$manifest;
    same('2.29.0-dev.aaaaaaaaaaaa',$W::publishedChannelVersion('dev',$get),'valid single manifest');
    $responses[$root.'blobs/'.$configDigest]=$makeConfig('2.29.0-dev.bbbbbbbbbbbb',$revision);
    same(null,$W::publishedChannelVersion('dev',$get),'tampered config');
    $wrong=$makeConfig('2.29.0-dev.bbbbbbbbbbbb',$revision);
    $wrongDigest='sha256:'.hash('sha256',$wrong);
    $responses[$root.'manifests/dev']=json_encode(['config'=>['digest'=>$wrongDigest]]);
    $responses[$root.'blobs/'.$wrongDigest]=$wrong;
    same(null,$W::publishedChannelVersion('dev',$get),'revision mismatch');
    $responses[$root.'manifests/dev']=$manifest;
    $responses[$root.'blobs/'.$configDigest]=$config;
    $responses[$root.'manifests/beta']=$manifest;
    same(null,$W::publishedChannelVersion('beta',$get),'dev alias cannot be presented as beta');
    $beta=$makeConfig('2.29.0-beta.1',$revision);
    $betaDigest='sha256:'.hash('sha256',$beta);
    $responses[$root.'manifests/beta']=json_encode(['config'=>['digest'=>$betaDigest]]);
    $responses[$root.'blobs/'.$betaDigest]=$beta;
    same('2.29.0-beta.1',$W::publishedChannelVersion('beta',$get),'valid published beta');
    $arm=$makeConfig('2.29.0-dev.aaaaaaaaaaaa',$revision,'arm64');
    $armDigest='sha256:'.hash('sha256',$arm);
    $responses[$root.'manifests/dev']=json_encode(['config'=>['digest'=>$armDigest]]);
    $responses[$root.'blobs/'.$armDigest]=$arm;
    same(null,$W::publishedChannelVersion('dev',$get),'unsupported platform');
    unset($responses[$root.'manifests/dev']);
    same(null,$W::publishedChannelVersion('dev',$get),'missing alias');
    same(null,$W::publishedChannelVersion('stable',$get),'stable path untouched');
    same(true,$W::hasUpdate(['channel'=>'dev','installed'=>'2.29.0-dev.ffffffffffff','latest'=>'2.29.0-dev.aaaaaaaaaaaa']),'commit hashes not sorted');
    same(false,$W::hasUpdate(['channel'=>'dev','installed'=>'2.29.0-dev.aaaaaaaaaaaa','latest'=>'2.29.0-dev.aaaaaaaaaaaa']),'same version');
    same(false,$W::hasUpdate(['channel'=>'stable','installed'=>'2.29.0','latest'=>'2.28.0']),'stable comparison unchanged');
});

test('historic candidate failure never becomes stable approval', function () {
    $W=\Paymenter\Extensions\Servers\Paywarr\Paywarr::class;
    $record=['version'=>'v1.6.1','revision'=>str_repeat('a',40),'run_id'=>'123','checked_at'=>'2026-12-18T12:43:13Z','result'=>'failure'];
    same('blocked',$W::paymenterCompatibilityState('1.6.1',['tested'=>['1.5.9']],$record),'failure stays blocked');
    $record['result']='success';
    same('candidate_passed',$W::paymenterCompatibilityState('1.6.1',['tested'=>['1.5.9']],$record),'candidate is not stable approval');
    same('blocked',$W::paymenterCompatibilityState('1.6.1',['broken'=>['1.6.1']],$record),'explicit block preserved');
});
