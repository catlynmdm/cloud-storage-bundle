<p align="center">
  <picture>
    <source srcset="./docs/img/catlyn-logo-dark-bg.svg" media="(prefers-color-scheme: dark)" />
    <img src="./docs/img/catlyn-logo-light-bg.svg" alt="Catlyn" width="300" />
  </picture>
</p>

<h1 align="center">Cloud Storage Bundle</h1>

<h3 align="center">Keep Catlyn assets, thumbnails and versions in Amazon S3, Azure Blob Storage or Google Cloud Storage, set up from a screen instead of YAML</h3>

<p align="center">
  <a href="https://github.com/catlynmdm/cloud-storage-bundle/actions/workflows/ci.yaml"><img src="https://github.com/catlynmdm/cloud-storage-bundle/actions/workflows/ci.yaml/badge.svg" alt="CI" /></a>
  <a href="https://packagist.org/packages/catlyn/cloud-storage-bundle"><img src="https://img.shields.io/packagist/v/catlyn/cloud-storage-bundle?label=packagist&color=2ea44f" alt="Packagist" /></a>
  <a href="LICENSE.md"><img src="https://img.shields.io/badge/license-GPLv3-2ea44f" alt="GPLv3" /></a>
  <a href="https://github.com/catlynmdm/catlyn"><img src="https://img.shields.io/badge/Catlyn-1.x%20LTS-1d4ed8" alt="Catlyn 1.x LTS" /></a>
  <img src="https://img.shields.io/badge/PHP-8.5%20%7C%208.4-777BB4?logo=php&logoColor=white" alt="PHP 8.5 and 8.4" />
  <img src="https://img.shields.io/badge/Symfony-7.4%20LTS-000000?logo=symfony" alt="Symfony 7.4 LTS" />
</p>

<p align="center">
  <a href="https://github.com/catlynmdm/catlyn"><b>Catlyn</b></a> ·
  <a href="https://docs.catlyn.io"><b>Documentation</b></a> ·
  <a href="https://catlyn.io"><b>Website</b></a> ·
  <a href="mailto:hello@catlyn.io"><b>hello@catlyn.io</b></a>
</p>

<p align="center">
  <img src="docs/screenshots/overview.webp" alt="Cloud Storage overview: provider, bucket, health checks, copy runs and recent activity" width="900" />
</p>

Catlyn stores asset files, thumbnails and versions on the local disk by default. This bundle moves them to a
bucket in the cloud. An admin picks the provider, enters the connection, runs a live test and switches on, all
from one screen. The bundle plugs into Catlyn's own file storages, so assets, the workspace, the admin UI and
the APIs keep working as before.

## Why this bundle

| | | |
| --- | --- | --- |
| ✅ | **Three providers** | Amazon S3 and S3-compatible storage (Cloudflare R2, MinIO, Wasabi, DigitalOcean Spaces), Azure Blob Storage, Google Cloud Storage |
| ✅ | **No YAML to write** | a five-step setup screen with a live write, read and delete test before anything changes |
| ✅ | **Safe switch-over** | files not copied yet are still read from the local disk, so nothing breaks during the move |
| ✅ | **Resumable copy** | move existing files to the bucket or back, from the screen or the console; runs can stop and resume |
| ✅ | **Secrets stay secret** | credentials are encrypted with libsodium or read from `env:` variables, and never sent back to the browser |
| ✅ | **Audit trail** | every setting change, test, switch and copy run is logged with the user and time |
| ✅ | **Built for Catlyn 1.x** | PHP 8.5 and 8.4, Symfony 7.4 LTS, Doctrine DBAL 4, Flysystem 3 |

## What's in it

<table>
  <tr>
    <td width="50%" valign="top">
      <img src="public/vendor/lucide/settings.svg" width="20" alt="" /> <b>Setup screen</b><br />
      Provider, connection, what to store, delivery and a live test. Errors from the provider are turned into plain advice, such as a missing permission or a wrong region.
    </td>
    <td width="50%" valign="top">
      <img src="public/vendor/lucide/database.svg" width="20" alt="" /> <b>Catlyn storages</b><br />
      Choose which of <code>asset</code>, <code>thumbnail</code>, <code>version</code>, <code>recycle_bin</code> and <code>asset_cache</code> go to the cloud. The rest stays on the server.
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src="public/vendor/lucide/arrow-left-right.svg" width="20" alt="" /> <b>Move files</b><br />
      Dry run, copy to the cloud or back, verify, limit by folder. Files already copied are skipped, so a run can be repeated safely.
    </td>
    <td width="50%" valign="top">
      <img src="public/vendor/lucide/cloud-download.svg" width="20" alt="" /> <b>Delivery</b><br />
      Serve files through Catlyn, a CDN, a public bucket or short-lived signed links.
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src="public/vendor/lucide/circle-check.svg" width="20" alt="" /> <b>Health check</b><br />
      Tables, encryption key, provider package and a live round trip, on the screen and as a console command with exit codes for monitoring.
    </td>
    <td width="50%" valign="top">
      <img src="public/vendor/lucide/layout-dashboard.svg" width="20" alt="" /> <b>Both Catlyn UIs</b><br />
      An entry under <b>Settings</b> in the admin UI, and under <b>Configuration</b> in the workspace sidebar when <code>catlyn/workspace-bundle</code> is installed.
    </td>
  </tr>
</table>

## Screenshots

<table>
  <tr>
    <td width="50%"><img src="docs/screenshots/setup-provider.webp" alt="Step 1: choose the storage provider" /><br /><sub><b>Provider</b>: Amazon S3, Azure Blob Storage or Google Cloud Storage</sub></td>
    <td width="50%"><img src="docs/screenshots/setup-connection-s3.webp" alt="Step 2: bucket and credentials for Amazon S3" /><br /><sub><b>Connection</b>: bucket, region and how Catlyn signs in</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="docs/screenshots/setup-files-delivery.webp" alt="Step 3: which files go to the cloud and how they are served" /><br /><sub><b>Files and delivery</b>: what moves and how visitors get it</sub></td>
    <td width="50%"><img src="docs/screenshots/setup-test.webp" alt="Step 4: connection test with every check passed" /><br /><sub><b>Test</b>: write, read, open and delete a small file before switching on</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="docs/screenshots/move-files.webp" alt="Move files: copy runs with progress" /><br /><sub><b>Move files</b>: copy existing files, with progress and resume</sub></td>
    <td width="50%"><img src="docs/screenshots/activity.webp" alt="Activity log" /><br /><sub><b>Activity</b>: who changed what, and when</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="docs/screenshots/setup-connection-errors.webp" alt="Connection step with field errors for Azure" /><br /><sub><b>Validation</b>: clear messages next to the field that needs fixing</sub></td>
    <td width="50%"><img src="docs/screenshots/switch-off.webp" alt="Confirm step before switching cloud storage off" /><br /><sub><b>Switch off</b>: asks first and says what happens to files already in the cloud</sub></td>
  </tr>
</table>

## Requirements

| | Version |
| --- | --- |
| Catlyn | 1.0 or later |
| PHP | 8.5 or 8.4, with the `sodium` extension |
| Symfony | 7.4 |
| Database | MariaDB 11.4 or later, or MySQL 8.4 or later. The bundle adds three small tables. |
| Provider package | one of the packages in step 1 below |

## Install

**1. Add the bundle and the package for your provider:**

```bash
composer require catlyn/cloud-storage-bundle

# then one or more of:
composer require league/flysystem-aws-s3-v3                            # Amazon S3, R2, MinIO, Wasabi, Spaces
composer require azure-oss/storage-blob-flysystem azure-oss/identity   # Azure Blob Storage
composer require league/flysystem-google-cloud-storage                 # Google Cloud Storage
```

**2. Enable it** in `config/bundles.php`, then install it (tables, permission) and publish its assets:

```php
Catlyn\CloudStorageBundle\CatlynCloudStorageBundle::class => ['all' => true],
```

```bash
bin/console catlyn:bundle:install CatlynCloudStorageBundle
bin/console assets:install public
```

**3. Give it its own encryption key.** Without one, the key is derived from `APP_SECRET`, and changing
`APP_SECRET` later would make saved credentials unreadable.

```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
# put the output in .env.local or your secret store
CATLYN_CLOUD_STORAGE_KEY=...
```

**4. Open it.** Clear the cache, then open **Settings → Cloud Storage** in the admin UI, or
`/admin/catlyn/cloud-storage`. Admins have access; give other users or roles the
**catlyn_cloud_storage** permission (category "Catlyn").

With the Catlyn Docker setup, run the commands with `docker compose exec php`.

## Recommended rollout

1. Run the setup and the connection test. Save without switching on.
2. Under **Move files**, start a dry run, then copy each storage to the cloud. Local files are not touched.
3. Switch on. New files go to the bucket, and anything not copied yet is still read from the local disk.
4. Run the copy once more to pick up files written in the meantime. It only copies what is missing.
5. Keep the local files until you are happy, then remove them or run the copy with `--delete-source`.

Long-running workers (Messenger consumers, cron) pick up a change within 30 seconds. Restart them to apply it at once.

## Delivery modes

| Mode | What visitors get |
| --- | --- |
| Through Catlyn | Unchanged URLs for thumbnails, admin previews and downloads: Catlyn streams them from the bucket. Simplest, uses server bandwidth. Direct links to original files (`/folder/file.jpg`) are not served in this mode: pick one of the other modes if your site links to originals. |
| CDN | `https://cdn.example.com/<prefix>/<storage>/<path>?v=<version>`. Point the CDN origin at the bucket. |
| Public bucket | Direct bucket URLs. Needs public read access on the served paths. |
| Signed links | Short-lived private links. Good for restricted files, not cache friendly. |

## Console commands

```bash
bin/console catlyn:cloud-storage:status                         # setup and recent copy runs
bin/console catlyn:cloud-storage:test                           # write, read and delete a test file
bin/console catlyn:cloud-storage:health [--json] [--no-live]    # exit 0 ok, 1 warning, 2 error
bin/console catlyn:cloud-storage:switch on|off                  # "on" runs the connection test first
bin/console catlyn:cloud-storage:migrate --storage=asset --direction=to-cloud \
    [--dry-run] [--verify] [--path=/Products] [--limit=N] [--delete-source]
```

Run large copies from the console inside `screen` or `tmux`, or as a one-off job. The screen shows their progress too.

<details>
<summary>Provider permissions</summary>

### Amazon S3

The smallest IAM policy for the bucket (replace `my-catlyn-assets`):

```json
{
  "Version": "2012-10-17",
  "Statement": [
    { "Effect": "Allow", "Action": ["s3:ListBucket", "s3:GetBucketLocation"], "Resource": "arn:aws:s3:::my-catlyn-assets" },
    { "Effect": "Allow", "Action": ["s3:GetObject", "s3:PutObject", "s3:DeleteObject"], "Resource": "arn:aws:s3:::my-catlyn-assets/*" }
  ]
}
```

Add `s3:GetObjectAcl` and `s3:PutObjectAcl` only if the bucket still uses ACLs. With "Bucket owner enforced",
the AWS default, leave object permissions on "Bucket policy".

For **Public bucket** delivery, allow anonymous reads on the paths you serve, for example thumbnails only:

```json
{
  "Version": "2012-10-17",
  "Statement": [
    { "Effect": "Allow", "Principal": "*", "Action": "s3:GetObject", "Resource": "arn:aws:s3:::my-catlyn-assets/production/thumbnails/*" }
  ]
}
```

Prefer an IAM role (EC2 instance profile, ECS task role, EKS IRSA) over access keys: choose **Server identity**
in the setup. For S3-compatible services, set the endpoint (for example
`https://<account>.r2.cloudflarestorage.com`) and turn on path-style addressing if the provider needs it.

### Azure Blob Storage

Sign in with a connection string, account key, SAS token, managed identity or a service principal. Identities
need the **Storage Blob Data Contributor** role on the storage account or container. Signed links need an
account key or a connection string.

### Google Cloud Storage

Give the service account **Storage Object Admin** (`roles/storage.objectAdmin`) on the bucket. Use the attached
service account on GCE or GKE Workload Identity, or upload a JSON key in the setup. Uniform bucket-level access
is recommended.

</details>

<details>
<summary>Where it shows up, and the API</summary>

| Place | What you get |
| --- | --- |
| Admin UI, **Settings → Cloud Storage** | the screen in a tab |
| Workspace sidebar, **Configuration** | a link to the screen, when `catlyn/workspace-bundle` is installed (needs an admin session) |
| `/admin/catlyn/cloud-storage` | the screen on its own page; add `?embed=1` to drop the outer padding |
| `/admin/catlyn/cloud-storage/api/*` | the JSON API behind the screen, protected by the admin session, the permission and a CSRF token |

</details>

<details>
<summary>Running tests</summary>

The unit tests use in-memory storages and SQLite, so they need no database server and no cloud account:

```bash
composer install
vendor/bin/phpunit
```

Inside a Catlyn project you can use the project's autoloader instead:
`CATLYN_TEST_AUTOLOAD=/path/to/project/vendor/autoload.php vendor/bin/phpunit`.

</details>

<details>
<summary>Repository layout</summary>

| Path | What it is |
| --- | --- |
| `src/Config` | settings, validation and the encrypted settings store |
| `src/Storage` | adapters for each provider, the switchable storage and the connection test |
| `src/Migration` | copy runs between the local disk and the bucket |
| `src/Delivery` | URLs for CDN, public bucket and signed links |
| `src/Controller`, `templates/`, `public/` | the setup screen and its API |
| `src/Integration` | the workspace sidebar entry |
| `config/catlyn/` | routes, migrations and config that Catlyn loads for the bundle |
| `tests/` | PHPUnit tests |

</details>

## Moving from Pimcore?

The bundle uses Catlyn's names (`Catlyn\`, `catlyn.asset.storage`, `catlyn:bundle:install`) and runs on
Catlyn 1.x only. If your project is still on Pimcore 10 or 11, move it to Catlyn first, then install this bundle
and copy the files with **Move files**.

Need a hand with the move, a connector or a custom bundle? Write to [hello@catlyn.io](mailto:hello@catlyn.io).
Catlyn is maintained by [Vezo Labs](https://vezolabs.com/), which also offers paid support plans.

## Contributing

Bug reports and pull requests are welcome. [CONTRIBUTING.md](CONTRIBUTING.md) explains how to run the checks.

- **Bugs and ideas:** open an [issue](https://github.com/catlynmdm/cloud-storage-bundle/issues), with the provider and the steps to reproduce it.
- **Never post credentials** or bucket contents in an issue.
- **Security vulnerabilities:** never in a public issue. See the [security policy](SECURITY.md).

## Resources

| | |
| --- | --- |
| [Catlyn](https://github.com/catlynmdm/catlyn) | The open-source PIM, MDM, DAM and CMS this bundle is for |
| [Documentation](https://docs.catlyn.io) | Install, use, configure and extend Catlyn |
| [Changelog](CHANGELOG.md) | What changed in each version |
| [Security policy](SECURITY.md) | Supported versions and how to report a vulnerability |
| [Third-party notices](THIRD-PARTY-NOTICES.md) | The Inter font and Lucide icons shipped with the screen |

## License

The bundle is licensed under the GNU General Public License v3.0. Copyright notices are in
[LICENSE.md](LICENSE.md), and the full license text is in [gpl-3.0.txt](gpl-3.0.txt). The Inter font (SIL OFL 1.1)
and Lucide icons (ISC) keep their own licenses.

© 2026 Catlyn Contributors
