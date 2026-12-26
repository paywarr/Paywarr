<div wire:ignore class="pw-story" aria-label="{{ __('Paywarr Studio') }}">
    <link rel="stylesheet" href="{{ asset('paywarr/studio/editor.css') }}">
    <p role="status">{{ __('Opening Studio…') }}</p>
</div>
@script
<script>
    (async () => {
        const root = $wire.$el;
        try {
            const {mount} = await import(@js(asset('paywarr/studio/editor.mjs')));
            const setup = await $wire.openWorkspace();
            if (!root.isConnected) return;
            mount(root, {
                ...setup, designs: @js($designs),
                write: (document, publish, note) => $wire.writeWorkspace(document, publish, note),
                preview: (document, page, stage) => $wire.studioPreview(document, page, stage),
            });
        } catch {
            root.querySelector('[role=status]').textContent = @js(__('Studio could not open. Return to Theme Studio to recover your draft.'));
        }
    })();
</script>
@endscript
