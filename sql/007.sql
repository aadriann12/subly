-- Optional owner-private link between a group share and an owner's private subscription.
-- Does not reference subly_runtime so it runs cleanly with or without 005.sql.
begin;
create table if not exists sc.shared_subscription_links (
  uid uuid not null,
  share uuid not null,
  gid uuid not null,
  sub uuid not null,
  created timestamptz not null default now(),
  primary key (uid, share),
  unique (uid, sub, gid),
  foreign key (uid, sub) references sc.subscriptions(uid, id) on delete cascade,
  foreign key (gid, share) references sc.shared_subscriptions(gid, id) on delete cascade
);
create index if not exists shared_subscription_links_uid_sub_idx on sc.shared_subscription_links (uid, sub);
create index if not exists shared_subscription_links_gid_idx on sc.shared_subscription_links (gid);
alter table sc.shared_subscription_links enable row level security;
revoke all on sc.shared_subscription_links from public, authenticated;
do $$begin
  if exists (select 1 from pg_catalog.pg_roles where rolname = 'anon') then
    revoke all on sc.shared_subscription_links from anon;
  end if;
end$$;
grant select, insert, delete on sc.shared_subscription_links to authenticated;
do $$begin
  if not exists (
    select 1 from pg_catalog.pg_policies
    where schemaname = 'sc' and tablename = 'shared_subscription_links' and policyname = 'own'
  ) then
    create policy own on sc.shared_subscription_links
      using (uid = auth.uid() and sc.active())
      with check (uid = auth.uid() and sc.active());
  end if;
end$$;
commit;
