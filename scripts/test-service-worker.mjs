import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../public/service-worker.js', import.meta.url), 'utf8');
const origin = 'https://warehouse.example';

function worker(response, cached) {
    const listeners = new Map();
    const entries = new Map(cached ? [[`${origin}/build/assets/app.css`, cached]] : []);
    let fetches = 0;
    const cache = {
        match: async request => entries.get(request.url)?.clone(),
        put: async (request, value) => entries.set(request.url, value),
        delete: async request => entries.delete(request.url),
        keys: async () => [...entries.keys()].map(url => new Request(url)),
    };
    vm.runInNewContext(source, {
        URL,
        self: {
            registration: { scope: `${origin}/` },
            location: { origin },
            addEventListener: (name, handler) => listeners.set(name, handler),
        },
        caches: { open: async () => cache },
        fetch: async () => {
            fetches++;
            return response.clone();
        },
    });
    return {
        entries,
        get fetches() { return fetches; },
        request: async () => {
            let result;
            listeners.get('fetch')({
                request: new Request(`${origin}/build/assets/app.css`),
                respondWith: value => { result = value; },
            });
            return await result;
        },
    };
}

test('an HTML error or tunnel warning cannot be cached as a stylesheet', async () => {
    const app = worker(new Response('<html>Tunnel warning</html>', {
        headers: { 'Content-Type': 'text/html; charset=utf-8' },
    }));

    await app.request();

    assert.equal(app.entries.size, 0);
});

test('a poisoned stylesheet cache is discarded and recovered from the network', async () => {
    const app = worker(
        new Response('.icon{width:20px}', { headers: { 'Content-Type': 'text/css' } }),
        new Response('<html>Old error page</html>', { headers: { 'Content-Type': 'text/html' } }),
    );

    const response = await app.request();

    assert.equal(response.headers.get('Content-Type'), 'text/css');
    assert.equal(await response.text(), '.icon{width:20px}');
    assert.equal(app.fetches, 1);
});

test('valid stylesheets are reused from cache', async () => {
    const app = worker(new Response('.icon{width:20px}', {
        headers: { 'Content-Type': 'text/css; charset=utf-8' },
    }));

    await app.request();
    const response = await app.request();

    assert.equal(await response.text(), '.icon{width:20px}');
    assert.equal(app.fetches, 1);
});

test('a missing asset cannot be cached', async () => {
    const app = worker(new Response('Not found', { status: 404 }));

    await app.request();

    assert.equal(app.entries.size, 0);
});
