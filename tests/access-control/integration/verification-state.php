<?php

use App\Models\User;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\PremiumAccess;

$user = User::where('email', 'fresh-buyer@example.com')->firstOrFail();
$choice = PremiumAccess::choice($user);
echo 'STATE ' . json_encode([
    'verified' => $user->email_verified_at !== null,
    'product' => $choice ? App\Models\Product::findOrFail($choice['product_id'])->slug : null,
]) . "\n";
