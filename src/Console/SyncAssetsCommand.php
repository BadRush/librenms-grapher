<?php

declare(strict_types=1);

namespace BadRush\Grapher\Console;

use BadRush\Grapher\Services\AssetStorageService;
use Illuminate\Console\Command;

final class SyncAssetsCommand extends Command
{
    protected $signature = 'grapher:sync-assets';

    protected $description = 'Import raster vendor icons from storage/app/grapher/assets/vendors';

    public function handle(AssetStorageService $storage): int
    {
        $summary = $storage->syncVendorFolder();

        $this->info(sprintf(
            'Synced %s: %d imported, %d skipped.',
            $summary['dir'],
            $summary['imported'],
            $summary['skipped'],
        ));

        foreach ($summary['errors'] as $err) {
            $this->warn($err);
        }

        return $summary['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
