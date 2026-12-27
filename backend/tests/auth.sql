-- Disposable local instance only.
create role anon;
alter table auth.users add column email_confirmed_at timestamptz;
create table auth.sessions(id uuid primary key,user_id uuid references auth.users on delete cascade,not_after timestamptz);
