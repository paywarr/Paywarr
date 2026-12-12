<?php

test('release identity: show actual Docker build without confusing channels', function () {
    $W = \Paymenter\Extensions\Servers\Wizarr\Wizarr::class;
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
