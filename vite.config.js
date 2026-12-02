import { relative } from 'node:path';
import { defineConfig, normalizePath } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

function livewireRefresh() {
    return {
        name: 'warehouse-livewire-refresh',
        apply: 'serve',
        configureServer(server) {
            let timer;
            let scope = 'components';
            const changed = (event, file) => {
                const path = normalizePath(relative(server.config.root, file));
                if (!['add', 'change', 'unlink'].includes(event) || !/^(app|routes|resources\/views)\/.*\.php$/.test(path)) return;
                if (/^(routes\/|app\/(Http|View)\/)/.test(path) || (path.startsWith('resources/views/') && !path.startsWith('resources/views/livewire/'))) scope = 'page';
                clearTimeout(timer);
                timer = setTimeout(() => {
                    server.ws.send({ type: 'custom', event: 'warehouse:refresh', data: { scope } });
                    scope = 'components';
                }, 150);
            };
            server.watcher.add(['app', 'routes', 'resources/views'].map(path => `${server.config.root}/${path}`));
            server.watcher.on('all', changed);
            server.httpServer?.once('close', () => {
                clearTimeout(timer);
                server.watcher.off('all', changed);
            });
        },
        handleHotUpdate({ file, server }) {
            const path = normalizePath(relative(server.config.root, file));
            if (/^(app|routes|resources\/views)\/.*\.php$/.test(path)) return [];
        },
    };
}

export default defineConfig({
    server: { host: '127.0.0.1', port: 5173, strictPort: true },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: false,
        }),
        tailwindcss(),
        livewireRefresh(),
    ],
});
