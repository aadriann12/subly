-- Manual only, after 005. Keep all existing owner UUIDs and RLS.
begin;
create or replace function sc.init_profile() returns trigger language plpgsql security definer set search_path='' as $$
begin
 if new.email is not null and new.raw_app_meta_data->>'provider' in ('email','google') then
   insert into sc.profiles(id,name,email)
   values(new.id,left(coalesce(new.raw_user_meta_data->>'full_name',''),100),new.email)
   on conflict do nothing;
 end if;
 return new;
end$$;
-- Email accounts created before the new trigger may be missing their profile.
insert into sc.profiles(id,name,email)
select id,left(coalesce(raw_user_meta_data->>'full_name',''),100),email from auth.users
where raw_app_meta_data->>'provider'='email' and email is not null
on conflict(id) do nothing;
create or replace function sc.verify_session(account uuid, sid uuid)
returns table(blocked boolean,is_admin boolean)
language sql security definer set search_path='' as $$
  update sc.profiles p set seen=now(),email=u.email
  from auth.users u join auth.sessions s on s.user_id=u.id
  where u.id=account and p.id=account and s.id=sid
    and (s.not_after is null or s.not_after>now())
    and u.email is not null and u.email_confirmed_at is not null
  returning p.suspended,exists(select from sc.user_roles where uid=p.id and role='admin')
$$;
revoke all on function sc.verify_session(uuid,uuid) from public,anon,authenticated;
grant execute on function sc.verify_session(uuid,uuid) to subly_runtime;

commit;
