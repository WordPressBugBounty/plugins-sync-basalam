<?php

namespace SyncBasalam\Admin\Product\Data\Handlers;

use SyncBasalam\Admin\Product\Data\Services\CategoryService;
use SyncBasalam\Admin\Product\Data\Services\PriceService;
use SyncBasalam\Admin\Product\Data\Services\PhotoService;
use SyncBasalam\Admin\Product\Data\Services\VideoService;
use SyncBasalam\Admin\Product\Data\Services\AttributeService;
use SyncBasalam\Admin\Settings\SettingsConfig;
use SyncBasalam\Services\Products\PreparationDaysGuard;

defined('ABSPATH') || exit;

class SimpleProductHandler implements ProductDataHandlerInterface
{
    private $categoryService;
    private $priceService;
    private $photoService;
    private $videoService;
    private $attributeService;
    private $preparationGuard;
    private array $settings;

    public function __construct()
    {
        $this->categoryService = new CategoryService();
        $this->priceService = new PriceService();
        $this->photoService = new PhotoService();
        $this->videoService = new VideoService();
        $this->attributeService = new AttributeService();
        $this->preparationGuard = new PreparationDaysGuard();
        $this->settings = syncBasalamSettings()->getSettings();
    }

    public function getName($product): string
    {
        $baseName = $product->get_name();

        $prefix = $this->settings[SettingsConfig::PRODUCT_PREFIX_TITLE];
        $suffix = $this->settings[SettingsConfig::PRODUCT_SUFFIX_TITLE];

        $name = $prefix ? "{$prefix} {$baseName}" : $baseName;
        $name = $suffix ? "{$name} {$suffix}" : $name;

        $attributeSuffix = $this->attributeService->getAttributeSuffix($product);
        if ($attributeSuffix !== null && $attributeSuffix !== '') $name .= " ({$attributeSuffix})";

        return mb_substr($name, 0, 120);
    }

    public function getSku($product): ?string
    {
        $sku = trim((string) $product->get_sku());

        return $sku !== '' ? $sku : null;
    }

    public function getDescription($product): string
    {
        return $this->attributeService->generateDescription($product);
    }

    public function getCategoryId($product): ?int
    {
        return $this->categoryService->getPrimaryCategoryId($product);
    }

    public function getCategoryIds($product): array
    {
        return $this->categoryService->getCategoryIds($product);
    }

    public function getPrice($product): ?int
    {
        return $this->priceService->calculateFinalPrice($product);
    }

    public function getStock($product): int
    {
        $defaultStock = $this->settings[SettingsConfig::DEFAULT_STOCK_QUANTITY];
        $safeStock = $this->settings[SettingsConfig::SAFE_STOCK];
        $stock = $product->get_stock_quantity();
        $stockStatus = $product->get_stock_status();

        $calculatedStock = $stockStatus === 'instock' ? $stock ?? $defaultStock : 0;
        if ($safeStock > 0 && $calculatedStock <= $safeStock) return 0;

        return $calculatedStock;
    }

    /**
     * Net weight in grams, to Basalam's 0.001 g minimum. Basalam accepts
     * decimals and compares this value with the gold weight, so it must not be
     * cut to whole grams.
     */
    public function getWeight($product): ?float
    {
        if (empty($product->get_weight())) return $this->settings[SettingsConfig::DEFAULT_WEIGHT];

        $weight = floatval(str_replace(',', '.', $product->get_weight()));
        $weightUnit = get_option('woocommerce_weight_unit');

        return round(($weightUnit === 'kg') ? $weight * 1000 : $weight, 3);
    }

    public function getPackageWeight($product): int
    {
        $weight = $this->getWeight($product) ?? 0;
        $packageWeight = $this->settings[SettingsConfig::DEFAULT_PACKAGE_WEIGHT];

        return intval($weight + $packageWeight);
    }

    public function getMainPhoto($product): ?int
    {
        return $this->photoService->getMainPhotoId($product);
    }

    public function getGalleryPhotos($product): array
    {
        return $this->photoService->getGalleryPhotoIds($product);
    }

    public function getVideo($product): ?int
    {
        return $this->videoService->getVideoFileId($product);
    }

    public function getPreparationDays($product): int
    {
        $preparationDays = (int) $this->settings[SettingsConfig::DEFAULT_PREPARATION];

        return $this->preparationGuard->enforce($preparationDays, $product);
    }

    public function getUnitType($product): int
    {
        $unitType = get_post_meta($product->get_id(), '_sync_basalam_product_unit', true);
        return ($unitType && is_numeric($unitType)) ? intval($unitType) : 6304;
    }

    public function getUnitQuantity($product): int
    {
        $quantity = get_post_meta($product->get_id(), '_sync_basalam_product_value', true);
        return is_numeric($quantity) ? intval($quantity) : 1;
    }

    public function isWholesale($product): bool
    {
        $globalSetting = $this->settings[SettingsConfig::ALL_PRODUCTS_WHOLESALE];

        if ($globalSetting === 'all') return true;

        return get_post_meta($product->get_id(), '_sync_basalam_is_wholesale', true) === 'yes';
    }

    public function getVariants($product): array
    {
        return [];
    }

    public function getAttributes($product): array
    {
        return $this->attributeService->getBasalamAttributes($product);
    }
}
