# Subly · Plan de implementación y continuidad

**Estado de entrega** — Aplicación local funcional con servidor y esquema PostgreSQL. Existe una vista temporal sin credenciales. Pendiente de validación de integraciones y de trabajo adicional antes de una comercialización. [Web pública y panel temporal en Vercel](https://subly-es.vercel.app/preview). El proyecto usa el destino Production sin credenciales de servicios externos. Ningún cambio en proyectos vecinos.

**Objetivo** — Poder responder cuánto cuesta mantener los servicios, qué se ha pagado, qué queda por pagar y qué decisiones permiten reducir gasto. Separar siempre gasto equivalente, caja confirmada, previsión y coste individual.

**Diseño aprobado para la implementación** — Next.js App Router, TypeScript estricto, React, Tailwind y componentes propios. Geist, esmeralda, fondos neutros, marca de capas, iconografía Lucide, tarjetas ligeras y gráficos Recharts. Navegación lateral en escritorio, inferior con alta destacada en móvil. SSR para las rutas de acceso, componentes de cliente para interacción. Zod y formularios controlados en vez de añadir otro gestor de formularios. PostgreSQL de Supabase con esquema privado sc, Auth Google y Storage privado. Resend por HTTPS, Web Push con VAPID, cotizaciones del BCE y ejecución programada en servidor.

## Cómo interpretar el estado

- **Local** indica código ejecutado en el alcance de las pruebas descritas. No certifica producción.
- **Parcial** indica que existe una implementación y faltan comportamientos o validaciones.
- **Externo** indica que falta configuración o una prueba con el proveedor real.
- **P0** bloquea publicar con datos reales. **P1** completa prestaciones solicitadas. **P2** cubre mejora, escala o preparación comercial posterior.
- Las casillas se cierran con evidencia. La ausencia de una credencial externa no justifica dar por probado el flujo.

## Punto exacto de continuación

1. Ejecutar los comandos de README.md desde Subly. Abrir /preview y comprobar que el alta de un servicio anual de 120 EUR muestra 10 EUR mensuales y un único cargo de 120 en el mes de vencimiento.
2. Continuar con P0-A y P0-B. Levantar un proyecto Supabase de pruebas autorizado, aplicar 001 a 004 en orden y validar el ciclo de dos cuentas Google de prueba. En ausencia de esas credenciales continuar P0-C con la versión histórica del calendario y P1-D con el progreso de metas.
3. Los siguientes cambios de esquema empiezan en sql/005.sql. Mantener compatibilidad con el JSON de copias existente y no sobrescribir migraciones ya aplicadas.
4. Anotar en la sección de validación el entorno, el resultado y cualquier diferencia respecto a las pruebas locales. No desplegar en producción sin autorización separada.

## Matriz de los 32 requisitos

| N.º | Área y estado | Implementado | Pendiente y criterio de cierre |
| --- | --- | --- | --- |
| 01 | Objetivo · Parcial | Gestión privada, calendario, importes, recomendaciones y simulación | Cerrar P0 y validar un ciclo completo con cuentas reales de prueba |
| 02 | Stack · Local | Next, React, TS estricto, Tailwind, Lucide, Recharts, Zod, pg, Supabase SSR, PWA | Confirmar paridad del runtime de Vercel, versiones y presupuesto de JS |
| 03 | Acceso · Externo | Google exclusivo, PKCE, cookies HTTP-only, acceso a panel, cierre local y de otras sesiones, exportación y borrado | Probar alta, refresco, expiración, revocación, suspensión, borrado de Auth y objetos con dos cuentas |
| 04 | UX · Parcial | Marca, temas, diálogos, estados de carga, vista móvil y escritorio | Auditoría WCAG 2.2 AA, lector de pantalla, contraste en ambos temas, teclado y dispositivos físicos |
| 05 | Web pública · Parcial | Landing, calculadora, vista interactiva, FAQ, privacidad, términos y contacto | Identidad del responsable, contacto operativo, textos legales y condiciones revisados |
| 06 | Onboarding · Parcial | Perfil, país, zona, idioma, moneda, presupuesto, avisos, selección múltiple, omitir y retomar | Probar primera sesión real, permitir fechas y frecuencias distintas por cada alta rápida |
| 07 | Panel · Parcial | Equivalentes, caja del mes, pendiente, variación, siguiente cobro, recuentos, disponible, ahorro, módulos configurables | Mejorar comparación de meses incompletos, alertas priorizadas y búsqueda del siguiente cobro más allá de 24 meses |
| 08 | Suscripciones · Parcial | Alta, edición, copia, estados, archivo, baja, pago, historial, adjuntos, acciones masivas, tres presentaciones, filtros y paginación local | Tabla semántica, paginación en servidor, validar adjuntos reales y ampliar edición en lote |
| 09 | Catálogo · Local | 118 servicios, categoría y dominio, autocompletado, iconos locales y alternativa por iniciales | Revisar dominios, uso de marcas y procedencia por icono antes de comercializar. Sin tarifas precargadas |
| 10 | Calendario · Parcial | Mes, semana, año, agenda, categorías, hitos, importes, eventos y salida ICS | Probar importación en Apple, Google y Outlook. Estabilizar UID de cada evento entre exportaciones filtradas |
| 11 | Estadísticas · Parcial | Serie temporal y comparativa, distribución, medias, acumulado, subidas, proyecciones a 3/6/12/24 meses, CSV e impresión a PDF | Añadir serie acumulada, ahorro efectivamente logrado verificable, más gráficos interactivos y maquetación PDF dedicada |
| 12 | Motor de ahorro · Parcial | Reglas de duplicados, misma categoría, uso declarado, presupuesto, prueba, subida, antigüedad, oferta y reparto. Aceptar, descartar y posponer | Mejorar similitud por función y reabrir recomendaciones por cambios de contexto |
| 13 | Simulador · Parcial | Escenario aislado, precio, plan, frecuencia, moneda, alta, baja, ahorro mensual/anual, 3/5 años, reducción y saldo. Guardado selectivo con comprobación de conflictos | Ampliar a costes escalonados y probar conflictos de edición en staging |
| 14 | Recordatorios · Externo | Centro interno, anticipos personalizados, correo, push, cron, claves únicas, cola y reintentos | P0-D. Ensayar proveedor, cambio horario y envíos con web cerrada. Añadir selección por evento y canal |
| 15 | Compartidas · Parcial | Grupos, enlace de un uso, rechazo, roles, reparto exacto y manual, aportaciones, historial, avisos internos, revocación y salida | Vincular repartos recurrentes al servicio privado mediante proyección mínima, automatizar coste individual y revisar efectos de bajas |
| 16 | Presupuestos · Parcial | Mensual, anual, categoría, objetivos, barras, histórico y avisos globales configurables | Medir progreso real de objetivos, avisos por categoría y año, gráfico histórico y moneda histórica del presupuesto |
| 17 | Métodos · Parcial | Alias, entidad, tipo, color, caducidad, cuatro dígitos y servicios asociados | Ensayar todos los tipos, proteger campos libres ante datos sensibles y conservar nombre histórico al borrar un método |
| 18 | Historial · Parcial | Pagos, fallos, descuentos, devoluciones parciales conciliadas con el cobro original, cambios de estado, plan, precio y frecuencia. Previsiones calculadas | Versionar períodos previos y cambios de ancla, distinguir descuentos de caja y probar devoluciones con tasas históricas reales |
| 19 | Multimoneda · Parcial | EUR, USD, GBP, Decimal, fecha, caché, consulta BCE diaria y últimos 90 días, alternativa manual y tasa por pago | Contrastar XML real y fin de semana. Verificar lagunas históricas y cambio de moneda principal en presupuestos |
| 20 | Importar y exportar · Parcial | CSV, JSON, detección local mensual de movimientos, asignación, revisión, duplicados, selección, CSV seguro, JSON v1 y restauración transaccional con protección de adjuntos | Ampliar cadencias bancarias, incluir archivos en la copia portable y garantizar recorrido íntegro de todos los campos CSV |
| 21 | Ajustes · Parcial | Nombre, región, zona, idioma, tema, fechas, inicio de semana, módulos, listas personalizadas y privacidad | Extraer textos bilingües restantes a ficheros, traducir categorías y errores y dar gestión estructurada a etiquetas |
| 22 | Administración · Parcial | Ruta separada, RLS de rol, agregados, altas, actividad, incidencias, proveedores, categorías, tareas, flags, suspensión y registro | Paginación de usuarios, configuración general, historial de objetivos de acciones, detalle de fallos sin datos financieros |
| 23 | SaaS · Parcial | Free, Premium y Family sin topes comerciales, permisos centrales y banderas | Completar aplicación de cuotas por operación antes de comercializar. Stripe queda fuera de esta versión |
| 24 | Datos · Parcial | SQL 001–004, tablas, claves, índices, RLS, catálogo, perfil y cola de borrado | Verificar migración limpia en Supabase, registrar rollback y normalizar estructuras aún guardadas en JSONB |
| 25 | Seguridad · Parcial | Identidad verificada, comprobación de origen, CSP con nonce, SQL parametrizado, límites, RLS y bucket privado previsto | P0-A y P0-B. Auditar permisos efectivos, cargas maliciosas, sesiones, retención, consentimiento y derechos del interesado |
| 26 | Reglas de negocio · Parcial | Motor común de fechas, divisas, impuestos, descuentos, repartos, previsiones y pagos verificados por el usuario | P0-C. Probar intervalos de pausa, cambio de ancla, fin de prueba y cambios retroactivos sin reconstruir indebidamente el pasado |
| 27 | PWA y rendimiento · Parcial | Manifest, iconos, service worker con lista de recursos públicos, offline, módulos diferidos | Prueba de instalación móvil/escritorio, actualización de versiones, caché tras logout, paginación y prueba de carga |
| 28 | QA · Local | Vitest, integración pg, SQL de aislamiento, Playwright y revisión visual | Ampliar a OAuth, Storage, entregas, administración completa, Safari, Firefox y accesibilidad automatizada |
| 29 | Documentación · Local | README, AGENTS, PLAN, .env.example, migraciones y cron | Completar evidencia de staging y estimación con uso observado. Web pública desplegada |
| 30 | Metodología · Local | Inspección inicial, proyecto separado, diseño previo, plan por fases y auditoría | Mantener este archivo al día al cerrar cada bloque |
| 31 | Condiciones · Parcial | Sin publicación, precios inventados, conexiones bancarias ni credenciales de prueba en producción | Resolver listas P0 y P1 antes de afirmar entrega completa |
| 32 | Calidad y evolución · Parcial | Identidad original y priorización de privacidad, exactitud y utilidad | Validar flujos con usuarios autorizados, medir rendimiento y mejorar con evidencia |

## Plan de ejecución por fases

| Fase | Entrega actual | Siguiente bloque | Dependencia |
| --- | --- | --- | --- |
| 1. Arquitectura, datos y autenticación | SQL y rutas | P0-A, P0-B | Proyecto de pruebas |
| 2. Sistema visual y onboarding | Componentes y alta | P1-A | 1 para OAuth |
| 3. Gestión de servicios | CRUD y catálogo | P1-B | 1 y 2 |
| 4. Recurrencias y pagos | Motor financiero | P0-C | 3 |
| 5. Panel, agenda y análisis | Vistas e informes | P1-C | 4 |
| 6. Presupuestos y ahorro | Escenarios y reglas | P1-D | 4 y 5 |
| 7. Recordatorios | Cola, cron y canales | P0-D | 1 y 4 |
| 8. Compartidas | Miembros y repartos | P1-E | 1, 4 y 7 |
| 9. Importación, exportación y divisas | Ficheros y tasas | P0-C, P1-F | 3 y 4 |
| 10. Administración y SaaS | Roles, agregados y planes | P1-G | 1 y 7 |
| 11. Landing, PWA e idiomas | Web pública y recursos offline | P1-A, P0-E | 2 |
| 12. Calidad, seguridad y entrega | Suites locales y documentación | P0-E, P2-A | Todas |

## Trabajo restante priorizado

### P0-A · Identidad y aislamiento

- [x] Probar en PostgreSQL desechable que A no lee ni escribe datos de B, que el usuario normal no se promueve y que el administrador no ve finanzas ajenas.
- [x] Comprobar bloqueo de rutas privadas sin autenticación, cron sin secreto y escritura de origen ajeno.
- [ ] Aplicar en staging las migraciones 001–004 y los permisos de servidor con una identidad de base restringida. Confirmar que sc no se expone por PostgREST y que el rol de ejecución puede cambiar localmente a authenticated.
- [ ] Hacer dos altas Google, volver a iniciar sesión, renovar cookies, cancelar consentimiento, cerrar las demás sesiones y suspender/reactivar. Verificar que la sesión revocada no recupera datos privados.
- [ ] Comprobar que la API rechaza identificadores ajenos, versiones obsoletas, roles intentados desde el cliente y sesiones de proveedor incorrecto. Evitar el envío de datos privados en mensajes o trazas.
- [ ] Añadir auditoría de destino y operación sin conservar contenido financiero, y validar los límites de cuerpo bajo carga real.

### P0-B · Archivos, exportación y eliminación

- [ ] Confirmar bucket privado sin políticas públicas heredadas. Probar JPG, PNG, PDF, tamaño, MIME falso, dimensiones extremas, rutas ajenas y descarga como adjunto.
- [ ] Añadir análisis de seguridad de documentos antes de aceptar PDF no confiables. La identificación por cabecera actual es insuficiente.
- [ ] Exportar todos los datos propios, incluidos adjuntos, consentimientos y aportaciones pertinentes, sin incluir datos privados de otros miembros. Verificar integridad al restaurar en un espacio vacío.
- [ ] Probar borrado de cuenta con objetos, grupos, avisos y sesiones. Resolver fallos intermedios de Storage/Auth mediante una operación reanudable. Documentar retención de respaldos y registros.

### P0-C · Exactitud y protección frente a pérdida

- [x] Cubrir enero 31, 29 de febrero, horario de verano, cuotas anuales, vencimiento anticipado confirmado, fallo de FX, reembolsos, impuestos y reparto de céntimos.
- [ ] Probar pausa y reanudación, último día de servicio, pruebas sin renovación, cambio de periodicidad, fin de prepago, cargos atrasados y correcciones sin duplicar movimientos. Definir cortes de periodo de forma explícita.
- [ ] Versionar el calendario cuando cambien fechas o tarifas y conservar la moneda de cada presupuesto. Asegurar que un cambio de divisa no reinterprete objetivos, precios anteriores o saldo compartido.
- [ ] Contrastar tasas del BCE con fechas de publicación. Excluir importes sin cambio válido, identificar las partidas afectadas y no presentar totales parciales como completos.
- [x] Evitar que restaurar una copia elimine adjuntos no incluidos. Probar rollback, copia previa, esquema versionado, referencias, registros duplicados y dos pestañas con escrituras simultáneas.

- [x] Asociar reembolsos por servicio y vencimiento, conservar moneda y metadatos del pago, limitar devoluciones acumuladas y comprobar fechas de operación. La restauración admite vencimientos futuros pagados anticipadamente.
- [ ] Ensayar en Supabase Storage los casos ya cubiertos localmente con metadatos PostgreSQL. El JSON no transporta binarios.

### P0-D · Avisos fiables

- [x] Probar unicidad en base de datos y deduplicación de anticipos.
- [ ] Separar generación de avisos y consumo de entregas en lotes con cursor. El cron diario actual reclama hasta 100 entregas por ejecución. Un reintento solo sucede cuando vuelve a ejecutarse.
- [ ] Programar el consumidor con frecuencia suficiente. Añadir cola de fallos permanentes, reactivación supervisada, expiración de suscripciones push y control de envíos tardíos.
- [ ] Probar dos invocaciones concurrentes, interrupción tras la aceptación del proveedor, errores 429 y 5xx, bajas de canal y permisos denegados. Verificar con cuentas de prueba el correo, la notificación push y el aviso interno con la aplicación cerrada.

### P0-E · Publicación y privacidad

- [ ] Revisar términos y aviso de privacidad con el responsable del producto. Completar titular, contacto, finalidades, base jurídica, conservación, encargados y procedimiento de derechos. No atribuir certificación RGPD.
- [ ] Comprobar accesibilidad de recorridos críticos, instalación, cierre en equipo compartido, recuperación de respaldo, rotación de claves, monitorización y procedimiento de retirada.
- [ ] Conservar un informe de staging sin secretos y obtener autorización expresa antes de publicar.

### P1 · Producto completo

- [ ] **P1-A**. Extraer cadenas restantes, verificar paridad ES/EN, formatos, preferencias persistidas y estados de error. Revisar visualmente todas las rutas en 320, 390, 768 y 1440 px, ambos temas, teclado y lector de pantalla.
- [ ] **P1-B**. Mejorar edición masiva y autocompletado, tabla accesible, filtros remotos, rechazo comprensible de campos inválidos y recuperación de servicios archivados.
- [ ] **P1-C**. Implementar análisis homogéneo por periodos cerrados y parciales, evolución de saldo y presupuestos, desglose de caja por proveedor, informes PDF paginados y exportación ICS con identificadores estables.
- [x] **P1-D**. Probar recomendaciones con datos ausentes y con múltiples duplicados. Reservar un servicio por nombre normalizado y tomar una alternativa por servicio. Simulación con moneda, frecuencia, bloqueo por falta de tasas y detección de conflictos. Se aplican solo filas modificadas tras confirmación.
- [ ] **P1-D**. Separar ahorro realizado y descuentos. Medir progreso de metas con periodo de referencia documentado. Definir política de antigüedad para tasas manuales y validar cambios simultáneos de cuenta en staging.
- [ ] **P1-E**. Relacionar el reparto con el servicio del propietario sin revelar su ficha privada. Versionar saldos, gestionar bajas, cuotas periódicas, pagos parciales, sobrepagos y correcciones. Verificar que los miembros solo ven campos aprobados.
- [ ] **P1-F**. Importar movimientos semanales, anuales e irregulares con evidencia de recurrencia, formatos regionales e importes variables. Asegurar que ninguna fila no seleccionada sale del navegador. Procesar lotes grandes sin bloquear la UI.
- [ ] **P1-G**. Paginación de usuarios, incidencias y auditoría, edición de catálogo y categorías, ajustes generales tipados, estados de tareas, indicadores de fallos y aplicación uniforme de permisos en servidor. Sin restricciones comerciales activas.

### P2-A · Escala y mantenimiento

- [ ] Medir tiempo, memoria, tamaño de respuesta y consultas con 100, 1.000 y 10.000 cuentas sintéticas en entorno aislado. Definir objetivos a partir de mediciones y carga esperada.
- [ ] Reemplazar la lectura completa de colecciones por consultas paginadas y agregados. Revisar planes de consulta e índices. Separar trabajadores si el volumen supera el tiempo de una función.
- [ ] Integrar CI reproducible, actualización de dependencias, pruebas de restauración periódicas, alertas operativas y medición de coste por usuario.
- [ ] Diseñar eventos de facturación y pruebas de permisos si se autoriza monetización en otra entrega. No activar pagos en esta fase.

## Modelo de datos y decisiones

El esquema privado sc contiene perfiles y preferencias, servicios e historial, pagos, catálogo, medios de pago, categorías, etiquetas, recordatorios, avisos, repartos, tipos de cambio, adjuntos, importaciones, roles, auditoría, planes y banderas. Las relaciones entre pago y servicio usan una clave compuesta por propietario e identificador. Los grupos publican una proyección independiente del servicio. Las invitaciones solo guardan una huella. Los intentos de entrega tienen unicidad por usuario, evento y canal.

La implementación combina tablas relacionales con documentos JSONB validados. Algunos campos previstos para tablas separadas todavía residen en el documento del servicio o de los ajustes. En concreto, los cambios de precio se leen de subscription_events, los objetivos de user_settings y las etiquetas y anticipos de subscriptions. No asumir que todas las tablas creadas están pobladas. La siguiente migración debe decidir una única fuente de verdad y evitar escritura doble sin reconciliación.

## Validación de esta entrega

El 26 de diciembre de 2026 se actualizó la marca a Subly en la interfaz, el paquete, la PWA, los avisos y la exportación de calendario (04, 05, 06, 10, 14, 27 y 29). El archivo subly.ics conserva el UID de cada evento para facilitar el reconocimiento de exportaciones anteriores. La redirección del dominio anterior devuelve 308, conserva ruta y consulta y se verificó en local con el servidor de producción. El dominio nuevo respondió 200 sin redirección en la misma prueba.

Con Node 26.0.0 se ejecutaron npm run lint, npm run types, npm test, npm run build y npm run e2e. Se revisaron las capturas de Chrome. Los resultados de PostgreSQL, RLS y servicios externos corresponden a la validación previa. Para verificar la publicación, abre la portada y /preview en el nuevo dominio y comprueba la redirección desde el dominio anterior.

| Verificación | Resultado observado | Límite |
| --- | --- | --- |
| ESLint, TypeScript y compilación Next de producción | Correctos | Entorno local sin credenciales |
| Vitest unitario | 44 pruebas correctas | Incluye XML de prueba, sin conexión real al BCE |
| Vitest con PostgreSQL 18 | 2 integraciones correctas | Base local desechable y concurrencia con dos conexiones |
| tests/rls.sql | Todas las aserciones pasaron | auth.uid local equivalente para el test. Sin Auth alojado |
| Playwright en Chrome | 10 pruebas correctas | 1440, 390 y 320 px, navegación, marca, redirección, pago, CSV, copia, reembolso ES/EN, simulación con conflictos y cambios de moneda, denegación, PWA, idioma y offline |
| Revisión visual | Portada y panel en escritorio y móvil | Pendiente matriz completa y certificación de accesibilidad |
| Vercel | Despliegue público | Portada y /preview accesibles. Acceso privado y cron denegados sin credenciales |
| Otros servicios externos | No ejecutado | Google, Supabase alojado, Storage, Resend, entrega push, BCE en vivo |

Se limitaron los cuerpos HTTP durante la lectura y se acotaron los intervalos plurianuales. Se corrigieron el separador del inicio de mes, la importación de web-push, la redirección tardía de rutas privadas, la selección ambigua de la descarga JSON en QA y la propagación de tasas ausentes a los recordatorios. Las pruebas de navegador se volvieron a ejecutar tras los cambios de CSP.

### Backend didáctico Symfony 7.4 + API Platform 5 (`feat/symfony-api-platform-backend`, 28/12/2026)

Se añadió `backend/` como proyecto PHP 8.3 independiente sobre el mismo esquema PostgreSQL `sc` (`sql/001.sql`, `sql/002.sql`, `sql/004.sql`) sin modificar `app/`, `lib/`, `proxy.ts`, `sql/`, `package.json` ni `package-lock.json`. Separa dominio puro (`src/Domain/` sin Symfony ni SQL, con `Brick\Math\BigDecimal` y `CivilDate`), validación y seguridad HTTP (`src/Validator/`, `src/Security/`), infraestructura PostgreSQL RLS (`src/Infrastructure/`) y recursos OpenAPI/State (`src/ApiResource/`, `src/State/`, `src/Controller/`). Incluye [`backend/README.md`](backend/README.md) y [`backend/docs/GUIA_APRENDIZAJE.md`](backend/docs/GUIA_APRENDIZAJE.md).

| Verificación (`backend/`) | Resultado observado | Límite |
| --- | --- | --- |
| `php bin/console lint:yaml config` | Correcto (11 archivos YAML) | Entorno local PHP 8.3.6 |
| `php bin/console lint:container` | Correcto (sin incompatibilidades de tipos) | Sin credenciales reales |
| `composer openapi:check` | Correcto (OpenAPI 3 exportado, 257 KB) | Esquema local; sin despliegue remoto |
| `composer stan` | Correcto (PHPStan nivel 8, 0 errores en 165 archivos) | Análisis estático local |
| `composer test:unit` | 30 pruebas correctas (82 aserciones) | Incluye XXE, PDF activo, PNG, fechas civiles, BigDecimal y escenarios |
| `composer test:integration` | 12 pruebas correctas (107 aserciones, 1 deprecación en dependencia) | PostgreSQL 16.16 aislado por socket Unix + `tests/rls.sql`. Dobles locales para Auth, Storage, BCE, correo y push |
| Servicios externos reales | No ejecutado | Supabase alojado, Google OAuth real, Storage `receipts`, Resend, Web Push (`minishlink/web-push` requerido en staging) y BCE en vivo |

Se corrigieron durante la verificación: `RoundingMode::HalfUp` (`brick/math` 1.0), `CAST(:ids AS uuid[])` / `CAST(:paths AS text[])`, tipado explícito `ParameterType::BOOLEAN`/`INTEGER` en DBAL, `denormalizationContext: ['api_platform_input_class' => self::class]` para aceptar UUIDs generados por cliente en API Platform 5, `patch_formats` con `application/json`, ordenación `ORDER BY (data->>'date') DESC` en `sc.notifications`, `priority: 10` en rutas de exportación CSV/ICS y `DATABASE_URL` con placeholder `localhost` para sockets Unix. **Primera acción reproducible para continuar**: desde `backend/`, ejecutar `composer install && composer stan && composer test:unit && composer test:integration` y practicar los 4 ejercicios de `backend/docs/GUIA_APRENDIZAJE.md` (o configurar `.env.local` contra un proyecto Supabase de pruebas autorizado).

#### Revalidación de la aplicación original Next.js en `feat/symfony-api-platform-backend` (28/12/2026)

Con Node `v22.23.5`, Chrome y PostgreSQL `16.16` (sin credenciales externas):

| Verificación (raíz Next.js) | Resultado observado | Límite |
| --- | --- | --- |
| `npm ci` | Correcto (474 paquetes añadidos, 0 vulnerabilidades) | `package-lock.json` sin cambios |
| `npm run lint` | Correcto | ESLint sobre `app lib tests proxy.ts` |
| `npm run types` | Correcto | `tsc --noEmit` sin errores |
| `npm test` | 44 pruebas unitarias correctas (`tests/unit.test.ts`, 811 ms) | XML BCE de prueba, sin red real |
| `npm run build` | Correcto (Next.js 16.5.3 webpack, 8 páginas estáticas y rutas dinámicas) | Build local sin secretos |
| `npm run e2e` | 10 pruebas Playwright correctas en Chrome (18,8 s) | 1440, 390 y 320 px; revisadas `landing1440.png`, `dashboard1440.png`, `dashboard320.png` y `scenario320.png` |
| `PATH="/usr/lib/postgresql/16/bin:$PATH" npm run postgres` | `tests/rls.sql` y 2 integraciones `tests/db.test.ts` correctas (520 ms) | PostgreSQL 16.16 aislado por socket Unix; sin Auth alojado ni Storage `003.sql` |

**Criterio de cierre** — Una tarea pasa a terminada cuando el comportamiento es reproducible, sus pruebas pasan, los errores son comprensibles, la privacidad se mantiene y el resultado se documenta. Las fases con proveedores externos requieren evidencia del entorno correspondiente. Un build correcto no autoriza el lanzamiento.

### Integración de API Platform 5.1 en Vercel · 02, P0-A a P0-E

Se parte de 702a16f y se adapta el contrato de 0c4a387 con acceso exclusivo por Google. El servicio privado runtime sustituye al SQL de Next. La guía docs/symfony.md detalla el código compartido, los límites del despliegue y la reversión. No se aplica SQL remoto.

- npm ci, npm run lint, npm run types, npm test (49), npm run build y CHROMIUM_PATH=/usr/bin/chromium npm run e2e (11) correctos. Chrome de marca no estaba instalado. Se revisaron las capturas locales.
- PHP 8.4 y PostgreSQL 17 aislado. En backend pasaron PHPUnit Unit (30) y bin/test-postgres.sh (12). En runtime, sh runtime/tests/run.sh verificó RLS, dos integraciones, el kernel con Auth y Storage simulados y dos contratos. Se corrigió el día de la prueba de avisos para usar la zona del perfil y se renovó la caché de prueba.
- npm audit --omit=dev y Composer de runtime sin avisos de vulnerabilidad. En Supabase Subly pasaron los nueve indicadores de docs/check-supabase.sql en lectura. Falta validar con las variables del entorno, Google, el pool TLS, Storage y entregas externas. Primero comprobar /api/health en Vercel y después el flujo de dos cuentas de la guía.

### Endurecimiento de seguridad y verificación integral (`65d4ae5`, 2026-12-29)

Actualización de los bloques **P0-A**, **P0-B**, **25** y **28** sobre la base `65d4ae5` sin modificar el historial previo ni aplicar migraciones o cambios remotos:

- **Sanitización PDF compartida (`backend/src/Infrastructure/Storage/AttachmentSanitizer.php`)**: cabecera estricta `^%PDF-[12]\.\d` (mantiene comprobación de `%%EOF` en los últimos 1024 bytes y decodificación `#XX` con `(int) hexdec($m[1])` para PHPStan nivel 8) y ampliación de `PDF_FORBIDDEN_TOKENS` con `/URI`, `/SubmitForm`, `/ImportData`, `/GoToR`, `/GoToE` y `/ObjStm`.
- **Servicio `runtime/`**: `Receipts.php` registra `'file.upload'` y `'file.delete'` en `sc.audit_logs` tras `reset role` y protege `storage->remove()` en `catch` para no ocultar la excepción original; `Supabase.php` normaliza `APP_URL` con `rtrim(..., '/')` al validar `Origin` y acota `erase()` a 100 páginas (`Problem(503)` si quedan objetos); `Database.php` valida `PGSSLROOTCERT` con `~^/[a-zA-Z0-9._/-]+$~D`; `Ledger.php` restaura `scope($uid)` en `try/finally` al leer `notification_deliveries`; `public/index.php` añade `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer` y `Permissions-Policy: camera=(), microphone=(), geolocation=()`; `Caddyfile` añade `header -Server` en `:{$PORT:80}`; `tests/check.php` amplía aserciones (rechazos 409 de PDF, CSP en `GET /file`, auditoría `'file.upload'`/`'file.delete'` y `APP_URL` con `/` final).
- **Aplicación Next.js y frontera HTTP**: `lib/auth.ts` normaliza `origin` con `.replace(/\/+$/, "")`; `lib/gateway.ts` valida `Authorization: Bearer <CRON_SECRET>` en tiempo constante con `equalSecret` (`timingSafeEqual` sobre buffers UTF-8 y longitud previa), reenvía `content-security-policy` y fuerza `Content-Security-Policy: default-src 'none'; sandbox` en `GET /file` si falta, añade `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer` y `Permissions-Policy: camera=(), microphone=(), geolocation=()`, y envuelve `JSON.parse` en `POST /data` tras `result.ok` manteniendo `clearSessionCookies()` para `logout`/`erase`; `app/auth/login/route.ts` devuelve redirecciones `303` explícitas con `Cache-Control: private, no-store` y `Referrer-Policy: no-referrer`, y valida `data.url` con `validOAuthUrl()` contra el origen exacto de `SUPABASE_URL` (`https:`, o `http://localhost`/`http://127.0.0.1` solo cuando `!process.env.VERCEL`); `proxy.ts` alinea `cookieOptions` con `appOrigin` (`APP_URL` o `https://` + `VERCEL_URL`), `secure: appOrigin.startsWith("https:")` y `path: "/"`; `app/workspace.tsx` valida `/^[a-f0-9]{64}$/` antes de `history.replaceState` eliminando siempre `sc-invite` de `sessionStorage` y añade `referrerPolicy="no-referrer"` al avatar `user.photo`; `tests/auth.test.ts` incorpora 4 pruebas nuevas para `/file`, `/cron`, `/auth/login` y `APP_URL` con barra final.
- **Backend didáctico (`backend/`)**: `AttachmentFileController.php` comprueba `hasSubscription` y `getAttachment === null` bajo RLS de solo lectura antes de subir (devuelve `409` sin tocar ni borrar el objeto previo), registra `'file.upload'` y `'file.delete'` en `sc.audit_logs` dentro de `inSystemTransaction` y limpia Storage en `catch` solo cuando `$uploaded && !$e instanceof UniqueConstraintViolationException`; `SupabaseStorageClient.php` añade `x-upsert: false`; `api_platform.yaml` desactiva `enable_swagger_ui` y `enable_docs` en `when@prod:`; `nelmio_cors.yaml` fija `allow_credentials: false`; `ConnectionFactory.php` exige `DATABASE_URL` no vacío en `prod`, rechaza `sslmode` `disable`/`allow`/`prefer` o inválido y aplica `verify-full` + `PDO::ATTR_TIMEOUT => 5` por defecto; nuevo `ProductionSecurityGuardSubscriber.php` (prioridad 260) que en `prod` bloquea `/api/v1*` salvo `/api/v1/health` con `503 application/problem+json` si `APP_SECRET` está vacío, tiene `<32` caracteres o contiene marcadores dev/test; `OriginCheckSubscriber.php` usa `$appUrl` normalizado como respaldo si `APP_ALLOWED_ORIGINS` está vacío; `services.yaml`, `backend/public/index.php` y `backend/bin/console` añaden defaults `env(...)` y `disable_dotenv` sin `.env`/`.env.local.php` (con `backend/config/reference.php` actualizado por Symfony); ampliadas y añadidas pruebas (`AttachmentSanitizerTest.php`, `FileAttachmentApiTest.php`, `ConnectionFactoryTest.php`, `ProductionSecurityGuardSubscriberTest.php`, `OriginCheckSubscriberTest.php` y `SupabaseStorageClientTest.php`).

#### Resultados verificados (2026-12-29)

| Verificación | Resultado observado | Límite |
| --- | --- | --- |
| Docker `Dockerfile.backend` (`subly-api:qa`, PHP 8.4.29) y smoke test en `127.0.0.1:18080` | Build OK. `GET /session` → `401` (`Cache-Control: no-store, private`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy: camera=(), microphone=(), geolocation=()`, sin `Server`); `GET /cron` → `403` (mismas cabeceras, sin `Server`); `GET /index.php` → `404` | En este sandbox se usó un Dockerfile temporal en `/tmp/subly-qa-build` con `jules-rootCA.crt` solo para `npm ci`/`composer install` ante el proxy TLS (sin tocar `Dockerfile.backend`; imagen final `api` limpia). Contenedor, imagen y directorio temporal eliminados. Caddy aún incluye `Server: FrankenPHP Caddy` en su `404` directo |
| Suite `runtime/` (PHP 8.4.29 en `subly-api:qa` + PostgreSQL 16 desechable `127.0.0.1:55489` con `bootstrap.sql`, `auth.sql`, `001`, `002`, `004`, `rls.sql`, `005.sql`) | `npm run integration` OK (2/2, 269 ms), `npm run rules` OK, `php /app/tests/check.php` todo `PASS` (`APP_URL` con `/` final, PDF `/J#53`/`/URI`/`/ObjStm`/`/SubmitForm`/`%PDF-9.0`, `GET /file` con CSP `default-src 'none'; sandbox`, `sc.audit_logs` con `file.upload`/`file.delete`; latencia mock `GET /data`: `[39,16,15,15,13,13]` ms), `api:openapi:export` + `tests/contract.test.ts` OK (2/2, 26 ms) | Clúster PG temporal detenido y eliminado por `trap`. Auth y Storage simulados |
| Suite `backend/` (PHP 8.3.6) | `php bin/console lint:yaml config` OK (11 YAML), `php bin/console lint:container` OK, `composer openapi:check` OK, `composer stan` OK (PHPStan nivel 8, 170/170 archivos, 0 errores), `composer test:unit` OK (62 tests, 175 assertions), `composer test:integration` OK (12 tests, 117 assertions) | Dobles locales para Auth, Storage, BCE, correo y push |
| Suite Next.js raíz | `npm run lint` OK (exit 0), `npm run types` OK (`tsc --noEmit`, exit 0), `npm test` OK (53/53: `auth.test.ts` 9, `unit.test.ts` 44), `npm run build` OK (Next.js 16.5.3 webpack), `npm run e2e` OK (11/11 en Chrome, 18,7 s; 9 capturas en `test-results/`: `dashboard1440.png`, `dashboard320.png`, `dashboard390.png`, `landing1440.png`, `landing320.png`, `landing390.png`, `refund-en.png`, `refund-es.png`, `scenario320.png`), `npm run postgres` OK (`tests/rls.sql` + `tests/db.test.ts` 2/2) | Entorno local sin credenciales reales ni servicios externos |
| Higiene Git y secretos | Limpio: 26 modificados y 5 nuevos (solo los cambios previstos); sin credenciales, tokens ni claves en `git diff` ni archivos sin rastrear; solo `.env.example` y `backend/.env.example` rastreados | Sin `.env.local`, `vendor/`, `var/`, `.next/` ni `node_modules/` rastreados |

#### Backlog real (medios y bajos)

- `lib/model.ts`: `gross(s, d, true)` resta todo `s.discount` (no proporcional) sobre `s.individual`, pudiendo dejar la cuota individual en `0.00` si `discount >= individual`.
- `lib/store.ts`: `changes()` no registra evento `"interval"` al modificar frecuencia en `years`/`custom`, afectando a `lib/insights.ts` tras cambios de precio.
- `app/groups.tsx`, `lib/groups.ts` y `runtime/src/Service/Groups.php`: `money` acepta `"0"` en cliente (rechazado por `positive()`), el reparto personalizado impide `0.00` por miembro, y `Groups.php` no valida que `$member` esté en `shares` ni evita sobrepagos en `contributions`.
- `app/subscriptions.tsx`: cancelar el selector de archivo dispara `DELETE /api/file` espurio con UUID aleatorio; el botón de borrar adjunto (`<Trash2 />`) carece de `aria-label`.
- `public/sw.js`: `e.data.json().tag` sin `try/catch` si llega un push vacío o con JSON inválido.
- `app/landing.tsx`: el patrón numérico acepta `"."` y `new D(".")` lanza `DecimalError`.
- `app/invite/page.tsx` y `lib/groups.ts`: comprobar `location.hash.startsWith("#groups=")` antes de `slice(8)` y validar el token con regex hexadecimal `/^[a-f0-9]{64}$/` en `lib/groups.ts`.
- `app/admin-view.tsx`: cancelar `prompt()` envía `null` y provoca `400`.
- `app/files.tsx`: `.endsWith(".json")` sensible a mayúsculas.
- `docs/check-supabase.sql`: ampliar comprobación de privilegios de `subly_runtime` sobre tablas privadas secundarias (`categories`, `tags`, `reminders`, `subscription_price_history`, `subscription_tags`, `savings_goals`, `imports`) y existencia de triggers `sc_new_user`/`attachment_cleanup`.
- `runtime/Caddyfile`: Caddy sigue enviando `Server: FrankenPHP Caddy` en su respuesta `404` directa para `GET /index.php`.
- `backend/`: `WriteThrottleSubscriber` (prioridad 5) instancia `Connection` incluso en `GET /api/v1/health` si `DATABASE_URL` está vacío en `prod`.

#### Dependencias externas pendientes y primera acción reproducible

- **Vercel Production**: solo constan `APP_URL=https://subly-es.vercel.app` y el binding `SUBLY_API_URL`. Faltan `SUPABASE_URL`, `SUPABASE_PUBLISHABLE_KEY`, `SUPABASE_SERVICE_ROLE_KEY`, `DATABASE_URL` (rol `subly_runtime` con TLS `verify-full`), `CRON_SECRET`, `RESEND_API_KEY`, `MAIL_FROM`, `NEXT_PUBLIC_VAPID_KEY`, `VAPID_PRIVATE_KEY` y `VAPID_CONTACT`.
- **Supabase y Google**: pendientes la aplicación revisada de `sql/005.sql`, la revalidación de `docs/check-supabase.sql` y la configuración del callback exacto de Google OAuth (`APP_URL/auth/callback`).
- **Límites explícitos**: las pruebas locales no validan Supabase alojado, Google OAuth real, entrega real de correo/push ni análisis antivirus/CDR para archivos PDF (solo sanitización estructural y de tokens activos).
- **Primera acción reproducible para continuar**: en el proyecto Supabase autorizado (tras copia), aplicar `sql/001.sql`–`sql/005.sql` y ejecutar `docs/check-supabase.sql`; cargar las variables pendientes en Vercel Production y el callback exacto de Google OAuth; y verificar `/api/health`, inicio de sesión con Google y el flujo de aislamiento con dos cuentas A/B en staging o producción.
