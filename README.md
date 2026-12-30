# Subly

Subly te ayuda a organizar tus suscripciones, consultar los próximos cobros en un calendario y comparar cuánto ahorrarías al cambiar de plan o dar de baja un servicio.

[Visitar Subly](https://subly-es.vercel.app/) · [Probar el panel sin cuenta](https://subly-es.vercel.app/preview)

**Estado del proyecto.** La web y el panel de prueba están disponibles. El panel empieza vacío y pierde los cambios al recargar la página. Usa datos ficticios. La configuración de Google, Supabase, correo y notificaciones push sigue pendiente.

![Portada de Subly con la calculadora de gastos y el acceso al panel de prueba](docs/subly.png)

## Cómo probarlo

1. Añade una suscripción anual de 120 € en el panel de prueba.
2. Comprueba que el resumen muestra un coste mensual equivalente de 10 € y que el calendario prevé un único cobro de 120 € al año.
3. Abre **Ahorro** y simula un cambio de precio. Puedes comparar el gasto antes de aplicar el cambio.

## Tecnologías

Next.js con App Router, React y TypeScript. La interfaz usa Tailwind CSS y Recharts. Symfony 7.4 y API Platform 5.1 en `runtime/` exponen la API privada desde un contenedor FrankenPHP. PostgreSQL y Supabase aportan persistencia, autenticación y almacenamiento privado. Consulta la [instalación, verificación y reversión del backend](docs/symfony.md).

Consulta [PLAN.md](PLAN.md) para el estado por requisito y [AGENTS.md](AGENTS.md) para las reglas de desarrollo.

## Arranque local

Utiliza Node compatible con las versiones fijadas en package-lock.json y npm. La validación local se hizo con Node 26.0.0, Chrome y PostgreSQL 18. Antes de desplegar comprueba también el runtime elegido para Vercel.

```sh
git clone https://github.com/aadriann12/subly.git
cd subly
npm ci
npm run dev
```

Abre [la web](http://localhost:3000) o [el panel temporal](http://localhost:3000/preview). El panel temporal empieza vacío, funciona en memoria y pierde los cambios al recargar. No subas datos reales a esa vista. Sin configuración de Google y Supabase las rutas privadas deniegan el acceso. El botón de Google informa de la falta de configuración.

## Arquitectura

- Next.js App Router entrega páginas y rutas HTTP. proxy.ts añade CSP por petición y renueva las cookies de acceso. app/private.tsx comprueba la identidad antes de mostrar panel o administración.
- El navegador solicita el espacio al servidor. POST /api/data recibe acciones tipadas por operación con revisión optimista. El adaptador SSR reenvía la sesión y la API valida la identidad en Supabase, comprueba el origen y ejecuta SQL parametrizado con PDO. La versión de perfil evita escrituras sobre una versión desactualizada.
- runtime/src/Service/Database.php abre transacciones y fija identidad y rol locales. sc permanece fuera de la API de datos pública. El servidor necesita privilegios para operaciones específicas de perfil, grupo y tareas. Las operaciones financieras de usuario pasan por authenticated y RLS. El administrador de la aplicación no obtiene acceso financiero general por ser administrador.
- lib/model.ts concentra validación, equivalencias y recurrencias. Las fechas son civiles. El equivalente de intervalos diarios usa 365 días y el de intervalos mensuales 12 meses. La tasa se expresa en unidades de cada divisa por EUR. Las previsiones se calculan con las condiciones vigentes. Los pagos conservan importe y tasa propios. Un cambio de configuración no confirma un cobro.
- lib/insights.ts genera recomendaciones y alertas. Las cifras de ahorro son escenarios. Los grupos registran repartos y aportaciones, sin movimientos de dinero. El coste individual de una suscripción puede introducirse manualmente.
- Los CSV bancarios se analizan en cliente. La detección actual requiere nombre, importe y separación de 26 a 33 días entre los dos últimos movimientos. Selecciona solo servicios revisados. La copia JSON restaura el libro privado. No incluye binarios, credenciales ni membresías de grupos. La salida PDF emplea el diálogo de impresión del navegador.

## Copias y devoluciones

En **Importar y exportar**, descarga la copia JSON. Guarda el archivo en un lugar privado porque contiene información financiera sin cifrar. La versión 1 mantiene la estructura plana y acepta copias anteriores sin versión si sus registros son coherentes. El límite de 4.000.000 bytes incluye la petición completa. Una exportación que exceda ese límite sirve para revisión, pero no podrá restaurarse directamente.

1. Abre el JSON y revisa cuántos servicios se añaden, actualizan o eliminan. La identificación se hace por UUID, aunque el nombre coincida.
2. Descarga la copia previa antes de confirmar si quieres poder volver al estado actual. La descarga es opcional. Al confirmar también se sustituyen movimientos, eventos, métodos, preferencias, presupuestos y decisiones de ahorro.
3. Los adjuntos de los servicios que conservan el identificador permanecen en la cuenta. La operación se bloquea si un servicio omitido tiene adjuntos. Para continuar sin perder información, usa una copia que incluya ese servicio. El JSON por sí solo no traslada archivos a otra cuenta.
4. Si hay una edición concurrente, vuelve a cargar los datos y revisa el impacto antes de reintentar. Una restauración fallida se revierte dentro de la transacción. Las copias con identificadores repetidos, movimientos o eventos sin servicio, cargos duplicados o devoluciones no conciliables requieren revisión.

Para registrar una devolución, abre el servicio, despliega **Registrar un pago**, selecciona **Reembolso** y elige un cobro confirmado. El saldo disponible se calcula en la moneda original, aunque el servicio haya cambiado de precio o moneda. El total devuelto no puede exceder el cobro. La fecha de operación debe estar entre la fecha de pago y hoy en la zona de la cuenta. Se admite que el vencimiento sea posterior a la operación si se pagó por adelantado. El registro no envía dinero.

## Simulador de ahorro

En **Ahorro** prueba una baja, otro precio o plan, un cambio de frecuencia o moneda, o una nueva suscripción. El importe es el de cada cobro. Cambiar la frecuencia conserva ese precio. La conversión de moneda incluye descuento, parte individual y oferta anual si existen. Comprueba la fecha del cambio manual, ya que el simulador rechaza fechas futuras pero no descarta tasas antiguas. Si falta una tasa necesaria, se bloquean el cálculo y la aplicación.

El simulador compara las facturas recurrentes completas a coste constante. No incluye pagos únicos ni prepagos en el equivalente mensual. El ahorro recomendado, en cambio, usa el coste individual y conserva al menos una cuota por nombre repetido. Una categoría compartida o un uso desconocido no aportan ahorro por sí solos. Las cifras son estimaciones, no una garantía de que dos planes cubran las mismas necesidades.

**Aplicar cambios** solicita confirmación y guarda solo los servicios modificados. Si otra edición cambia una de esas filas, restablece y revisa el escenario. Cancelar un servicio aquí no lo da de baja en el proveedor.

## Configuración privada

Crea .env.local para Next a partir de .env.example solo en tu entorno. Configura el proceso PHP por separado siguiendo la [guía del backend](docs/symfony.md). No sustituyas secretos existentes. Reinicia Next tras modificar variables. Nunca uses una clave de servicio en variables NEXT_PUBLIC.

| Variable | Contenido |
| --- | --- |
| APP_URL | Origen exacto sin barra final. En local http://localhost:3000. En el entorno remoto HTTPS |
| SUBLY_API_URL | URL interna de Symfony. Vercel la inyecta en Next mediante un enlace privado |
| PGSSLROOTCERT | Ruta opcional de la CA de PostgreSQL en el contenedor |
| SUPABASE_URL | URL del proyecto Supabase |
| SUPABASE_PUBLISHABLE_KEY | Clave publicable del proyecto para el cliente SSR |
| SUPABASE_SERVICE_ROLE_KEY | Clave privilegiada solo en servidor para Storage y eliminación de cuenta |
| DATABASE_URL | Conexión PostgreSQL de servidor con TLS verificado. Preferir pool de transacciones y comprobar cambio de rol local |
| CRON_SECRET | Secreto largo aleatorio para el cron. Nunca incluirlo en enlaces |
| RESEND_API_KEY, MAIL_FROM | API de Resend y remitente del dominio verificado |
| NEXT_PUBLIC_VAPID_KEY, VAPID_PRIVATE_KEY | Par VAPID generado por el operador. Solo la pública se comparte |
| VAPID_CONTACT | Dirección mailto del operador para Web Push |
| NEXT_PUBLIC_CONTACT | Correo público de contacto del producto |

## Supabase y Google

1. Utiliza el proyecto de pruebas autorizado de Subly. Estas instrucciones de inicialización solo sirven para una instancia vacía. Conserva una copia antes de aplicar cambios. Ejecuta con SQL Editor o psql, en orden, [001](sql/001.sql), [002](sql/002.sql), [003](sql/003.sql) y [004](sql/004.sql). Se requiere un proyecto limpio con auth.users, auth.uid, rol authenticated y Storage. 001 crea sc. 002 carga el catálogo inicial. 003 crea el bucket privado receipts. 004 añade limpieza de objetos, índices y perfil automático. No ejecutar los scripts de tests en Supabase.
2. Revisa y aplica manualmente [005](sql/005.sql), [006](sql/006.sql) (catálogo ampliado de 630 servicios en `sc.catalog_seed`; reversión segura en [006_rollback](sql/006_rollback.sql)) y [007](sql/007.sql) (vínculo opcional privado grupo-suscripción en `sc.shared_subscription_links`; reversión en [007_rollback](sql/007_rollback.sql)) tras una copia de seguridad y prueba aislada según la [guía de activación](docs/symfony.md). Nunca sobrescribas migraciones ya aplicadas (`001`–`005`) y valida el resultado con `docs/check-supabase.sql`. Mantén sc fuera de los esquemas expuestos. Verifica los privilegios de la conexión del servidor y los privilegios efectivos de authenticated, anon y del propietario de las tablas. La conexión de tareas y gestión necesita acceso a sc para el trabajo privilegiado y capacidad de asumir authenticated en transacción. No uses la cuenta maestra como solución permanente. Validar estos permisos en staging es obligatorio.
3. En Google Cloud crea un cliente OAuth de tipo web. Usa el callback que muestra Supabase para el proveedor Google, normalmente https://PROJECT_REF.supabase.co/auth/v1/callback. Configura únicamente identidad, correo y perfil. Configura identificador y secreto en Supabase Auth. Deshabilita correo con contraseña, acceso anónimo y demás proveedores.
4. En Supabase configura Site URL con el origen y autoriza exactamente APP_URL/auth/callback por entorno. Google vuelve primero a Supabase. Supabase vuelve a la ruta de Next que intercambia el código PKCE por la sesión. Evita comodines amplios. Sigue la [guía de Google de Supabase](https://supabase.com/docs/guides/auth/social-sign-in/auth-google).
5. Inicia sesión con dos cuentas de prueba autorizadas. Comprueba perfil inicial, foto, cookies, cierre, permisos negativos, exportación y borrado. Las pruebas locales no validan estos pasos.

### Primer administrador

Tras el primer acceso, verifica manualmente en Auth el UUID de la cuenta que debe recibir el rol. Ejecuta esta consulta desde el editor SQL de confianza sustituyendo el marcador. Nunca concedas el rol basándote en un valor enviado desde el navegador.

```sql
insert into sc.user_roles(uid,role)
select id,'admin' from sc.profiles where id = '<UUID_VERIFICADO>'::uuid
on conflict(uid) do nothing;
```

Comprueba /admin con esa cuenta y con otra ordinaria. Para retirar permisos elimina exclusivamente la fila de sc.user_roles correspondiente al UUID verificado. No confundas el rol interno con las credenciales de administración de Supabase.

## Correo, push y tareas

Verifica el dominio en Resend y configura las variables. Genera el par VAPID una sola vez con la CLI local de web-push y guárdalo de forma privada. Una rotación requiere renovar suscripciones. Con HTTPS, abre Configuración, registra el dispositivo, autoriza las notificaciones y guarda la preferencia Push. El service worker usa avisos genéricos sin importes. La lista de endpoints admitidos se limita a proveedores conocidos.

vercel.json programa GET /api/cron diariamente a las 09:00 UTC. El servidor valida Authorization Bearer con CRON_SECRET. El día del evento se calcula según la zona de cada cuenta. El proceso genera entregas por canal, usa unicidad y reintentos y procesa como máximo 100 entregas por invocación. Hasta cinco intentos, solo al volver a ejecutarse el trabajo. La cadencia diaria no garantiza reintentos rápidos. Antes de volumen real configura otro consumidor o una cadencia autorizada más frecuente, valida la carga y revisa sc.jobs y sc.notification_deliveries. No dejar dos planificadores independientes sin ensayar concurrencia. Consulta [frecuencia y límites de cron](https://vercel.com/docs/schedules/cron-jobs/usage-and-pricing).

## QA reproducible

```sh
npm run catalog:check
npm run lint
npm run types
npm test
npm run build
npm run e2e
```

Para regenerar el catálogo, los iconos locales, los manifiestos (`data/catalog-manifest.json`, `data/icons-manifest.json`) y `sql/006.sql`, ejecuta `npm run catalog:sync` y comprueba después con `npm run catalog:check`.

Playwright usa Chrome instalado, canal chrome, o CHROMIUM_PATH para un ejecutable compatible, e inicia el servidor de producción en 127.0.0.1:3198. Ejecutar sin credenciales reales y sin otro proceso que modifique .next. Las capturas son locales en test-results. La prueba de desconexión requiere el build de producción.

### Integración PostgreSQL aislada

La suite completa actual se ejecuta con `sh runtime/tests/run.sh`. Incluye Symfony, RLS y el contrato Next/API. La receta histórica siguiente prueba solo la línea base de PostgreSQL.

Para ejecutar toda la receta local automáticamente, usa `npm run postgres`. Usa un sistema Unix con initdb, pg_ctl y psql disponibles. Esta receta crea un clúster nuevo con socket privado, sin escucha TCP. El esquema mínimo auth solo existe para probar contratos SQL locales. La migración 003 requiere Storage de Supabase y se valida por separado. Ejecuta en la raíz de la aplicación, nunca en un servidor compartido.

```sh
set -eu
SC_TEST_SOCKET="$(mktemp -d /tmp/subly.XXXXXXXX)"
export SC_TEST_SOCKET
export PGHOST="$SC_TEST_SOCKET" PGPORT=5489 PGDATABASE=postgres
initdb -D "$SC_TEST_SOCKET/db" -A trust
pg_ctl -D "$SC_TEST_SOCKET/db" -o "-h '' -k $SC_TEST_SOCKET -p 5489" -l "$SC_TEST_SOCKET/postgres.log" start
trap 'pg_ctl -D "$SC_TEST_SOCKET/db" stop' EXIT
psql -X -v ON_ERROR_STOP=1 -f tests/bootstrap.sql -f sql/001.sql -f sql/002.sql -f sql/004.sql -f tests/rls.sql
npm run integration
```

Las aserciones de RLS usan dos propietarios, un administrador, intentos de lectura y escritura cruzadas, suspensión, unicidad de entrega y borrado en cascada. El test TypeScript prueba además edición privada, invitación, consumo único, reparto y revocación. La prueba de concurrencia confirma temporalmente una cuenta sintética para que dos conexiones puedan verla. Al terminar elimina esa cuenta y su entrada de limpieza. Las demás pruebas de base de datos revierten sus transacciones. El directorio temporal se conserva para inspección local.

## Despliegue en Vercel

La [web pública](https://subly-es.vercel.app) y la [vista temporal](https://subly-es.vercel.app/preview) se publicaron por API en el [proyecto subly](https://vercel.com/adrian-7585/subly). El despliegue es independiente de Git. Los cambios locales no se actualizan automáticamente. APP_URL apunta al dominio público. Quedan pendientes Google, Supabase, correo y push. No introduzcas datos reales en la vista temporal.

La rama de migración define Next y el contenedor de Symfony como servicios en vercel.json. Las Previews se crean por API con la referencia de la rama. Para futuras entregas autorizadas utiliza la raíz del repositorio. Fija el runtime de Node probado, instala con npm ci y compila con npm run build. Aísla variables de Preview y Production, bases y callbacks. Valida cookies, permisos, caché, tamaños de carga y límites de función en staging. Antes de habilitar datos reales verifica copias restaurables, observabilidad, presupuesto, política de privacidad, dominio y reversión. Un rollback de aplicación no revierte migraciones. Mantén cambios SQL compatibles y ensaya la recuperación sobre copia.

## Costes de referencia

Estimación orientativa en USD al mes para un único desarrollador, sin impuestos, dominio, sobreconsumos ni soporte. Supone cuatro correos por usuario activo y mes, repartidos uniformemente. Cambia con tráfico, retención, tamaño de adjuntos y picos de envío. Verifica [Supabase](https://supabase.com/pricing), [Vercel](https://vercel.com/pricing) y [Resend](https://resend.com/pricing) antes de contratar.

| Activos | Correos estimados | Escenario de planificación |
| --- | --- | --- |
| 100 | 400 | 0 en evaluación no comercial si se cumplen los límites gratuitos. Prever unos 45 para un arranque comercial con Vercel Pro y Supabase Pro |
| 1.000 | 4.000 | Aproximadamente 65 con Vercel Pro, Supabase Pro y Resend Pro |
| 10.000 | 40.000 | Desde 65 como base de planes. Dimensionar base de datos, funciones, ancho de banda, archivos y cola mediante pruebas de carga antes de estimar el total |

La base de cálculo usa 20 para Vercel Pro, 25 para Supabase Pro y 20 para Resend Pro. Los planes gratuitos pueden suspender recursos por inactividad o limitar envíos y frecuencia de tareas. No existe una prueba de capacidad para esos volúmenes en esta entrega.

## Fuentes de recursos

Geist y Lucide se incluyen mediante npm. Los trazados de marcas proceden de `simple-icons@16.41.0` (`CC0-1.0` donde corresponde), con alternativa por iniciales y trazabilidad en `data/icons-manifest.json` y `data/catalog-manifest.json`. La inclusión de una marca no implica patrocinio, afiliación ni permiso comercial automático. Revisar los derechos y directrices de cada titular. El catálogo no contiene precios de mercado. Los tipos automáticos se consultan en los ficheros XML de referencia del Banco Central Europeo.
