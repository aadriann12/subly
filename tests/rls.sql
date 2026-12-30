begin;
set local search_path=sc,public;
insert into auth.users(id) values ('11111111-1111-4111-8111-111111111111'),('22222222-2222-4222-8222-222222222222');
insert into profiles(id,name,email) select id,'Test','invalid' from auth.users;
insert into user_roles values ('22222222-2222-4222-8222-222222222222','admin');
insert into subscriptions select id,gen_random_uuid(),'{"name":"Private","price":"120"}'::jsonb from profiles;
insert into groups select '33333333-3333-4333-8333-333333333333'::uuid,id,'Private' from profiles where name='Test' and id::text like '111%';
insert into group_members select id,uid,'Owner' from groups;
insert into shared_subscriptions(id,gid,name,amount,currency,shares)
  values ('44444444-4444-4444-8444-444444444444'::uuid,'33333333-3333-4333-8333-333333333333'::uuid,'PrivateShare',100,'EUR','{"11111111-1111-4111-8111-111111111111":100}'::jsonb);
insert into shared_subscription_links(uid,share,gid,sub)
  select uid,'44444444-4444-4444-8444-444444444444'::uuid,'33333333-3333-4333-8333-333333333333'::uuid,id
  from subscriptions where uid='11111111-1111-4111-8111-111111111111'::uuid;
insert into notification_deliveries(uid,key,channel,body) select id,'n','app','x' from profiles;
insert into notification_deliveries(uid,key,channel,body) select id,'n','app','x' from profiles on conflict do nothing;
do $$begin assert (select count(*)=2 from notification_deliveries);end$$;
set local role authenticated;
set local request.jwt.claim.sub='11111111-1111-4111-8111-111111111111';
do $$begin
assert (select count(*)=1 from subscriptions);
assert (select count(*)=1 from groups);
assert (select count(*)=1 from shared_subscription_links);
assert (select count(*)=0 from catalog_seed);
assert not admin();
assert (select count(*)=0 from profiles);
begin insert into user_roles values(auth.uid(),'admin');raise exception 'escalation';exception when insufficient_privilege then null;end;
begin insert into subscriptions values('22222222-2222-4222-8222-222222222222',gen_random_uuid(),'{"name":"X","price":"1"}');raise exception 'cross write';exception when insufficient_privilege then null;end;
begin insert into catalog_seed(name,batch,domain,category) values('FakeSeed','006','fake.invalid','Otros');raise exception 'catalog_seed insert';exception when insufficient_privilege then null;end;
begin delete from catalog_seed;raise exception 'catalog_seed delete';exception when insufficient_privilege then null;end;
update profiles set suspended=true;assert not found;
end$$;
set local request.jwt.claim.sub='22222222-2222-4222-8222-222222222222';
do $$begin
assert admin();assert (select count(*)=1 from subscriptions);
assert (select count(*)=0 from groups);
assert (select count(*)=0 from shared_subscription_links);
assert (select count(*)>0 from catalog_seed);
begin insert into shared_subscription_links(uid,share,gid,sub)
  select '11111111-1111-4111-8111-111111111111'::uuid,'44444444-4444-4444-8444-444444444444'::uuid,'33333333-3333-4333-8333-333333333333'::uuid,id
  from subscriptions where uid='22222222-2222-4222-8222-222222222222'::uuid;
  raise exception 'cross link insert';exception when insufficient_privilege then null;end;
delete from shared_subscription_links where uid<>auth.uid();assert not found;
begin insert into catalog_seed(name,batch,domain,category) values('FakeAdminSeed','006','fake.invalid','Otros');raise exception 'admin catalog_seed insert';exception when insufficient_privilege then null;end;
begin delete from catalog_seed;raise exception 'admin catalog_seed delete';exception when insufficient_privilege then null;end;
delete from subscriptions where uid<>auth.uid();assert not found;
update profiles set suspended=true where id<>auth.uid();assert found;
end$$;
set local request.jwt.claim.sub='11111111-1111-4111-8111-111111111111';
do $$begin assert (select count(*)=0 from subscriptions);assert (select count(*)=0 from shared_subscription_links);end$$;
reset role;
delete from auth.users where id=auth.uid();
do $$begin assert (select count(*)=1 from subscriptions);assert (select count(*)=0 from groups);assert (select count(*)=0 from shared_subscription_links);end$$;
rollback;
