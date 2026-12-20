import assert from 'node:assert/strict';
import test from 'node:test';
import { renderReadme, rewriteRepositoryLinks } from '../src/loaders/readme-links.mjs';

test('resolve relative README links without changing prose or code', () => {
  const source = [
    '[Guide](docs/guide.md#usage) [License][license] [External](https://example.org) [Jump](#usage)',
    '![Diagram](./docs/diagram.svg) [Root](/docs/root.md)',
    '`[Guide](docs/guide.md#usage)`',
    '',
    '[license]: <LICENSE> "License file"',
    '',
    '```md',
    '[Guide](docs/guide.md#usage)',
    '```',
    '',
  ].join('\n');
  const normalized = rewriteRepositoryLinks(source, 'k2gl/example');
  assert.equal(normalized, source
    .replace('[Guide](docs/guide.md#usage)', '[Guide](https://github.com/k2gl/example/blob/main/docs/guide.md#usage)')
    .replace('![Diagram](./docs/diagram.svg)', '![Diagram](https://raw.githubusercontent.com/k2gl/example/main/docs/diagram.svg)')
    .replace('[Root](/docs/root.md)', '[Root](https://github.com/k2gl/example/blob/main/docs/root.md)')
    .replace('[license]: <LICENSE>', '[license]: <https://github.com/k2gl/example/blob/main/LICENSE>'));
});

test('link destinations with escapes remain valid markdown', () => {
  assert.equal(
    rewriteRepositoryLinks('[Document](docs/a\\).md)', 'k2gl/example'),
    '[Document](https://github.com/k2gl/example/blob/main/docs/a%29.md)',
  );
});

test('render stable GitHub-style fragment IDs and duplicate headings', () => {
  const html = renderReadme('## Verify a *release*\n\n## Verify a release\n');
  assert.match(html, /<h2 id="verify-a-release">Verify a <em>release<\/em><\/h2>/);
  assert.match(html, /<h2 id="verify-a-release-1">Verify a release<\/h2>/);
});
