# Subly · Plan de implementación y continuidad

**Estado de entrega** — Aplicación local funcional con servidor y esquema PostgreSQL. Existe una vista temporal sin credenciales. Pendiente de validación de integraciones y de trabajo adicional antes de una comercialización. [Web pública y panel temporal en Vercel](https://subly-es.vercel.app/preview). El proyecto usa el destino Production sin credenciales de servicios externos. Ningún cambio en proyectos vecinos.

**Objetivo** — Poder responder cuánto cuesta mantener los servicios, qué se ha pagado, qué queda por pagar y qué decisiones permiten reducir gasto. Separar siempre gasto equivalente, caja confirmada, previsión y coste individual.

**Diseño aprobado para la implementación** — Next.js App Router, TypeScript estricto, React, Tailwind y componentes propios. Geist, esmeralda, fondos neutros, marca de capas, iconografía Lucide, tarjetas ligeras y gráficos Recharts. Navegación lateral en escritorio, inferior con alta destacada en móvil. SSR para las rutas de acceso, componentes de cliente para interacción. Zod y formularios controlados en vez de añadir otro gestor de formularios. PostgreSQL de Supabase con esquema privado sc, Auth por correo y contraseña y Storage privado. Resend por HTTPS, Web Push con VAPID, cotizaciones del BCE y ejecución programada en servidor.

## Cómo interpretar el estado

- **Local** indica código ejecutado en el alcance de las pruebas descritas. No certifica producción.
- **Parcial** indica que existe una implementación y faltan comportamientos o validaciones.
- **Externo** indica que falta configuración o una prueba con el proveedor real.
- **P0** bloquea publicar con datos reales. **P1** completa prestaciones solicitadas. **P2** cubre mejora, escala o preparación comercial posterior.
- Las casillas se cierran con evidencia. La ausencia de una credencial externa no justifica dar por probado el flujo.

## P0-A · Google y correo

Se recupera Google junto al correo y contraseña. El flujo usa PKCE, cookies de servidor y validación en Symfony. Sustituye las decisiones anteriores de acceso exclusivo. Antes de promover hay que habilitar Google en el proyecto independiente, configurar la conexión privada y probar dos cuentas autorizadas según [la guía](docs/symfony.md).

## P0-A · Entrada con correo como usuario

El inicio de sesión pide correo y contraseña, con autocompletado de credenciales. Alta y cambio comprueban la repetición de la contraseña en el navegador. Tras compilar, ejecutar `npm run e2e -- --config=playwright.login.config.ts` para comprobar los envíos con respuestas simuladas a 320 y 1440 px. La validación con dos cuentas reales sigue pendiente.

## P0-A · Protección del acceso manual

La web exige HTTPS para Auth igual que Symfony. Las peticiones de Auth rechazan redirecciones, evitan caché y tienen un límite de espera. Si cambia la contraseña sin confirmar el cierre global, el formulario lo advierte. Las 57 pruebas unitarias incluyen estos casos con servicios simulados. Falta confirmar revocación y límites de intentos en Supabase con dos cuentas de prueba antes de publicar.

## P0-A · Acceso manual con correo y contraseña

La decisión actual sustituye las referencias históricas a Google. [Código 706f6cf](https://github.com/aadriann12/subly/commit/706f6cf5bb57f15379baaedca791a916aeb37ca4) y [Preview de acceso](https://subly-8bm6ooh9v-adrian-7585.vercel.app/auth/login). El registro y la recuperación usan códigos por correo. Las 54 pruebas unitarias incluyen respuestas simuladas de Auth. La integración con PostgreSQL aislado comprueba la sesión y los permisos. Falta conectar Supabase según [la guía de activación](docs/symfony.md), comprobar el correo y probar dos cuentas autorizadas en Preview antes de promover. Producción sin cambios.

## P0-A y P0-B · Continuación del 27 de diciembre de 2026

- [Acceso Google y cierre de sesión](https://github.com/aadriann12/subly/commit/efae2103b0360821ffd985c1b0825a83d7b87172). Next valida el token que reenvía a Symfony, coteja el propietario en el callback y limpia las cookies fragmentadas de sesión y PKCE sin repetir la revocación tras un cierre confirmado. Los errores de OAuth vuelven a portada sin incluir el código.
- [Permisos PostgreSQL](https://github.com/aadriann12/subly/commit/7a8597f83bdbb18da30800b6b6b02631cbcd894f). Symfony rechaza conexiones privilegiadas. La suite añade sesiones caducadas o de otro propietario y proveedores adicionales. El [diagnóstico de solo lectura](docs/check-supabase.sql) pasó los nueve controles en PostgreSQL 17 aislado con Storage sintético y detectó un bucket público y acceso directo a pagos al introducir ambos fallos en esa instancia. Pendiente comprobar PostgreSQL 15 si es la versión del proyecto.
- Pasaron `npm run lint`, `npm run types`, `npm test` (49, incluidas cinco pruebas SSR con el SDK y respuestas simuladas), `npm run build` y `npm run e2e -- --timeout=60000` (11 en Chromium con CHROMIUM_PATH). Se revisaron capturas de la portada y del panel a 320, 390 y 1440 px. El botón de Google mostró el aviso previsto sin configuración.
- `sh backend/tests/run.sh` pasó RLS, dos integraciones, el kernel y dos contratos. Se verificaron la recarga de 120 EUR anuales con 10 EUR mensuales y un cargo previsto, aislamiento, conflictos de revisión, reembolsos, copias, grupos, adjuntos y deduplicación. Seis lecturas consecutivas de GET /data con Auth simulado y PostgreSQL 17 local tardaron 31, 33, 46, 95, 78 y 63 ms. No miden el servicio alojado. Storage también fue simulado.
- [Preview de código](https://subly-3zlasxy47-adrian-7585.vercel.app/preview). Antes de promocionar se necesita acceso al proyecto Supabase de pruebas de Subly con Google OAuth y dos cuentas autorizadas. Seguir la [guía de activación](docs/symfony.md) y verificar el acceso, la persistencia, el cierre de sesión y los archivos con los proveedores reales. Sin SQL remoto ni cambios en producción.

## Symfony y API Platform · Preview del 26 de diciembre de 2026

El backend de esta rama se ejecuta en Symfony 7.4 y API Platform con FrankenPHP. La [Preview protegida](https://subly-g5rau94m9-adrian-7585.vercel.app/preview) corresponde al [commit 5499df0](https://github.com/aadriann12/subly/commit/5499df08eddb225cbc5845b8211b9863725bd05d). Se conserva la [producción anterior](https://subly-es.vercel.app/). No se ha aplicado SQL remoto. El resto de la matriz recoge también el estado histórico del producto. Para activar y revertir esta rama consulta la [guía del backend](docs/symfony.md).

| Prioridad | Evidencia actual | Pendiente |
| --- | --- | --- |
| P0-A, 22, 24 y 25 | Verificación de token y sesión en servidor, rechazo de otros proveedores, SSR y PKCE. SQL 005 y RLS comprobados con dos identidades sintéticas. La administración consulta recuentos sin exponer el libro de otro usuario | Falta la configuración de Supabase y Google. En Vercel solo estaba APP_URL de producción. No hay prueba real de consentimiento, refresco, revocación ni cookies alojadas |
| P0-B y P0-C, 16–20 y 26 | La suite del kernel prueba revisión, reembolsos, copia, adjuntos, métodos, decisiones y presupuestos. Dos pruebas de contrato consumen el JSON producido por la API y su OpenAPI. Tras una nueva lectura, 120 EUR anuales dan 10 EUR al mes y un cargo de 120 | Storage se sustituyó en pruebas. Verificar bucket real, imágenes, análisis de PDF, eliminación de cuenta y copia de objetos. Sigue pendiente BCE en vivo |
| P0-D y P1-E | Invitación de un uso, autorización, reparto de 501 céntimos y deduplicación del aviso en dos ejecuciones locales | Probar Resend y VAPID con destinos autorizados. Verificar consumo y reintentos a escala |
| P0-E y P2-A | Vercel Hobby compiló los servicios Next y Container. Cuatro lecturas de /api/health devolvieron 200. Server-Timing entre Next y la API para /session sin credenciales registró 1074,8 ms con arranque de FrankenPHP confirmado en logs, después 102,1, 51,0 y 40,1 ms | No equivale al tiempo de una cuenta autenticada. Medir sesiones y escrituras reales tras configurar staging |

Se usaron Node 24, PHP 8.4 y PostgreSQL 17 locales. Pasaron npm run lint, npm run types, npm test (44), npm run build y sh backend/tests/run.sh (RLS, 2 integraciones, kernel con Auth y Storage simulados, 2 contratos). La instancia se enlazó solo a loopback con SCRAM porque este entorno no admite sockets Unix. Seis lecturas consecutivas de GET /data con Auth simulado y PostgreSQL local midieron 27, 33, 46, 27, 26 y 64 ms. Las pruebas del contenedor alojado no acceden a una base.

En Chromium se verificaron portada, modo de prueba, móvil a 320 y 390 px, escritorio a 1440 px, PWA, desconexión y error de Google sin configuración. En una pasada el caso de escritorio agotó los 18 segundos. Se repitió la suite completa con CHROMIUM_PATH y `npm run e2e -- --timeout=60000`. Pasaron las 11 pruebas, incluida la entrada desde «Continuar con Google». Se revisaron las capturas locales. En la Preview protegida se verificaron portada y /preview (200), /api/data (401), /api/cron (403) y la vuelta a la portada con aviso de Google. No se promovió.

## Punto exacto de continuación

1. Ejecutar los comandos de README.md desde Subly. Abrir /preview y comprobar que el alta de un servicio anual de 120 EUR muestra 10 EUR mensuales y un único cargo de 120 en el mes de vencimiento.
2. Continuar con P0-A y P0-B. Identificar el proyecto Supabase de pruebas autorizado, comprobar 001–004 antes de aplicar solo lo que falte, revisar 005 y 006 y validar el ciclo de dos cuentas de correo de prueba. En ausencia de esas credenciales continuar P0-C con la versión histórica del calendario y P1-D con el progreso de metas.
3. Los siguientes cambios de esquema empiezan en sql/007.sql. Mantener compatibilidad con el JSON de copias existente y no sobrescribir migraciones ya aplicadas.
4. Anotar en la sección de validación el entorno, el resultado y cualquier diferencia respecto a las pruebas locales. No desplegar en producción sin autorización separada.

## Matriz de los 32 requisitos

| N.º | Área y estado | Implementado | Pendiente y criterio de cierre |
| --- | --- | --- | --- |
| 01 | Objetivo · Parcial | Gestión privada, calendario, importes, recomendaciones y simulación | Cerrar P0 y validar un ciclo completo con cuentas reales de prueba |
| 02 | Stack · Local | Next, React, TS estricto, Tailwind, Lucide, Recharts, Zod, pg, Supabase SSR, PWA | Confirmar paridad del runtime de Vercel, versiones y presupuesto de JS |
| 03 | Acceso · Externo | Correo y contraseña, confirmación por código, cookies HTTP-only, acceso a panel, cierre local y de otras sesiones, exportación y borrado | Probar alta, refresco, expiración, revocación, suspensión, borrado de Auth y objetos con dos cuentas |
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
- [ ] Hacer dos altas por correo, volver a iniciar sesión, renovar cookies, recuperar contraseña, cerrar las demás sesiones y suspender/reactivar. Verificar que la sesión revocada no recupera datos privados.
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

**Criterio de cierre** — Una tarea pasa a terminada cuando el comportamiento es reproducible, sus pruebas pasan, los errores son comprensibles, la privacidad se mantiene y el resultado se documenta. Las fases con proveedores externos requieren evidencia del entorno correspondiente. Un build correcto no autoriza el lanzamiento.
