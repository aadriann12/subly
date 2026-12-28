# Guía de aprendizaje · Backend de Subly en Symfony 7.4 + API Platform 5

Esta guía te explica cómo está construido el backend en `backend/` para que puedas estudiarlo, modificarlo y aprender arquitectura profesional con Symfony, API Platform y PostgreSQL RLS.

## 1. Arquitectura por capas

Separamos responsabilidades en 4 capas claras (similar a Arquitectura Hexagonal / Clean Architecture):

| Capa | Carpeta | Responsabilidad | Equivalente en Next.js (`../`) |
| --- | --- | --- | --- |
| **Dominio puro** | `src/Domain/` | Reglas financieras, fechas civiles, reembolsos, simulaciones, CSV/ICS. **Cero dependencias de Symfony, HTTP o SQL**. | `lib/model.ts`, `lib/insights.ts`, `lib/scenario.ts`, `lib/access.ts`, `lib/export.ts` |
| **Validación y Seguridad** | `src/Validator/`, `src/Security/` | Constraints de entrada, autenticación Bearer JWT (Supabase Google) y `CRON_SECRET`, Voters, control de `Origin`, tamaño máximo, rate-limit y cabeceras HTTP. | `lib/auth.ts`, `proxy.ts`, esquemas Zod |
| **Infraestructura** | `src/Infrastructure/` | Transacciones PostgreSQL con RLS (`DatabaseTransactionManager`), repositorios SQL parametrizados, parser XML BCE seguro contra XXE, sanitizador de adjuntos, correo Resend y runner de recordatorios. | `lib/store.ts`, `lib/groups.ts`, `lib/fx.ts`, `app/api/cron/route.ts` |
| **API / Transporte** | `src/ApiResource/`, `src/State/`, `src/Controller/` | Recursos OpenAPI de API Platform, *State Providers* (lecturas), *State Processors* (escrituras) y controladores binarios (PDF/PNG/CSV/ICS). | `app/api/data/route.ts`, `app/api/file/route.ts`, `app/api/fx/route.ts` |

## 2. Recorrido completo de una petición real (`POST /api/v1/subscriptions`)

Sigue este orden en el código para ver cómo Symfony + API Platform trabajan juntos:

1. **`OriginCheckSubscriber`** (`src/Security/EventSubscriber/`): comprueba que si hay cabecera `Origin`, pertenezca a la lista blanca `APP_ALLOWED_ORIGINS`. Si no, responde `403`.
2. **`BodySizeLimitSubscriber`**: impide peticiones gigantes (`> 4 MB` en API o `> 2 MB` en `/files/*`) respondiendo `413`.
3. **`SupabaseJwtAuthenticator`** (`src/Security/`): extrae `Authorization: Bearer <token>`, valida la identidad Google confirmada con `SupabaseTokenVerifierInterface` y sincroniza `sc.profiles` (devuelve `401` si no es Google confirmado, `403` si está suspendido).
4. **`WriteThrottleSubscriber`**: incrementa `sc.throttle` por minuto en PostgreSQL; si supera 60 escrituras/minuto responde `429`.
5. **Deserialización y validación API Platform**: mapea el JSON a `SubscriptionResource`, ejecuta todos los atributos `#[Assert\...]` y `#[SublyAssert\...]` (incluyendo `ValidSubscriptionValidator` para reglas cruzadas). Si falla, responde `422` en RFC 7807 `application/problem+json`.
6. **`SubscriptionSaveProcessor`** (`src/State/Processor/`):
   - Lee la revisión esperada desde `X-Subly-Revision` (o `If-Match`) con `RevisionHeaderHelper`.
   - Llama a `BackupValidator::validateSubscription()` (doble validación de dominio).
   - Abre transacción con `DatabaseTransactionManager::inUserWriteTransaction()`:
     - Ejecuta `UPDATE sc.profiles SET revision = revision + 1 ... WHERE id = :uid AND revision = :rev AND NOT suspended` (**bloqueo optimista**: si otra pestaña escribió antes, `409 Conflict`).
     - Inserta en `sc.audit_logs` (sin datos financieros).
     - Comprueba feature flag `subs` con `AccessPolicy`.
     - Activa `set_config('request.jwt.claim.sub', :uid, true)` y **`SET LOCAL ROLE authenticated`** (desde este punto PostgreSQL aplica **RLS** automáticamente).
     - Guarda en `subscriptions` y registra los cambios relevantes (`price`, `state`, `period`, etc.) en `subscription_events`.
7. **`SecurityHeadersSubscriber`**: añade `Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `X-Subly-Revision` y `ETag`.

## 3. Decisiones clave de seguridad y exactitud

- **PostgreSQL RLS como segunda barrera**: aunque un programador olvidase un `WHERE uid = :uid`, PostgreSQL impide leer o escribir datos de otro usuario bajo `SET LOCAL ROLE authenticated`. Además, un administrador (`sc.admin()`) **no** tiene acceso a las tablas financieras privadas de terceros.
- **Identificadores dinámicos prohibidos**: `PrivateTable` es un `enum` cerrado. Todos los valores SQL usan parámetros preparados y casts explícitos (`CAST(:ids AS uuid[])`, `ParameterType::BOOLEAN`).
- **Aritmética decimal exacta (`Brick\Math\BigDecimal`)**: no usamos `float` para dinero ni comparaciones de precios o impuestos. El reparto de gastos compartidos usa céntimos enteros (`MoneyMath::splitCents`) para que la suma sea exacta siempre.
- **Fechas civiles sin `modify('+1 month')`**: `CivilDate::addMonths` conserva el día ancla (`2024-01-31` → `2024-02-29` → `2024-03-31`) y `CivilDate::plusDays` opera en UTC puro evitando fallos de cambio de hora (DST).
- **Invitaciones de un solo uso**: en `sc.group_invitations` solo se guarda `hash('sha256', $token)`. Al aceptar o rechazar se hace `DELETE ... RETURNING gid` atómico para evitar condiciones de carrera.
- **Adjuntos endurecidos**: `AttachmentSanitizer` verifica *magic bytes*, decodifica y re-codifica PNG/JPEG con GD (limita a 16 MP y elimina metadatos), rechaza PDF con acciones activas (`/JavaScript`, `/Launch`, `/OpenAction`, `/EmbeddedFile`) y siempre sirve recibos/PDF con `Content-Disposition: attachment`.
- **Anti-XXE**: `EcbXmlParser` rechaza `<!DOCTYPE` / `<!ENTITY` y usa `LIBXML_NONET`.
- **Logs sin secretos**: `SensitiveDataProcessor` redacta `Bearer`, correos, campos financieros y secuencias tipo tarjeta antes de escribir en Monolog.

## 4. Cómo practicar (4 ejercicios guiados)

### Ejercicio 1 · Añadir un filtro por categoría en `GET /api/v1/subscriptions`
1. Lee `src/State/Provider/SubscriptionCollectionProvider.php`.
2. Inyecta `RequestStack` y lee `$request->query->getString('category', '')`.
3. Filtra las suscripciones antes de hidratarlas (o añade una consulta SQL parametrizada en `LedgerRepository`).
4. Añade un caso de prueba en `tests/Integration/SubscriptionApiTest.php` y ejecuta `composer stan && composer test:integration`.

### Ejercicio 2 · Exponer el total anual en `GET /api/v1/insights`
1. Abre `src/State/Provider/InsightsProvider.php`.
2. Añade un nuevo campo público (por ejemplo `$tipsCount`) en `InsightsResult.php`.
3. Comprueba cómo aparece automáticamente en `php bin/console api:openapi:export` y en `/api/docs`.

### Ejercicio 3 · Añadir una nueva regla al motor de ahorro
1. Inspecciona `src/Domain/Finance/InsightsEngine.php`.
2. Añade una regla pura (por ejemplo, avisar cuando `rating === 1` en una suscripción activa).
3. Escribe primero el test unitario en `tests/Unit/InsightsEngineTest.php` y verifica que corre en milisegundos sin base de datos (`composer test:unit`).

### Ejercicio 4 · Validar un cambio con `X-Subly-Revision` en Swagger UI
1. Arranca el servidor local (`php -S 127.0.0.1:8080 -t public`) y abre `/api/docs`.
2. Inspecciona el esquema `Subscription` y los códigos de respuesta (`201`, `401`, `403`, `409`, `422`).
3. Nota cómo `SecurityAndRlsTest` y `SubscriptionApiTest` prueban la concurrencia optimista (`409`) usando esa cabecera.
