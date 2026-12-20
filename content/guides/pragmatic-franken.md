---
title: "Start a Symfony application with Pragmatic FrankenPHP"
description: "A PHP 8.5 and Symfony 8 application starter with Docker, vertical slices, tests and a verified production image."
order: 90
---

[k2gl/pragmatic-franken](https://github.com/k2gl/pragmatic-franken) is an
application starter for PHP 8.5, Symfony 8 and FrankenPHP. It includes
PostgreSQL, Redis, Messenger, vertical slices and example HTTP endpoints.
The project provides a Docker development environment and a verified production
image with build-provenance attestations.

## Create a project

If PHP 8.5 and Composer are installed on your host:

```bash
composer create-project k2gl/pragmatic-franken my-app
cd my-app
make install
make init name=my-app
make smoke
```

For Docker-only development, use the [GitHub template](https://github.com/k2gl/pragmatic-franken/generate)
or clone the repository, then run the same Make targets.

## Verify your changes

The development gate includes Laravel Pint, PHPStan level 10, PHPUnit 13 and
[Fluent Assertions 13](/packages/phpunit-fluent-assertions).

```bash
make ci
make docs-check
```

Read the [architecture decisions](https://github.com/k2gl/pragmatic-franken/tree/main/docs/adr)
and [development guide](https://github.com/k2gl/pragmatic-franken/blob/main/docs/guides/development.md)
before introducing a new feature. The production-image CI checks startup,
readiness and known container vulnerabilities.

- [Releases and installation on Packagist](https://packagist.org/packages/k2gl/pragmatic-franken)
- [Upgrade guide](https://github.com/k2gl/pragmatic-franken/blob/main/UPGRADE.md)
- [Supply-chain verification](https://github.com/k2gl/pragmatic-franken/blob/main/docs/guides/supply-chain.md)
