-- P0-A / P0-B. Diagnóstico manual posterior a 001–005 en el proyecto de pruebas.
-- Usar el editor SQL de confianza del propietario. Devuelve solo indicadores.
-- Un fallo o una fila false bloquea la activación hasta que se haya revisado.
-- Confirmar aparte que sc queda fuera de los esquemas expuestos en la Data API,
-- que las políticas de Storage no permiten acceso ajeno y que OAuth solo admite Google.
begin read only;
set local search_path = pg_catalog;
set local statement_timeout = '10s';

with runtime as (
  select * from pg_roles where rolname = 'subly_runtime'
), private_tables as (
  select c.oid, c.relname, c.relrowsecurity, c.relowner
  from pg_class c join pg_namespace n on c.relnamespace = n.oid
  where n.nspname = 'sc' and c.relkind in ('r','p')
), checks(label, ok) as (
  values
  ('Rol de servidor sin herencia ni privilegios elevados', exists (
    select from runtime where rolcanlogin and not rolinherit and not rolsuper
    and not rolbypassrls and not rolcreaterole and not rolcreatedb and not rolreplication
  )),
  ('Rol local authenticated disponible y limitado', exists (
    select from pg_roles r cross join runtime s where r.rolname = 'authenticated'
    and not r.rolsuper and not r.rolbypassrls and pg_has_role(s.oid, r.oid, case when current_setting('server_version_num')::int >= 160000 then 'SET' else 'MEMBER' end)
  )),
  ('RLS activa y sin propiedad del servidor en sc', exists (select from private_tables)
    and not exists (
      select from private_tables t join pg_roles r on r.oid = t.relowner
      where not t.relrowsecurity or r.rolname in ('subly_runtime','authenticated','anon')
    )),
  ('Sin acceso directo del rol de servidor al libro privado', not exists (
    select from private_tables t cross join runtime r
    where t.relname in ('subscriptions','payments','subscription_events','payment_methods',
      'budgets','savings_recommendations','user_settings','attachments','push_devices',
      'categories','tags','reminders','subscription_price_history','subscription_tags',
      'savings_goals','imports','shared_subscription_links','catalog_seed')
    and (has_any_column_privilege(r.oid,t.oid,'SELECT,INSERT,UPDATE')
      or has_table_privilege(r.oid,t.oid,'DELETE,TRUNCATE'))
  )),
  ('Acceso al libro bajo authenticated', has_table_privilege(
    'authenticated','sc.subscriptions','SELECT') and has_table_privilege(
    'authenticated','sc.payments','INSERT')),
  ('Esquema sc inaccesible para anon', not has_schema_privilege('anon','sc','USAGE')),
  ('Verificación de sesión reservada al servidor',
    has_function_privilege('subly_runtime','sc.verify_session(uuid,uuid)','EXECUTE')
    and not has_function_privilege('anon','sc.verify_session(uuid,uuid)','EXECUTE')
    and not has_function_privilege('authenticated','sc.verify_session(uuid,uuid)','EXECUTE')),
  ('Sin lectura directa de sesiones de Auth',
    not has_any_column_privilege('subly_runtime','auth.sessions','SELECT')),
  ('Triggers de perfil y limpieza de adjuntos activos', exists (
    select from pg_trigger t
    join pg_class c on c.oid = t.tgrelid
    join pg_namespace n on n.oid = c.relnamespace
    where not t.tgisinternal and t.tgname = 'sc_new_user'
      and n.nspname = 'auth' and c.relname = 'users'
  ) and exists (
    select from pg_trigger t
    join pg_class c on c.oid = t.tgrelid
    join pg_namespace n on n.oid = c.relnamespace
    where not t.tgisinternal and t.tgname = 'attachment_cleanup'
      and n.nspname = 'sc' and c.relname = 'attachments'
  )),
  ('Bucket privado y tipos de justificante previstos', exists (
    select from storage.buckets where id='receipts' and name='receipts' and public is false
    and file_size_limit=2097152
    and allowed_mime_types @> array['application/pdf','image/jpeg','image/png']::text[]
    and allowed_mime_types <@ array['application/pdf','image/jpeg','image/png']::text[]
  ))
)
select label as comprobacion, coalesce(ok,false) as correcto from checks order by correcto, comprobacion;
rollback;
