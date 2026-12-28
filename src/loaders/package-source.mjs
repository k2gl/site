import { setTimeout as sleep } from 'node:timers/promises';

const retryable = new Set([408, 429, 500, 502, 503, 504]);

/**
 * CI reads the public package sources directly from GitHub. A transient
 * transport failure on one file should not discard a whole catalog build.
 * @param {string} slug
 * @param {string} file
 * @param {{request?: typeof fetch, wait?: (ms: number) => Promise<void>}} options
 */
export async function fetchPackageSource(slug, file, { request = fetch, wait = sleep } = {}) {
  const url = 'https://raw.githubusercontent.com/k2gl/' + slug + '/main/' + file;
  const context = 'Could not read ' + file + ' for ' + slug + ': local miss and ' + url;
  for (let attempt = 1; ; attempt++) {
    try {
      const response = await request(url, { signal: AbortSignal.timeout(15_000) });
      if (response.ok) return await response.text();

      await response.body?.cancel();
      if (!retryable.has(response.status) || attempt === 3) {
        throw new Error(context + ' -> ' + response.status);
      }
    } catch (error) {
      // Node fetch reports transport errors as TypeError, timeouts as TimeoutError.
      if (!(error instanceof TypeError || error?.name === 'TimeoutError')) throw error;
      if (attempt === 3) throw new Error(context + ' -> ' + error.message, { cause: error });
    }
    await wait(500 * attempt);
  }
}
