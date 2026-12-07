# Pintasan harian. Di Windows gunakan WSL2 (bind mount Docker Desktop biasa lambat).
UIDGID := $(shell id -u):$(shell id -g)
EXEC   := docker compose exec -u $(UIDGID) app

.PHONY: network up down logs sh artisan composer test pint fresh scaffold

network:   ## buat jaringan bersama dengan Xibo (sekali saja)
	-docker network create signage-net

up: network  ## jalankan layanan inti
	docker compose up -d --build

down:
	docker compose down

logs:
	docker compose logs -f --tail=100

sh:
	$(EXEC) bash

artisan:   ## make artisan ARGS="migrate"
	$(EXEC) php artisan $(ARGS)

composer:  ## make composer ARGS="require paket/nama"
	$(EXEC) composer $(ARGS)

test:
	$(EXEC) php artisan test

pint:
	$(EXEC) vendor/bin/pint

fresh:     ## reset database + seeder (hanya lokal)
	$(EXEC) php artisan migrate:fresh --seed

scaffold:  ## Fase 0: buat skeleton Laravel di root repo tanpa menimpa file kit
	bash scripts/scaffold.sh
