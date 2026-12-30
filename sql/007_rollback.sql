-- Safe rollback for sql/007.sql. Never touches sc.subscriptions or sc.shared_subscriptions.
begin;
do $$declare
  row_count bigint;
begin
  if to_regclass('sc.shared_subscription_links') is null then
    raise notice 'sc.shared_subscription_links does not exist; nothing to drop.';
    return;
  end if;
  execute 'select count(*) from sc.shared_subscription_links' into row_count;
  if row_count > 0 then
    raise exception 'Refusing to drop sc.shared_subscription_links because % row(s) exist.', row_count
      using errcode = '23503';
  end if;
  drop table sc.shared_subscription_links;
end$$;
commit;
