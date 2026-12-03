# Architecture

## Module system (Newfold Module Loader)

The plugin uses the **Newfold Module Loader**. Composer-installed modules (e.g. `newfold-labs/wp-module-*`) register with a shared container and run in the Bluehost brand context.

### Container and bootstrap

- **`bootstrap.php`** runs after the main plugin file and vendor autoload:
  - Creates `NewfoldLabs\WP\ModuleLoader\Container` and registers the Bluehost plugin with it (id `bluehost`, brand, install date).
  - Sets **context** (e.g. `brand.name` = `bluehost`) via `NewfoldLabs\WP\Context`.
  - Registers the `editor_chat_brand` container payload (id, name, portal links, admin URL) via `Bluehost\Brand::register()`, with separate links for Bluehost US and Bluehost India (`mm_brand` = `Bluehost_India`). Modules such as wp-module-editor-chat read it; the plugin owns these values.
  - Registers filter-based overrides for things like cache types and marketplace brand (so platforms like Atomic can change behavior).
  - Passes the container into the loader with `setContainer()`.
- **Modules** are Composer dependencies. They register with the same container and receive the plugin instance and context.

### Key modules (examples)

- **wp-module-performance** – Performance/caching features. Registers the `performance` feature flag; toggle surfaces on the Admin page (`#/admin`) via `FeatureToggle`.
- **wp-module-coming-soon** – Coming soon page.
- **wp-module-ecommerce** – E-commerce integrations.
- **wp-module-marketplace** – Plugin/theme marketplace (subnav and UI).
- **wp-module-staging** – Staging environments. Registers the `staging` feature flag; toggle surfaces on the Admin page via `FeatureToggle`.
- **wp-module-onboarding** – Onboarding flows.
- **wp-module-10web** – 10Web/WVC integrations (admin restrictions, editor PostHog support). Registers `tenwebAdminRestrictions` and `tenwebEditorSupport` feature flags; toggles surface on the Admin page via `FeatureToggle`.

Module code lives in `vendor/newfold-labs/`; the plugin does not ship their source in this repo, only references them via Composer.

### Context and platform

- **Context** is used for brand and environment (e.g. `bluehost` vs `bluehost-cloud` on Atomic).
- Filters such as `newfold/container/cache_types` and `newfold/container/marketplace_brand` allow host/platform-specific overrides without changing core plugin code.

## PHP and React

- **PHP** handles: plugin bootstrap, admin menu, asset enqueue, REST API, upgrades, compatibility checks, and integration with WordPress and modules.
- **React** is a single-page admin app: one main entry (and optional portal entry points for modules). It is built with webpack and loaded only on the plugin’s admin page(s).
- **Bridge:** The plugin passes data into the app via `window.NewfoldRuntime` (and related globals). The app calls the REST API (e.g. `/bluehost/v1/settings`) and uses module-provided capabilities/features when present.

## Entry points

| Layer | Entry |
|-------|--------|
| Plugin | `bluehost-wordpress-plugin.php` → defines constants, runs the WordPress-version gate and compat checks, then requires `bootstrap.php`. |
| Bootstrap | `bootstrap.php` → autoload, container, context, updater, upgrades, then `inc/Admin.php` and other `inc/` files. |
| Admin UI | `inc/Admin.php` enqueues the script from `build/<version>/index.js` and mounts the app in the page. |
| React app | `src/app/index.js` (or equivalent) renders the router; routes live in `src/app/data/routes.js`. |

## WordPress version compatibility (dormant mode)

The plugin's `Requires at least` header and its real minimum WordPress version are deliberately **different numbers**:

- **`Requires at least` (plugin header, e.g. `5.9`)** — kept intentionally low so WordPress core will *install and self-update* the plugin on legacy sites (for example the frozen WordPress 5.9 Managed-WordPress fleet migrated off CentOS 7). The hiive release API derives the update-compatibility value from this header (there is no `readme.txt`), so lowering it lets core offer the update to those sites.
- **`BLUEHOST_PLUGIN_MIN_WP_VERSION` (runtime constant, e.g. `6.9`)** — the *real* minimum. The full plugin's dependency tree (bundled Jetpack packages, Newfold modules) calls WordPress APIs that do not exist on older cores, so it genuinely cannot run below this.

`inc/wp-version-compat.php` reconciles the two with an early gate in the main plugin file (before the `BURST_SAFETY_MODE` branch). On a site below the runtime minimum the plugin stays **resident but dormant**:

- it loads only the self-updater (`inc/updater.php`, via a small autoloader scoped to the `wp-forge` packages, so Composer's files-autoload never boots the modules) and a minimal stub admin page telling the user to update WordPress;
- it defines `BLUEHOST_PLUGIN_COMPAT_MODE` so host/migration tooling can distinguish "active but dormant" from a fully booted plugin;
- once WordPress reaches `BLUEHOST_PLUGIN_MIN_WP_VERSION`, the gate passes and the full plugin boots normally, with nothing required from the site owner.

**When raising the minimum WordPress version, change `BLUEHOST_PLUGIN_MIN_WP_VERSION`, not the `Requires at least` header** — raising the header back up would re-break install on the legacy fleet. See PRESS0-5328.

## Portals

Some module UIs mount into dedicated DOM nodes (portals), for example:

- `nfd-coming-soon-portal`
- `nfd-next-steps-portal`
- `nfd-performance-portal`
- `nfd-staging-portal`

The main app may redirect to separate admin pages (e.g. `admin.php?page=nfd-staging`) for staging or performance; see routes and [frontend.md](frontend.md).

## Version and build

- The plugin version is read from the main plugin file and `BLUEHOST_PLUGIN_VERSION`; the same value must exist in `package.json` for the build path.
- Built assets live under `build/<version>/` so each release has a clear asset set; see [development.md](development.md) and [release.md](release.md).
