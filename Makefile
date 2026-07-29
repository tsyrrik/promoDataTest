.PHONY: init up down test

init:
	@test -f .env || cp .env.example .env
	docker compose up --build -d
	docker compose exec php php artisan key:generate --force
	docker compose exec php php artisan migrate --seed --force

up:
	docker compose up -d

down:
	docker compose down

test:
	docker compose exec php php artisan test
