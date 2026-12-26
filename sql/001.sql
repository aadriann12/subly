begin;
create schema sc;
revoke all on schema sc from public;
grant usage on schema sc to authenticated;
set local search_path=sc,public;
create table plans(id text primary key,limits jsonb not null default '{}');
insert into plans(id) values ('Free'),('Premium'),('Family');
create table profiles(id uuid primary key references auth.users on delete cascade, name text not null, email text not null,created timestamptz default now(), seen timestamptz default now(), suspended boolean default false, plan text references plans default 'Free', revision integer default 0);
create table user_roles(uid uuid primary key references profiles on delete cascade,role text check(role='admin') not null);
create function active() returns boolean language sql stable security definer set search_path='' as $$select exists(select from sc.profiles where id=auth.uid() and not suspended)$$;
create function admin() returns boolean language sql stable security definer set search_path='' as $$select sc.active() and exists(select from sc.user_roles where uid=auth.uid() and role='admin')$$;
create table providers(name text primary key,domain text not null,category text not null);
create table defaults(name text primary key);
create table feature_flags(name text primary key,enabled boolean not null);
create table exchange_rates(day date primary key,rates jsonb not null);
create table audit_logs(id bigint generated always as identity primary key,actor uuid references profiles on delete set null,action text not null,created timestamptz default now());
create table reports(id uuid primary key default gen_random_uuid(),uid uuid references profiles on delete cascade,body text not null,resolved boolean default false);
create table jobs(id uuid primary key default gen_random_uuid(),started timestamptz default now(),finished timestamptz,errors int default 0);
create table user_settings(uid uuid primary key references profiles on delete cascade,data jsonb not null);
create table groups(id uuid primary key,uid uuid not null references profiles on delete cascade,name text not null);
create table group_members(gid uuid references groups on delete cascade,uid uuid references profiles on delete cascade,name text not null,primary key(gid,uid));
create function member(g uuid) returns boolean language sql stable security definer set search_path='' as $$select sc.active() and exists(select from sc.group_members where uid=auth.uid() and gid=g)$$;
create table group_invitations(token text primary key,gid uuid not null references groups on delete cascade,expires timestamptz default now()+interval '7 days');
create table shared_subscriptions(id uuid primary key,gid uuid not null references groups on delete cascade,name text not null,amount bigint not null check(amount>0),currency text not null,shares jsonb not null, unique(gid,id));
create table contributions(id uuid primary key,gid uuid not null,share uuid not null,uid uuid not null references profiles on delete cascade,amount bigint not null check(amount>0),created timestamptz default now(),foreign key(gid,share) references shared_subscriptions(gid,id) on delete cascade);
create table subscriptions(uid uuid references profiles on delete cascade,id uuid,data jsonb not null check(length(data->>'name') between 1 and 100 and (data->>'price')::numeric>=0),primary key(uid,id));
do $$declare t text;begin
foreach t in array array['payments','subscription_events','subscription_price_history','reminders','attachments','subscription_tags'] loop
execute format('create table %I(uid uuid,id uuid,sub uuid not null,data jsonb not null,created timestamptz default now(),primary key(uid,id),foreign key(uid,sub) references subscriptions on delete cascade)',t);
execute format('create index on %I(uid,sub)',t);
end loop;
foreach t in array array['categories','tags','budgets','savings_goals','notifications','imports','payment_methods','savings_recommendations','push_devices'] loop
execute format('create table %I(uid uuid references profiles on delete cascade,id uuid,data jsonb not null,primary key(uid,id))',t);
end loop;
end$$;
create unique index payment_once on payments(uid,sub,(data->>'due')) where data->>'kind'='paid';
create table notification_deliveries(uid uuid references profiles on delete cascade,key text,channel text,body text not null,attempts int default 0,sent timestamptz,retry timestamptz default now(),primary key(uid,key,channel));
create index on notification_deliveries(retry) where sent is null;
create table throttle(uid uuid references profiles on delete cascade,minute timestamptz,n int,primary key(uid,minute));
create index on groups(uid);
create index on group_members(uid);
create index on shared_subscriptions(gid);
create index on contributions(gid);
create index on group_invitations(gid);
do $$declare t text;begin
for t in select tablename from pg_tables where schemaname='sc' loop
execute format('alter table %I enable row level security',t);
if t in ('group_invitations','throttle','notification_deliveries') then continue; end if;
execute format('grant select on %I to authenticated',t);
if t in ('profiles','audit_logs','jobs','reports','user_roles') then
execute format('create policy management on %I for select using (admin())',t);
elsif t in ('defaults','feature_flags','plans','providers','exchange_rates') then
execute format('create policy catalog on %I for select using (active())',t);
elsif t in ('group_members','shared_subscriptions','contributions','groups') then
execute format('create policy shared on %I for select using (member(%I))',t,case when t='groups' then 'id' else 'gid' end);
else
execute format('grant insert,update,delete on %I to authenticated',t);
execute format('create policy own on %I using (uid=auth.uid() and active()) with check(uid=auth.uid() and active())',t);
end if;
end loop;
end$$;
grant update(suspended) on profiles to authenticated;
create policy manage on profiles for update using(admin() and id<>auth.uid()) with check(admin());
grant update(resolved) on reports to authenticated;
create policy resolve on reports for update using(admin());
do $$declare t text;begin foreach t in array array['providers','defaults','feature_flags'] loop
execute format('grant insert,update,delete on %I to authenticated',t);
execute format('create policy manage on %I for all using(admin()) with check(admin())',t);
end loop;end$$;
commit;
