-- ════════════════════════════════════════════════════════════════════
--  AthenianKeys · Συνεργάτες και αναθέσεις ανά υπηρεσία αιτήματος
--  Π.χ. VIP Transfer → «Βασίλης · V-Class», κατάσταση: εκκρεμεί / επιβεβαιώθηκε.
--  Ασφαλές να τρέξει ξανά. Μόνο ο admin διαβάζει/γράφει.
--  Τρέχει ΜΕΤΑ το 20261129000000_request_comments.sql.
-- ════════════════════════════════════════════════════════════════════

create table if not exists public.partners (
  id         uuid primary key default gen_random_uuid(),
  name       text not null check (length(name) between 1 and 120),
  phone      text check (phone is null or length(phone) <= 40),
  email      text check (email is null or length(email) <= 200),
  services   text[] not null default '{}',          -- ids υπηρεσιών που καλύπτει (transfers, yachts, …)
  notes      text check (notes is null or length(notes) <= 2000),
  active     boolean not null default true,
  created_at timestamptz not null default now()
);
alter table public.partners enable row level security;
drop policy if exists partners_admin_all on public.partners;
create policy partners_admin_all on public.partners
  for all to authenticated using (public.is_admin()) with check (public.is_admin());
revoke all on public.partners from anon;
grant select, insert, update, delete on public.partners to authenticated;

create table if not exists public.request_assignments (
  id           bigint generated always as identity primary key,
  request_id   uuid not null references public.requests(id) on delete cascade,
  service      text not null check (service ~ '^[a-z0-9-]{1,40}$'),
  partner_id   uuid references public.partners(id) on delete set null,
  partner_name text,                                  -- αντίγραφο του ονόματος (μένει κι αν σβηστεί ο συνεργάτης)
  status       text not null default 'pending' check (status in ('pending', 'confirmed')),
  note         text check (note is null or length(note) <= 2000),
  created_at   timestamptz not null default now(),
  updated_at   timestamptz not null default now(),
  confirmed_at timestamptz
);
create index if not exists request_assignments_req_idx on public.request_assignments (request_id, service);
alter table public.request_assignments enable row level security;
drop policy if exists request_assignments_admin_all on public.request_assignments;
create policy request_assignments_admin_all on public.request_assignments
  for all to authenticated using (public.is_admin()) with check (public.is_admin());
revoke all on public.request_assignments from anon;
grant select, insert, update, delete on public.request_assignments to authenticated;

create or replace function public._assignments_touch() returns trigger
language plpgsql as $$
begin
  new.updated_at := now();
  if new.status = 'confirmed' and (tg_op = 'INSERT' or old.status is distinct from 'confirmed') then new.confirmed_at := now(); end if;
  if new.status = 'pending' then new.confirmed_at := null; end if;
  return new;
end $$;
drop trigger if exists request_assignments_touch on public.request_assignments;
create trigger request_assignments_touch before insert or update on public.request_assignments
  for each row execute function public._assignments_touch();
