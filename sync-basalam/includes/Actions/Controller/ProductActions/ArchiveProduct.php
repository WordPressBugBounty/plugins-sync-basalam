<?php

namespace SyncBasalam\Actions\Controller\ProductActions;

use SyncBasalam\Admin\Product\ProductOperations;
use SyncBasalam\Actions\Controller\ActionController;
use SyncBasalam\Migration\WriterBlocked;

defined('ABSPATH') || exit;
class ArchiveProduct extends ActionController
{
    public function __invoke()
    {
        $productOperations = syncBasalamContainer()->get(ProductOperations::class);

        $productId = isset($_POST['product_id']) ? sanitize_text_field(wp_unslash($_POST['product_id'])) : null;

        if (!$productId) {
            wp_send_json_error(['message' => 'آیدی محصول الزامی است.'], 400);
        }

        try {
            $result = $productOperations->archiveExistProduct($productId);
        } catch (WriterBlocked $blocked) {
            $response = $blocked->response();
            wp_send_json_error($response, $response['status']);
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()], 500);
        }

        if (!$result['success']) {
            $error = ['message' => $result['message']];
            if (!empty($result['refresh_required'])) $error['refresh_required'] = true;
            wp_send_json_error($error, $result['status_code'] ?? 500);
        }

        wp_send_json_success(['message' => $result['message']], $result['status_code'] ?? 200);
    }
}
