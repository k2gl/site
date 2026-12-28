import assert from 'node:assert/strict';
import test from 'node:test';
import { fetchPackageSource } from '../src/loaders/package-source.mjs';

function simulate(...responses) {
  const delays = [];
  const request = async (url, options) => {
    assert.equal(url, 'https://raw.githubusercontent.com/k2gl/sigstore-bundle/main/composer.json');
    assert.ok(options.signal instanceof AbortSignal);
    const response = responses.shift();
    if (response instanceof Error) throw response;
    assert.ok(response, 'unexpected additional request');
    return response;
  };

  return {
    delays,
    read: () => fetchPackageSource('sigstore-bundle', 'composer.json', {
      request,
      wait: async (ms) => { delays.push(ms); },
    }),
  };
}

test('a temporary upstream 503 followed by a good response returns only the package file', async () => {
  const { read, delays } = simulate(new Response('unavailable', { status: 503 }), new Response('{"name":"demo"}'));
  assert.equal(await read(), '{"name":"demo"}');
  assert.deepEqual(delays, [500]);
});

test('network errors and timeouts share the retry budget', async () => {
  const { read, delays } = simulate(new TypeError('fetch failed'), new DOMException('timeout', 'TimeoutError'), new Response('ok'));
  assert.equal(await read(), 'ok');
  assert.deepEqual(delays, [500, 1000]);
});

test('a missing file is reported immediately', async () => {
  const { read, delays } = simulate(new Response(null, { status: 404 }));
  await assert.rejects(read, /composer.json for sigstore-bundle.*404/);
  assert.deepEqual(delays, []);
});

test('a third transient failure stops the build with the last status', async () => {
  const { read, delays } = simulate(...[503, 502, 504].map(status => new Response(null, { status })));
  await assert.rejects(read, /composer.json for sigstore-bundle.*504/);
  assert.deepEqual(delays, [500, 1000]);
});
