# Supabase PostgreSQL Setup

1. Create a free project at [supabase.com](https://supabase.com/) and choose a region close to your Render service.
2. Open **Project Settings → Database** and copy the **Session Pooler** (IPv4-compatible) or Direct connection parameters.
3. Set in Render Environment Variables:
   - `DB_CONNECTION=pgsql`
   - `DB_HOST=<your-supabase-pooler-host>`
   - `DB_PORT=5432` (or `6543` for transaction pooler; `5432` session pooler is recommended for Laravel migrations)
   - `DB_DATABASE=postgres`
   - `DB_USERNAME=postgres.<project-ref>`
   - `DB_PASSWORD=<your-db-password>`
   - `DB_SSLMODE=require`
4. Run migrations:
   ```bash
   php artisan migrate --force
   ```
5. Verify with `GET /health` (`database: ok`).
