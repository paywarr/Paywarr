{{-- What is missing in a message, under the editor. The editor is not drawn again with the page (wire:ignore), so its own field
    is marked here, and a form that was just sent gets the cursor in the first field that is wrong. The caller has "sent". --}}
@php($wrong = collect(['subject', 'department', 'priority', 'service', 'message'])->first(fn (string $field): bool => $errors->has($field)))
<div wire:key="ticket-errors-{{ uniqid() }}" x-init="$nextTick(() => {
        const editor = document.querySelector('.EasyMDEContainer .CodeMirror textarea');
        const wrong = {{ \Illuminate\Support\Js::from($wrong) }};
        if (editor) {{ $errors->has('message') ? "{ editor.setAttribute('aria-invalid', 'true'); editor.setAttribute('aria-describedby', 'ticket-message-error'); }" : "{ editor.removeAttribute('aria-invalid'); editor.removeAttribute('aria-describedby'); }" }}
        if (sent && wrong) (wrong === 'message' ? editor : document.getElementById(wrong))?.focus();
        sent = false;
    })">
    @error('message')
    <p id="ticket-message-error" role="alert" class="text-sm text-red-500 mt-1 clear-both">{{ $message }}</p>
    @enderror
    @foreach (['attachments', 'attachments.*'] as $field)
    @error($field)
    <p class="text-sm text-red-500 mt-1 clear-both">{{ $message }}</p>
    @enderror
    @endforeach
</div>
