# Storage Migration Guide

1. Preview migration before moving objects:
   `POST /api/admin/super/storage/migrations/preview` with `source_provider` and `destination_provider`.
2. Execute verified migration:
   `POST /api/admin/super/storage/migrations/execute` with `confirmed: true`.
3. Every file is downloaded from source, uploaded to destination, and verified (`verifyFile` size check) before updating `storage_files.provider` and `provider_file_id`.
4. Source objects are **never** deleted automatically during migration so rollback remains safe.
