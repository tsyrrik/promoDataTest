# Promo Data Test

Тестовое задание на Laravel: формирование CSV-отчётов по минимальным и максимальным
ценам товаров и страница контроля процессов.

## Окружение

- PHP 8.4 FPM
- Laravel 13
- PostgreSQL 17
- Nginx 1.28

Для работы нужны Docker, Docker Compose и Make.

## Первый запуск

```bash
make init
```

Приложение будет доступно по адресу <http://localhost:8081>, PostgreSQL — на
`127.0.0.1:54320`.

## Команды

```bash
make init
make up
make down
make test
```
