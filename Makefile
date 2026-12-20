COMPOSE := docker compose

.PHONY: env build up upd down test db-seed db-reset db-check push

env:
	@bash scripts/preparar-env.sh

build: env
	$(COMPOSE) up -d --build --wait
	$(COMPOSE) exec app composer install --no-interaction
	$(COMPOSE) exec app php artisan migrate --seed --force
	$(COMPOSE) run --rm node

up: env
	$(COMPOSE) up

upd: env
	$(COMPOSE) up -d --wait

down:
	$(COMPOSE) down

test:
	$(COMPOSE) exec app php artisan test

db-seed:
	$(COMPOSE) exec app php artisan db:seed --force

db-reset:
	$(COMPOSE) exec app php artisan migrate:fresh --seed --force

db-check:
	$(COMPOSE) exec db healthcheck.sh --connect --innodb_initialized
	$(COMPOSE) exec app php artisan migrate:status

push:
	git add . && git commit -m 'wip' && git push
