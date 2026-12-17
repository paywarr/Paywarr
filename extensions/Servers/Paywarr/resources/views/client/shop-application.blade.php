<form id="shop-application" wire:submit.prevent="submit" class="pw-entry-form">
    @if($available)
        <h2>Apply for access</h2>
        <label for="entry-email">Email address</label>
        <input id="entry-email" type="email" autocomplete="email" maxlength="254" wire:model="email" required @readonly(auth()->check())>
        @error('email') <p role="alert">{{ $message }}</p> @enderror
        @foreach($questions as $i => $question)
            <label for="entry-answer-{{ $i }}">{{ $question }}</label>
            <textarea id="entry-answer-{{ $i }}" rows="3" maxlength="1000" wire:model="answers.{{ $i }}" required></textarea>
            @error('answers.'.$i) <p role="alert">{{ $message }}</p> @enderror
        @endforeach
        <p>Only the review team can see your answers. Leave out passwords and payment details.</p>
        <x-captcha :form="'shop-application'" />
        @error('form') <p role="alert">{{ $message }}</p> @enderror
        <button type="submit" wire:loading.attr="disabled" class="pw-entry-primary">Send application</button>
    @else
        <p role="alert">This form has changed. Refresh the page before continuing.</p>
    @endif
</form>
