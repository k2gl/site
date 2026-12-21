.DEFAULT_GOAL := verify
.PHONY: verify verify-site verify-api verify-provenance

verify: verify-site verify-api

verify-site:
	pnpm install --frozen-lockfile
	pnpm audit
	pnpm test:readme-links
	pnpm build
	bash scripts/check-dist.sh

verify-api:
	cd api && composer validate --strict
	cd api && composer install --prefer-dist --no-interaction --no-progress
	cd api && composer audit --locked
	cd api && php vendor/bin/phpunit
	bash scripts/test-fluent-guide.sh
	@if grep -rnE '(self::|static::|\$$this->|Assert::)assert[A-Za-z]*\(|->expectException' api/tests; then \
		echo "Tests must use fluent fact()/throws(), not native PHPUnit assertions."; exit 1; \
	fi

verify-provenance:
	bash scripts/test-attestation-guide.sh
