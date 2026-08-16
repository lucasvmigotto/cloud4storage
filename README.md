# Cloud for Storage (glpi-cloud4storage)

GLPI 11 plugin that replaces GLPI's local filesystem document storage with a
single, user-selected cloud storage backend. Documents and knowledge-base
attachments are transparently uploaded to the cloud after creation, the local
copy is removed, and downloads are served through time-limited signed URLs.

Supported backends (exactly one is active at a time):

| Provider | Service             | SDK                              |
|----------|---------------------|----------------------------------|
| AWS      | S3                  | `aws/aws-sdk-php` `^3`           |
| Azure    | Blob Storage        | `microsoft/azure-storage-blob`   |
| GCP      | Cloud Storage       | `google/cloud-storage` `^1`      |

## Requirements

- GLPI `11.0.0` – `11.99.99`
- PHP `>= 8.1` (with `json`, `openssl`, `sodium`; the `simplexml`, `curl` and
  `mbstring` extensions required by GLPI itself and by the SDKs are assumed to
  be present on any real GLPI install)
- No internet access is required on the GLPI server: the `vendor/` directory is
  bundled inside the release archive.

## Installation

1. Copy the `cloud4storage` directory into `glpi/plugins/`.
2. In GLPI go to *Setup → Plugins*, click **Install** then **Enable**.
3. Configure the plugin from *Setup → Plugins → Cloud for Storage* (or via
   environment variables, see below).

The release archive (`cloud4storage-<version>.tar.bz2`) already contains
`vendor/`, so no Composer step is needed on the GLPI server.

## Configuration

### AWS S3 (IAM Role only)

Fill in:

- **Region** (e.g. `eu-west-1`)
- **Bucket** name
- **IAM Role ARN** (optional — when set, the role is assumed through STS;
  otherwise the standard AWS credential chain is used: instance profile, ECS
  task role, or environment credentials)

The app registration / instance must be granted `s3:PutObject`, `s3:GetObject`,
`s3:DeleteObject` and `s3:ListBucket` on the bucket.

### Azure Blob Storage

Fill in:

- **Storage account name** and **Container**
- **Tenant ID**, **Client ID**, **Client secret** of an Entra ID (Azure AD)
  app registration

The app registration needs the *Storage Blob Data Contributor* role for
uploads/deletes and the *Storage Blob Data Delegator* role to mint
user-delegation SAS tokens used for signed download URLs.

> The current stable `microsoft/azure-storage-blob` SDK authenticates with a
> bearer token obtained via the client-credentials OAuth2 flow. Signed URLs are
> generated as user-delegation SAS tokens (1-hour expiry). The newer
> `azure/storage-blob` (`Azure\Storage\Blob`) namespace referenced in early
> designs is **not** published on Packagist, so this plugin uses the stable
> `MicrosoftAzure\Storage\Blob` SDK instead.

### Google Cloud Storage

Fill in **Project ID** and **Bucket**, then provide credentials in one of three
ways (in priority order):

1. `GOOGLE_APPLICATION_CREDENTIALS` environment variable (standard GCP
   convention);
2. **Service account JSON path** (absolute path to a service-account JSON
   file);
3. **Service account JSON (inline)** — pasted into the form; it is encrypted
   at rest and written to a temporary file only when needed.

Otherwise Application Default Credentials are used as a fallback.

### Storage tier

A single tier applies to every uploaded object:

| Tier | AWS        | Azure   | GCP       |
|------|------------|---------|-----------|
| Hot  | `STANDARD` | `Hot`   | `STANDARD` |
| Cold | `STANDARD_IA` | `Cool` | `NEARLINE` |
| Ice  | `GLACIER`  | `Archive` | `ARCHIVE` |

### Environment variables

Every setting can also be provided through environment variables, which take
precedence over empty/unset database values:

| Config key                      | Environment variable                              |
|---------------------------------|---------------------------------------------------|
| `active_provider`               | `GLPI_CLOUD4STORAGE_ACTIVE_PROVIDER`              |
| `aws_region`                    | `GLPI_CLOUD4STORAGE_AWS_REGION`                   |
| `aws_bucket`                    | `GLPI_CLOUD4STORAGE_AWS_BUCKET`                   |
| `aws_role_arn`                  | `GLPI_CLOUD4STORAGE_AWS_ROLE_ARN`                 |
| `azure_account_name`            | `GLPI_CLOUD4STORAGE_AZURE_ACCOUNT_NAME`           |
| `azure_container`               | `GLPI_CLOUD4STORAGE_AZURE_CONTAINER`              |
| `azure_tenant_id`               | `GLPI_CLOUD4STORAGE_AZURE_TENANT_ID`              |
| `azure_client_id`               | `GLPI_CLOUD4STORAGE_AZURE_CLIENT_ID`              |
| `azure_client_secret_encrypted` | `GLPI_CLOUD4STORAGE_AZURE_CLIENT_SECRET` *(plain)* |
| `gcp_project_id`                | `GLPI_CLOUD4STORAGE_GCP_PROJECT_ID`               |
| `gcp_bucket`                    | `GLPI_CLOUD4STORAGE_GCP_BUCKET`                   |
| `gcp_sa_json_path`              | `GOOGLE_APPLICATION_CREDENTIALS`                  |
| `gcp_sa_json_encrypted`         | `GLPI_CLOUD4STORAGE_GCP_SA_JSON` *(plain)*        |
| `storage_tier`                  | `GLPI_CLOUD4STORAGE_STORAGE_TIER`                 |
| `path_prefix`                   | `GLPI_CLOUD4STORAGE_PATH_PREFIX`                  |

Secrets stored in the database are encrypted at rest using GLPI's native
`GLPIKey` service (`GLPIKey::encrypt()/decrypt()`).

## How it works

- On `item_add` (post-creation) of a `Document`, the plugin reads the
  `filepath` column, uploads the physical file to the active provider, deletes
  the local copy and records the mapping in
  `glpi_plugin_cloud4storage_files`.
- On `pre_item_delete` of a `Document`, the cloud object is deleted before the
  database row is removed.
- Object keys follow the layout `{path_prefix}/{Y/m/d}/{sha1}/{filename}`.
- Signed URLs are cached in `glpi_plugin_cloud4storage_files` and regenerated
  when they expire within 5 minutes.
- A **Cloud Storage** tab is added to the Document form, showing the provider,
  tier, object key, checksum and a download button.

### Downloads

The "Cloud Storage" tab on the Document form provides a download link using a
fresh signed URL. Note that GLPI 11's default download route
(`front/document.send.php`) does **not** expose a plugin hook, so a standard
download link pointing at a document that has been moved to the cloud will
report "file not found". For full replacement of the download UX, point document
links at the signed URL exposed by the plugin's Document tab.

## Security

- Every AJAX endpoint (`ajax/test_connection.php`, `ajax/upload_chunk.php`)
  validates the GLPI session, the user's rights and the CSRF token.
- Credentials are never logged; only non-sensitive metadata goes through
  `Toolbox::logDebug()`.
- Secrets are encrypted at rest (`GLPIKey`).
- All database writes go through GLPI's prepared-statement layer
  (`$DB->insert()`, `$DB->update()`, `$DB->delete()`).

## Building from source

```sh
# PHP dependencies (bundles the SDKs into vendor/)
composer install --no-dev --optimize-autoloader

# Frontend build (requires Bun)
bun install
bun run build     # compiles assets/scss -> css/cloud4storage.css and assets/ts -> js/cloud4storage.min.js
bun run typecheck # optional: strict TypeScript type-checking

# Tests (requires a PHP with mbstring; stubs GLPI, no GLPI install needed)
./vendor/bin/phpunit --configuration tests/phpunit.xml

# Release archive
make dist
```

The compiled `css/cloud4storage.css` and `js/cloud4storage.min.js` are committed
so that the plugin is usable without running the frontend toolchain.

## Implementation notes / deviations

The following are deliberate, documented adaptations to match GLPI 11's actual
APIs:

- **Class naming**: GLPI's plugin autoloader (`isPluginItemType()`) parses
  `Plugin<ucfirst(key)><Name>`. For the key `cloud4storage` the resolvable
  class names are `PluginCloud4storageConfig` and
  `PluginCloud4storageDocumentTab` (single internal capitalisation), not the
  `PluginCloud4Storage*` spelling.
- **Autoloading**: GLPI 11 does not register a plugin's Composer autoloader
  automatically, so `setup.php` requires `vendor/autoload.php`. GLPI's legacy
  autoloader (`inc/*.class.php`) and a Composer classmap for `inc/` both map
  the namespaced `GlpiPlugin\Cloud4Storage\*` classes.
- **Encryption**: `Toolbox::sodiumEncrypt()/sodiumDecrypt()` do not exist in
  GLPI 11; `GLPIKey::encrypt()/decrypt()` is used instead.
- **CSRF**: `Session::checkCsrfToken()` is `Session::checkCSRF()` in GLPI 11.
- **Knowledge-base attachments**: there is no `KnowbaseItemAttachment`
  itemtype in GLPI 11 — KB attachments are standard `Document` records and are
  therefore handled by the `Document` hooks.

## License

GPL-2.0-or-later. See the headers of the individual files.
