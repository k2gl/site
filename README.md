# k2gl.com

The documentation + blog site for the [k2gl](https://github.com/k2gl) family of
open-source PHP packages. Single domain, SEO-consolidated, and built to be read by
humans, search engines, and AI agents alike.

## How it works

Every package page is a projection of **one content substrate** per package:

- **README.md** (prose synced from the package repo, with repository-relative link destinations resolved for the site)
- **composer.json** (structured metadata: install, requirements, dependency graph)
- human enrichment (tagline, family, hook) that lives here, never in the package repos

From that single substrate the build emits, for each package, all of:

| Route | For |
|-------|-----|
| `/packages/{name}` | the canonical HTML page (humans, search) |
| `/packages/{name}.md` | a clean markdown twin (agents/LLMs, `noindex`) |
| `/packages/{name}.json` | the structured feed |
| `/llms.txt`, `/llms-full.txt` | the [llmstxt.org](https://llmstxt.org) agent index |

Because they all read the same substrate, human docs and machine docs cannot drift.

## Develop

Use Node.js 24 LTS, pnpm 9, PHP 8.4.1 or later, Composer, Make and ShellCheck.

```bash
pnpm install
pnpm dev      # http://localhost:4321
pnpm build    # astro build + pagefind -> dist/
```

Run `make verify` from a fresh checkout to install locked dependencies, audit
both dependency trees, build and check the site, run the API tests and execute
the PHP example from the [Fluent Assertions 13 guide](content/guides/fluent-assertions-13.md).
CI uses the same two targets (`verify-site` and `verify-api`), with additional
container build and security checks. Run `make verify-provenance` with curl, jq
and an authenticated GitHub CLI to verify the published Composer dist example
from the attestation guide, as CI also does. See [development and deployment](docs/development.md) for the full verification procedure.

The content loader reads local sibling clones (`../{package}/README.md`) when
present, and falls back to `raw.githubusercontent.com` — so it builds hermetically
in CI without checking out the package repos.

The reflected API surface (`src/data/api/*.json`, what the package pages and their
machine twins list as classes and methods) is generated, not hand-written:
`php tools/gen-api.php /path/to/packages [slug ...]` reads the packages' `src/`
with PHP's tokenizer. `.github/workflows/api.yml` re-runs it weekly (and on
demand) over fresh clones of every slug in `PACKAGES` and commits the result.

## Stack

Astro 7 (static) · Pagefind search · Caddy 2 (serving) · portable Docker image.
No vendor lock-in — the image deploys to any VPS.

## Status

All 21 Composer libraries are in the catalog, each with a markdown twin and
structured feed. The Pragmatic FrankenPHP application starter has a dedicated guide.

The dependency overrides for source-map-js, esbuild, css-what and css-select
select patched transitive versions while their upstream consumers catch up.
Remove the overrides when the regular dependency resolution passes the audit.
