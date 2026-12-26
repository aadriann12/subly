insert into storage.buckets(id,name,public,file_size_limit,allowed_mime_types) values ('receipts','receipts',false,2097152,array['application/pdf','image/jpeg','image/png']);
-- Only server-side service role operations via verified paths. No public object policies.
