# MMG ExpressionEngine MCP

Copyright (c) 2026 **Monstrous Media Group**. Released under the [MIT License](LICENSE). The settings interface includes [third-party notices](THIRD-PARTY-NOTICES.txt).

This third-party ExpressionEngine add-on exposes a private Streamable HTTP MCP endpoint and a connection manager in the control panel. Tested against ExpressionEngine 6.4.17.

Version 0.3.0 adds Site Files and signed GitHub updates. Existing content edit tokens do not grant access to template source or edits. Use a dedicated template token from the control panel for those workflows.

Version 0.5.0 adds a member-bound Super Admin connection and tools to read and update supported site preferences. Upgrade it through ExpressionEngine’s **Add-Ons → Updates** screen to apply the database migration. Version 0.4.1 introduced signed updates from the public GitHub repository without a token.

## Which file do I download?

For a manual install or upgrade, use the `mmg-expressionengine-mcp-<version>.zip` asset from the [latest GitHub release](https://github.com/monstrousmg/eecms-mcp/releases/latest). It contains the `mmg_eecms/` add-on directory and the README, license, and third-party notices.

| Release file | Purpose |
| --- | --- |
| `mmg-expressionengine-mcp-<version>.zip` | Manual installer. |
| `mmg-eecms-release.zip` | Add-on archive used by the built-in updater. |
| `mmg-eecms-manifest.json` | Release version, checksum, and compatibility information for the updater. |
| `mmg-eecms-manifest.sig` | Signature used to verify the update. |
| GitHub **Source code** ZIP and tarball | Complete repository snapshots for developers. |

## Where things live

| Path | Purpose |
| --- | --- |
| [`mmg_eecms/`](mmg_eecms/) | The ExpressionEngine add-on. |
| [`mmg_eecms/views/`](mmg_eecms/views/) | Server-rendered settings shell and basic settings pages. |
| [`admin/`](https://github.com/monstrousmg/eecms-mcp/tree/main/admin) | Source and locked dependencies for the interactive settings screens. |
| [`mmg_eecms/assets/`](mmg_eecms/assets/) | Compiled CSS and JavaScript served by the add-on. |
| [`scripts/build-release.py`](https://github.com/monstrousmg/eecms-mcp/blob/main/scripts/build-release.py) | Builds the installer and signs the update assets. |
| [`tests/`](https://github.com/monstrousmg/eecms-mcp/tree/main/tests) | Regression checks for the add-on. |

See the [file-by-file source guide](https://github.com/monstrousmg/eecms-mcp/blob/main/docs/source-map.md) for the controller, endpoint, filesystem, and updater files.

## Install or upgrade

1. Copy the `mmg_eecms` directory into the site's configured third-party add-ons directory, normally `system/user/addons/`. Preserve the directory name. ExpressionEngine reserves the `_mcp` suffix for control-panel action handlers.
2. On a new site, open **Add-Ons** and install **MMG MCP**. On an existing installation, replace the add-on files from the package and apply the version under **Add-Ons → Updates**. Open **MMG MCP → Settings** as a super admin. The settings page shows the HTTPS MCP URL assigned by ExpressionEngine.
3. Create a short-lived **Read content** connection and verify that a client can initialize, list tools, and read an entry. Create separate connections for chats that need content editing or credential management.
4. Store each returned token in the client's credential store. Send it in `Authorization: Bearer <token>`. If valid tokens return 401, verify that the host forwards Authorization to PHP and that the connection belongs to the site being called.

Example client configuration using a bearer token from the environment:

```toml
[mcp_servers.expressionengine]
url = "https://www.example.com/index.php?ACT=REPLACE_WITH_ACTION_ID"
bearer_token_env_var = "EXPRESSIONENGINE_MCP_TOKEN"
```

Use the URL shown by the installed add-on. The endpoint expects HTTPS and uses JSON responses. It supports MCP versions 2025-03-26, 2025-06-18, and 2025-11-25.

## Connections

| Scope | Tool access |
| --- | --- |
| `read` | `ee_list`, `ee_get` |
| `edit` | Read tools and `ee_update` for entries, channels, fields, and categories |
| `manage_connections` | `ee_list_connections`, `ee_create_connection`, `ee_rotate_connection`, `ee_revoke_connection` |
| `edit_templates` | Read tools with template, snippet, and global variable source, plus `ee_update` for templates |
| `files_read` | `ee_file_destinations`, `ee_file_list`, `ee_file_read` |
| `files_upload` | `ee_file_destinations`, `ee_file_upload` |
| `site_files_read` | `ee_site_file_roots`, `ee_site_file_list`, `ee_site_file_read` |
| `site_files_edit` | Site file read tools and `ee_site_file_write` for CSS, Markdown, and plain text |
| `super_admin` | All supported MCP tools in a single connection, plus `ee_get_site_settings` and `ee_update_site_setting` |

A Super Admin creates their own connection in **MMG MCP → Connections** while signed in to ExpressionEngine. The token is tied to their member account and authenticates only while that member remains an active Super Admin. Only its owner can rotate it in the control panel. Any Super Admin can revoke it there. MCP connection management can issue and manage delegated content and connection-management credentials.

The settings tools cover default timezone, date and time formatting, update-check preference, emoticons, category parent assignment, cache clearing on new posts, and comments. Settings writes compare against the current value and use ExpressionEngine’s site preference storage. The control panel remains the place to manage members and roles, install or uninstall add-ons, and change settings outside the MCP tool list.

Each connection has a label, site, scope, and expiry of 1 to 365 days. Token creation and rotation return the secret once. EE stores a SHA-256 hash of each randomly generated token. Connection lists omit token secrets and hashes. Rotation replaces the secret immediately and preserves the connection ID and scope. A token can be revoked independently of all other tokens. Use control-panel settings to recover access if a replacement token is lost. The management scope can issue read, content edit, and connection management credentials. File and template connections can only be issued, rotated, or revoked by a super admin in the control panel. Treat MCP responses from token creation and rotation as credentials.

Control-panel connection settings require a super admin. Token authentication is separate from EE member and browser sessions. Uninstalling MMG MCP removes its registered action and deletes the connection table for that EE installation.

## Site Files

Open **Add-Ons → MMG MCP → Site Files**. The filesystem explorer starts at the public web root or the ExpressionEngine installation directory. Browse folders, open source files, download supported files, create folders and text files, upload text files, and copy, move, or rename editable text files. Saving compares the original SHA-256 revision and replaces the file atomically. New files and copies cannot overwrite an existing path.

Additional hosting folders can be registered by the server administrator in EE configuration:

```php
$config['mmg_mcp_site_file_roots'] = [
    'hosting-work' => '/absolute/path/to/a/dedicated/hosting/folder',
];
```

Only register dedicated web project folders. Hidden files, credential names, database dumps, add-on internals, symlinks, and hard links are restricted. PHP source can be opened by super admins. An administrator can opt into editing PHP in the browser by setting `$config['mmg_mcp_allow_php_file_edits'] = 'y';`. PHP edits have the same effect as PHP edits through the hosting panel. MCP tokens cannot read or edit executable source. Site Files has no shell, permission changes, permanent delete, trash, or archive extraction.

## EE Media

Open **Add-Ons → MMG MCP → EE Media** as a super admin. Select an EE upload destination, browse existing records, upload a new image, or open a record in EE's file editor. The MCP scopes allow automated image uploads and retrieval to be granted separately. The file manager uses site-local upload destinations physically under `images/uploads` or the legacy `images/uploads_users` in the current site's webroot. It does not expose server directory trees, system files, configuration, or PHP.

The image tools require PHP GD with JPEG, PNG, or WebP support for the selected format. They validate format and dimensions, decode and re-encode images, and limit both original and normalized sizes to 4 MiB. Normalization strips image metadata and may change compression and appearance. Uploads respect the destination's configured size and dimension limits, register the new image with EE, and assign a unique name. Existing files are never overwritten. Kept file IDs can be used with EE's native editor. MCP image replacement, rename, move, and deletion are outside this release.

## GitHub updates

Open **Add-Ons → MMG MCP → GitHub Updates** to check releases, manually install a verified update, or turn on automatic installation. Checks run at most once a day on visits to that screen or when the optional EE CLI scheduled command runs:

```sh
php /path/to/system/ee/eecli.php mmg:eecms-release-update
```

Automatic installation defaults to off. Version 0.4.1 and later can download public GitHub releases without a token. Upgrade older installations manually once to switch to token-free updates. Deployments that use a repository read token can still set `MMG_EECMS_GITHUB_TOKEN` in the server environment or `mmg_eecms_github_token` in private EE configuration. PHP cURL, OpenSSL, and Zip are required. The updater verifies the signature and package digest against the bundled release key, rejects unrecognized archive entries, and keeps the previous add-on directory. Releases that require database or action migrations must use a supervised EE upgrade.

Maintainers build the signed update assets with `python3 scripts/build-release.py /path/to/output --key /private/path/to/release-key.pem --schema-compatible`. Keep the signing key outside the repository and hosting account. Use `--schema-compatible` only for releases that require no EE schema or action changes. Include the signed manifest, signature, and updater ZIP on the versioned GitHub release. The separately generated manual installation ZIP includes this README.

After changing a settings screen, run `npm ci && npm run build` from `admin/` and commit the generated files in `mmg_eecms/assets/` before packaging the release. The installer includes the generated assets so the hosting server needs PHP only.

## Security boundaries

- HTTPS bearer authentication is required for MCP. Cross-origin browser requests are blocked. The control-panel forms use native EE authentication and CSRF validation.
- File tools use site-owned EE IDs, never accept client-supplied server paths, and reject symlinks and hard links on reads. Uploads accept a single allowlisted raster extension and never accept an archive, script, or SVG.
- CMS text and image content are untrusted data. The server describes that boundary during MCP initialization. Separate credentials limit available actions if an MCP client follows instructions embedded in retrieved content. Keep credential managers out of chats that ingest external content.
- Editorial writes reject template delimiters and active HTML. Rich text supports a restricted set of formatting elements and link types. Template authors require a separate grant because they control rendered markup.
- No integration can guarantee protection against every exploit. Keep EE, PHP, and GD patched, and verify the server configuration for each installation.

## Coverage

- Read the defined metadata for entries, channels, channel fields and groups, categories and groups, templates and groups, snippets, global variables, files, and upload destinations. List installed modules, extensions, and field types. Site-owned records are filtered by the current EE site ID.
- Read and edit entry titles, assigned statuses, and supported text, textarea, and rich-text fields. Complex fields can appear in the entry field inventory.
- Edit channel descriptions, field labels and instructions, category names and descriptions, and template markup and notes. Template source edits support markup with PHP disabled. Entry edits use EE's save hooks for caching and revisions. Template edits use EE's configured revision history.
- Use `ee_get` to obtain current values. Send them in `ee_update.expected` with the corresponding `changes`. The connector checks for stale values and serializes connector edits to the same record. ExpressionEngine control-panel edits are outside that advisory lock.
- Full control-panel parity remains open. Create and delete workflows, field-type and channel schema changes, category management, advanced file operations, template routes and permissions, add-on installation and configuration, member and role management, and system settings need additional tools and validation.

## Verification

The local EE 6.4.17 fixture exercised the installer, super-admin settings, token lifecycle, scoped discovery, content edits, and stale edit rejection. Version 0.2.0 also exercised CP uploads and CSRF rejection, file IDs and scopes, image upload/list/read, path and link rejection, file-type checks, overwrite protection, and template privilege separation. The official MCP SDK connected and called a tool. Run `php tests/editorial.php` from the source tree for the editorial text regression cases.
