# Instrucciones para trabajar en Subly

## Alcance y prioridades

Este archivo se aplica al directorio Subly y sus descendientes. Es una aplicación independiente de los demás proyectos en Documents. Trabaja desde la raíz que contiene package.json, PLAN.md y sql/. No uses datos, configuraciones, scripts ni entornos de los proyectos vecinos.

El objetivo es gestionar servicios recurrentes para múltiples usuarios. Prioriza privacidad, exactitud de los importes, recuperación ante fallos, accesibilidad y claridad. El idioma inicial es español. Mantén la opción de inglés y los temas claro, oscuro y automático. La vista pública y la prueba en memoria deben funcionar sin credenciales.

Antes de tocar código, lee PLAN.md y README.md, identifica los módulos implicados, revisa el estado del árbol si existe Git y conserva los cambios del usuario. Explica el comportamiento actual, la intención, la diferencia y los riesgos observables. Trabaja por entregas verificables. Usa los identificadores del plan para registrar decisiones, pruebas, bloqueos y próximo paso. Evita reescrituras globales por preferencias de estilo.

## Límites de producto

- Google o correo y contraseña mediante Supabase Auth con correo confirmado. Sin almacenamiento propio de contraseñas, registro paralelo, usuarios de demostración en producción ni mecanismos para saltarse la sesión.
- Ningún cobro, transferencia, conexión bancaria, cancelación externa o integración de pago real. Free, Premium y Family están abiertos en esta etapa. No activar Stripe ni límites comerciales.
- No atribuir precios a marcas, inventar uso, testimonios, resultados, clientes o ahorro. Las recomendaciones son sugerencias explicables. Los escenarios no cambian datos hasta la confirmación expresa.
- No publicar, enviar invitaciones o correos reales, manipular cuentas reales ni ejecutar migraciones remotas sin autorización. No editar archivos de secretos del usuario. Mantén .env.example solo con nombres y valores públicos de desarrollo.
- No presentar una prueba local como verificación de Supabase alojado, OAuth, correo, push, disponibilidad, cumplimiento normativo o accesibilidad certificada.

## Arquitectura y contratos

| Ruta | Responsabilidad |
| --- | --- |
| app/page.tsx, landing.tsx, [info], preview | Web pública, calculadora y sesión temporal |
| app/private.tsx, panel, admin, proxy.ts | Verificación de identidad, rol, cookies de refresco y CSP |
| app/workspace.tsx, lib/client.ts | Navegación, estado, versión de escritura y adaptador temporal |
| app/subscriptions.tsx, views.tsx, preferences.tsx, files.tsx, groups.tsx | Flujos del usuario |
| lib/model.ts, insights.ts, fx.ts | Validación, dinero, fechas, alertas, ahorro y tipos de cambio |
| lib/auth.ts, store.ts, groups.ts, access.ts | Autorización, transacciones, persistencia, grupos y planes |
| app/api/data, file, fx, cron | Fronteras HTTP. Verificar identidad y permiso en cada operación |
| sql/, tests/ | Migraciones, integración de PostgreSQL, unitarias y navegador |
| public/sw.js, app/manifest.ts | PWA y lista explícita de recursos públicos |

Usa TypeScript estricto. Mantén los cálculos fuera de las vistas. Evita duplicar reglas entre la vista previa y el servidor. Usa validaciones Zod en el servidor incluso si se validan en cliente. Evita dependencias nuevas salvo justificación. Actualiza package-lock.json junto con package.json. No edites node_modules, .next ni artefactos generados a mano.

## Invariantes financieros

1. Los importes se reciben como texto decimal validado. Usa Decimal para operaciones y céntimos enteros para repartos. Redondea en el punto de cobro o presentación. La suma de participaciones debe coincidir con el total.
2. Una cuota anual de 120 EUR equivale a 10 EUR al mes. Produce un cargo de 120 en su fecha, sin doce movimientos de caja ficticios. El coste individual y la factura completa son magnitudes distintas.
3. Calcula fechas civiles desde el ancla original. El 31 de enero puede caer el 28 o 29 de febrero y vuelve al 31 de marzo. Prueba bisiestos, semanas, cambios de hora y zona. No sumes 30 días para representar un mes.
4. Un vencimiento carece de confirmación por defecto. Registrar un cobro confirmado suprime solo su vencimiento. No reescribas historial al modificar precio, plan, periodicidad, divisa o impuestos. Un reembolso reduce caja, un intento fallido no la aumenta.
5. Conserva importe original, moneda, fecha de operación y tipo aplicado. Si falta una tasa, advierte de totales parciales. Nunca asumas paridad entre monedas.
6. Las sugerencias explican datos y supuestos. No sumes alternativas incompatibles ni presentes ahorro proyectado como realizado. Aceptar una recomendación no cancela un contrato con el proveedor.

## Seguridad obligatoria

- Identidad derivada de la sesión verificada en servidor. No aceptar un propietario ni un rol aportados por el navegador. Los identificadores de miembros se validan contra el grupo. El token de invitación se consume una vez, expira y solo se conserva su huella en la base.
- Mantener sc fuera de los esquemas publicados por PostgREST. Toda tabla nueva necesita RLS, privilegios mínimos, índices y pruebas negativas con dos propietarios. No usar la conexión privilegiada para saltarse políticas de datos privados. En transacciones de usuario, fijar identidad y rol locales con scope. Revisar cada uso de reset role y de funciones SECURITY DEFINER con search_path fijo.
- Parametrizar valores SQL. Los identificadores dinámicos solo salen de listas cerradas del código. No aceptar consultas ni destinos de red arbitrarios. Comprobar origen, tamaño, límites de frecuencia, acción y pertenencia antes de escribir.
- En PostgreSQL crear migraciones consecutivas con revisión de datos existentes y procedimiento de recuperación. No alterar una migración ya aplicada sin una ruta explícita de actualización. Probar primero en una base desechable.
- Nunca enviar claves privadas al cliente ni volcarlas en trazas, capturas, commits o informes. No registrar CSV, justificantes, tokens, enlaces de invitación, textos financieros ni cabeceras de autorización. No recuperar CVV, PAN, claves bancarias o credenciales de servicios.
- Los objetos se guardan en bucket privado por propietario. Verificar contenido, tamaño, ruta y autorización para cada descarga y borrado. No servir PDF arbitrario en línea. El service worker no cachea respuestas privadas ni HTML autenticado.
- No usar datos de producción como fixtures. Los test de base de datos crean cuentas de prueba en una transacción local. Nunca ejecutar tests/bootstrap.sql o tests/rls.sql en Supabase ni contra una base compartida.

## Diseño y calidad

Usa Geist, Lucide, esmeralda, tipografía legible y espacios coherentes. Reutiliza app/ui.tsx y app/style.css. Comprueba navegación de teclado, foco visible, contraste, reducción de movimiento, diálogos, vacíos, errores, carga, nombres largos y formatos de divisa. Mantén accesibles las acciones a 320 px y en escritorio. No dejes acciones sin efecto ni mensajes de éxito antes de confirmar la respuesta.

## Comprobaciones antes de entregar

Desde esta carpeta, con Node compatible y dependencias instaladas, ejecuta en este orden.

```sh
npm run lint
npm run types
npm test
npm run build
npm run e2e
```

Playwright arranca el build en 127.0.0.1:3198 y usa Chrome. No ejecutes next dev ni otro build simultáneamente sobre .next. Revisa las capturas en test-results. Si cambias permisos, tablas, grupos, identidad, historial o consultas, ejecuta también la receta PostgreSQL de README.md y npm run integration con SC_TEST_SOCKET apuntando a la instancia aislada. Para cambios de autenticación o entregas externas, añade una prueba real en staging cuando exista autorización y configuración.

Al terminar, actualiza PLAN.md con el estado por requisito, comandos, resultados reales, fallos conocidos, dependencias externas y primera acción reproducible para continuar. Actualiza README.md y .env.example si cambia la instalación. Comunica las limitaciones sin ocultar pruebas no ejecutadas.
