<?php

namespace Paymenter\Extensions\Servers\Paywarr\Concerns;

use App\Helpers\ExtensionHelper;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Paymenter\Extensions\Servers\Paywarr\CustomerPage;
use Paymenter\Extensions\Servers\Paywarr\OwnClient;
use Paymenter\Extensions\Servers\Paywarr\PlexAccessClient;
use Paymenter\Extensions\Servers\Paywarr\WizarrException;
use Throwable;

/**
 * Paywarr's own invitations (OwnClient): the customer makes their user on
 * Jellyfin or Emby in the client area, at /paywarr/account/<code>, and chooses a
 * new password there with a reset link. Only the customer whose subscription
 * the code belongs to can open it, or, for a friend pass, the friend signed in
 * with the mail address it was sent to. Part of Wizarr (Paywarr).
 */
trait Join
{
    /**
     * What $code opens for the signed-in customer: the service, its server's
     * extension, the grant, and what the code is (invitation or reset, with
     * the user's or the invitation's ID). Null: not theirs, used or expired.
     */
    public function joinTarget(int $userId, string $code, ?iterable $services = null, bool $trackOpened = false): ?array
    {
        if (preg_match('/^[a-f0-9]{16}$/', $code) !== 1) {
            return null;
        }
        $services ??= Service::where('user_id', $userId)->whereHas('product.server', fn ($q) => $q->where('extension', 'Paywarr'))
            ->with(['product.server', 'product.settings', 'properties', 'user'])->get();
        foreach ($services as $service) {
            if ((int) $service->user_id !== $userId || !in_array($service->status, ['active', 'pending'], true)) {
                continue;
            }
            try {
                $ext = $this->forServiceServer($service);
                $properties = ExtensionHelper::getServiceProperties($service);
                foreach ($ext->grantKeys($properties) as $grant) {
                    $found = $ext->withGrant($grant, function () use ($ext, $properties, $code, $service) {
                        $view = $ext->grantView($properties);
                        $ext->assertGrantConnection($view);
                        $client = $ext->client();
                        $opened = $client instanceof OwnClient ? $client->opened($code) : null;
                        if ($opened === null && $client instanceof PlexAccessClient && $service->status === 'active'
                            && hash_equals((string) ($view[self::PROP_INVITE_CODE] ?? ''), $code)
                            && ($access = $client->customerInvitation($code)) !== null) {
                            $ext->assertPlexReplacementInvitation($service, $code);

                            return ['kind' => 'plex-invitation', 'id' => $access['id']];
                        }
                        if ($opened === null) {
                            return null;
                        }
                        if ($opened['kind'] === 'invitation') {
                            if (!hash_equals((string) ($view[self::PROP_INVITE_CODE] ?? ''), $code)) {
                                return null;
                            }
                            $ext->assertPlexReplacementInvitation($service, $code);

                            return $opened;
                        }
                        $mine = array_column($ext->parseUsers((string) ($view[self::PROP_USERS] ?? '')), 'id');

                        return in_array($opened['id'], array_map('intval', $mine), true) ? $opened : null;
                    });
                    if ($found !== null) {
                        if ($trackOpened && $found['kind'] === 'invitation') {
                            try {
                                $ext->withGrant($grant, fn () => $ext->client()->recordInvitationOpening($found['id'], $code));
                            } catch (Throwable $e) {
                                Log::warning('Paywarr: could not record invitation opening for service ' . $service->id);
                            }
                        }

                        return ['service' => $service, 'ext' => $ext, 'grant' => $grant] + $found;
                    }
                }
            } catch (Throwable $e) {
                Log::warning('Paywarr: could not check an invitation for service ' . $service->id . ': ' . $e::class);
            }
        }

        return $this->passJoinTarget($userId, $code);
    }

    /**
     * A friend pass: the invitation belongs to the giver's subscription, and
     * opens for the friend signed in with the mail address it was sent to.
     */
    private function passJoinTarget(int $userId, string $code): ?array
    {
        $email = strtolower(trim((string) (\App\Models\User::find($userId)->email ?? '')));
        if ($email === '') {
            return null;
        }
        foreach (self::friendPasses() as $pass) {
            if (!empty($pass['done']) || !empty($pass['claimed']) || $pass['email'] !== $email || !hash_equals((string) $pass['code'], $code)) {
                continue;
            }
            try {
                $service = Service::with(['product.server', 'product.settings', 'properties', 'user'])->find($pass['service']);
                if (!$service) {
                    return null;
                }
                $ext = $this->forServiceServer($service);
                $client = $ext->client(); // the pass's invitation is made on the main connection
                $opened = $client instanceof OwnClient ? $client->opened($code) : null;

                return $opened !== null && $opened['kind'] === 'invitation'
                    ? ['service' => $service, 'ext' => $ext, 'grant' => '', 'pass' => (string) $pass['id']] + $opened : null;
            } catch (Throwable $e) {
                Log::warning('Paywarr: could not check friend pass ' . $pass['id'] . ': ' . $e::class);

                return null;
            }
        }

        return null;
    }

    /**
     * Makes the user (an invitation) or sets the new password (a reset).
     * Returns the user name. Throws WizarrException with a message for the
     * customer.
     */
    public function joinSubmit(array $target, string $username, string $password, string $repeat): string
    {
        if ($password !== $repeat) {
            throw new WizarrException(self::t('The two passwords are not the same.'), 422);
        }
        $ext = $target['ext'];
        $client = $ext->withGrant($target['grant'], function () use ($ext, $target) {
            $ext->assertGrantConnection(ExtensionHelper::getServiceProperties($target['service']));
            if ($target['kind'] === 'invitation') {
                $ext->assertPlexReplacementInvitation($target['service'], (string) ($target['code'] ?? ''));
            }

            return $ext->client();
        });
        if ($target['kind'] === 'reset') {
            $client->resetPassword($target['code'], $password);

            return $client->usernameOf($target['id']);
        }
        $username = trim($username);
        $userId = $client->redeem($target['id'], $username, $password);
        if (isset($target['pass'])) {
            return $username; // the friend's own user: never put on the giver's subscription (the hourly run starts the week)
        }
        $service = $target['service'];
        // Recorded on the subscription at once, so pausing and ending find the user.
        $ext->withGrant($target['grant'], function () use ($ext, $service, $client, $userId, $username) {
            foreach ($client->users() as $user) {
                if ($user['id'] === $userId) {
                    $ext->rememberUsers($service, [$ext->userRow($user)]);
                    $ext->invalidateAccessLinks($service);
                    self::logAdmin($service->user, (int) $service->id, 'Made their user "' . $username . '" in the client area', 'customer');

                    return;
                }
            }
        });

        return $username;
    }

    /** GET and POST /paywarr/account/{code}: the customer's own page. */
    public function ownJoinPage($code)
    {
        $code = (string) $code;
        if (!Auth::check()) {
            return redirect()->guest(route('login')); // back here after signing in or creating an account
        }
        $target = $this->joinTarget((int) Auth::id(), $code, trackOpened: true);
        if ($target === null) {
            $title = self::t('This link does not open here');
            $body = '<p>' . e(self::t('The link is used, expired, or for another account. Sign in with the mail address the link was sent to.')) . '</p>'
                . '<p><a class="font-semibold" href="' . e(route('dashboard')) . '">' . e(self::t('Back to dashboard')) . '</a></p>';

            return $this->joinResponse($title, $body, '', 404);
        }
        $target['code'] = $code;
        $e = fn ($v) => e((string) $v);
        $reset = $target['kind'] === 'reset';
        $ext = $target['ext'];
        $connection = $ext->withGrant($target['grant'], fn () => $ext->grantConnection());
        $client = $connection->primaryClient();
        $plex = $client instanceof PlexAccessClient;
        if ($plex && $target['kind'] === 'plex-invitation') {
            return $this->plexInvitationPage($target, $client);
        }
        $type = OwnClient::TYPES[$connection->config('media_type') ?: 'jellyfin'];
        $error = '';
        $done = null;
        if (request()->isMethod('post')) {
            try {
                $done = $this->joinSubmit($target, (string) request()->input('username'), (string) request()->input('password'), (string) request()->input('password_confirmation'));
                if ($plex && !isset($target['pass']) && $target['service']->status === 'active') {
                    return redirect()->route('extensions.wizarr.account', $code)->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'private, no-store');
                }
            } catch (WizarrException $ex) {
                $error = $ex->status === 422 || $ex->status === 409 ? $ex->getMessage() : self::t('We couldn\'t reach the media server right now. Please try again shortly.');
            } catch (Throwable $ex) {
                Log::warning('Paywarr: media account setup failed: ' . $ex::class);
                $error = self::t('We couldn\'t reach the media server right now. Please try again shortly.');
            }
        }
        $watch = trim((string) $connection->config('public_url'));
        $back = isset($target['pass']) ? url('/') : route('services.show', ['service' => $target['service']->id]);
        if ($plex) {
            $title = self::t('Get Plex access');
            $message = $done === null
                ? self::t('Enter your Plex account email. Plex will ask you to accept the library invitation.')
                : self::t('Plex access was sent to :email. Sign in to Plex and accept the library invitation.', ['email' => $done]);
            $body = '<p class="mb-4">' . $e($message) . '</p>';
            if ($done === null) {
                $body .= '<form method="post" class="grid gap-3">' . csrf_field()
                    . '<label class="grid gap-1">' . $e(self::t('Plex account email'))
                    . '<input type="email" name="username" required maxlength="190" autocomplete="email" class="bg-background-secondary border border-neutral rounded-lg px-3 py-2" value="' . $e(request()->input('username', '')) . '"></label>'
                    . '<button type="submit" class="bg-primary text-white font-semibold rounded-lg px-4 py-2">' . $e(self::t('Send Plex invitation')) . '</button></form>';
            } else {
                $body .= '<a class="font-semibold" href="https://app.plex.tv/">' . $e(self::t('Open Plex')) . '</a>';
            }

            return $this->joinResponse($title, $body, $error);
        }
        if ($done !== null) {
            $body = '<p style="padding:1rem 1.2rem;border-radius:.9rem;background:rgba(34,197,94,.12);margin-bottom:1rem">'
                . $e($reset ? self::t('Your new password is set. Sign in as :name.', ['name' => $done]) : self::t('Your user :name is ready. Sign in with it in the :type app or in the browser.', ['name' => $done, 'type' => $type])) . '</p>'
                . '<div style="display:flex;gap:.8rem;flex-wrap:wrap">'
                . ($watch !== '' && preg_match('~^https?://~', $watch) ? '<a href="' . $e($watch) . '" class="bg-primary text-white font-semibold rounded-lg px-4 py-2">' . $e(self::t('Open :type', ['type' => $type])) . '</a>' : '')
                . '<a href="' . $e($back) . '" class="border border-neutral rounded-lg px-4 py-2">' . $e(isset($target['pass']) ? self::t('Go to the front page') : self::t('Back to your subscription')) . '</a></div>';
        } else {
            $name = $reset ? $client->usernameOf($target['id']) : '';
            $field = fn ($label, $input) => '<label style="display:grid;gap:.3rem"><span style="font-weight:600">' . $e($label) . '</span>' . $input . '</label>';
            $box = 'class="bg-background-secondary border border-neutral rounded-lg px-3 py-2"';
            $body = '<p style="opacity:.8;margin-bottom:1.2rem">' . $e($reset ? self::t('Choose a new password for :name on :type.', ['name' => $name, 'type' => $type])
                    : self::t('Choose the user name and password you will sign in to :type with, in the app on your TV, phone or computer.', ['type' => $type])) . '</p>'
                . '<form method="post" style="display:grid;gap:.9rem" autocomplete="off">' . csrf_field()
                . ($reset ? '<input type="hidden" name="username" value="">'
                    : $field(self::t('User name'), '<input type="text" name="username" required minlength="3" maxlength="32" pattern="[A-Za-z0-9][A-Za-z0-9._\-]{2,31}" value="' . $e(request()->input('username', '')) . '" autocapitalize="none" spellcheck="false" ' . $box . '>'
                        . '<span style="opacity:.7;font-size:.85rem">' . $e(self::t('Letters, digits, dots, dashes or underscores.')) . '</span>'))
                . $field(self::t('Password'), '<input type="password" name="password" required minlength="' . OwnClient::PASSWORD_MIN . '" maxlength="128" autocomplete="new-password" ' . $box . '>')
                . $field(self::t('The password again'), '<input type="password" name="password_confirmation" required minlength="' . OwnClient::PASSWORD_MIN . '" maxlength="128" autocomplete="new-password" ' . $box . '>')
                . '<button type="submit" class="bg-primary text-white font-semibold rounded-lg px-4 py-2" style="justify-self:start">' . $e($reset ? self::t('Set the password') : self::t('Create my user')) . '</button></form>';
        }
        $title = $reset ? self::t('A new password') : self::t('Create your user');

        return $this->joinResponse($title, $body, $error);
    }

    private function plexInvitationPage(array $target, PlexAccessClient $client)
    {
        $service = $target['service'];
        $ext = $target['ext'];
        $code = $target['code'];
        $error = '';
        if (request()->isMethod('post')) {
            try {
                $current = Service::find($service->id);
                abort_unless($current && $current->status === 'active' && (int) $current->user_id === (int) Auth::id(), 403);
                $data = request()->validate(['action' => 'required|in:cancel,edit,resend', 'revision' => 'required|integer|min:0', 'email' => 'nullable|string|max:190']);
                $ext->withGrant($target['grant'], function () use ($ext, $current, $client, $target, $code, $data) {
                    $properties = ExtensionHelper::getServiceProperties($current);
                    $ext->assertGrantConnection($properties);
                    $ext->assertPlexReplacementInvitation($current, $code);
                    abort_unless(hash_equals((string) ($ext->grantView($properties)[self::PROP_INVITE_CODE] ?? ''), $code), 403);
                    $result = $client->changeCustomerInvitation($target['id'], $code, (int) $data['revision'], $data['action'], $data['email'] ?? '');
                    $access = $result['access'];
                    $ext->rememberUserIds($current, []);
                    $ext->rememberUsers($current, $access['share'] === null ? [] : [['id' => $target['id'], 'username' => $access['email'], 'type' => 'plex']]);
                    $ext->invalidateAccessLinks($current);
                    if ($result['error'] !== null) {
                        throw $result['error'];
                    }
                });

                return redirect()->route('extensions.wizarr.account', $code)->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'private, no-store');
            } catch (WizarrException $e) {
                $error = in_array($e->status, [409, 422], true) ? self::t($e->getMessage()) : self::t('Plex could not update the invitation. Please try again shortly.');
            } catch (\RuntimeException $e) {
                if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpException) {
                    throw $e;
                }
                $error = self::t('Plex could not update the invitation. Please try again shortly.');
            }
        }
        $access = $client->customerInvitation($code);
        try {
            $status = $access === null ? 'unavailable' : $client->customerInvitationStatus($access);
        } catch (Throwable) {
            $status = 'unavailable';
        }
        $message = match ($status) {
            'accepted' => self::t('The Plex account has accepted the invitation.'),
            'cancelled' => self::t('The previous invitation was withdrawn. You can send another invitation for this subscription.'),
            'pending' => self::t('An invitation was sent to :email. Sign in to Plex with that address to accept it.', ['email' => $access['email']]),
            default => self::t('Plex could not confirm the invitation status. Please try again shortly.'),
        };
        $body = '<p class="mb-4">' . e($message) . '</p>';
        if (in_array($status, ['pending', 'cancelled'], true)) {
            $body .= '<form method="post" class="grid gap-3">' . csrf_field()
                . '<input type="hidden" name="revision" value="' . (int) ($access['revision'] ?? 0) . '">'
                . '<label class="grid gap-1">' . e(self::t('Plex account email'))
                . '<input type="email" name="email" maxlength="190" autocomplete="email" class="bg-background-secondary border border-neutral rounded-lg px-3 py-2" value="' . e($access['email']) . '"></label>'
                . '<button name="action" value="edit" class="font-semibold">' . e(self::t('Edit email and send invitation')) . '</button>'
                . '<button name="action" value="resend" formnovalidate>' . e(self::t('Resend invitation')) . '</button>'
                . ($status === 'pending' ? '<button name="action" value="cancel" formnovalidate>' . e(self::t('Cancel invitation')) . '</button>' : '') . '</form>';
        }
        $body .= '<p class="mt-4"><a class="font-semibold" href="' . e(route('services.show', ['service' => $service->id])) . '">' . e(self::t('Back to your subscription')) . '</a></p>';

        return $this->joinResponse(self::t('Plex invitation'), $body, $error);
    }

    private function joinResponse(string $title, string $body, string $error, int $status = 200)
    {
        $identity = '<p class="pw-identity">' . e(self::t('Signed in as')) . ' <strong>' . e(Auth::user()->email) . '</strong></p>';

        return response(CustomerPage::show('join', $title, ['body' => $identity . $body, 'error' => $error]), $status)->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'private, no-store');
    }
}
