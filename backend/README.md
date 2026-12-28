# Subly Backend · Symfony 7.4 LTS + API Platform 5

Implementación didáctica e independiente del backend de **Subly** usando **PHP 8.3**, **Symfony 7.4 LTS**, **API Platform 5.1**, **Doctrine DBAL 4** y **PostgreSQL con Row Level Security (RLS)** sobre el mismo esquema privado `sc` definido en `../sql/`.

> **Alcance y estado**: esta carpeta convive con la aplicación Next.js de la raíz sin modificar sus rutas ni dependencias. Las pruebas locales se ejecutan contra un clúster PostgreSQL 16 temporal aislado por socket Unix y dobles de prueba en `tests/Double/` para servicios externos. No sustituyen una prueba en staging con Supabase alojado, Google OAuth real, Storage privado, Resend ni Web Push.

## Requisitos locales

- PHP `>= 8.3` con extensiones `bcmath`, `ctype`, `fileinfo`, `gd`, `iconv`, `intl`, `libxml`, `openssl`, `pdo_pgsql`, `simplexml`.
- Composer 2.
- PostgreSQL 16+ (`initdb`, `pg_ctl`, `psql`) para la suite de integración aislada.

## Instalación

```sh
cd backend
composer install
cp .env.example .env
cp .env.example .env.local
```

> El `.gitignore` de la raíz ignora cualquier archivo `.env*` excepto `.env.example` para evitar subir secretos por accidente. Rellena tus credenciales privadas solo en `.env.local` (**nunca** en `.env` ni en Git).

## Documentación OpenAPI / Swagger UI

Con un servidor local en marcha (`php -S 127.0.0.1:8080 -t public`):

- **Swagger UI**: `http://127.0.0.1:8080/api/docs`
- **Esquema OpenAPI 3 JSON**: `http://127.0.0.1:8080/api/docs.jsonopenapi`
- **Comprobación pública**: `GET /api/v1/health`

Exportación sin servidor:

```sh
php bin/console api:openapi:export --output=/tmp/subly-openapi.json
```

## Variables de entorno

Consulta [`.env.example`](.env.example). Todas las claves privadas permanecen solo en el servidor:

| Variable | Uso |
| --- | --- |
| `APP_ENV`, `APP_SECRET` | Entorno y secreto de firma interna Symfony |
| `APP_ALLOWED_ORIGINS` | Orígenes exactos permitidos para escrituras (coma, sin barra final) |
| `APP_ENFORCE_ORIGIN` | En producción, `true` para exigir cabecera `Origin` en escrituras |
| `CORS_ALLOW_ORIGIN` | Expresión regular estricta para `nelmio/cors-bundle` |
| `DATABASE_URL` | Conexión PostgreSQL (TLS en staging/prod; socket Unix en local) |
| `SUPABASE_URL`, `SUPABASE_PUBLISHABLE_KEY` | Verificación de sesión Google OAuth (`/auth/v1/user`) |
| `SUPABASE_SERVICE_ROLE_KEY` | Solo servidor: Storage privado `receipts` y borrado en Auth |
| `CRON_SECRET` | Secreto largo para `POST /api/v1/cron/reminders` (`Bearer`) |
| `RESEND_API_KEY`, `MAIL_FROM` | Recordatorios por correo HTTPS con idempotencia |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_CONTACT` | Configuración Web Push (la entrega real requiere `minishlink/web-push` en staging) |
| `LOCK_DSN` | Almacén de bloqueos (`flock` en local) |

## Mapa principal de endpoints (`/api/v1`)

| Método y ruta | Acceso | Función |
| --- | --- | --- |
| `GET /health` | Público | Estado básico del servicio |
| `GET /workspace` | `ROLE_USER` | Snapshot `REPEATABLE READ` + métricas |
| `GET/POST /subscriptions`, `GET/PUT/DELETE /subscriptions/{id}` | `ROLE_USER` | CRUD de servicios + eventos de cambio |
| `POST /subscriptions/batch` | `ROLE_USER` | Guardado/importación masiva (máx. 500) |
| `GET /subscriptions/export.csv` | `ROLE_USER` | Exportación CSV anti-fórmulas |
| `GET/POST /payments` | `ROLE_USER` | Cobros confirmados, reembolsos conciliados, fallos |
| `GET/POST /payment-methods`, `PUT/DELETE /payment-methods/{id}` | `ROLE_USER` | Alias sin PAN/CVV |
| `GET/POST /budgets`, `PUT /budgets/{id}` | `ROLE_USER` | Presupuestos e histórico |
| `GET/PUT /settings` | `ROLE_USER` | Preferencias, divisas manuales e histórico |
| `GET /insights` | `ROLE_USER` | Recomendaciones explicables y ahorro potencial |
| `GET/POST /savings-decisions` | `ROLE_USER` | Aceptar, posponer o descartar sugerencias |
| `POST /scenarios/simulate`, `POST /scenarios/apply` | `ROLE_USER` | Simulación pura y aplicación con conflictos |
| `GET /calendar/events`, `GET /calendar/export.ics` | `ROLE_USER` | Calendario civil e iCalendar (`subly.ics`) |
| `GET /fx` | `ROLE_USER` | Cotizaciones BCE cacheadas (`sc.exchange_rates`) |
| `GET /backup`, `POST /backup/preview`, `POST /backup/restore` | `ROLE_USER` | Copia JSON v1, impacto y restauración transaccional |
| `GET /attachments`, `POST/GET/DELETE /files/{id}` | `ROLE_USER` | Adjuntos privados sanitizados (`attachment` para PDF) |
| `GET/DELETE /notifications`, `POST /push-devices` | `ROLE_USER` | Avisos internos y registro Push |
| `GET/POST /groups`, `DELETE /groups/{id}` y subrutas | `ROLE_USER` | Grupos, invitaciones SHA-256, repartos en céntimos |
| `GET /providers`, `POST /reports`, `POST /account/erase` | `ROLE_USER` | Catálogo, incidencias y borrado de cuenta |
| `GET /admin/overview`, `PATCH/POST/PUT /admin/*` | `ROLE_ADMIN` | Agregados sin finanzas ajenas, suspensión, flags |
| `POST /cron/reminders` | `ROLE_CRON` | Limpieza, purgas, avisos y reintentos |

Todas las escrituras de usuario exigen la cabecera `X-Subly-Revision` (o `If-Match`) con la revisión actual del perfil y devuelven la nueva revisión en `X-Subly-Revision` y `ETag`.

## Pruebas y calidad

```sh
php bin/console lint:yaml config
php bin/console lint:container
composer openapi:check
composer stan
composer test:unit
composer test:integration
```

`composer test:integration` ejecuta [`bin/test-postgres.sh`](bin/test-postgres.sh), que levanta PostgreSQL 16 aislado en `/tmp` sin escucha TCP, aplica `../tests/bootstrap.sql`, `../sql/001.sql`, `../sql/002.sql`, `../sql/004.sql`, comprueba `../tests/rls.sql`, ejecuta PHPUnit (`Integration`) y elimina el clúster temporal al terminar.

## Guía de aprendizaje

Lee [`docs/GUIA_APRENDIZAJE.md`](docs/GUIA_APRENDIZAJE.md) para entender cada capa, seguir el recorrido de una petición real y practicar con ejercicios guiados.
