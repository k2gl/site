# Development and deployment

Install Node.js 24 LTS, pnpm 9, PHP 8.4.1 or later with the extensions required by
`api/composer.json`, Composer, Make and ShellCheck.

```sh
make verify
```

This installs the locked dependencies, runs the audits and shell lint, tests
README link resolution, builds and checks the site, runs the API test suite,
and executes the PHP example from the Fluent Assertions 13 guide.
Use `make verify-site` or `make verify-api` when working only on that area.

For the live Composer dist example, authenticate GitHub CLI and install curl
and jq, then run `make verify-provenance`. This downloads and verifies a real
published package. CI runs the same target.

Pre-commit users can install the optional hooks with `pre-commit install`.

## Package API updates

```sh
php tools/gen-api.php /path/to/package/clones $(scripts/package-slugs.sh)
```

Use up-to-date source checkouts of every listed package. The generated JSON is
committed under `src/data/api`. The Regenerate API workflow runs weekly,
on demand, and on main when the generator or catalog changes. Missing
checkouts fail the job. If generation changes the data, the workflow verifies
the site before committing and explicitly dispatches the Image workflow.
A no-change generation skips publication.

## Production deployment

The API stores Sigstore's verified trust root and TUF history together under
`/tmp/k2gl-api/sigstore/` on the persistent `api_cache` volume. Preserve this
directory during deployments and cache maintenance. Each refresh takes an
exclusive lock and replaces the state atomically. The bundled snapshot is a
first-use fallback for a download failure. Once the first update succeeds, an
unreadable state or failed refresh returns HTTP 503. Check the API logs and
repository connectivity, then retry with the last trusted state. Recover a
damaged file from protected storage. An explicit `TRUSTED_ROOT_PATH` pin takes
precedence over the online repository.

CI builds the static site, the tools API and the GoAccess images on pull
requests. Main-branch changes publish attested images to GHCR and trigger the
deployment job. Deployment pulls the new images using the existing compose
file maintained with the infrastructure configuration.

After deployment, the Image workflow checks the live routes, the API health
endpoint and representative verification requests. Check the workflow's
result and the live site after changing deployment configuration.

Do not put credentials or infrastructure secrets in the site repository.
