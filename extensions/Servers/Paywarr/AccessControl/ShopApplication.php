<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

use App\Traits\Captchable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/** Uses the same CAPTCHA component and validation as Paymenter registration. */
final class ShopApplication extends Component
{
    use Captchable;

    #[Locked]
    public int $revision;

    public string $email = '';

    public array $answers = [];

    public function mount(): void
    {
        $form = AdmissionSettings::read();
        $this->revision = $form['version'];
        $this->answers = array_fill(0, count($form['questions']), '');
        // A guest who came from the Discord login (finishDiscordSignIn) has the address filled in.
        $this->email = (string) (Auth::user()->email ?? session('shop_access_discord'));
    }

    public function submit(): void
    {
        $key = 'shop-apply:' . hash('sha256', (string) request()->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('form', AdmissionCopy::texts()['application_throttled']);

            return;
        }
        RateLimiter::hit($key, 300);
        $this->validate(['email' => 'required|string|email|max:254', 'answers' => 'array|max:5',
            'answers.*' => 'required|string|max:1000', 'captcha' => 'nullable|string|max:8192']);
        try {
            $this->captcha();
            $user = Auth::user();
            if (session()->has('impersonating') || ($user !== null && (!$user->hasVerifiedEmail()
                || AdmissionWorkflow::email($user->email) !== AdmissionWorkflow::email($this->email)
                || (new AdmissionStore)->forUser((int) $user->id, $user->email) !== 'none'))) {
                throw new \DomainException('Account unavailable.');
            }
            AdmissionSettings::submit($this->email, $this->answers, $this->revision);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            $this->addError('form', AdmissionCopy::texts()['application_error']);

            return;
        }
        session()->flash('shop_access_notice', AdmissionCopy::texts()['application_sent']);
        $this->redirectRoute('extensions.wizarr.shop-access');
    }

    public function render()
    {
        $form = AdmissionSettings::read();

        return view('wizarr::client.shop-application', [
            'available' => $form['mode'] === 'application' && $form['open'] && $form['version'] === $this->revision
                && (new AdmissionSeats)->hasRoom('ordinary'),
            'questions' => $form['questions'],
            'copy' => AdmissionCopy::texts(),
        ]);
    }
}
