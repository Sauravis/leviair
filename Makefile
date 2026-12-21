# Atajos de desarrollo. Equivalentes sin make en docs/desarrollo.md.
.PHONY: help up down restart logs ps sh-php sh-node install migrate migrate-test db-provision test test-backend test-frontend qa qa-backend qa-frontend fix demo e2e worker-logs worker-once

DC = docker compose

# Los contenedores php y worker no reciben la contraseña propietaria (DB_PASSWORD), y php
# tampoco la de retención (ADR 0009). Los comandos que las necesitan las reciben solo para
# ese proceso: el shell las lee de .env al ejecutarse, así make no imprime su valor.
env_value = $$(sed -n 's/^$(1)=//p' .env | tr -d '\r')
OWNER = DB_PASSWORD="$(call env_value,DB_PASSWORD)" $(DC) exec -T -e DB_PASSWORD
TESTS = DB_PASSWORD="$(call env_value,DB_PASSWORD)" DB_RETENTION_PASSWORD="$(call env_value,DB_RETENTION_PASSWORD)" $(DC) exec -T -e DB_PASSWORD -e DB_RETENTION_PASSWORD

help: ## Muestra esta ayuda
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-15s\033[0m %s\n", $$1, $$2}'

up: ## Levanta todos los servicios y espera a que estén sanos
	$(DC) up -d --build --wait

down: ## Detiene los servicios (conserva los datos)
	$(DC) down

restart: down up ## Reinicia los servicios

logs: ## Muestra los logs en tiempo real
	$(DC) logs -f

ps: ## Estado de los servicios
	$(DC) ps

worker-logs: ## Logs del worker (cola y tareas periódicas)
	$(DC) logs -f worker

worker-once: ## Ejecuta ahora todas las tareas periódicas y vacía la cola
	$(DC) exec -T worker php bin/console app:worker --once

sh-php: ## Shell en el contenedor PHP
	$(DC) exec php sh

sh-node: ## Shell en el contenedor Node
	$(DC) exec node sh

install: ## Reinstala dependencias de backend y frontend
	$(DC) exec php composer install
	$(DC) exec node npm install

migrate: ## Ejecuta migraciones en la base de datos de desarrollo y protege la auditoría
	$(OWNER) php composer migrate
	$(MAKE) db-provision

migrate-test: ## Ejecuta migraciones en la base de datos de pruebas y protege la auditoría
	$(OWNER) php composer migrate:test
	$(MAKE) db-provision

db-provision: ## Crea las cuentas de MySQL de la aplicación y de retención, y los triggers de auditoría (como root)
	$(DC) exec -T mysql sh /usr/local/bin/leviair-provision

test: test-backend test-frontend ## Ejecuta todas las pruebas

test-backend: ## Pruebas del backend (PHPUnit)
	$(TESTS) php composer test

test-frontend: ## Pruebas del frontend (Vitest)
	$(DC) exec -T node npm test

qa: qa-backend qa-frontend ## Control de calidad completo (igual que la CI)

qa-backend: ## Estilo, análisis estático y pruebas del backend
	$(TESTS) php composer qa

qa-frontend: ## Tipos, lint, pruebas y build del frontend
	$(DC) exec -T node sh -c "npm run typecheck && npm run lint && npm test && npm run build"

fix: ## Corrige el estilo del código PHP automáticamente
	$(DC) exec -T php composer cs:fix

demo: ## Aplica migraciones y restablece los datos de demostración (BORRA usuarios, grupos y departamentos)
	$(MAKE) migrate
	$(OWNER) php php bin/console app:demo-reset --force

PLAYWRIGHT_IMAGE = mcr.microsoft.com/playwright:v1.66.1-noble

e2e: demo ## Pruebas extremo a extremo (Playwright) contra el entorno Docker
	docker run --rm --ipc=host --network container:leviair-nginx-1 \
		-e CI -e E2E_BASE_URL=http://localhost \
		-v "$(CURDIR)/frontend:/app" -v leviair_node_modules:/app/node_modules -w /app \
		$(PLAYWRIGHT_IMAGE) npx playwright test
