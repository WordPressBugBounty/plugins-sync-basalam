<?php

namespace SyncBasalam\Actions\Controller\ProductActions;

use SyncBasalam\Actions\Controller\ActionController;
use SyncBasalam\Migration\Attempt;
use SyncBasalam\Migration\WriterBlocked;
use SyncBasalam\Services\Products\UnmappedProducts\ArchiveBasalamProductService;
use SyncBasalam\Services\Products\UnmappedProducts\UnmappedProductsManager;
use SyncBasalam\Services\Products\UnmappedProducts\UnmappedProductsRepository;

defined('ABSPATH') || exit;

class ArchiveUnmappedProduct extends ActionController
{
    public function __invoke()
    {
        $rowId = isset($_POST['row_id']) ? absint($_POST['row_id']) : 0;
        if (!$rowId) {
            wp_send_json_error(['message' => 'شناسهٔ ردیف الزامی است.'], 400);
        }

        try {
            $result = Attempt::withWriter(fn () => $this->archiveRow($rowId));
        } catch (WriterBlocked $blocked) {
            wp_send_json_error(['message' => $blocked->getMessage(), 'retryable' => true], 503);
        }
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], $result->get_error_data()['status']);
        }
        wp_send_json_success($result);
    }

    private function archiveRow(int $rowId)
    {
        $manager = new UnmappedProductsManager();
        $repository = $manager->repository();

        $row = $repository->find($rowId);
        if (!$row || (string) $row->vendor_id !== $manager->vendorId()) {
            return new \WP_Error('unmapped_row_missing', 'ردیف موردنظر پیدا نشد.', ['status' => 404]);
        }

        // اگر بیرون از گزارش متصل شده باشد، آرشیو آن اشتباه است؛ ردیف بسته می‌شود.
        if ($repository->isMapped((int) $row->basalam_product_id)) {
            $repository->transition($rowId, UnmappedProductsRepository::UNRESOLVED_STATES, UnmappedProductsRepository::STATE_CONNECTED);
            $allResolved = $manager->releaseLockIfResolved();
            return [
                'message' => 'این محصول در این فاصله به یک محصول ووکامرس متصل شده بود و از گزارش بسته شد.',
                'row_state' => UnmappedProductsRepository::STATE_CONNECTED,
                'all_resolved' => $allResolved,
            ];
        }

        // claim اتمیک؛ اقدام همزمان صف آرشیو گروهی روی همین ردیف دو بار اعمال نمی‌شود.
        if (!$repository->transition($rowId, [UnmappedProductsRepository::STATE_OPEN, UnmappedProductsRepository::STATE_FAILED], UnmappedProductsRepository::STATE_ARCHIVING)) {
            return new \WP_Error('unmapped_row_busy', 'این ردیف هم‌اکنون در حال پردازش یا تعیین‌تکلیف‌شده است.', ['status' => 409]);
        }

        try {
            (new ArchiveBasalamProductService())->archive((int) $row->basalam_product_id);
        } catch (\Exception $e) {
            $repository->transition($rowId, [UnmappedProductsRepository::STATE_ARCHIVING], UnmappedProductsRepository::STATE_FAILED, mb_substr($e->getMessage(), 0, 500));
            return new \WP_Error('unmapped_archive_failed', $e->getMessage(), ['status' => 500]);
        }

        $repository->transition($rowId, [UnmappedProductsRepository::STATE_ARCHIVING], UnmappedProductsRepository::STATE_ARCHIVED);
        $allResolved = $manager->releaseLockIfResolved();

        return [
            'message' => 'محصول با موفقیت در باسلام آرشیو شد.',
            'row_state' => UnmappedProductsRepository::STATE_ARCHIVED,
            'all_resolved' => $allResolved,
        ];
    }
}
