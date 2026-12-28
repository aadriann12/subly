# Subly en dos servicios

El navegador conserva las rutas y las cookies del origen de Next. La URL privada de la API se inyecta en el servidor mediante el enlace de servicios de Vercel. El contenedor solo tiene un front controller y no se publica una segunda URL pública para acceder al libro.

| Capa | Responsabilidad |
| --- | --- |
| Next, proxy.ts, app/auth, app/private.tsx | Google o correo y contraseña, cookies HttpOnly, SameSite Lax y Secure sobre HTTPS, refresco, SSR y navegación. Tanto el inicio de sesión como la entrada privada consultan la sesión en Symfony |
| lib/gateway.ts y app/api | Verificar origen y tamaños, obtener el token de la sesión SSR y reenviar a rutas fijas. Los tokens del navegador no eligen el destino. No hay SQL en Next |
| backend/src/ApiResource y State | Operaciones de API Platform, DTO de entrada, proveedor, procesador y especificación OpenAPI. El contrato privado usa /session, /data, /fx, /file y /cron. En la web se conserva el prefijo /api salvo para la sesión interna |
| backend/src/Service | Identidad, transacciones, revisión, escritura, proyecciones compartidas, administración, Storage, cotizaciones, avisos y entrega |
| backend/rules.ts y lib | El contenedor ejecuta las reglas puras de Zod, Decimal, cambios, reparto y calendario con Node por stdin. No hay servidor Node adicional ni una segunda implementación de las reglas. Las métricas visuales y la prueba en memoria siguen calculándose en el cliente |
| PostgreSQL y Storage | Se reutilizan las filas existentes en sc y el bucket privado receipts. No hay escritura doble. Las pruebas heredadas de pg están en tests/legacy-* y no son rutas de ejecución |

## Instalar y comprobar

Para la portada y /preview bastan npm ci y npm run dev. Para desarrollar el servicio privado se necesitan PHP 8.4 con pdo_pgsql, gd, intl, mbstring, curl, XML y zip, Composer 2 y Node 24. Los procesos PHP y Next deben recibir sus propias variables al arrancar. El proceso PHP no carga .env.local de Next. Nunca copies secretos a la imagen.

```sh
npm ci
npm run rules
composer install --working-dir=backend --no-plugins --no-scripts
php backend/bin/console cache:clear
php backend/bin/console api:openapi:export
php -S 127.0.0.1:8080 -t backend/public backend/public/index.php
```

En otra terminal, usa SUBLY_API_URL=http://127.0.0.1:8080 y APP_URL=http://localhost:3000 para Next. El origen configurado debe coincidir con la barra de direcciones y la variable APP_URL del servicio PHP. Vuelve a ejecutar npm run rules al cambiar las reglas. Para construir la imagen desde la raíz usa `docker build -f Dockerfile.backend -t subly-api .`. El contenedor recibe el puerto en PORT y arranca como www-data. No ejecuta SQL de instalación.

Con PostgreSQL local, OpenSSL, PHP y las dependencias instaladas, ejecuta `sh backend/tests/run.sh` como usuario sin privilegios. El script inicia un clúster nuevo en 127.0.0.1:55489 con SCRAM y contraseña efímera. Se detiene si el puerto está ocupado. No uses las fixtures en una base compartida. Inicializa Auth sintético, aplica 001, 002, 004, 005 y 006, ensaya RLS, ejecuta la integración histórica, la suite del kernel y dos pruebas de contrato sobre el JSON producido por Symfony. El script no ejecuta 003 porque requiere Storage. Las respuestas de GoTrue y Storage se sustituyen únicamente en el contenedor de pruebas de Symfony. La API de producción siempre usa el cliente HTTP real.

## Google y correo en Subly

El botón de Google inicia PKCE desde Next en /auth/google. El servidor intercambia el código una sola vez en /auth/callback con la cookie HttpOnly del navegador que inició el flujo. Symfony verifica el token y su propietario antes de abrir el panel. Las cuentas vinculadas pueden conservar el correo como proveedor principal. Solo se admite Google como proveedor social.

1. En Google Cloud usa un cliente OAuth web exclusivo para Subly. Autoriza como URI de redirección exacta `https://mzbclnxgsdjyntcqhmle.supabase.co/auth/v1/callback`. Si está en pruebas, incluye las dos cuentas de prueba autorizadas.
2. En Supabase de Subly activa Google en Authentication → Providers y guarda allí el ID y el secreto del cliente. Mantén activa la comprobación de correo. No reutilices claves de otros proyectos.
3. En URL Configuration añade `https://subly-git-migration-symfony-google-adrian-7585.vercel.app/auth/callback` y `https://subly-es.vercel.app/auth/callback`. Elige el origen exacto del entorno para APP_URL y abre siempre el mismo host durante la prueba. No uses comodines.
4. Prueba cancelación, acceso, recarga, cierre y aislamiento entre cuentas. En local `npm run e2e -- --config=playwright.login.config.ts` intercepta la navegación antes de llegar al proveedor.

## Activación en un entorno autorizado

1. Confirma la referencia del proyecto Supabase de pruebas de Subly. Comprueba qué scripts ya se aplicaron. No ejecutes 001–004 encima de una instalación existente. Si está vacía, revisa los cuatro scripts y ejecútalos manualmente en orden con los prerrequisitos de Supabase.
2. Antes de 005, guarda una copia protegida con el proveedor o con `pg_dump -Fc -n sc -f sc-before-005.dump` desde una estación de confianza con la conexión configurada fuera de la línea de comandos. Verifica el índice con `pg_restore -l sc-before-005.dump`. El volcado de sc no incluye Auth, roles globales ni binarios. Respalda esos recursos por separado y ensaya la restauración en una instancia aislada que tenga sus dependencias. Nunca uses las copias privadas como fixtures.
3. Revisa y ejecuta [005](../sql/005.sql) una sola vez en el editor SQL de confianza. Requiere que el propietario pueda crear el rol, conceder authenticated y leer auth.sessions y auth.users mediante la función restringida. Comprueba antes que no exista otro rol subly_runtime. Asigna la contraseña con el gestor autorizado o `\password subly_runtime` en psql. Usa una URL PostgreSQL del pool configurada para ese rol en DATABASE_URL, con los componentes codificados y certificado válido. PDO exige verify-full. PGSSLROOTCERT es una ruta opcional al certificado raíz de confianza. Mantén sc fuera de PostgREST y verifica RLS, permisos efectivos y el bucket privado.
4. Comprueba que Auth pertenece exclusivamente a Subly. [006](../sql/006.sql) reemplaza dos funciones sin cambiar los UUID. Crea perfiles ausentes para las cuentas de correo existentes. Antes de ejecutarlo guarda la definición previa de sc.init_profile() y sc.verify_session(uuid,uuid) mediante pg_get_functiondef y verifica la copia. Aplica 006 manualmente después de 005 en pruebas. Para revertir, restaura las dos definiciones guardadas junto con la versión anterior de la aplicación y sus proveedores. Conserva las filas y los archivos.
5. En Authentication activa Email, registro y Confirm email. Usa una longitud mínima de 12 caracteres y configura límites de envío e intentos. Configura un remitente autorizado. En las [plantillas de correo](https://supabase.com/docs/guides/auth/auth-email-templates) de Confirm signup y Reset password sustituye el enlace por un código, por ejemplo `<p>Tu código de Subly es {{ .Token }}</p>`. Configura OTP de 6 a 10 dígitos. La interfaz solicita ese código y después exige iniciar sesión con contraseña. Usa Site URL y APP_URL iguales al origen exacto sin barra final. En Preview usa el alias estable de la rama y abre el formulario desde ese mismo alias. Desactiva el acceso anónimo y todos los proveedores sociales salvo Google. Para las cuentas previas prueba primero la recuperación con el mismo correo y confirma que se preserva el UUID. No fusiones identidades manualmente.
6. Configura APP_URL, SUPABASE_URL y SUPABASE_PUBLISHABLE_KEY para SSR y API. El servicio PHP usa DATABASE_URL y SUPABASE_SERVICE_ROLE_KEY para las operaciones autorizadas. Configura CRON_SECRET para ambos servicios y los valores de correo y VAPID de .env.example en sus ámbitos. No pongas claves privadas en NEXT_PUBLIC. En Vercel se inyecta SUBLY_API_URL mediante el enlace de servicios. Vuelve a desplegar Preview tras cambiar las variables.
7. Comprueba /api/health. Un 200 significa que el contenedor devolvió el rechazo anónimo esperado a Next. El tiempo api en Server-Timing incluye el trayecto interno y la respuesta de Symfony. No mide la autenticación ni PostgreSQL. Comprueba también inicio, cancelación, refresco, logout, otras sesiones y denegación de una sesión eliminada. El [identificador de sesión](https://supabase.com/docs/guides/auth/sessions) se comprueba después de verificar el token con Auth. La API exige correo confirmado y contraseña u OAuth de Google con identidad verificada en Supabase. Los códigos de recuperación no autorizan la lectura del libro.
8. Con A registra 120 EUR anuales, recarga y comprueba 10 EUR al mes y un solo cargo previsto. Con B intenta leer, cambiar y eliminar el servicio y sus adjuntos. Con dos pestañas de A intenta guardar la misma revisión. Verifica 409, historial, copia, reembolso y roles. Comprueba que Storage elimina los objetos en cola mediante el cron, incluyendo los borrados explícitos. Verifica correo, push y BCE por separado con destinos autorizados. No promociones si falla algún control de acceso o persistencia.

## Diagnóstico de permisos antes de activar Preview

Después de revisar e instalar 001–006, ejecuta [check-supabase.sql](check-supabase.sql) desde el editor SQL del propietario en el proyecto de pruebas. Es una transacción de solo lectura con un límite de diez segundos. Devuelve nueve indicadores sin consultar los libros de usuarios. Un error o cualquier valor falso bloquea la activación. Revisa el indicador fallido con el administrador del proyecto. No concedas acceso general al esquema para resolver un fallo. Repite la comprobación tras corregir la configuración.

La conexión de Symfony debe llegar al servidor como `subly_runtime`, incluso si el pool requiere incluir la referencia del proyecto en el nombre de usuario. La primera consulta comprueba identidad, atributos del rol y permiso para usar `authenticated`. Un fallo devuelve 503. En PostgreSQL 16 o posterior se comprueba el permiso SET. En versiones anteriores se comprueba la pertenencia al rol. Solo se ha ejecutado en PostgreSQL 17 local.

El diagnóstico no comprueba los esquemas publicados por PostgREST, las políticas sobre `storage.objects`, la CA del pool ni las plantillas de correo. Revisa estos puntos en Supabase y ejecuta los pasos 7 y 8 desde la URL real de Preview. Comprueba también que al cerrar otras sesiones se mantiene la actual, y que al cerrar la sesión local desaparecen las cookies de ese proyecto. Si la API rechaza la sesión nueva o falla tras validar la contraseña, Next intenta revocarla y elimina las cookies locales aunque falle la llamada de revocación. Si Supabase no responde, comprueba la sesión en Auth antes de darla por revocada.

## Reversión

La rama y la Preview son independientes del dominio de producción. Para abandonar la prueba basta con conservar la versión anterior. Si más adelante se promociona, restaura en [Vercel](https://vercel.com/adrian-7585/subly) el último despliegue validado y comprueba el dominio, las rutas privadas y el cron. La referencia de partida es [dpl_Ed5BG5aTo2nmC72VxRaTUm4SF2Yj](https://vercel.com/adrian-7585/subly/Ed5BG5aTo2nmC72VxRaTUm4SF2Yj).

005 solo añade el rol, permisos, políticas y funciones. La aplicación anterior sigue usando su configuración previa. Para retirar el nuevo acceso tras volver al despliegue anterior, desactiva la conexión nueva, drena las sesiones de ese rol en el pool y ejecuta `alter role subly_runtime nologin;` si ese rol se creó exclusivamente para esta migración. No borres tablas, usuarios ni archivos. Volver de versión no revierte operaciones ya confirmadas en Supabase.

## Límites operativos

La validación de PDF comprueba el formato básico y obliga a descargar. No incluye análisis antimalware. El borrado de cuenta involucra servicios separados y no es una transacción distribuida. El cron conserva un máximo de 100 entregas pendientes por ejecución y cinco intentos. El recorrido de cuentas y la ejecución del proceso de validación por operación requieren medir carga real antes de aumentar volumen. No hay cobertura alojada de entrega, eliminación de cuenta, recuperación de credenciales, CA del pool o sesión por contraseña en ausencia de la configuración real.

Consulta la [guía de Symfony y FrankenPHP](https://vercel.com/kb/guide/symfony-php-with-docker), el [runtime de contenedores](https://vercel.com/docs/functions/runtimes/container), los [servicios privados](https://vercel.com/kb/guide/vercel-services) y las [cuotas de Hobby](https://vercel.com/docs/plans/hobby). Ambos servicios consumen recursos del equipo. No se contrató una ampliación.
