# Source file guide

**Monstrous Media Group**

Start with the [README](../README.md) for download and installation instructions.

| File | Responsibility |
| --- | --- |
| [`addon.setup.php`](../mmg_eecms/addon.setup.php) | Add-on name, version, author, and EE CLI registration. |
| [`upd.mmg_eecms.php`](../mmg_eecms/upd.mmg_eecms.php) | Install and upgrade routines, connection storage, and endpoint registration. |
| [`mcp.mmg_eecms.php`](../mmg_eecms/mcp.mmg_eecms.php) | ExpressionEngine control-panel requests and permission checks. EE uses the `mcp.` prefix for this controller. |
| [`mod.mmg_eecms.php`](../mmg_eecms/mod.mmg_eecms.php) | HTTP endpoint for MCP clients. |
| [`Protocol.php`](../mmg_eecms/Protocol.php) | MCP tool descriptions, argument validation, and dispatch. |
| [`Connections.php`](../mmg_eecms/Connections.php) | Site-scoped connection tokens and their lifecycle. |
| [`Content.php`](../mmg_eecms/Content.php) and [`EditorialText.php`](../mmg_eecms/EditorialText.php) | CMS record access and editorial validation. |
| [`SiteFiles.php`](../mmg_eecms/SiteFiles.php) | Website filesystem operations. |
| [`Media.php`](../mmg_eecms/Media.php) | EE upload destinations and image handling. |
| [`ReleaseUpdater.php`](../mmg_eecms/ReleaseUpdater.php) | Signed GitHub update checks and installation. |
| [`release-public-key.pem`](../mmg_eecms/release-public-key.pem) | Public key bundled with the add-on to verify releases. |
| [`Commands/`](../mmg_eecms/Commands/) | EE CLI release-check command. |
| [`views/dashboard.php`](../mmg_eecms/views/dashboard.php) | Settings page shell and local asset links. |
| [`views/`](../mmg_eecms/views/) | Basic settings pages available with JavaScript disabled. |
| [`admin/src/main.jsx`](../admin/src/main.jsx) | Connections, Site Files, EE Media, and GitHub Updates screens. |
| [`admin/src/components.jsx`](../admin/src/components.jsx) | Shared Radix controls, form layout, tables, and dialogs. |
| [`mmg_eecms/assets/`](../mmg_eecms/assets/) | Generated settings bundle included in the installer. |
| [`scripts/build-release.py`](../scripts/build-release.py) | Packages source and produces the signed release assets. |
| [`tests/`](../tests/) | Regression checks for maintainers. |
