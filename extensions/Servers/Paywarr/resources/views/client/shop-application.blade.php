<form id="shop-application" wire:submit.prevent="submit" class="pw-entry-form pw-entry-application">
    @if($available)
        <h2>{{ $copy['application_heading'] }}</h2>
        <div class="pw-entry-field"><label for="entry-email">{{ $copy['application_email'] }}</label>
        <input id="entry-email" type="email" autocomplete="email" maxlength="254" wire:model="email" required @readonly(auth()->check())>
        @error('email') <p role="alert">{{ $message }}</p> @enderror</div>
        @foreach($questions as $i => $question)
            <div class="pw-entry-field"><label for="entry-answer-{{ $i }}">{{ $question }}</label>
            <textarea id="entry-answer-{{ $i }}" rows="3" maxlength="1000" wire:model="answers.{{ $i }}" required></textarea>
            @error('answers.'.$i) <p role="alert">{{ $message }}</p> @enderror</div>
        @endforeach
        @if($copy['application_help'] !== '')<p class="pw-entry-copy">{{ $copy['application_help'] }}</p>@endif
        <x-captcha :form="'shop-application'" />
        @error('form') <p role="alert">{{ $message }}</p> @enderror
        <button type="submit" wire:loading.attr="disabled" class="pw-entry-primary">{{ $copy['application_button'] }}</button>
    @else
        <p role="alert">{{ $copy['application_changed'] }}</p>
    @endif
</form>
