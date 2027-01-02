import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/auth.js', 'resources/css/counter.css', 'resources/js/counter.js', 'resources/css/invoice.css', 'resources/css/site.css', 'resources/js/site.js', 'resources/css/admin.css', 'resources/js/admin.js'],
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
