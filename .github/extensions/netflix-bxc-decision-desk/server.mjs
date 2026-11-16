import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';

const assets = {
    '/': ['index.html', 'text/html; charset=utf-8'],
    '/app.js': ['app.js', 'text/javascript; charset=utf-8'],
    '/style.css': ['style.css', 'text/css; charset=utf-8'],
};

const statusFor = {
    invalid_input: 400,
    unknown_item: 404,
    already_posted: 409,
    storage_busy: 409,
    identity_conflict: 409,
    source_failed: 502,
};

export async function startServer(desk) {
    let origin;
    const server = createServer(async (request, response) => {
        const send = (status, type, body) => {
            response.writeHead(status, {
                'Content-Type': type,
                'Cache-Control': 'no-store',
                'X-Content-Type-Options': 'nosniff',
                'Content-Security-Policy': "default-src 'self'; img-src 'self' https: data:; script-src 'self'; style-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'none'; form-action 'none'",
            });
            response.end(body);
        };
        const json = (status, value) => send(status, 'application/json; charset=utf-8', JSON.stringify(value));

        try {
            if (request.headers.host !== new URL(origin).host) {
                return json(403, { error: 'Unexpected host.' });
            }
            if (request.method === 'GET' && request.url === '/api/desk') {
                return json(200, await desk.view());
            }
            if (request.method === 'GET' && request.url === '/api/revision') {
                return json(200, { revision: await desk.revision() });
            }
            if (request.method === 'GET' && Object.hasOwn(assets, request.url)) {
                const [file, type] = assets[request.url];
                return send(200, type, await readFile(new URL(file, import.meta.url)));
            }
            const routes = {
                '/api/refresh': () => desk.refresh(),
                '/api/message': (input) => desk.addMessage(input, 'owner'),
                '/api/status': (input) => desk.setStatus(input, 'owner'),
                '/api/final': (input) => desk.postFinal(input),
            };
            if (request.method !== 'POST' || !Object.hasOwn(routes, request.url)) {
                return json(404, { error: 'Not found.' });
            }
            if (request.headers.origin !== origin || request.headers['content-type'] !== 'application/json') {
                return json(403, { error: 'Use a same-origin JSON request.' });
            }
            let body = '';
            request.setEncoding('utf8');
            for await (const chunk of request) {
                body += chunk;
                if (Buffer.byteLength(body) > 65536) {
                    return json(413, { error: 'Request is too large.' });
                }
            }
            let input;
            try {
                input = JSON.parse(body || '{}');
            } catch {
                return json(400, { error: 'Invalid JSON.' });
            }
            return json(200, await routes[request.url](input));
        } catch (error) {
            return json(statusFor[error.code] ?? 500, { error: error.message, code: error.code || 'server_error' });
        }
    });

    await new Promise((resolve, reject) => {
        server.once('error', reject);
        server.listen(0, '127.0.0.1', resolve);
    });
    origin = `http://127.0.0.1:${server.address().port}`;
    return {
        url: `${origin}/`,
        close: () => new Promise((resolve, reject) => {
            server.close((error) => error ? reject(error) : resolve());
            server.closeIdleConnections();
        }),
    };
}
