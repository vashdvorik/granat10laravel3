<?php

namespace App\Console\Commands;

use App\Services\ProductUploadStore;
use Illuminate\Console\Command;

/**
 * Удаляет фото, загруженные в форму товара, но так и не сохранённые в товар (продавец закрыл вкладку).
 */
class PurgeProductUploads extends Command
{
    protected $signature = 'products:purge-uploads {--hours=24 : удалять файлы старше этого числа часов}';

    protected $description = 'Удаляет неиспользованные фото, загруженные в форму товара';

    public function handle(ProductUploadStore $uploads): int
    {
        $deleted = $uploads->purgeOlderThan(max(1, (int) $this->option('hours')));

        $this->info('Удалено файлов: '.$deleted);

        return self::SUCCESS;
    }
}
