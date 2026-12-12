create table public.contact_submissions (
  id uuid primary key default gen_random_uuid(),
  full_name text not null check (char_length(btrim(full_name)) between 1 and 200),
  email text not null check (
    char_length(email) between 3 and 320
    and email ~* '^[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}$'
  ),
  company_organization text check (company_organization is null or char_length(company_organization) <= 200),
  job_title text check (job_title is null or char_length(job_title) <= 200),
  phone text check (phone is null or char_length(phone) <= 50),
  inquiry_type text not null check (
    inquiry_type in (
      'General inquiry',
      'The Creator''s Grant',
      'The Creator Fund',
      'Exhibition & Presentation Grants',
      'Creative Residencies',
      'Partnerships & Press',
      'Brochure request',
      'Other'
    )
  ),
  message text not null check (char_length(btrim(message)) between 1 and 10000),
  created_at timestamptz not null default now()
);

alter table public.contact_submissions enable row level security;
revoke all on table public.contact_submissions from anon, authenticated;
grant usage on schema public to anon;
grant insert (full_name, email, company_organization, job_title, phone, inquiry_type, message)
  on table public.contact_submissions to anon;

create policy "Allow anonymous contact submissions"
  on public.contact_submissions
  for insert
  to anon
  with check (true);

create table public.newsletter_signups (
  id uuid primary key default gen_random_uuid(),
  name text not null check (char_length(btrim(name)) between 1 and 200),
  email text not null check (
    char_length(email) between 3 and 320
    and email ~* '^[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}$'
  ),
  consented_at timestamptz not null check (consented_at <= now()),
  created_at timestamptz not null default now()
);

create unique index newsletter_signups_email_unique
  on public.newsletter_signups (lower(email));

alter table public.newsletter_signups enable row level security;
revoke all on table public.newsletter_signups from anon, authenticated;
grant insert (name, email, consented_at)
  on table public.newsletter_signups to anon;

create policy "Allow anonymous newsletter signups"
  on public.newsletter_signups
  for insert
  to anon
  with check (consented_at <= now());
