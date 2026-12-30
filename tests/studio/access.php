<?php

// Execute inside Paymenter. Synthetic roles have no persisted identity.
use App\Models\Role;
use App\Models\User;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Admin\Pages\ThemeStudio;

$user = new User();
auth()->setUser($user);
foreach ([[], ['admin.settings.update'], ['admin.studio.edit'], ['admin.settings.update', 'admin.studio.edit'], ['*']] as $permissions) {
    $user->setRelation('role', new Role(['permissions' => $permissions]));
    foreach (['edit', 'preview', 'publish', 'restore', 'import'] as $action) {
        $allowed = in_array('*', $permissions, true) || (count($permissions) === 2 && $action === 'edit');
        if (ThemeStudio::allowsStudio($action) !== $allowed) {
            throw new RuntimeException("Unexpected Studio $action grant");
        }
    }
}
echo "studio-policy-ok\n";
