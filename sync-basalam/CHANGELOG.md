# Changelog

## Unreleased

## 1.10.65

- Send the decimal net weight of a product to Basalam. Cutting it to whole grams (6.78 g became 6 g) made Basalam reject gold products with "net weight must not be less than the gold weight" (422).
- WooSalam can no longer be activated while Hamsalam is active; the store administrator is asked to deactivate Hamsalam first. WooSalam that is already active keeps running, so moving to Hamsalam is unaffected.

## 1.10.64

- Reactivating WooSalam after a completed move resumes synchronization: queued jobs run again and the Basalam order webhook is restored. Hamsalam, if active, stays active and is not modified.

## 1.10.63

- Explain what moving to Hamsalam adds, what transfers automatically, and show the introduction video from hamsalam.ir.
- Show the automatic migration invitation at most once every three days per WordPress account. The invitation can be dismissed permanently without removing the migration page.

## 1.10.62

- Make migration starts and dashboard invitations available immediately to every eligible WooSalam store.
- Migration starts with an explicit action by a store administrator and requires the Basalam booth owner's consent. Hamsalam 0.3.8 or newer is required.

## 1.10.61

- Store administrators can start a move from the WooSalam menu and approve it on Basalam's consent page. Hamsalam takes over products, the Basalam and WooCommerce connections and, when orders were synced, the writing of Basalam orders into WooCommerce. WooSalam is deactivated at the end.
- New moves require Hamsalam 0.3.8 or later. WooSalam installs or updates Hamsalam from its signed release as needed.
- New migrations and dashboard invitations open in stable vendor waves of 5%, 25%, and 100%. The WooSalam migration menu stays visible and shows each waiting vendor its start date. Setups and migrations already underway can continue. The `sync_basalam_migration_invitation_cap` filter can reduce dashboard invitations.
- Salam Pay, SalamGate and WooSalam Pro no longer block the move, and nothing about them is shown. At the end of the move, WooSalam Pro and any other active plugin that requires WooSalam are deactivated before WooSalam, so none is left running without it.
- Show the move's steps as a checklist on the start form: checking the store, installing or updating Hamsalam, activating it, preparing its connection and opening Basalam's consent page. Only the steps that apply are listed; each turns done with a check, and a failed step shows its error under it. Animation is off when the system asks for reduced motion.
- While the move's checklist runs, the "Start moving to Hamsalam" button is not shown; it comes back when a step fails so the seller can try again, and when the page is restored from the browser history.
- The "Move to Hamsalam" page shows only its own messages: admin notices of WordPress (update nags included), WooCommerce and other plugins are not shown there. Other admin pages are unchanged.

## 1.10.60 - 2026-12-19

- Read Salam Pay session expiry in Tehran time, and verify that an expired link is unpaid before issuing a new one.
- Reserve supported refund references, skip references already in use, and check the provider's refund history before refunding a Basalam cancellation. Automatic refunds remain opt-in.
- Apply the configurable Salam Pay order minimum at checkout and accept Persian and Arabic digits in the setting.

## 1.10.59 - 2026-12-11

### Fixed

- Send every single-frame GIF of a product to Basalam; the two-image limit now applies only to animated GIFs.
- Add the images of published variations to the product gallery on Basalam, after the gallery images and up to Basalam's 20-photo limit.

## 1.10.58 - 2026-12-11

### Fixed

- Saving a WooCommerce product whose Basalam ID was lost no longer creates a second Basalam product. The product is reconnected to the single unmapped Basalam listing with the same name (ignoring emoji, symbols and dimensions); a product that still carries its former Basalam status is left for the seller to reconnect.
- Basalam order checks skip an invoice whose status cannot be confirmed instead of replaying the whole page.
- Contain the order list on first paint without `:has()`, restoring the wait-vendor and rejected status labels and rendering the order check control once.

### Added

- Reconcile open Basalam orders (waiting, preparation, shipping) against their invoices every three hours, so completed orders move to completed without the webhook or the order check button.

## 1.10.57 - 2026-12-08

### Fixed

- Make the late-order stock preference editable and use the invoice mapping to recognize older orders in the order editor.

## 1.10.56 - 2026-12-08

### Fixed

- Reconcile active WooSalam order statuses against Basalam invoices during order checks. Older orders can be checked from the order editor.
- Contain order table overflow from the first render on HPOS and legacy order lists.

### Added

- Let stores review stock before auto-reduction for orders first imported after shipment or completion.
- Repair unmatched order items without changing existing amounts or stock, and retain confirmed historical IDs for simple products.

## 1.10.55 - 2026-12-06

### Fixed

- Keep wide WooCommerce order tables horizontally scrollable without widening the WordPress admin page on narrow desktop viewports.

## 1.10.54 - 2026-12-06

### Fixed

- Preserve the WooCommerce order status when Basalam confirms an order and WooCommerce statuses are selected.

## 1.10.53 - 2026-11-30

### Fixed

- Convert the first frame of up to two GIF images per product to JPEG when syncing to Basalam.
- Convert BMP images to JPEG and limit remote image downloads on hosts without cURL.

## 1.10.52 - 2026-11-25

- Store WooCommerce order IDs as unsigned 64-bit integers in Basalam invoice mappings.

## 1.10.51 - 2026-11-22

### Changed

- Run manual single-product creation and updates in the background queue, preserving selected categories and retrying temporary API failures.
- Start monitoring purchase checks while the seller reviews the plan to reduce the wait before the payment page.

### Fixed

- Refresh the product page when an archive or restore action finds that the product status has already changed.
- Show specific monitoring subscription purchase errors for invalid site addresses, unregistered stores and unavailable billing.

## 1.10.50 - 2026-11-21

### Fixed

- Recover the Basalam invoice mapping when a third-party WooCommerce callback implicitly commits the order transaction, preventing retries from creating duplicate orders or reducing stock again.

<details>

<summary>1.10.49 - 2026-11-17</summary>

### Added

- Add the WooSalam monitoring dashboard, parent product coverage, subscription checkout and payment recovery.
- Combine Salam Pay and SalamGate promotions in one automatic slider, with previous/next icons, on plugin pages and the WordPress dashboard.

### Fixed

- Keep monitoring and existing product endpoints registered together.
- Strip nested development files from the shared API/WordPress release payload and gate publication with package, ZIP and autoloader regression checks. Keep development manifests out of the installable plugin.
- Defer WooCommersa order notifications until the import transaction commits, preventing implicit database commits from leaving stock-reducing orders without invoice mappings (ticket 9634).
- Preserve tracking inputs and HPOS state when Basalam rejects or does not confirm a shipment; validate invoice mappings before sending and normalize Persian/Arabic digits.

</details>

<details>

<summary>1.10.48 - 2026-11-16</summary>

### Fixed

- Restore the dashboard product update and automatic connection dialogs by relying on the modal's own initial hidden state instead of the shared `basalam-hidden` utility, whose `!important` rule prevented JavaScript from opening them.

</details>

<details>

<summary>1.10.47 - 2026-11-15</summary>

### Added

- Add a vendor-scoped report for active Basalam products without WooCommerce mappings, with connect, ignore, single archive and bulk archive actions, durable progress and stop/resume.
- Schedule daily scans through the WooSalam JobManager runner without a dedicated WP-Cron event; preserve existing due times and prevent repeat scans until the report is resolved.

### Changed

- Reserve two of every ten non-order job starts for scans and bulk archives, alternate when both are ready, and immediately lend idle capacity. Orders retain first priority and rotation persists across workers.
- Expose cancelled/failed-order exclusions in site order-statistics responses.
- Include upstream SalamGate discovery, public calculator/post-office tools and activation/account-balance refinements.

### Fixed

- Clear remote variants and stock for unavailable unpriced variable products across full, quick, custom, fresh retry, restricted-vendor and batch updates. Remove stale local variation mappings only after confirmed deletion.
- Preserve explicit empty variants when custom price/stock updates replace a simple product's remote variations.
- Preserve null redirects from invoice and address-label bulk actions so FaktorYar printing does not trigger a SalamGate type error.

</details>

<details>

<summary>1.10.46 - 2026-11-14</summary>

### Fixed

- Preserve explicit empty variants when a simple WooCommerce product replaces existing Basalam variations, including inactive-vendor restrictions, price/stock fallbacks and batch retries.
- Preserve existing Basalam variations when a variable WooCommerce product has no eligible priced variations, both in and out of stock.

</details>

<details>

<summary>1.10.45 - 2026-11-11</summary>

### Fixed

- Restrict Basalam item details to the WooCommerce order editor and its item AJAX refreshes, preventing extra name and link rows in invoice and postal-label output. Preserve legacy metadata and normal product attributes.

</details>

<details>

<summary>1.10.45-rc.1 - 2026-11-09 (monitoring release candidate)</summary>

### Added

- Browse and manage selected parent products; all connected variations of a parent share one capacity unit. Show selected, available and uncovered capacity independently of catalog size.
- Apply the current WooCommerce price and stock to one product from monitoring history, with authorization and verified repair results.

### Changed

- Simplify subscription purchase to direct Basalam App 13 checkout and authenticated status recovery. Offer 2,000 / 3,500 / 6,000 parent products for 1,000,000 / 2,000,000 / 3,500,000 toman per 30-day period.
- Prevent a new purchase during an unexpired subscription, including when its capacity is full; show activation feedback only after server confirmation.
- Consolidate overview totals, history actions, subscription presentation and product selection into the monitoring dashboard.

### Fixed

- Recover interrupted checkout intents without duplicate invoices and allow an unpaid plan choice to be replaced safely.
- Recognize both Gateway schema errors (HTTP 400) and checkout validation errors (HTTP 422) without exposing upstream text or automatically retrying the purchase.

This candidate includes master 1.10.44 and requires the matching Gateway changes. It has not been tagged or published. Live payment acceptance and target deployment verification remain separate release gates.

</details>

<details>

<summary>1.10.44 - 2026-11-09</summary>

### Fixed

- Persist an independent Salam Pay session reference within the provider's signed int32 range before the first request instead of using the local WooCommerce order number.
- Preserve ready, unknown and legacy payment references, and isolate new HTTP 409 conflicts from automatic retry and inquiry.
- Omit the optional mobile field when empty so session creation does not fail validation.

</details>

<details>

<summary>1.10.43 - 2026-11-08</summary>

### Fixed

- Recover Basalam invoices whose saved connection points to a missing WooCommerce order, while preserving trashed orders and unrelated records.
- Defer LiteSpeed/Rank Math sitemap invalidation until the order transaction finishes, verify persisted orders and mappings, and report transaction failures for retry.
- Serialize imports of the same invoice and skip completed imports without creating duplicate orders or reducing stock twice, with CPT and HPOS support.
- Retry partially failed order queue pages before advancing their cursor and use the validated importer for manual synchronization.
- Keep Salam Pay merchant registration and connection guidance visible in payment settings.

### Changed

- Include the latest SalamGate workflow, account access and storage refinements while preserving the product settings, variation names and category detection fixes from earlier releases.

</details>

<details>

<summary>1.10.42 - 2026-11-04</summary>

### Changed

- Use the v4 embedding endpoint for automatic product category detection, preserving ranked category paths and titles.
- Include current master fixes for OAuth credential storage without a vendor and shared SalamGate consent scopes.

### Fixed

- Encode product titles once at the category API boundary so Persian text, ampersands, plus signs and percent characters reach the classifier unchanged.

</details>

<details>

<summary>1.10.41 - 2026-10-31</summary>

### Fixed

- Preserve hyphens in variation option display names sent to Basalam, including grouped SIM numbers and model names, for both custom and global attributes. Keep existing variation ID matching compatible with previously spaced values.

</details>

<details>

<summary>1.10.40 - 2026-10-26</summary>

### Added

- Show a SalamPay activation notice with a merchant registration link across WordPress admin pages, ahead of other notices where supported by the screen.
- Add authenticated order counts and exact rial order totals for today, the last seven days, the last thirty days and all time, supporting both legacy and HPOS order storage.
- Add vendor-scoped product links with signed cursor pagination for large catalogs.

### Changed

- Hide the SalamPay notice for ten days per administrator only after choosing the dismiss button, then show it again. Opening the activation link or configuring the gateway does not dismiss the notice.
- Show the missing Basalam authorization notice across admin pages except WooSalam menu pages, including submenus registered by add-ons.
- Simplify the SalamGate introduction and keep tools behind the verified account state, with retry feedback when account checks fail.

### Fixed

- Keep both notices available in classic and React WooCommerce payment settings, with a separate dismissal form and a return to the current page after dismissal.
- Display saved product synchronization status for the currently configured vendor without probing Basalam when rendering the product list.
- Enforce local SalamGate account access before remote actions and activation exceptions; stop follow-up requests after account denial and pause status synchronization after authorization failures.
- Reject site API tokens unless the validator explicitly returns boolean success, including HTTP 200 rejection responses, and aggregate legacy order metadata without repeated per-order lookups.

</details>

<details>

<summary>1.10.39 - 2026-10-25</summary>

### Added

- Save product, advanced and debug settings through AJAX with a success toast and an actionable product-update dialog when persisted product settings change. Start the existing full-update queue from the dialog or dismiss it while keeping the saved settings.

### Changed

- Show the attribute-name mapping save button beside its inputs only after both names are filled, with clear saving feedback.
- Show concise product creation/update cancellation messages through the shared success toast.

### Fixed

- Keep shared settings and advanced-form change tracking synchronized after AJAX saves, while preserving unchecked checkbox values and normalized settings.
- Improve SalamGate permission recovery guidance, back off denied account checks, confirm deactivation and correct the settings help video link.

</details>

<details>

<summary>1.10.38 - 2026-10-24</summary>

### Fixed

- Continue existing-product updates with fresh price and stock when optional preparation or full-field updates fail; report partial success explicitly and preserve failures of required fields.
- Send stock zero for unavailable variable products without eligible priced variations, preserving existing variation mappings.
- Retain one follow-up for edits made while a product is syncing, coalesce pending edits, and keep full updates separate from price/stock-only retries.
- Retry queue jobs by conditionally updating their existing row, avoiding lost work on database write failures and non-transactional tables.
- Check every variation and batch result, including partial failures, incomplete HTTP 202 responses and failed SKU retries.
- Persist temporary batch-item failures as independent price/stock jobs using fresh WooCommerce data; retain page continuation and wait for pending or processing children.
- Resume queue attempts after circuit-breaker cooldown, recover expired half-open probes and allow restricted fallbacks after client validation errors.
- Verify product connections from the product list, including rows replaced by quick edit, while distinguishing unchecked connections from failed checks.
- Clarify full versus single-product queues, show actual cancellation counts and waiting reasons, and avoid duplicate form action parameters.
- Count all successful HTTP 2xx responses in request statistics.

</details>

<details>

<summary>1.10.37 - 2026-10-22</summary>

### Fixed

- Cancel current product creation/update jobs without changing automatic synchronization settings or periodic scheduling. Keep cancelled parents and retries from recreating their work while allowing new independent automatic, scheduled and manual operations.

</details>

<details>

<summary>Earlier released fixes included in 1.10.36</summary>

### Fixed

- Recover queues directly in WordPress cron and through connected, authenticated admin batches when the host drops loopback workers. Share locks, rate limits, retries and cancellation with the normal runner; allow a bounded one-second nonblocking dispatch connection and store private transport/start diagnostics.
- Preserve retryable media-upload failures through product photo preparation so temporary network errors retain the product job for bounded retries.

- Send a short Latin filename with a content-matching image extension in both the media upload request and multipart form; preserve the original WordPress media files and URLs.

- Clamp configured and WooCommerce inventory values to Basalam's supported 0..10000 range, including legacy installations with an oversized fallback stock.

- Refresh product queue counts and the last returned task time while the create/update dialog is visible; show update priority for waiting creations and preserve the last values on refresh failures.

- Check the current vendor before executing queued product updates; skip foreign or absent connections, reconcile rejected mappings and keep foreign IDs out of quick-update batches without failed update tasks.

- Isolate runner, job-type and product queue advisory locks by database and queue table, preventing unrelated WordPress installations from blocking each other on shared MySQL servers.

- Verify the remote product's vendor before showing it as connected, accepting a manual connection, or sending product/status/batch updates. Treat a confirmed foreign mapping as an ordinary unconnected product with create/connect actions, retaining the rejected ID in private history.
- Distinguish ownership mismatches from temporary API failures; preserve mappings on 403/timeouts and continue quick-update pagination past a page containing only invalid connections.
- Prevent cancelled product creation/update workers and retries from recreating queue jobs, including when another run has already started.
- Cancel each product operation atomically, preserve unrelated worker locks and report stop failures.
- Keep an old empty quick-update batch from deleting a newly started update.
- Accept scalar legacy queue cursors safely, including the quick-update cursor, so a task is inserted and dispatched instead of failing during payload admission.
- Make product-operation roots exclusive under the queue lock so repeated full/quick/create requests and scheduled runs cannot build parallel 100-item chains.

</details>

<details>

<summary>1.10.33 - 2026-10-20</summary>

### Added

- Install scoped LiteSpeed background-worker protection automatically, preserving existing `.htaccess` configuration and a private backup.
- Route mapped requests directly to their fallback for a fixed 48 hours after ten OpenAPI cURL 6/7 failures in a rolling ten-minute window, with shared persistent state across PHP workers.
- Add grouped postal label and barcode printing in SalamGate.
- Add regression and integration coverage for queue continuation, webserver protection and all 14 mapped fallback HTTP operations, with live provider verification and host-based threshold/expiry checks.
- Add unit coverage and local Postman simulations through real WordPress HTTP, including WooCommerce/MariaDB persistence, AJAX, queued jobs, connection failures and bounded retries.
- Isolate shared WordPress metadata and database test fixtures so the full PHPUnit suite passes with normal and randomized execution order.

### Changed

- Remove independent SalamGate PHP, WordPress, WooCommerce and architecture gates, use base-compatible list validation and remove the unneeded WooCommerce 10 minimum from plugin metadata.
- Keep worker-health diagnostics without displaying admin alerts, and retain SalamGate synchronization statistics without emitting routine INFO logs.
- Remove repeated queue-status polling from the product-update dialog and the redundant Salam Pay settings link from the plugin list. Salam Pay remains configurable through WooCommerce payment settings.

### Fixed

- Retry OpenAPI DNS/connection failures once through the corresponding documented Core API route, using normal DNS and preserving TLS verification without replaying ambiguous writes.
- Recover batch-product update connection failures through the corresponding Core route and webhook list/create/update/delete connection failures through the Webhook service.
- Recover OpenAPI order-list connection failures through Order Processing v3 in both the order importer and SalamGate, preserving date filters, opaque cursors and authentication.
- Reconcile missing webhooks on activation for connected stores, preserve other stores' subscriptions and log setup results without blocking activation on remote errors.
- Retry product updates rejected with HTTP 400 or 422 once using only price and stock, including single products, variations, batch updates and SKU-only follow-up requests.
- Rebuild missing custom-mode price and stock from WooCommerce without changing the saved update mode or restoring rejected SKU, description and other product fields.
- Persist variation identifiers from the latest successful fallback response and propagate failed variation or batch updates instead of reporting success.
- Continue queued work after each background batch and schedule recovery for delayed or interrupted processing while preserving dispatch and database locks.
- Treat LSAPI without server evidence as unknown; use conditional module markers to distinguish Apache/LSAPI from LiteSpeed instead of assuming the PHP SAPI identifies the web server.
- Keep WordPress admin notices outside SalamGate styles and load dashboard reports independently from account state. Return structured report errors, clarify account/network errors and allow 45 seconds for account-state requests.

</details>

<details>

<summary>1.10.32 - 2026-10-19</summary>

### Added

- Bundle Salam Pay as a WooSalam payment module with classic and Blocks checkout, HPOS, existing settings/order/callback compatibility, configurable storefront promotions and direct access through WooCommerce payment settings.
- Verify order reference, payment amount, currency and session before completing payment; serialize financial operations and reconcile interrupted requests without repeating ambiguous POSTs.
- Track partial/full asynchronous refunds and create WooCommerce refund records, item restocks and final status only after confirmed settlement. Recover existing standalone refund intents and preserve their existing WooCommerce records.
- Keep payment callbacks available during forced synchronization updates; resume interrupted inquiry jobs and expose manual reconciliation and refund status in order admin.
- Add the current upstream API contract subset, a local Postman simulation and WordPress integration checks.

### Changed

- Remove the extra Salam Pay submenu from WooSalam; configure the gateway directly in WooCommerce payment settings. Existing settings bookmarks redirect to the same page.

### Fixed

- Fix SalamGate shipping being disabled on PHP 8.2 by correcting the module's minimum PHP requirement from 8.3 to 8.2.

</details>

<details>

<summary>1.10.30 - 2026-10-18</summary>

### Added

- Add the complete SalamGate shipping workflow to ordinary WooSalam, including onboarding, single/native/mixed bulk shipments, reviewed payment, cancellation, eligible labels and official postal tracking (PTT-51178)
- Keep legacy Pro as the sole shipping owner when active, preserving existing parcel mappings and financial guards without duplicate callbacks
- Scope shipping compatibility checks and assets to the shipping module without changing ordinary OAuth client credentials or the base plugin's other features

### Fixed

- Keep Basalam product names and links in private order item meta and display them separately in the order admin, so formatted item details used by SMS plugins do not repeat product names
- Exclude the legacy visible Basalam item fields from formatted details on existing orders while preserving their admin display
- Avoid false interrupted-worker/LiteSpeed warnings when Apache exposes the LSAPI SAPI.
- Match the documented LiteSpeed `noabort` rule to the Woosalam async queue action and clear stale protection alerts after explicit queue cancellation.
- Clear the interrupted-worker notice when an administrator explicitly cancels a synchronization queue.

</details>

<details>

<summary>1.10.29 - 2026-10-10</summary>

### Fixed
- Run the jobs dispatcher without calling `fastcgi_finish_request()` during shutdown
- Resume queued jobs when an old dispatch or idle-probe lock has lost its expiry, and store new lock deadlines in their values
- Load shared admin styles and fonts on the Pro Digikala importer page

### Added
- Show an admin notice when a background synchronization worker stops mid-job or its LiteSpeed noabort protection cannot be confirmed

</details>

<details>

<summary>1.10.28 - 2026-10-06</summary>

### Added
- Separate automatic product creation and update synchronization, with independent controls in the admin panel
- Split synchronization button with a shared toggle and detailed operation settings

</details>

<details>

<summary>1.10.27 - 2026-10-04</summary>

### Changed / Improved
- Support comma-separated attribute names for product title suffixes, including Persian commas, while preserving the configured order and skipping empty, duplicate, or missing attribute names

</details>

<details>

<summary>1.10.26 - 2026-10-01</summary>

### Added
- Show the Basalam product name as visible order item meta (`نام محصول در باسلام`) on WooCommerce orders, for both mapped products and the "not defined in your site" placeholder product
- Show a clickable link to the Basalam product page (`لینک محصول در باسلام`) as visible order item meta

</details>

<details>

<summary>1.10.25 - 2026-09-30</summary>

### Changed / Improved
- Revoke the stored Basalam vendor authorization on upgrade so every store reconnects and grants the currently required scopes

### Note
- Existing connections must reauthenticate after updating to this version

</details>

<details>

<summary>1.10.24 - 2026-09-30</summary>

### Added
- Request the `vendor.product.read` scope when connecting to Basalam

### Note
- Existing connections must reauthenticate to grant the new product read scope

</details>

<details>

<summary>1.10.23 - 2026-09-28</summary>

### Added
- Request the `vendor.financial.read` and `vendor.financial.write` scopes when connecting to Basalam

### Changed / Improved
- Blur and lock the financial management page when a financial API request returns HTTP 403, with a direct button to reconnect to Basalam

### Note
- Existing connections must reauthenticate to grant the new financial scopes

</details>

<details>

<summary>1.10.22 - 2026-09-27</summary>

### Added
- Added an optional recurring full product update every 24 or 48 hours, configured beside the product sync control; new and existing stores default to 48 hours and can turn the schedule off

### Changed / Improved
- Automatic product connection now searches for safe title matches among Basalam products after scanning the vendor catalog
- Aligned the dashboard controls and advanced settings on narrow screens, and centered the add and update product dialogs at matching mobile sizes

### Fixed
- The product update dialog now reads live queue status when opened and while visible, clearing completed-job messages without a page reload
- Empty-queue probes no longer hold the async dispatch lease, so newly created jobs can start promptly while shutdown dispatch continues to repair the database connection

</details>

<details>

<summary>1.10.21 - 2026-09-17</summary>

### Fixed
- "All fields" and "price & stock" update modes always send one complete product request with the variants array (without Basalam variation ids), matching earlier major versions; the dedicated variation endpoint is only used in "custom" mode with the variation price/stock fields enabled
- Product updates now recover automatically when WooCommerce contains stale Basalam variation IDs, rebuilding and saving the current variation mapping instead of repeatedly failing with HTTP 404
- Commission lookup now uses Basalam's product-specific commission API for products already connected to Basalam; new or unconnected products continue to use category-based commission lookup, with product commission responses cached during the sync request

</details>

<details>

<summary>1.10.20 - 2026-09-17</summary>

### Fixed
- Basalam authorization callbacks no longer fail when Redis or Memcached drops the temporary OAuth marker; the single-use authorization proof is now carried in a signed, time-limited HttpOnly cookie

</details>

<details>

<summary>1.10.19 - 2026-09-17</summary>

### Changed / Improved
- Single-product update jobs now run before bulk and full-update coordinator jobs

</details>

<details>

<summary>1.10.18 - 2026-09-12</summary>

### Fixed
- Public plugin metadata, help, terms, and privacy links now use the live canonical Hamsalam and Basalam URLs instead of the retired `wp.hamsalam.ir` host
- Product create and update requests now retry once without product or variation SKUs when Basalam rejects a duplicate SKU

</details>

<details>

<summary>1.10.17 - 2026-09-09</summary>

### Fixed
- Async job dispatch runs during shutdown again, keeping queue probes and loopback requests out of the storefront response path
- The dispatch lease is reserved before checking the queue, preventing concurrent requests from launching duplicate async runners

</details>

<details>

<summary>1.10.16 - 2026-09-08</summary>

### Fixed
- Installing a newer plugin package now clears the previous version's force-update gate, allowing migrations, hooks, and the background jobs runner to start normally
- Hotfix builds newer than the latest published package are no longer disabled when the version API has not registered them yet

</details>

<details>

<summary>1.10.15 - 2026-09-08</summary>

### Fixed
- Large product queues no longer spawn overlapping AJAX runners from normal site traffic; one runner now owns the entire processing batch and duplicate workers exit immediately
- Async runner dispatches are leased for 25 seconds instead of one second, preventing PHP worker exhaustion and storefront 503/504 errors during full or quick product updates
- Installing a newer plugin package now clears the previous version's force-update gate, allowing migrations, hooks, and the background jobs runner to start normally
- Hotfix builds newer than the latest published package are no longer disabled when the version API has not registered them yet

</details>

<details>

<summary>1.10.14 - 2026-09-08</summary>

### Added
- Product SKUs are now sent to Basalam when creating or updating products, and variation SKUs are sent with variant payloads and per-variation updates; a new "کد محصول (SKU)" option controls the field in custom update mode (enabled by default)

### Fixed
- The async job runner now dispatches from init instead of shutdown, avoiding database "commands out of sync" errors caused by unread result sets left by other shutdown callbacks

</details>

<details>

<summary>1.10.13 - 2026-09-01</summary>

### Added
- Added a manual vendor-status recheck button to inactive-vendor notices so store owners can immediately restore synchronization after reactivating their Basalam booth

### Changed / Improved
- Local environments now bypass vendor-status checks and inactive-vendor restrictions; the daily vendor-status cron is also unscheduled locally
- The category detection endpoint now uses API v2.0 while preserving the existing response consumer contract

</details>

<details>

<summary>1.10.12 - 2026-08-29</summary>

### Fixed
- Restored the AJAX click handlers for product update, archive, restore, and disconnect actions on the WooCommerce product editor

### Changed / Improved
- The authenticated Woosalam chat widget now loads on every WordPress admin screen while other Woosalam assets remain scoped to their relevant pages

</details>

<details>

<summary>1.10.11 - 2026-08-26</summary>

### Fixed
- Product media MIME types are now detected from the actual file contents before checking the filename extension
- Non-standard image MIME aliases such as `image/jpg`, `image/pjpeg`, and vendor-specific PNG/BMP values are normalized to the canonical values accepted by Basalam Uploadio
- The media upload request and multipart file transfer now use the same canonical MIME type, preventing valid JPEG images from failing with a `422` unsupported-MIME response

</details>

<details>

<summary>1.10.10 - 2026-08-25</summary>

### Added
- Added a daily vendor-status check with persistent inactive-duration tracking and automatic recovery when the vendor becomes active again
- Added state-specific admin notices, dashboard badges, disabled controls, and explanatory UI for limited and suspended synchronization modes

### Changed / Improved
- Vendors inactive for less than 21 days can no longer create products; manual, bulk, queued, and automatic updates are restricted to price and stock
- Vendors inactive for 21 days or longer can no longer create, update, archive, restore, or discount products until the vendor becomes active again
- Product jobs revalidate the vendor policy at execution time so queued work cannot bypass a later status change
- Improved background job dispatch and limited admin assets and notices to relevant Woosalam, product, and order screens
- Aligned the connection-status header, card, and inner synchronization panel across active and inactive states

</details>

<details>

<summary>1.10.9 - 2026-08-16</summary>

### Fixed
- The ticket reply access form is now shown only after site access is rejected; it stays hidden while access is pending, after approval, and when the status is missing or unknown

</details>

<details>

<summary>1.10.8 - 2026-08-15</summary>

### Added
- Added independent settings for updating variation prices and variation stock

### Changed / Improved
- Connected variations are now updated individually through Core v4
- Price-only variation updates send only `primary_price`, while stock-only updates send only `stock`
- Variation price updates work independently from the product price setting
- Custom update mode now requires at least one selected field and shows the plugin error toast without refreshing the page when none is selected
- Full, quick, selected, and automatic updates no longer create jobs or API requests when the custom field selection is empty
- Product admin JavaScript now uses a file-aware cache version so the latest validation behavior is loaded immediately after deployment

</details>

<details>

<summary>1.10.7 - 2026-08-11</summary>

### Fixed
- Ticket validation and API failures are now shown as admin toasts instead of WordPress `admin-post.php` error pages
- New-ticket submissions now use AJAX, preserving entered text, credentials, and uploaded-image previews when a request fails; if the ticket was created before access storage failed, retrying updates only the access data and does not create a duplicate ticket
- Ticket JavaScript now uses a file-aware cache version so updated validation and submission behavior is loaded immediately after deployment

</details>

<details>

<summary>1.10.6 - 2026-08-11</summary>

### Fixed
- Product images in AVIF or another image format unsupported by Basalam are now converted to JPEG before the upload request, preventing the `422` unsupported-MIME error
- Temporary downloaded and converted product-image files are removed after both successful and failed uploads; when the server cannot decode the source format, the plugin now returns an actionable error instead of sending an invalid MIME type to Basalam
- A copied product no longer inherits *any* Woosalam data from the product it was copied from — not the Basalam connection, and not the per-product settings (video, custom price change, gold/mobile fields, product type and value, wholesale, discount flag). Every `sync_basalam_*` / `_sync_basalam_*` meta on the duplicate and its variations is stripped before WooCommerce saves the duplicate (`woocommerce_duplicate_product_exclude_meta`), cleaned again after duplication, and also cleaned for copies made by third-party duplicate plugins (`dp_duplicate_post`, `dp_duplicate_page`, `duplicate_post_post_copy`). Individual keys can be kept via the `sync_basalam_duplicate_purge_meta_keys` filter
- Disconnecting a product now removes the connection meta of every vendor id (previously only the currently configured vendor's keys were removed, so a stale, hard to find key could stay in the database) and clears `sync_basalam_variation_id` from all variations, not only from products currently typed as variable
- No product data, status change, or discount is sent to Basalam while two or more WooCommerce products share one Basalam product id. The operation is stopped with a clear message instead of overwriting the wrong Basalam product (this is what made old prices and old stock reappear on Basalam)
- Products with an empty Basalam product id no longer produce a malformed update request

### Added
- A one-time repair on update that finds WooCommerce products sharing a Basalam product id, keeps the connection on the oldest (original) product, disconnects the copies, and reports the result in an admin notice and the plugin log

</details>

<details>

<summary>1.10.5 - 2026-08-05</summary>

### Changed / Improved
- Limited bulk product update API requests to a maximum of five per minute without reducing the execution rate of other background jobs

</details>

<details>

<summary>1.10.4 - 2026-08-04</summary>

### Fixed
- Preserved complete URLs in new ticket messages, ticket replies, and optional access-information fields, including percent-encoded URL segments that WordPress text sanitization previously removed
- Updated ticket media uploads to send `type=ticket_item` and `collection=IMAGE` as multipart form fields to the `/media` endpoint, and fixed the upload service to return the API response

</details>

<details>

<summary>1.10.3 - 2026-07-22</summary>

### Changed / Improved
- "Price increase" became "price change" everywhere (code, markup, CSS classes): negative values are supported, so e.g. `-10` lowers the final Basalam price by 10% (percentages are capped at 35% increase and 35% decrease; values outside the -100..100 range are fixed Toman amounts)
- The global setting key was renamed from `increase_price_value` to `price_change_value`, and the per-product meta from `_sync_basalam_increase_price_value` to `_sync_basalam_price_change_value`. Old values are not migrated — re-enter the price change in the settings
- The category-commission mode is now stored as `commission` instead of `-1`, so it no longer collides with a real negative percentage

### Added
- A "custom price change" field in the Basalam product settings tab and in the products list bulk edit, so a single product or a selection of products can override the global value (or switch to category commission)

</details>

<details>

<summary>1.10.2 - 2026-07-19</summary>

### Changed / Improved
- Migrated product photo and video uploads from the legacy direct upload endpoint to Uploadio's presigned media flow
- Added SHA-256 metadata, direct staging upload, completion handling, and status polling so product payloads receive the final Basalam media ID and URL
- Ensured temporary remote media files are removed after both successful and failed uploads
- Streamed remote media downloads and multipart uploads with size-aware limits and timeouts to support large product videos without buffering the entire file in PHP memory

</details>

<details>

<summary>1.10.1 - 2026-07-13</summary>

### Fixed
- When Basalam rejects a product create/update with `422` because the description contains forbidden content (social-network names, page/channel mentions, etc.), the plugin now extracts the flagged phrases — highlighted inside `<em>...</em>` in the response `snippet` — strips them from the description, and automatically retries (up to 3 times). Previously the sanitizer looked for a non-existent `value` field, so nothing was removed and the retry never helped

</details>

<details>

<summary>1.10.0 - 2026-07-11</summary>

### Added
- Merged the "Woosalam Plus" add-on into the core plugin as a built-in "Financial Management" section: view store balance, active settlement requests, settlement history, and submit settlement requests to wallet or bank account
- Added the `customer.identity.read` scope to the Basalam OAuth connection request (required to fetch the user's bank account list in the settlement flow)

### Note
- Users who connected to Basalam before this release must reconnect ("Connect to Basalam") once so the new scope is granted before the bank-account settlement feature works

</details>

<details>

<summary>1.9.2 - 2026-07-08</summary>

### Security
- Fixed a CSRF vulnerability in the Basalam OAuth callback (`basalam-save-token`) that could let a forged request overwrite the stored connection credentials; the callback now requires a single-use, time-limited authorization that the admin actively started, and the "connect to Basalam" links go through a nonce-protected request
- Hardened output escaping across admin pages, templates and exception messages (esc_html/esc_attr)
- Switched internal redirects to wp_safe_redirect and documented direct custom-table queries

### Changed / Improved
- Tested up to WordPress 7.0

</details>

<details>

<summary>1.9.1 - 2026-06-30</summary>

### Fixed
- show check-orders button and vertically center its content on mobile/tablet

</details>

<details>

<summary>1.9.0 - 2026-06-21</summary>

### Added
- add gold product type with purity and weight attributes
- add preparation days management for product categories

### Fixed
- decrease min pkg weight

</details>

<details>

<summary>1.8.8 - 2026-05-18</summary>

### Fixed
- fix City/state mapping with persian shiping woo
- increase count of photo limit


</details>

<details>

<summary>1.8.7 - 2026-05-16</summary>

### Added
- Product video upload support (VideoService, VideoField, VideoSourceResolver)
- Circuit breaker alert notifications
- replace toast with alert()
- Limit on increase precent(max 35%)
- Migration 1.8.7

### Fixed
- Improved file upload, lock manager, and API response handling

</details>

<details>

<summary>1.8.5,1.8.6 - 2026-05-10</summary>

### Fixed
- deduplictaion orders
- fix stuck-processing

</details>

<details>


<details>

<summary>1.8.4 - 2026-05-03</summary>

### Fixed
- Circuit Breaker mechanism

</details>

<details>

<summary>1.8.3 - 2026-05-03</summary>

### Added
- Added bulk edit support for wholesale settings, product type, and custom price increase
- Added per-product custom price increase support
- Added an information API endpoint to improve AI agent support in `admin.hamsalam.ir`

### Changed / Improved
- Added automatic order creation in status change events when the order does not already exist
- Clear saved token on `401 Unauthorized` responses from `*.basalam.com` requests
- Show an error when required Woosalam domains are blocked
- Prevent task execution when required Woosalam domains are blocked

### Fixed
- Fixed user-reported issues

</details>

<details>

<summary>1.8.2 - 2026-04-04</summary>

### Added
- Photo and weight validator for products
- Filter hook for contact-us section visibility
- Prefix and suffix to product title for category detection

### Fixed
- Fetch current vendor info without cache
</details>

<details>

<details>

<summary>1.8.1 - 2026-03-07</summary>

### Added
- basalam Chat widget

</details>

<details>

<summary>1.8.0 - 2026-03-05</summary>

### Changed / Improved
- Introduced an internal DI container (`ContainerInterface`, `Container`, `ServiceProviderInterface`) and centralized service provider wiring.
- Added `syncBasalamContainer()` and migrated `syncBasalamPlugin()` / `syncBasalamSettings()` to container-backed access.
- Migrated core hotspots from direct instantiation to container resolution:
  - `ApiServiceManager`
  - `ProductOperations`
  - `JobManager`
  - class-level settings access
- Refactored job subsystem wiring for constructor-based dependencies (`AbstractJobType`, job types, `JobRegistry`, `JobsRunner`, `DiscountTaskScheduler`).
- Updated action and registrar edges to resolve handlers/listeners via container.
- Removed legacy singleton-style accessors in core services and standardized on container-first resolution.
- add unInstall
- Added dashboard data retrieval in tickets
- Added `vendor_id` suffix to product `postmeta`
- Added selectable stock priority for variable products
- Added a Circuit Breaker mechanism



### Added
- Container-backed settings access via `SettingsContainer`.

</details>

<details>

<summary>1.7.9 - 2026-02-25</summary>

### Changed / Improved
- Added plugin version to all admin CSS/JS enqueue calls for proper cache busting

</details>


<details>

<summary>1.7.8 - 2026-02-21</summary>

### Added
- retry system for jobs
- Added announcements section
- Added file upload capability in tickets
- Added discount reduction percentage setting
- Added ability to fetch and sync Basalam orders up to the last 30 days
- Added customer name prefix/suffix settings for Basalam orders
- Added onboarding section to Woosalam

### Changed / Improved

- Remove Product Operation type
- change fetch unsync orders structure
- Switched product list fetching from paginate-based API to cursor-based API
- Skip webhook creation when the site domain is localhost
- Made Woosalam addonable/extensible
- Categorized plugin settings

### Fix
- Fixed ticket links issues
- Fixed duplicated products issue
- Fixed null value being sent to Basalam on duplicated product disconnect/update flow

</details>

<details>

<summary>1.7.7 - 2026-02-07</summary>

### Changed / Improved

- Enhanced Performance and Security in Ticket Logics
- Don't send null value in update product at basalam

</details>


<details>

<summary>1.7.6 - 2026-02-01</summary>

### Fix

- Remove Unused Migration

</details>

<details>

<summary>1.7.5 - 2026-01-26</summary>

### Added

- Added Ticketing feature

</details>

<details>

<summary>1.7.4 - 2026-01-6</summary>

### Fixed

- Fix Bugs

</details>

<details>

<summary>1.7.3 - 2025-12-27</summary>

### Fixed

- Fix Bugs

</details>

<details>

<summary>1.7.2 - 2025-12-24</summary>

### Fixed

- Compatibity beetwin HPOS and Legay System
- Fix webhook handling and authorization in WebhookService

</details>

<details>

<summary>1.7.1 - 2025-12-23</summary>

### Fixed

- Add Missed Files

</details>


<details>

<summary>1.7.0 - 2025-12-20</summary>

### Added

- Added PSR-4 autoloading structure for better code organization

### Changed / Improved

- Enhanced plugin code structure and performance optimizations
- Added detailed order information display on orders page
- Improved category ID retrieval with reverse order output

### Fixed

- Fixed commission calculation issues
- Fixed order fetching problems
- Fixed Persian WooCommerce Shipping plugin compatibility issues

</details>

<details>
<summary>1.6.1 - 2025-12-6</summary>

### Changed / Improved
- Handle cursor for get order lists

### Fixed
- don't send request to core.basalam.com
- add reduce/increase stock action for woosalam order statuses

</details>

<details>
<summary>1.6.0 - 2025-12-1</summary>
### Changed / Improved
- Added automatic shipping method detection and auto-saving of the shipping name and cost in WooCommerce orders

</details>

<details>
<summary>1.5.9 - 2025-11-27</summary>

### Fixed

- Add missing default settings to database and return default for single missing setting
- Handle customer names without spaces
- Correct Persian WooCommerce path

### Refactored

- Simplify check if Persian WooCommerce Shipping plugin is active

</details>

<details>
<summary>1.5.8 - 2025-11-18</summary>

### Changed / Improved

- Improved batch product update functionality
- Enhanced complete product update process

</details>

<details>
<summary>1.5.7 - 2025-11-17</summary>

### Added

- Added compatibility with Tappin
- Added support for currency units irht and irhr

### Changed / Improved

- Implemented automatic price rounding for Basalam compatibility
- Changed product enqueue structure from offset-based to ID-based
- Made WooCommerce order creation process atomic

### Fixed

- Fixed job manager functionality and proper task execution

</details>

<details>
<summary>1.5.5 - 2025-11-15</summary>

### Changed / Improved

- Optimized fetch creatable products query using direct SQL for better performance
- Improved API service manager to properly decode JSON responses
- Enhanced update job detection logic to avoid false positive job status checks

### Fixed

- Fixed API response handling by properly decoding JSON data
- Removed commented-out legacy code from plugin initialization
- Fixed quick update job status detection in admin dashboard
- Resolved duplicate job checking that was causing incorrect "in progress" states

</details>

<details>
<summary>1.5.4 - 2025-11-6</summary>

### Added

- Migration system for version 1.5.4

### Changed / Improved

- Enhanced onboarding styles and UI improvements
- Improved category fetching process with better error handling
- Enhanced file uploader service functionality
- Optimized product update process

### Fixed

- Fixed error handling in product update service
- Removed deprecated photo ban status service
- Fixed category mapping page display and functionality
- Improved product meta box data handling
- Fixed issues in get product data service

</details>

<details>
<summary>1.5.3 - 2025-10-25</summary>

### Fixed

- Fixed some bugs

</details>

<details>
<summary>1.5.0 - 2025-10-04</summary>

### Added

- Key-value storage system for plugin settings
- Option to select sale price display style (strikethrough or sale price only)
- Automatic log file cleanup (weekly)
- Manual and automatic task execution rate control (tasks per minute)

### Changed / Improved

- Removed WP Cron dependency for better performance
- Enhanced task scheduling system

### Fixed

- Removed invalid variations from product data
- Fixed category attributes synchronization issue
- Fixed sale price validation before applying
- Resolved migration 1.4.0 issues

</details>

<details>
<summary>1.4.0 - 2025-09-12</summary>

### Added

- Manual product category mapping
- Strikethrough pricing for products
- Add products from Digikala (Pro version)
- Create a free store (Pro version)

### Changed / Improved

- Plugin structure optimization

### Fixed

- Fixed reported issues

</details>

<details>
<summary>1.3.0 - 2025-07-23</summary>

### Added

- Option to choose operation execution method (AJAX and Queue)
- Manual order fetching
- Cancel orders
- Fetch order changes from Basalam and apply them to WooCommerce orders

### Fixed

- Fixed reported issues

</details>

<details>
<summary>1.2.0 - 2025-06-27</summary>

### Added

- Bulk product addition
- Bulk product update
- Auto order confirmation

### Fixed

- Fixed issues reported in previous version

</details>

<details>
<summary>1.1.0 - 2025-02-13</summary>

### Added

- Automatic fetching and creation of Basalam orders in WooCommerce
- Manage orders from WooCommerce (confirm order, request delay, ship order)
- Advanced settings for easier use

### Fixed

- Fixed some issues from previous versions

</details>

<details>
<summary>1.0.0 - 2024-12-31</summary>

### Added

- Add and update products individually and in bulk
- Automatic product synchronization
- Settings and logs page

</details>
