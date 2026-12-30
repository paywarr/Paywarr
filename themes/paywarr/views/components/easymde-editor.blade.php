@once
    {{-- Paywarr: the editor bundle comes from the default theme's build. --}}
    @vite('themes/default/js/easymde-entry.js', 'default')
@endonce

@script
    <script>
        const initializeEditor = () => {
            const editor = new EasyMDE({
                element: document.getElementById('editor'),
                spellChecker: false,
                previewImagesInEditor: true,
                autoDownloadFontAwesome: false,
                status: [{
                    className: 'upload-image',
                    defaultValue: '',
                }],
                toolbar: [{
                        name: 'bold',
                        title: 'Bold',
                        action: EasyMDE.toggleBold,
                    }, {
                        name: 'italic',
                        title: 'Italic',
                        action: EasyMDE.toggleItalic,
                    }, {
                        name: 'strikethrough',
                        title: 'Strikethrough',
                        action: EasyMDE.toggleStrikethrough,
                    }, {
                        name: 'link',
                        title: 'Link',
                        action: EasyMDE.drawLink,
                    }, '|',
                    {
                        name: 'heading',
                        title: 'Heading',
                        action: EasyMDE.toggleHeadingSmaller,
                    }, '|',
                    {
                        name: 'quote',
                        title: 'Quote',
                        action: EasyMDE.toggleBlockquote,
                    }, {
                        name: 'code',
                        title: 'Code',
                        action: EasyMDE.toggleCodeBlock,

                    }, {
                        name: 'unordered-list',
                        title: 'Bulleted list',
                        action: EasyMDE.toggleUnorderedList,
                    }, {
                        name: 'ordered-list',
                        title: 'Numbered list',
                        action: EasyMDE.toggleOrderedList,
                    }, '|',
                    {
                        name: 'undo',
                        title: 'Undo',
                        action: EasyMDE.undo,
                    }, {
                        name: 'redo',
                        title: 'Redo',
                        action: EasyMDE.redo,
                    },

                ],
            });

            // Paywarr: the toolbar's buttons and the text field have names for screen readers.
            editor.codemirror.getInputField().setAttribute('aria-label', @js(__('ticket.reply')));

            editor.codemirror.on('change', function() {
                @this.set('message', editor.value(), false);
            });

            // Listen for event called saved
            $wire.on('saved', () => {
                editor.clearAutosavedValue();
                editor.value('');
            });
        };

        if (window.EasyMDE) {
            initializeEditor();
        } else {
            document.addEventListener('easymde:ready', initializeEditor, { once: true });
        }
    </script>
@endscript
