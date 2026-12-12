# Changelog

## Unreleased

- Fixed: renaming or moving an asset failed without notice on S3 when the key lacked `s3:GetObjectAcl`; the file stayed under its old name in the bucket.
- Fixed: thumbnails stayed behind in the bucket when an asset or folder was moved. Folders are now moved file by file.
- Fixed: uploads and copies no longer send an ACL header to S3 buckets with ACLs disabled, so `s3:PutObjectAcl` is not needed.
- Security: the setup screen no longer shows the last four characters of a saved secret.
- Connection test: separate messages for read-only keys, timeouts and unknown hosts; a wrong endpoint is reported after one timeout instead of four.

## 1.0.0 - 2026-12-11

- First release: Amazon S3 (and S3-compatible), Azure Blob Storage and Google Cloud Storage for Catlyn file storages.
- Setup wizard with connection test, encrypted credentials and `env:` references.
- Read fallback to local disk during the switch-over.
- Resumable file copy between local disk and the bucket, from the UI or the console.
- Delivery through Catlyn, a CDN, a public bucket or signed links.
- Activity log, health check and classic admin menu entry.
- Sidebar entry in the Catlyn workspace when `catlyn/workspace-bundle` is installed.
- Screens follow the Catlyn workspace styles; self-hosted Inter font, Lucide icons and provider logos, see THIRD-PARTY-NOTICES.md.
