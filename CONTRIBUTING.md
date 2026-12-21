# Contributing

Run `make verify` before opening a pull request. See
[development and deployment](docs/development.md) for prerequisites and details.

Package pages are built from the published package README and Composer
metadata. Put package-specific API documentation in its source repository.
Keep guides here focused on runnable examples and complete workflows.

Add or update tests when changing the API or content loader. CI checks the
site, API, executable guides and three Docker images.

For security reports, follow [SECURITY.md](SECURITY.md).
