-- ════════════════════════════════════════════════════════════════════
--  AthenianKeys · Σχόλια διαχειριστή ανά αίτημα (ιστορικό συνομιλίας/ενεργειών)
--  Ασφαλές να τρέξει ξανά. Μόνο ο admin διαβάζει/γράφει.
-- ════════════════════════════════════════════════════════════════════
create table if not exists public.request_comments (
  id         bigint generated always as identity primary key,
  request_id uuid not null references public.requests(id) on delete cascade,
  body       text not null check (length(body) between 1 and 4000),
  created_at timestamptz not null default now(),
  created_by uuid default auth.uid()
);
create index if not exists request_comments_req_idx on public.request_comments (request_id, created_at);
alter table public.request_comments enable row level security;
drop policy if exists request_comments_admin_all on public.request_comments;
create policy request_comments_admin_all on public.request_comments
  for all to authenticated using (public.is_admin()) with check (public.is_admin());
revoke all on public.request_comments from anon;
grant select, insert, delete on public.request_comments to authenticated;
