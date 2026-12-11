<?php

namespace SyncBasalam\Services\Products;

use SyncBasalam\Admin\Settings\SettingsConfig;
use SyncBasalam\Admin\Settings\SettingsManager;
use SyncBasalam\JobManager;
use SyncBasalam\Jobs\Exceptions\JobException;
use SyncBasalam\Logger\Logger;
use SyncBasalam\Services\Products\UnmappedProducts\UnmappedProductsRepository;
use SyncBasalam\Services\Products\UnmappedProducts\UnmappedScanState;
use SyncBasalam\Utilities\ProductMetaKey;
use SyncBasalam\Utilities\ProductTitleNormalizer;

defined('ABSPATH') || exit;

/**
 * پیش از ساخت خودکار محصول در باسلام (ذخیرهٔ محصولی که شناسهٔ باسلام ندارد)
 * جلوی ساخت محصول تکراری را می‌گیرد.
 *
 * ۱. محصولی که از قبل در ووکامرس بوده (نه محصول تازه) و دقیقاً یک محصول متصل‌نشدهٔ
 *    باسلام با همان نام در گزارش «محصولات متصل‌نشده» دارد، به همان وصل می‌شود.
 *    نام‌ها بدون ایموجی و علامت مقایسه می‌شوند؛ اگر فروشنده به نام سایت ابعاد اضافه
 *    کرده باشد، نام بدون ابعاد هم با محصولی از باسلام که ابعاد ندارد مقایسه می‌شود.
 * ۲. اگر محصول قبلاً در همین غرفه در باسلام بوده و فقط شناسه‌اش از دست رفته است
 *    (وضعیت باسلام دارد ولی شناسه ندارد)، ساخت خودکار انجام نمی‌شود.
 * ۳. در غیر این صورت ساخت خودکار مثل قبل انجام می‌شود.
 *
 * «قطع اتصال» دستی همهٔ متاهای اتصال را پاک می‌کند، پس بعد از آن ساخت خودکار مثل قبل است.
 */
class AutomaticCreateGuard
{
    public const CREATE = 'create';
    public const RECONNECTED = 'reconnected';
    public const SKIPPED = 'skipped';

    /** محصولی که تازه ساخته شده، محصول جدید است و به محصول قدیمی باسلام وصل نمی‌شود. */
    public const NEW_PRODUCT_SECONDS = HOUR_IN_SECONDS;

    private const FOREIGN_CONNECTION_PREFIX = '_sync_basalam_foreign_connection_';

    /** @var array<string, array<string, object[]>> ردیف‌های باز هر غرفه، بر اساس نام ساده‌شده (برای یک درخواست). */
    private static $openRowsByTitle = [];

    private $repository;
    private $connector;
    private $jobManager;
    private $vendorId;
    private $createdAt;
    private $scanIdle;

    public function __construct(
        $repository = null,
        ?callable $connector = null,
        $jobManager = null,
        $vendorId = null,
        ?callable $createdAt = null,
        ?callable $scanIdle = null
    ) {
        $this->repository = $repository ?: new UnmappedProductsRepository();
        $this->connector = $connector ?: [ConnectSingleProductService::class, 'connectProductById'];
        $this->jobManager = $jobManager;
        $this->vendorId = $vendorId;
        $this->createdAt = $createdAt ?: static function (int $productId): int {
            $date = (string) get_post_field('post_date_gmt', $productId, 'raw');
            $time = $date !== '' && $date !== '0000-00-00 00:00:00' ? strtotime($date . ' UTC') : false;
            return $time ?: time();
        };
        $this->scanIdle = $scanIdle ?: static function (string $vendorId): bool {
            // یک بررسی در حال اجرا جدول را خالی و صفحه‌به‌صفحه پر می‌کند؛ «فقط یک مورد» قابل اعتماد نیست.
            return !(new UnmappedScanState($vendorId))->isScanning();
        };
    }

    public static function resetCache(): void
    {
        self::$openRowsByTitle = [];
    }

    public function decide(int $productId, string $title): string
    {
        $vendorId = $this->vendorId();
        if ($vendorId === '' || $productId <= 0) return self::CREATE;

        $isExistingProduct = (time() - (int) call_user_func($this->createdAt, $productId)) >= self::NEW_PRODUCT_SECONDS;
        $match = $isExistingProduct && call_user_func($this->scanIdle, $vendorId)
            ? $this->singleOpenMatch($vendorId, $title)
            : null;

        if ($match) {
            $result = $this->reconnect($productId, $vendorId, $match);
            if ($result !== null) return $result;
        }

        if ($this->lostConnection($productId, $vendorId)) {
            Logger::warning('اتصال این محصول به باسلام از دست رفته است؛ برای جلوگیری از ساخت محصول تکراری، ساخت خودکار انجام نشد. محصول را از گزارش «محصولات متصل‌نشدهٔ باسلام» به محصول قبلی وصل کنید یا از صفحهٔ محصول دستی بسازید.', [
                'product_id' => $productId,
            ]);
            return self::SKIPPED;
        }

        return self::CREATE;
    }

    /** @return string|null نتیجه؛ null یعنی این محصول باسلام قابل استفاده نیست و بررسی ادامه پیدا می‌کند. */
    private function reconnect(int $productId, string $vendorId, object $match): ?string
    {
        $basalamProductId = (int) $match->basalam_product_id;

        try {
            $connected = (bool) call_user_func($this->connector, $productId, $basalamProductId);
        } catch (JobException $e) {
            if ($e->shouldRetry()) return $this->skipAfterConnectError($productId, $basalamProductId, $e);

            // محصول باسلام وجود ندارد یا متعلق به این غرفه نیست؛ دیگر کاندید اتصال نیست.
            $this->repository->transition(
                (int) $match->id,
                UnmappedProductsRepository::UNRESOLVED_STATES,
                UnmappedProductsRepository::STATE_IGNORED,
                mb_substr($e->getMessage(), 0, 500)
            );
            self::forget($vendorId, (int) $match->id);
            return null;
        } catch (\Throwable $e) {
            return $this->skipAfterConnectError($productId, $basalamProductId, $e);
        }

        self::forget($vendorId, (int) $match->id);

        if (!$connected) {
            // همین محصول باسلام قبلاً به محصول ووکامرس دیگری وصل شده است.
            $this->repository->transition(
                (int) $match->id,
                UnmappedProductsRepository::UNRESOLVED_STATES,
                UnmappedProductsRepository::STATE_CONNECTED
            );
            return null;
        }

        $this->repository->transition(
            (int) $match->id,
            UnmappedProductsRepository::UNRESOLVED_STATES,
            UnmappedProductsRepository::STATE_CONNECTED
        );
        $this->queueUpdate($productId);

        Logger::info('محصول به محصول قبلی خودش در باسلام وصل شد و محصول تکراری ساخته نشد.', [
            'product_id' => $productId,
            'basalam_product_id' => $basalamProductId,
        ]);

        return self::RECONNECTED;
    }

    private function skipAfterConnectError(int $productId, int $basalamProductId, \Throwable $e): string
    {
        // اتصال فعلاً قابل تأیید نیست (مثلاً خطای شبکه)؛ با ذخیرهٔ بعدی دوباره بررسی می‌شود.
        Logger::warning('اتصال خودکار به محصول قبلی باسلام انجام نشد؛ برای جلوگیری از محصول تکراری، ساخت خودکار هم انجام نشد.', [
            'product_id' => $productId,
            'basalam_product_id' => $basalamProductId,
            'error' => $e->getMessage(),
        ]);

        return self::SKIPPED;
    }

    /** محصول در همین غرفه وضعیت باسلامی دارد اما شناسه‌اش پاک شده است (و دلیلش مالکیت غرفهٔ دیگر نیست). */
    private function lostConnection(int $productId, string $vendorId): bool
    {
        $status = get_post_meta($productId, ProductMetaKey::basalamProductStatus($vendorId), true);
        if ($status === '' || $status === null || $status === false) return false;

        $foreignPrefix = self::FOREIGN_CONNECTION_PREFIX . $vendorId . '_';
        foreach (array_keys((array) get_post_meta($productId)) as $metaKey) {
            if (strpos((string) $metaKey, $foreignPrefix) === 0) return false;
        }

        return true;
    }

    private function singleOpenMatch(string $vendorId, string $title): ?object
    {
        if (!isset(self::$openRowsByTitle[$vendorId])) {
            $index = [];
            foreach ($this->repository->openRows($vendorId) as $row) {
                $key = ProductTitleNormalizer::normalize((string) $row->title);
                if ($key !== '') $index[$key][] = $row;
            }
            self::$openRowsByTitle[$vendorId] = $index;
        }

        // ابعاد فقط از نام سایت حذف می‌شود؛ نامی از باسلام که خودش ابعاد دارد، فقط با همان ابعاد برابر است.
        foreach ([false, true] as $stripDimensions) {
            $key = ProductTitleNormalizer::normalize($title, $stripDimensions);
            if ($key === '' || empty(self::$openRowsByTitle[$vendorId][$key])) continue;

            $rows = self::$openRowsByTitle[$vendorId][$key];

            // دو محصول باسلام با یک نام: انتخاب حدسی انجام نمی‌شود.
            return count($rows) === 1 ? $rows[0] : null;
        }

        return null;
    }

    private static function forget(string $vendorId, int $rowId): void
    {
        foreach (self::$openRowsByTitle[$vendorId] ?? [] as $key => $rows) {
            self::$openRowsByTitle[$vendorId][$key] = array_values(array_filter($rows, static function ($row) use ($rowId) {
                return (int) $row->id !== $rowId;
            }));
        }
    }

    private function queueUpdate(int $productId): void
    {
        if (!SettingsManager::isProductUpdateSelectionValid()) return;

        // «automatic» باعث می‌شود اگر بروزرسانی خودکار خاموش است، محصول باسلام تغییر نکند.
        $jobManager = $this->jobManager ?: syncBasalamContainer()->get(JobManager::class);
        $jobManager->createJob(
            'sync_basalam_update_single_product',
            'pending',
            json_encode(['product_id' => $productId, 'automatic' => true])
        );
    }

    private function vendorId(): string
    {
        $vendorId = $this->vendorId ?? syncBasalamSettings()->getSettings(SettingsConfig::VENDOR_ID);

        return preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $vendorId);
    }
}
