# Cloudflare R2 Setup

1. In Cloudflare Dashboard → **R2 Object Storage**, create a **private** bucket (e.g. `watch-party-media`).
2. Go to **Manage R2 API Tokens → Create API Token** with **Object Read & Write** permissions scoped to your bucket.
3. Note your **S3 Endpoint**: `https://<ACCOUNT_ID>.r2.cloudflarestorage.com`.
4. Set in Render Environment Variables:
   - `STORAGE_BACKEND=r2`
   - `FILESYSTEM_DISK=s3`
   - `AWS_ACCESS_KEY_ID=<r2-access-key>`
   - `AWS_SECRET_ACCESS_KEY=<r2-secret-key>`
   - `AWS_DEFAULT_REGION=auto`
   - `AWS_BUCKET=watch-party-media`
   - `AWS_ENDPOINT=https://<ACCOUNT_ID>.r2.cloudflarestorage.com`
   - `AWS_USE_PATH_STYLE_ENDPOINT=true`
5. Verify connectivity via Super Admin endpoint `POST /api/admin/super/storage/r2/test`.
6. Direct uploads use presigned `PUT` URLs (`initUpload`), and streaming uses HTTP `Range`-capable `GET` presigned URLs (`/api/rooms/{room}/videos/{video}/stream-url`).
