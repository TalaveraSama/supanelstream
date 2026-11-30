SHELL := /bin/sh
GO ?= go

.PHONY: help up down logs test test-go lint php-lint openapi docker-config release clean

help:
	@printf '%s\n' \
	  'up            Start the development stack' \
	  'down          Stop the stack' \
	  'logs          Follow service logs' \
	  'test          Run Go tests and PHP syntax checks' \
	  'lint          Alias for test' \
	  'openapi       Validate the OpenAPI contract (npx)' \
	  'release       Build installable bundles: make release V=0.25.0-motor-xuione'
	  'clean         Remove local build artifacts'

up:
	docker compose up -d --build

down:
	docker compose down

logs:
	docker compose logs -f --tail=100

test: test-go php-lint

test-go:
	cd data-plane && $(GO) test ./...

php-lint:
	sh scripts/php-lint.sh

openapi:
	npx --yes @redocly/cli@latest lint api/openapi.yaml

release:
	bash scripts/make-release.sh "$(V)"

docker-config:
	docker compose config --quiet

clean:
	rm -rf data-plane/bin control-plane/var web/dist
