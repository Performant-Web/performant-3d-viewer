# Org pain suite

The shared end-to-end tests every Performant plugin runs. They encode the factory's trust rules (STANDARDS.md §1) and the most common failure patterns from wordpress.org reviews. The full list, with what each test does and when it fails, is in the factory's [QUALITY.md §3](https://github.com/Performant-Web/factory/blob/main/QUALITY.md).

| Spec | Checks |
| --- | --- |
| `lifecycle.spec.ts` | activate → every screen → main flow → deactivate → uninstall with a clean `debug.log` and nothing left behind (QUALITY §3.1) |
| `no-nags.spec.ts` | no notices from us outside our own screens (here: no notice marked `data-perf3d-notice` or naming us on the Dashboard, Posts, Pages, Media, Plugins, Users, Settings, Tools, WooCommerce Home and Settings, Products, or a product's edit screen outside our box, #46) |
| `menus.spec.ts` | only the menu entries SPEC §7 declares (here: none, so activating adds no admin menu link, admin-bar item or Dashboard widget, #46) |
| `no-outbound.spec.ts` | no outbound requests: through activate, a GLB upload, the product panel, the gallery and shortcode viewers and deactivate, no HTTP request from our PHP files (a must-use log, `tests/e2e/fixtures/outbound-log.php`) and no browser request to a host the same pages don't request with the plugin inactive (#42). No consent: there is no telemetry (factory#339) |
| `consent.spec.ts` | nothing sent before opt-in or after opt-out |
| `security.spec.ts` | every way to change our data refuses anonymous users, subscribers and missing nonces, with no state change (here: every REST route under a `performant-3d` namespace and every `wp_ajax_*`, `wp_ajax_nopriv_*` and `admin_post_*` action of ours, found at run time and printed; the product save as anonymous, subscriber, contributor and author, and as a shop manager without WooCommerce's nonce; `.glb`, `.gltf` and `.stl` uploads as an author through `async-upload.php` and `/wp/v2/media`. A state hash from `tests/e2e/fixtures/security-state.php` must not change, and no refusal shows a model URL. Controls: a shop manager saves a model and uploads each format, #47) |
| `textdomain.spec.ts` | no early text-domain loading notices; strings translatable (here: with the site in German and a test-only `.mo` translating "View in 3D", the product edit screen with our box, the media upload screen, a product page with a model slide before and after "View in 3D", and a shortcode page log no notice of ours, the product page shows "In 3D ansehen", and `assets/js/*.js` holds no English literal of its own; a self-check translates one of our strings before `init` and expects the notice, #48) |
| `autoload.spec.ts` | autoloaded options grow by at most 2 KB (here: before activation and after activating, a GLB upload, the model and a poster in the "3D models" box and "View in 3D" on the product page, options named `perf3d_…` or their transients grow by at most 2,048 bytes and none is autoloaded, since our data lives in product meta (SPEC §7). A test-only `tests/e2e/fixtures/autoload.php` prints the options; the run prints ours with sizes and autoload flags. A self-check adds a 3,000-byte `perf3d_e2e_big` option and expects both failures, #49) |
| `frontend-zero.spec.ts` | no added front-end queries or time beyond SPEC §8 (here: home, shop, a product, a post and a page without a model; +0 median queries and no file of ours, #36) |
| `a11y.spec.ts` | axe-core: no serious or critical violations on our screens |
| `upgrade.spec.ts` | upgrading from every released version keeps data and settings |

The specs land here as the screens and flows they test are built (ROADMAP *Now*). This folder is copied from the pilot into the shared template in factory PLAN Phase 6; until then, edit it here.

Run it with the rest of the e2e suite: `npx playwright test` (or only this folder: `npx playwright test tests/e2e/org`).
