-- Manual, one-time installation by the schema owner after 004.
-- Assign a password separately via the trusted console. Never commit it.
begin;
create role subly_runtime login noinherit nosuperuser nocreatedb nocreaterole nobypassrls;
grant authenticated to subly_runtime;
grant usage on schema sc to subly_runtime;
-- Supabase removes the session on logout. Limit Auth access to this predicate.
create function sc.verify_session(account uuid, sid uuid)
returns table(blocked boolean,is_admin boolean)
language sql security definer set search_path='' as $$
  update sc.profiles p set seen=now(),email=u.email
  from auth.users u join auth.sessions s on s.user_id=u.id
  where u.id=account and p.id=account and s.id=sid
    and (s.not_after is null or s.not_after>now())
    and u.raw_app_meta_data->>'provider'='google'
  returning p.suspended,exists(select from sc.user_roles where uid=p.id and role='admin')
$$;
revoke all on function sc.verify_session(uuid,uuid) from public,anon,authenticated;
grant execute on function sc.verify_session(uuid,uuid) to subly_runtime;

-- Only the count is exposed to an administrator. No read grant on private ledgers.
create function sc.service_count() returns bigint language sql stable security definer set search_path='' as $$
  select count(*) from sc.subscriptions where sc.admin()
$$;
revoke all on function sc.service_count() from public,anon;
grant execute on function sc.service_count() to authenticated;

-- The server role manages queues and shared projections. Private reads and
-- ledger mutations always require SET LOCAL ROLE authenticated and auth.uid().
grant select(id,name,revision,plan,suspended,email),update(revision) on sc.profiles to subly_runtime;
create policy runtime_profiles on sc.profiles to subly_runtime using(true) with check(true);
grant insert on sc.audit_logs,sc.reports,sc.notifications to subly_runtime;
create policy runtime_audit on sc.audit_logs for insert to subly_runtime with check(true);
create policy runtime_report on sc.reports for insert to subly_runtime with check(true);
create policy runtime_notify on sc.notifications for insert to subly_runtime with check(true);
grant select,insert,update on sc.jobs,sc.notification_deliveries to subly_runtime;
grant select,delete on sc.storage_cleanup to subly_runtime;
grant select,insert on sc.exchange_rates,sc.contributions,sc.shared_subscriptions to subly_runtime;
grant select,insert,delete on sc.group_members,sc.group_invitations,sc.groups to subly_runtime;
grant update(name) on sc.groups to subly_runtime; -- SELECT FOR UPDATE
grant select,insert,update,delete on sc.throttle to subly_runtime;
do $$declare t text;begin
  foreach t in array array['jobs','notification_deliveries','storage_cleanup','exchange_rates',
    'groups','group_members','group_invitations','contributions','shared_subscriptions','throttle'] loop
    execute format('create policy runtime_ops on sc.%I to subly_runtime using(true) with check(true)',t);
  end loop;
end$$;
commit;
