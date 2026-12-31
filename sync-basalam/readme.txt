=== ووسلام - همگام سازی ووکامرس و باسلام ===
Contributors: hamsalam  
Tags: woocommerce, basalam, woosalam, integration
Requires at least: 6.0  
Tested up to: 7.0
Requires PHP: 7.4 
Stable tag: 1.10.65
License: GPL-2.0-or-later  
License URI: https://www.gnu.org/licenses/gpl-2.0.html  

اتصال و همگام سازی ووکامرس و باسلام و اضافه کردن و بروزرسانی محصولات از ووکامرس به باسلام و همگام سازی اتوماتیک آن و مدیریت سفارشات باسلام در ووکامرس

== توضیحات فارسی ==

افزونه‌ی **ووسلام (همگام‌سازی ووکامرس و باسلام)** امکان همگام‌سازی دوطرفه بین فروشگاه ووکامرس شما و بازار باسلام را فراهم می‌کند.

با استفاده از این افزونه می‌توانید:
- محصولات ووکامرس را به غرفه باسلام اضافه و مدیریت کنید  
- سفارش‌های ثبت‌شده در باسلام را به صورت خودکار در ووکامرس دریافت و مدیریت کنید  
- قیمت و موجودی کالاها را به صورت لحظه‌ای همگام سازی کنید  
- سفارش‌های فروشگاه، باسلام و مبدأهای مستقل را با سلام‌گیت برای ارسال پستی آماده و هزینه ارسال را پرداخت کنید

== پرداخت با سلام‌پی / Salam Pay ==

درگاه سلام‌پی از «ووکامرس ← پیکربندی ← پرداخت‌ها ← سلام‌پی» در دسترس است. برای فعال‌سازی، کلید اتصال دریافتی از سلام‌پی را در تنظیمات وارد کنید. پرداخت معمولی و بلوکی ووکامرس، واحدهای ریال و تومان، نوار معرفی و نشان محصول، استعلام پرداخت و بازگشت وجه کامل و جزئی پشتیبانی می‌شوند.

تنظیمات، شناسه درگاه و callback نسخه مستقل حفظ شده‌اند. اگر افزونه مستقل سلام‌پی فعال باشد، همان افزونه مسئول پرداخت است؛ برای استفاده از نسخه داخلی ووسلام، نسخه مستقل را غیرفعال کنید. حذف نسخه‌های قدیمی می‌تواند تنظیمات مشترک را پاک کند. دریافت پول و بازگشت وجه به کلید معتبر فروشنده نیاز دارند.

بازگشت وجه سلام‌پی غیرهمزمان است: ابتدا درخواست ثبت و سپس نتیجه استعلام می‌شود؛ ووکامرس فقط پس از تأیید نهایی، بازگشت وجه و موجودی انتخاب‌شده را ثبت می‌کند. پیام «در انتظار تأیید» به معنی ثبت درخواست است؛ آن را دوباره ارسال نکنید. وضعیت در جزئیات سفارش و عملیات «بررسی پرداخت و بازگشت وجه سلام‌پی» قابل پیگیری است. درخواست خودکار بازگشت مانده وجه هنگام لغو سفارش، تنظیم جداگانه دارد و پیش‌فرض خاموش است. پیگیری خودکار به اجرای WP-Cron وابسته است.

Salam Pay checkout is bundled with WooSalam, with classic/Blocks checkout, HPOS-compatible order storage, authenticated inquiry, amount checks, partial/full asynchronous refunds and optional storefront badges. Existing gateway settings and callback URLs are retained. The standalone plugin remains the sole owner while active; deactivate it to use the bundled gateway. Uninstalling an older standalone version can delete the shared gateway settings. Refund acceptance is pending, not settlement; WooCommerce refunds are recorded after provider confirmation. Production transactions require a merchant client secret and live acceptance testing. See docs/salam-pay.md for the integration contract and reproducible local verification.

== ارسال مرسوله با سلام‌گیت / SalamGate shipping ==

سلام‌گیت از منوی «ووسلام ← ارسال مرسوله» و صفحه سفارش‌های ووکامرس، بدون نیاز به فعال‌بودن افزونه پرو، در دسترس است. ثبت و فعال‌سازی حساب، انتخاب آدرس فرستنده، ماشین‌حساب، مراکز تحویل، ارسال تکی و گروهی، ادامه پرداخت، چاپ لیبل و لغو مجاز مرسوله غیرباسلامی پشتیبانی می‌شوند. نیازمندی‌های این بخش همان نیازمندی‌های اصلی ووسلام است و ووکامرس باید فعال باشد.

هزینه ارسال سفارش باسلامی با روش ۱۹ از همان سفارش اصلی کسر می‌شود؛ مبدأهای دیگر از تراز غرفه یا کیف پول باسلام، روش ۲۰/۲۱، استفاده می‌کنند. گروه مختلط، چند پرداخت مستقل و متوالی است، نه یک تراکنش مشترک. فروشنده وزن نهایی را مرور و تأیید می‌کند؛ دریافت نرخ به‌تنهایی پرداخت نیست. نتیجه قطع‌شده مالی نیاز به بررسی دارد و خودکار تکرار نمی‌شود. رسید معتبر شرط چاپ است؛ لغو پستی، سفارش ووکامرس یا پرداخت خریدار را لغو نمی‌کند.

اگر پروِ دارای سلام‌گیت هم فعال باشد، همان پرو تنها مسئول این بخش می‌ماند و اجرای تکراری انجام نمی‌شود. با غیرفعال‌شدن پرو، نسخه عادی از همان نگاشت‌ها و سوابق موجود استفاده می‌کند؛ اطلاعات مرسوله و محافظ مالی پاک یا جابه‌جا نمی‌شوند. اتصال از حساب عادی ووسلام انجام می‌شود و برای اعطای مجوزهای جدید سلام‌گیت ممکن است اتصال مجدد و تأیید دسترسی کلاینت عادی از سمت باسلام لازم باشد؛ داشتن توکن به‌تنهایی اعطای این مجوزها را تضمین نمی‌کند.

SalamGate is available in ordinary WooSalam without Pro. It supports account onboarding, sender settings, estimates, delivery centers, single/mixed bulk shipping, reviewed payment, eligible PDF labels and guarded non-Basalam cancellation. Shipping follows WooSalam's base requirements and needs active WooCommerce. Legacy Pro remains the sole shipping owner while active, avoiding duplicate handlers. Existing shipment mappings and financial guards are preserved when ownership changes.

Native Basalam shipping uses payment method 19 from its original order; other origins use vendor balance 20 or wallet 21. Bulk payments are sequential, not one atomic debit. Lost financial responses require read-only reconciliation, never automatic replay. Real payment/activation/refund needs deliberate authorization; automated tests are not proof of a live financial result. Current base OAuth renewal has no operational shared-client refresh adapter; reconnect remains the fallback. The ordinary OAuth client/callback are not replaced with Pro credentials.

Postal tracking is offered only through the dedicated tracking tab, which submits a validated 24-digit barcode to https://tracking.post.ir/. Shipping service selection by buyers at customer checkout is not provided. A cancelled source order cannot start fresh shipping; a voided postal receipt cannot print a valid label.

- 💬 [گروه پشتیبانی تلگرام](https://t.me/woosalam_group)
- 📧 [ایمیل پشتیبانی](mailto:info.hamsalam.ir@gmail.com)
- 🌐 [راهنمای نصب و استفاده](https://hamsalam.ir/wp/help)

== Description ==

sync basalam provides seamless two-way integration between your WooCommerce store and [Basalam.com](https://basalam.com) — one of the largest online marketplaces in Iran.

With this plugin, you can:
- Sync WooCommerce products to your Basalam vendor panel
- Automatically receive and update orders from Basalam in WooCommerce
- Keep product prices, inventory, and stock levels in sync in real-time
- Prepare, pay for and print eligible SalamGate shipments from the store's order screen or shipping menu, without requiring Pro

**Note:**  
This plugin connects to Basalam’s external APIs. Authenticated synchronization and shipping use the account configured by the administrator. Public geography/packaging references and an explicitly requested postage estimate can use public SalamGate endpoints without vendor credentials.

== External Services ==

This plugin communicates with several external APIs provided and hosted by Basalam to enable synchronization between WooCommerce and Basalam.

**External APIs used:**

- `developers.basalam.com`  
- `core.basalam.com`  
- `order-processing.basalam.com`  
- `categorydetection.basalam.com`  
- `revision.basalam.com`  
- `integration.basalam.com`  
- `uploadio.basalam.com`  
- `salam-gate.basalam.com` — shipping account, parcel, quote, payment and label APIs
- `tracking.post.ir` — browser navigation from the postal tracking tab, with the entered postal barcode

**Purpose:**  
These APIs are used for:
- Syncing product information: title, description, price, inventory, images, etc.  
- Creating and updating orders from Basalam  
- Predicting product categories and validating uploaded images  
- Authenticating vendors and managing account credentials  
- Registering/reviewing postal parcels, selecting shipping rates, paying postage, generating authorized labels and requesting eligible cancellation

**Data Sent (authenticated operations):**
- Product data: title, price, stock, description, categories, images (on sync)  
- Order data: order ID, status, invoice number (on order updates)  
- Site metadata: vendor ID, domain, webhook URLs (during setup or manual sync)
- Shipping data when the seller prepares a parcel: recipient name, phone, postal address/code, city, goods description, declared value, packaged weight/dimensions and the required order/native-parcel identifiers. Selected quote/funding information is sent when the seller explicitly confirms the financial action.

Public reference requests contain no recipient details. Calculator input consists of route city IDs, package weight/value, packaging and service parameters. The tracking form sends only its entered barcode to the official postal website.

**Data Received:**
- Orders placed by customers on Basalam  
- Product inventory updates  
- Vendor authentication tokens and sync status
- Shipping account/shop state, rates and cost breakdown, parcel/invoice status, postal barcode, delivery-center data and authorized PDF label links

**Security Measures:**  
- All communications occur over secure HTTPS connections  
- Authenticated shipping requires account ownership, local permissions and a valid nonce; public references/calculator are separate
- Shipping status can be checked by the configured read-only background synchronization; financial actions are never silently performed by that scheduler
- No shared OAuth client secret is distributed; uncertain creation/payment/cancellation records are retained to prevent blind retries

**Terms and Privacy:**

This plugin depends on Basalam’s platform and services. By using the plugin, you agree to their terms and privacy policy:

- [Basalam Terms of Service](https://basalam.com/about/terms-of-use)
- [Basalam Privacy Information](https://basalam.com/about/terms-of-use)

== Installation ==

1. Upload the plugin to `/wp-content/plugins/sync-basalam/`.
2. Activate the plugin via the WordPress admin panel.
3. After activation, you will be redirected to the onboarding page.
4. Authenticate via your Basalam vendor account and configure plugin settings.

== Support ==

If you need help or have questions, please contact us via:

- 💬 [Support Telegram Group](https://t.me/woosalam_group)
- 📧 [Email](mailto:info.hamsalam.ir@gmail.com)
- 🌐 [Help Center](https://hamsalam.ir/wp/help)


== Frequently Asked Questions ==

= What data does this plugin share? =  
Product/order synchronization shares the data needed for the configured Basalam account. Preparing a postal shipment also shares the recipient and package information required by SalamGate, as described under External Services.

= Is customer data transmitted? =  
For a postal shipment explicitly prepared by the seller, the recipient and package information necessary for shipping is sent to SalamGate. The whole customer database is not exported. Public calculator/reference requests do not require recipient names, addresses or phones. Using the tracking tab sends the entered postal barcode to tracking.post.ir.

= Can I choose which products get synced? =  
Yes. You have full control over which products are synced via the plugin’s settings.

= Is my data safe? =  
API calls use HTTPS. Authenticated operations use the configured account and checked permissions; public reference/calculator requests are described above. Review the recipient/package data and final amount before confirming a shipment or payment.

== Screenshots ==
1. تنظیمات اولیه افزونه در وردپرس

== Changelog ==

= 1.10.65 =
* وزن اعشاری محصول کامل به باسلام ارسال می‌شود؛ خطای «وزن خالص محصول نباید کمتر از وزن طلاش باشه» برای محصولات طلا برطرف شد.
* تا وقتی افزونه همسلام فعال است، ووسلام فعال نمی‌شود. ووسلامی که از قبل فعال است بدون تغییر کار می‌کند.

= 1.10.64 =
* اگر پس از انتقال کامل به همسلام، ووسلام دوباره فعال شود، همگام‌سازی و کارهای مانده در صف از سر گرفته می‌شوند و وب‌هوک سفارش‌های باسلام دوباره تنظیم می‌شود.

= 1.10.63 =
* مدال و صفحهٔ انتقال، تفاوت ووسلام با همسلام و مواردی را که منتقل می‌شوند توضیح می‌دهند و ویدیوی معرفی را از سایت همسلام پخش می‌کنند.
* دعوت انتقال برای هر حساب وردپرس حداکثر هر سه روز یک‌بار خودکار نمایش داده می‌شود و می‌توان آن را برای همیشه بست. صفحهٔ انتقال از منوی ووسلام همچنان در دسترس است.

= 1.10.62 =
* همهٔ غرفه‌های واجد شرایط می‌توانند از همین حالا انتقال به همسلام را شروع کنند و دعوت انتقال را در پیشخوان ببینند.
* انتقال همچنان به انتخاب «شروع انتقال به همسلام» توسط مدیر فروشگاه و تأیید مالک غرفه در باسلام نیاز دارد. برای شروع انتقال، همسلام نسخهٔ ۰٫۳٫۸ یا بالاتر لازم است.

= 1.10.61 =
* مدیر فروشگاه می‌تواند از منوی ووسلام، «انتقال به همسلام» را انتخاب کند. انتقال با انتخاب «شروع انتقال به همسلام» و تأیید مدیر در صفحهٔ باسلام انجام می‌شود. همسلام محصولات، اتصال‌های باسلام و ووکامرس و در صورت همگام‌سازی سفارش‌ها، ثبت سفارش‌های باسلام در ووکامرس را برعهده می‌گیرد. در پایان ووسلام غیرفعال می‌شود.
* شروع انتقال به همسلام نسخهٔ ۰٫۳٫۸ یا بالاتر نیاز دارد. ووسلام در صورت نیاز افزونهٔ همسلام را از بستهٔ امضاشده نصب یا به‌روزرسانی و فعال می‌کند.
* امکان شروع انتقال و نمایش دعوت در پیشخوان به‌تدریج برای ۵، ۲۵ و ۱۰۰ درصد غرفه‌ها فعال می‌شود. منوی انتقال ووسلام همچنان در دسترس است و تاریخ شروع را به غرفه‌هایی که در انتظارند نشان می‌دهد. آماده‌سازی و انتقال‌هایی که قبلاً آغاز شده‌اند ادامه پیدا می‌کنند.
* سلام‌پی، سلام‌گیت و افزونهٔ حرفه‌ای ووسلام دیگر مانع انتقال نیستند. در پایان انتقال، افزونهٔ حرفه‌ای و هر افزودنی دیگری که به ووسلام وابسته است، پیش از خود ووسلام غیرفعال می‌شود.
* مراحل انتقال پس از زدن «شروع انتقال به همسلام» به‌صورت فهرست کارها نمایش داده می‌شود: بررسی فروشگاه، نصب یا به‌روزرسانی همسلام، فعال‌سازی، آماده‌سازی اتصال و انتقال به صفحهٔ تأیید باسلام. فقط مراحل لازم نشان داده می‌شوند، هر مرحلهٔ انجام‌شده تیک می‌خورد و خطای هر مرحله زیر همان مرحله نمایش داده می‌شود.
* تا وقتی فهرست مراحل انتقال در حال اجراست، دکمهٔ «شروع انتقال به همسلام» نمایش داده نمی‌شود. اگر مرحله‌ای انجام نشود یا صفحه از تاریخچهٔ مرورگر برگردد، دکمه دوباره نمایش داده می‌شود تا بتوان دوباره تلاش کرد.
* در صفحهٔ «انتقال به همسلام» فقط پیام‌های خود انتقال نمایش داده می‌شود و اعلان‌های وردپرس، ووکامرس و افزونه‌های دیگر در این صفحه نشان داده نمی‌شوند. صفحه‌های دیگر پیشخوان تغییری نمی‌کنند.

= 1.10.60 =
* لینک منقضی پرداخت سلام‌پی پس از استعلام وضعیت پرداخت جایگزین می‌شود؛ پرداخت در انتظار یا نتیجهٔ مبهم باعث صدور لینک تازه نمی‌شود.
* شمارهٔ بازپرداخت در بازهٔ مورد قبول سلام‌پی رزرو می‌شود. بازپرداخت خودکار همچنان پیش‌فرض خاموش است.
* حداقل مبلغ تسویهٔ سلام‌پی از تنظیمات درگاه قابل تغییر است و ارقام فارسی و عربی پذیرفته می‌شوند.

= 1.10.59 =
* Send every single-frame GIF of a product to Basalam; the two-image limit now applies only to animated GIFs.
* Add the images of published variations to the product gallery on Basalam, up to Basalam's 20-photo limit.

= 1.10.58 =
* جلوگیری از ساخت محصول تکراری در باسلام هنگام ذخیرهٔ محصولی که اتصالش از دست رفته است؛ در صورت وجود محصول قبلی با همان نام، به همان وصل می‌شود.
* تطبیق خودکار و دوره‌ای وضعیت سفارش‌های باز باسلام (از جمله تکمیل سفارش) بدون نیاز به دکمه.
* رفع خط سیاه صفحهٔ سفارش‌ها در حالت دسکتاپ گوشی پیش از بارگذاری کامل صفحه.

= 1.10.57 =
* Save the late-order stock preference and show the reconciliation action for mapped legacy orders.

= 1.10.56 =
* Reconcile open order statuses with the Basalam invoice, including an order editor action for older orders.
* Review stock before reducing it when a late shipment is first imported, and reconnect unmatched order items from the editor.
* Contain wide order tables before JavaScript loads.

= 1.10.55 =
* در صفحه سفارش‌های ووکامرس، اسکرول افقی در عرض‌های کم به خود جدول محدود می‌شود.

= 1.10.54 =
* Preserve the WooCommerce order status when Basalam confirms an order and WooCommerce statuses are selected.

= 1.10.53 =
* Convert the first frame of up to two GIF images per product to JPEG when syncing to Basalam.
* Convert BMP images to JPEG and limit remote image downloads on hosts without cURL.

= 1.10.52 =
* Fix order synchronization for WooCommerce order IDs exceeding the 32-bit integer range.

= 1.10.51 =
* Queue manual single-product creation and updates in the background.
* Refresh stale product pages when archiving or restoring a product.
* Open the monitoring subscription payment page faster and show clearer purchase errors.

= 1.10.50 =
* Recover missing invoice mappings for orders already saved to WooCommerce, avoiding duplicate orders and repeated stock reductions.

= 1.10.49 =
* Add the WooSalam monitoring dashboard with selected parent-product coverage, history and authenticated repair actions.
* Add direct Basalam App 13 subscription checkout, payment recovery and confirmed activation feedback.
* Combine Salam Pay and SalamGate promotions in an automatic slider on plugin pages and the WordPress dashboard.
* Harden order import transactions and shipment tracking recovery; keep development files out of release packages.
= 1.10.48 =
* Fix the dashboard product update and automatic connection dialogs failing to open after clicking their buttons.

= 1.10.47 =
* Add a report for active Basalam products without WooCommerce mappings, with connect, ignore, archive and bulk archive stop/resume.
* Run daily scans through the WooSalam JobManager queue without a dedicated WP-Cron event; prevent a new scan until the report is resolved.
* Reserve two of every ten non-order job starts for scans and archives, retaining first priority for orders.
* Clear unavailable unpriced product variants and remove obsolete local mappings only after confirmed deletion.
* Make cancelled/failed-order exclusions visible in site order-statistics responses.
* Include SalamGate discovery, calculator/post-office tools and activation/account-balance refinements.
* Fix invoice/address-label bulk printing when another plugin returns no redirect.

= 1.10.46 =
* Fixed HTTP 422 updates for simple products previously connected to Basalam variations by preserving the explicit empty variants payload through restricted updates and retries.
* Preserved existing Basalam variations for variable products without eligible priced variations.

= 1.10.45 =
* Keep Basalam product name and link in the WooCommerce order editor and its item AJAX refreshes, without adding extra rows to invoice or postal-label output.

= 1.10.44 =
* Use a saved independent Salam Pay session reference within the provider int32 limit instead of the local order number.
* Preserve existing payment references and stop automatic retry or inquiry when a new session reference conflicts.
* Omit an empty optional mobile number so Salam Pay can open its hosted checkout page.

= 1.10.43 =
* Recover invoices connected to missing WooCommerce orders while preserving trashed orders and unrelated records.
* Protect order persistence from LiteSpeed/Rank Math cache failures and retry transaction failures safely.
* Prevent duplicate orders and repeated stock reduction during simultaneous or repeated imports, with CPT and HPOS support.
* Retry partially failed order queue pages before advancing and validate manual imports through the same recovery path.
* Keep Salam Pay merchant setup guidance visible and include the latest SalamGate workflow, account access and storage refinements.
* Preserve the product settings, variation names and category detection fixes from earlier releases.

= 1.10.42 =
* Use the v4 embedding API for automatic product category detection.
* Preserve Persian titles and special characters in category prediction requests.
* Include the latest OAuth credential storage and shared SalamGate consent scopes.

= 1.10.41 =
* Preserve hyphens in variation option names, including SIM numbers and model names, instead of replacing them with spaces.
* Retain existing variation ID matching when updating previously spaced option names.

= 1.10.40 =
* Show the SalamPay activation notice throughout admin; dismiss it per administrator for ten days without hiding it after activation-link clicks.
* Keep the Basalam authorization warning outside WooSalam menu pages and support both classic and React WooCommerce payment settings.
* Display saved product synchronization status for the current vendor without remote product-list probes.
* Enforce SalamGate account access before remote actions, stop requests after account denial and back off unauthorized status synchronization.
* Simplify the SalamGate introduction and improve account-check retry feedback for tools.
* Add authenticated order counts and exact rial order totals for today, seven days, thirty days and all time, supporting legacy and HPOS storage.
* Add vendor-scoped product links with signed cursor pagination for large catalogs.
* Require explicit successful site-token validation and aggregate legacy order metadata without repeated per-order lookups.

= 1.10.39 =
* Save product, advanced and debug settings without reloading the page and confirm successful saves with a toast.
* Offer a full product update after saved product settings change, with an option to do it later.
* Show the attribute-name mapping save button beside the inputs only when both names are filled.
* Use concise success toasts when product creation or updates are stopped.
* Preserve shared settings, checkbox values and advanced-form change tracking after AJAX saves.
* Improve SalamGate permission recovery guidance, back off denied account checks, confirm deactivation and correct the settings help video link.

= 1.10.38 =
* Continue existing-product updates with fresh price and stock when optional preparation or full-field updates fail; report partial success explicitly and preserve failures of required fields.
* Send stock zero for unavailable variable products without eligible priced variations, preserving existing variation mappings.
* Retain one follow-up for edits made while a product is syncing, coalesce pending edits, and keep full updates separate from price/stock-only retries.
* Retry queue jobs by conditionally updating their existing row, avoiding lost work on database write failures and non-transactional tables.
* Check every variation and batch result, including partial failures, incomplete HTTP 202 responses and failed SKU retries.
* Persist temporary batch-item failures as independent price/stock jobs using fresh WooCommerce data; retain page continuation and wait for pending or processing children.
* Resume queue attempts after circuit-breaker cooldown, recover expired half-open probes and allow restricted fallbacks after client validation errors.
* Verify product connections from the product list, including rows replaced by quick edit, while distinguishing unchecked connections from failed checks.
* Clarify full versus single-product queues, show actual cancellation counts and waiting reasons, and avoid duplicate form action parameters.
* Count all successful HTTP 2xx responses in request statistics.

= 1.10.37 =
* Stop current product creation, full updates and quick updates without changing automatic synchronization settings or periodic schedules.
* Retain cancelled-parent and retry protection while allowing independent future automatic, scheduled and manual work.

= 1.10.36 =
* Execute queue recovery directly in WordPress cron instead of repeating a failed loopback dispatch.
* Add an authenticated admin worker that keeps the connection open and continues product and order jobs when background loopbacks are blocked.
* Allow one second for nonblocking dispatch to connect, and retain private dispatch/start diagnostics without credentials or payloads.
* Preserve the shared queue lock, task rate, retries and cancellation across all execution paths.
* Keep temporary photo-upload failures retryable so a DNS or network interruption does not discard the product creation task.

= 1.10.33 =
* Retry product updates rejected with HTTP 400 or 422 once using only price and stock, including single products, variations, batches and SKU follow-ups.
* Rebuild missing price and stock in custom mode without changing the saved update settings.
* Store the latest variation identifiers after fallback and propagate failed variation or batch updates correctly.
* Add real HTTP/store simulation coverage and make shared test fixtures independent of execution order.

* Remove independent SalamGate runtime restrictions and use list validation compatible with the base plugin requirements.
* Recover order-list connection failures through Order Processing v3 in the importer and SalamGate, preserving filters, cursors and authentication.
* Retry OpenAPI DNS/connection failures once through documented Core routes, using normal DNS and verified TLS.
* Add Core fallback for batch updates and Webhook service fallback for webhook list/create/update/delete operations.
* Send mapped requests directly to fallback for 48 hours after ten OpenAPI cURL 6/7 failures within ten minutes.
* Reconcile missing webhooks on activation for connected stores, preserving subscriptions belonging to other stores.
* Add grouped postal label and barcode printing in SalamGate.
* Continue background queue batches and schedule recovery for delayed or interrupted processing.
* Automatically install scoped LiteSpeed background-worker protection and remove worker-health admin alerts.
* Distinguish Apache/LSAPI from LiteSpeed using server evidence instead of the PHP SAPI alone.
* Isolate WordPress admin notices from SalamGate styles and load dashboard reports independently from account state.
* Clarify SalamGate report/account errors, allow 45 seconds for account checks and silence routine synchronization INFO logs.
* Remove repeated product-update status polling and the redundant Salam Pay settings link from the plugin list.
* Add queue/webserver/fallback regression coverage, live verification of all 14 mapped HTTP operations and host-based threshold/expiry checks.

= 1.10.32 =
* Bundle Salam Pay with settings available directly under WooCommerce payments, without an extra WooSalam submenu.
* Fix SalamGate shipping being disabled on PHP 8.2 by correcting the module's minimum PHP requirement from 8.3 to 8.2.

= 1.10.30 =
* Add the complete SalamGate shipping workflow to ordinary WooSalam, including onboarding, shipping estimates, reviewed payment, eligible labels and tracking.
* Keep Basalam product names and links out of formatted order item details used by SMS plugins.
* Display Basalam item details separately in the order admin, including on existing orders.
* Avoid false interrupted-worker/LiteSpeed warnings when Apache exposes the LSAPI SAPI.
* Match the documented LiteSpeed noabort rule to the Woosalam async queue action and clear stale protection alerts after explicit queue cancellation.

= 1.10.29 =
* Fixed queues remaining blocked when a background dispatch lock loses its expiry.
* Store background lock deadlines in their values to keep dispatch bounded.
* Run the shutdown dispatcher without calling fastcgi_finish_request().
* Show admin notices for interrupted background workers and missing LiteSpeed noabort protection.
* Load shared admin styles and fonts on the Pro Digikala importer page.
