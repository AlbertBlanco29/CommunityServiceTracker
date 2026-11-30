# Community Service Hours Tracker: Laravel API

```bash
composer install && cp .env.example .env && php artisan key:generate
# start MySQL (or use SQLite: touch database/database.sqlite), then:
php artisan migrate
DEMO_PASSWORD='choose-a-demo-password' php artisan db:seed --class=DemoSeeder
php artisan test
```

- Routes: `routes/api.php` · Middleware: `app/Http/Middleware` · Controllers: `app/Http/Controllers/Api`
- Services: `app/Services` (progress, signed statements) · Log redaction: `app/Logging`, `app/Support`
- API description: [`../docs/openapi.yaml`](../docs/openapi.yaml)

Full setup, HTTPS with Herd, configuration and evidence scripts: see the repository [README](../README.md).
