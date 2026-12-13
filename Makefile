# Pintasan harian. Di Windows gunakan WSL2 (bind mount Docker Desktop biasa lambat).
EXEC   := docker compose exec -u www-data app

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

test-db:
	docker compose exec -T db sh -c 'createdb -U "$$POSTGRES_USER" cms_ugm_tv_test 2>/dev/null || true'

test: test-db
	$(EXEC) sh -lc 'APP_ENV=testing DB_CONNECTION=pgsql DB_DATABASE=cms_ugm_tv_test CACHE_STORE=array QUEUE_CONNECTION=sync SESSION_DRIVER=array MAIL_MAILER=array BROADCAST_CONNECTION=null SIGNAGE_DRIVER=fake ./vendor/bin/pest'

pint:
	$(EXEC) vendor/bin/pint

fresh:     ## reset database + seeder (hanya lokal)
	$(EXEC) php artisan migrate:fresh --seed

scaffold:  ## Fase 0: buat skeleton Laravel di root repo tanpa menimpa file kit
	bash scripts/scaffold.sh
