<?php

namespace SyncBasalam\Registrar\ProductListeners;

use SyncBasalam\Migration\WriterBlocked;

defined('ABSPATH') || exit;

abstract class ProductListenerAbstract
{
    use ProductStatusTrait;

    abstract public function handle($data);

    public function initHook($event, $data)
    {
        try {
            return $this->handle($data);
        } catch (WriterBlocked $blocked) {
            if (class_exists('WC_Admin_Meta_Boxes')) {
                \WC_Admin_Meta_Boxes::add_error($blocked->getMessage());
            }
            return $blocked->response();
        }
    }
}
