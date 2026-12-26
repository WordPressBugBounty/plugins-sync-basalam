<?php

namespace SyncBasalam\Migrations\Versions;

use SyncBasalam\Migration\WriterLeases;
use SyncBasalam\Migrations\MigrationInterface;

defined('ABSPATH') || exit;

final class Migration_1_10_61 implements MigrationInterface
{
    public const VERSION = '1.10.61';

    public function up(): bool
    {
        return WriterLeases::ensureTable();
    }
}
