begin;
create table sc.storage_cleanup(path text primary key,queued timestamptz not null default now());
alter table sc.storage_cleanup enable row level security;
create function sc.enqueue_file() returns trigger language plpgsql security definer set search_path='' as $$
begin
 insert into sc.storage_cleanup(path) values(old.uid::text||'/'||old.id::text) on conflict do nothing;
 return old;
end$$;
create trigger attachment_cleanup after delete on sc.attachments for each row execute function sc.enqueue_file();
create index on sc.notifications(uid,((data->>'date')));
create index on sc.subscription_events(uid,((data->>'date')));
create index on sc.payments(uid,((data->>'date')));
create index on sc.subscriptions(uid,((data->>'next')));
create function sc.init_profile() returns trigger language plpgsql security definer set search_path='' as $$
begin
 if new.raw_app_meta_data->>'provider'='google' then
 insert into sc.profiles(id,name,email) values(new.id,left(coalesce(new.raw_user_meta_data->>'full_name',''),100),new.email) on conflict do nothing;
 end if;
 return new;
end$$;
create trigger sc_new_user after insert on auth.users for each row execute function sc.init_profile();
commit;
