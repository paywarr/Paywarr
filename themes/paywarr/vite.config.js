import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'
import path from 'path'
import { createHash } from 'crypto'
import { readFileSync } from 'fs'
import tailwindcss from '@tailwindcss/vite'

// Only the stylesheet is built here. The JavaScript is the default theme's
// own build (see views/layouts/app.blade.php), so it always matches the
// Paymenter version it runs on.
//
// Build from Paymenter's folder:  npm run build paywarr
const sources = ['css/app.css', 'css/v2.css'].map((file) => path.resolve(import.meta.dirname, file))

export default defineConfig({
    plugins: [
        laravel({
            input: sources,
            buildDirectory: 'paywarr/',
            refresh: true,
        }),
        tailwindcss(),
        // What was built, so that a test can tell when a stylesheet was changed and not built again.
        {
            name: 'paywarr-source',
            generateBundle() {
                const hash = createHash('sha256')
                for (const file of sources) hash.update(readFileSync(file))
                this.emitFile({ type: 'asset', fileName: 'assets/source.sha256', source: hash.digest('hex') + '\n' })
            },
        },
    ],
})
