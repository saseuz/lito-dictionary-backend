<?php

namespace App\Console\Commands;

use App\Models\SearchHistory;
use Illuminate\Console\Command;

class PruneSearchHistory extends Command
{
    protected $signature = 'users:prune-search-history';

    protected $description = 'Delete expired private search events in bounded batches';

    public function handle(): int
    {
        $cutoff = now();
        $deleted = 0;
        do {
            $ids = SearchHistory::query()->where('expires_at', '<=', $cutoff)->orderBy('expires_at')->orderBy('id')->limit(1000)->pluck('id');
            $deleted += SearchHistory::query()->whereIn('id', $ids)->where('expires_at', '<=', $cutoff)->delete();
        } while ($ids->count() === 1000);
        $this->info('Deleted '.$deleted.' expired search events.');

        return self::SUCCESS;
    }
}
