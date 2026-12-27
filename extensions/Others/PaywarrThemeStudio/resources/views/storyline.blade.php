@php($version = \Paymenter\Extensions\Others\PaywarrThemeStudio\PaywarrThemeStudio::version())
<div wire:ignore class="pw-story" aria-label="{{ __('Paywarr Studio') }}">
    <link rel="stylesheet" href="{{ asset('paywarr/studio/editor.css') }}?v={{ $version }}">
    <p role="status">{{ __('Opening Studio…') }}</p>
</div>
@script
<script>
    (async () => {
        const root = $wire.$el.querySelector('.pw-story') ?? $wire.$el;
        try {
            const { mount, transport } = await import(@js(route('paywarr.studio.script', [$version, 'editor.mjs'])));
            const setup = await $wire.openWorkspace();
            if (!root.isConnected) return;
            mount(root, { ...setup, designs: @js($designs), words: @js(app()->getLocale() === 'en' ? null : app('translator')->getLoader()->load(app()->getLocale(), '*', '*')), leave: @js($this::getUrl(['design' => $this->design])) }, transport($wire));
        } catch (error) {
            console.error(error);
            root.querySelector('[role=status]').textContent = @js(__('Studio could not open. Return to Theme Studio to recover your draft.'));
        }
    })();
</script>
@endscript
